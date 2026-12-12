# Development Guide

Local setup, project structure, testing, and how to add features.
Production config lives in [Operations](operations.md) — this guide is for
running the app on a developer machine.

## Prerequisites

- PHP ≥ 8.2 (Docker production image uses 8.3) with `bcmath, intl, mbstring, pdo_sqlite, zip`
- Composer 2, Node.js 24 + npm
- A Google Cloud / Firebase project with **Firestore in Native mode** and a
  service-account JSON key (needed even locally — inventory pages read
  Firestore; tests fake HTTP instead)
- Optional: XAMPP on Windows (the project originated there); plain
  `php artisan serve` works anywhere

## Setup

```bash
git clone <repository-url> && cd inventory-system
composer install
npm install
cp .env.example .env
php artisan key:generate          # required — empty APP_KEY = HTTP 500
npm run build                     # Vite assets (resources/* → public/build)
```

1. **Firestore:** download a service-account JSON key (IAM role: Firestore
   read/write on the project, least privilege) into
   `storage/app/firebase/service-account.json` (git-ignored). Set
   `FIREBASE_PROJECT_ID` and `FIREBASE_CREDENTIALS` in `.env` (the example
   file already points at that path).
2. **OnePass:** set `ONEPASS_CLIENT_ID`/`ONEPASS_CLIENT_SECRET`, keep
   `APP_URL=http://127.0.0.1:8000`, and register
   `http://127.0.0.1:8000/auth/onepass/callback` in the Developer Console.
   (If your OnePass app only allows HTTPS callbacks, use a tunnel against
   an HTTPS origin instead — the flow is identical.)
3. **Serve:** `php artisan serve` → <http://127.0.0.1:8000>. Camera features
   need HTTPS or `localhost` in production-like testing; `127.0.0.1` works
   for sign-in/pages, use `localhost` when testing the camera.

Optional but recommended locally: a mail catcher (`MAIL_MAILER=smtp` to
Mailpit/MailHog) so supplier-email flows are testable; the default `log`
mailer intentionally refuses real campaigns.

### Windows / XAMPP notes

- Run server control tools elevated when editing Apache/PHP `.ini` files
  (“Run as administrator” / `sudo`) to avoid *Access is denied* on save.
- Point the vhost/document root at `public/` if serving via Apache instead
  of `artisan serve`.
- PowerShell: use `copy .env.example .env` (or `cp` alias); commands below
  are shell-neutral.

## Project structure

```
app/
  Http/Controllers/   OnePassAuth, OnePassWebhook, Inventory, Product,
                      Stock, Supplier, Report, Setting, Notification
  Http/Middleware/    EnsureOnePassAuthenticated, AllowAdminShellFraming
  Http/Requests/      Store/UpdateProduct, RecordStockIn/Out validation
  Models/             Product, Supplier, StockMovement (Firestore DTOs)
  Providers/          AppServiceProvider (operator-permission view composer)
  Services/           FirestoreStore, InventorySettings, FirestoreValue,
                      OnePassNotificationService, OnePassAnalyticsService,
                      OnePassOperatorService, OnePassAccessGuard
  Console/Commands/   PushOnePassAnalytics (onepass:push-analytics)
config/services.php   OnePass + Firebase env mapping (single source)
database/migrations/  LEGACY SQL migrations — not used by production data
docs/                 This documentation set (start: docs/README.md)
public/
  css/style.css       Main design system (cache-busted via filemtime)
  css/onepass-button.css  Official OnePass button component
  js/script.js, js/modules/*, js/onepass-adminshell.js, js/login.js
  js/vendor/          JsBarcode (MIT, license file alongside)
  images/login/       Login imagery incl. onepass-logo.png (official mark)
resources/
  views/              Blade: layouts/, partials/, inventory, auth/login
  css/, js/           Vite inputs (app, hardware-scanner)
routes/               web.php (all HTTP), console.php (scheduler)
tests/                Unit + Feature (PHPUnit 11)
```

Note the dual asset paths: pages load `public/css` + `public/js` directly
(the maintained design system), while `resources/` feeds the Vite build used
to produce `public/build` in Docker. Edit the served files for UI changes;
keep Vite entries building cleanly (`npm run build`).

## Testing

```bash
php artisan test                 # full suite (62 tests)
php artisan test --filter=StockControllerTest
```

- PHPUnit runs with `APP_ENV=testing`, in-memory SQLite, array cache/mail —
  no real Firestore/OnePass/mail traffic (HTTP is faked with
  `Http::fake(...)` and settings/notifications are toggled via `config([...])`).
- Authenticated feature tests seed the session:
  `$this->withSession(['onepass_user' => ['sub' => 'member-1']])`.
- **Current status (12 Dec 2026): 38 passed / 24 failed.** Failures are
  legacy SQL-era tests (`ExampleTest`, `InventoryControllerTest`,
  `ProductControllerTest`, `StockControllerTest`, `SupplierControllerTest`)
  that predate the Firestore + OnePass-session implementation — see
  “Known issues” in [Operations](operations.md#known-issues).
  When touching those areas, prefer updating/retiring the stale test over
  weakening assertions. New behavior (Firestore commits, alerts, webhooks,
  analytics, operator service, settings, POs) has dedicated passing tests —
  follow those as the pattern.

## Conventions

- PSR-12 PHP; run `./vendor/bin/pint` before committing.
- Controllers stay thin: validate (Form Request or `$request->validate`),
  delegate persistence to `FirestoreStore`/services, respond with redirect+
  flash (browser) or JSON (lookup/notification/webhook).
- All Firestore access goes through `FirestoreStore` — never call the REST
  API or a Firebase SDK from controllers/views. Stock mutations must use
  `recordMovement()` so product + ledger + PO + notification stay atomic.
- Secrets only via `config('services.…')` env mapping; never hardcode, never
  render tokens to Blade/JS, never log them.
- Identity comes from the session (`onepass_user.sub`); profile-photo URLs
  must be HTTPS (enforced in `OnePassAuthController`).

## Adding a feature (checklist)

1. Route in `routes/web.php` (inside the `onepass.auth` group unless it is a
   signed webhook or public health/login route).
2. Validation in a Form Request (or inline rules matching existing style).
3. Controller action → `FirestoreStore`/service calls; atomic writes via
   `recordMovement()` when stock is involved.
4. Blade/JS in the existing modules; reuse tokens in `public/css/style.css`;
   use `.onepass-btn` classes for any new OnePass sign-in surface.
5. Feature test with `Http::fake` for Firestore/OnePass + session auth.
6. Docs: update [API reference](api-reference.md), [Data flow](data-flow.md),
   and [User guide](user-guide.md) in the same change.

## Useful commands

```bash
php artisan serve
php artisan test [--filter=…]
php artisan route:list
php artisan schedule:list
php artisan onepass:push-analytics --force        # test analytics push locally
./vendor/bin/pint                                  # format (dry-run default check)
composer audit; npm audit
firebase deploy --only firestore:rules             # deny-all client rules
```
