# Stockroom — Inventory System

A web-based inventory management system for store managers and warehouse staff:
product catalog, suppliers, stock in/out with a full audit ledger, purchase
orders, tiered low-stock alerts, barcode scanning, and reports — protected by
campus **OnePass** single sign-on and backed by **Cloud Firestore**.

Full documentation: [`docs/`](docs/README.md) · [User guide](docs/user-guide.md) · [Operations](docs/operations.md)

---

## Key features

- **Dashboard & analytics** — catalog totals, today's movements, last-7-days activity, monthly stock-in/out chart, stock health.
- **Product catalog** — categories, SKU search, auto-generated SKU when blank, supplier assignment, warehouse location, custom or shared reorder points.
- **Stock in / stock out** — atomic Firestore updates with audit movements; stock-out can never drive quantity negative; dispatch destination, reference, and notes are recorded.
- **Barcode scanning** — device camera (rear camera preferred), handheld-scanner and manual-SKU fallbacks. Camera requires HTTPS (or localhost).
- **Suppliers** — directory with business address and owner contacts, plus email campaigns sent **individually per recipient** (addresses never exposed to other suppliers), capped at 100 per campaign.
- **Purchase orders** — custom-quantity orders against a product's assigned supplier; stock only changes when the delivery is received via Stock In (partial receipts supported).
- **Tiered alerts** — early warning at 2× reorder point, low stock at the reorder point, critical at ½ or below. Persisted Firestore notifications in the topbar, marked read workspace-wide.
- **Optional OnePass integrations** — in-app OnePass notifications, Admin Dashboard analytics/health/CardShell push, signed webhooks (app/user/token revocation), Tool Operator detection, and AdminShell embedding. All fail-safe: inventory work never blocks on OnePass.
- **Responsive** — desktop sidebar workspace with a mobile drawer/bottom-navigation layout.

## Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP ≥ 8.2 (Docker image: PHP 8.3), Laravel 12 |
| Data store | Cloud Firestore (Native mode) via server-side REST + service account (`app/Services/FirestoreStore.php`) |
| Identity | OnePass OAuth 2.0 authorization code + PKCE (`openid profile email`) |
| Frontend | Blade templates, vanilla CSS/JS design system in `public/css` + `public/js`, Vite build for `resources/` assets |
| Testing | PHPUnit 11 (`php artisan test`) |
| Production hosting | Render (Docker + Blueprint, `render.yaml`) — see also the Vercel alternative in `docs/` |

> Eloquent models (`app/Models`) are view-friendly objects hydrated from
> Firestore documents; they are **not** persisted through SQL. The SQL
> migrations under `database/migrations` are legacy/test scaffolding only.

## Quick start

Prerequisites: PHP 8.2+, Composer 2, Node.js 24 + npm, and access to a
Firebase project (Firestore Native mode + a service-account JSON key).

```bash
git clone <repository-url> && cd inventory-system
composer install
npm install
cp .env.example .env
php artisan key:generate
npm run build
php artisan serve        # http://127.0.0.1:8000
```

Then configure OnePass and Firestore:

1. Put the Firebase service-account JSON at `storage/app/firebase/service-account.json`
   (git-ignored; never commit it) and set `FIREBASE_PROJECT_ID` / `FIREBASE_CREDENTIALS`.
2. Set `ONEPASS_CLIENT_ID` / `ONEPASS_CLIENT_SECRET`, set `APP_URL` to your origin, and register
   `{APP_URL}/auth/onepass/callback` in the OnePass Developer Console.
3. Deploy the deny-all client rules: `firebase deploy --only firestore:rules`.

Step-by-step: [OnePass & Firestore setup](docs/firebase-onepass-setup.md) ·
local machine notes (incl. XAMPP/Windows): [Development](docs/development.md)

## Configuration at a glance

The complete, annotated list is [`.env.example`](.env.example); production
guidance is in [Operations](docs/operations.md). The variables you must set
before the app works at all:

| Variable | Purpose |
|---|---|
| `APP_KEY`, `APP_URL`, `APP_ENV=production`, `APP_DEBUG=false` | Laravel core; `APP_URL` must be the public HTTPS origin |
| `ONEPASS_CLIENT_ID`, `ONEPASS_CLIENT_SECRET`, `ONEPASS_REDIRECT_URI` | OnePass sign-in |
| `FIREBASE_PROJECT_ID`, `FIREBASE_CREDENTIALS` | Firestore server access |
| `SESSION_DRIVER=cookie`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true` | Production sessions (Render blueprint sets these) |
| `MAIL_*` | Required only for supplier email campaigns |

## Testing

```bash
php artisan test
```

The suite currently contains legacy tests written for the pre-Firestore SQL
implementation that have not yet been retired; run the suite and see
"Known issues" in [Operations](docs/operations.md#known-issues) before
treating it as a green gate. New Firestore/OnePass behavior is covered by
dedicated feature/unit tests (stock movements, alerts, webhooks, analytics,
operator service).

## Deployment

- **Render (primary):** push the repo, create a Blueprint from `render.yaml`,
  add the OnePass secrets and the Firebase secret file, register the callback
  URL. Full runbook: [docs/deployment-render.md](docs/deployment-render.md).
- **Vercel (alternative):** serverless entry at `api/index.php`; Firestore-based
  env (no SQL database). See [docs/deployment-vercel.md](docs/deployment-vercel.md) —
  note the scheduler limitation documented there.

## Documentation

| Document | For |
|---|---|
| [docs/README.md](docs/README.md) | Documentation hub and audience map |
| [User guide](docs/user-guide.md) | Day-to-day operators |
| [Architecture](docs/architecture.md) · [Database](docs/database.md) · [Data flow](docs/data-flow.md) | Developers / students |
| [API reference](docs/api-reference.md) | Integrators |
| [OnePass & Firestore setup](docs/firebase-onepass-setup.md) · [OnePass deep integration](docs/onepass-integration.md) | Identity/integration admins |
| [Operations](docs/operations.md) · [Security](docs/security.md) | Production administrators |
| [Development](docs/development.md) · [Beginner guide](docs/beginner-guide.md) | Contributors / new students |

## License

MIT — see [LICENSE](LICENSE).
