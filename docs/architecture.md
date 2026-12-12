# System Architecture

Stockroom is a **modular monolithic Laravel 12** application: one codebase
serves the Blade workspace, the small JSON endpoints, the OnePass webhook
receiver, and the scheduled analytics push. There is no separate API service
and no browser-side database access.

## 1. System context

```mermaid
flowchart TB
    Staff[Warehouse staff<br/>desktop / mobile browser]
    OP[OnePass identity platform<br/>onepass-gdbe.onrender.com]
    Shell[OnePass AdminShell<br/>canvas iframe]
    FS[(Cloud Firestore<br/>projects/ics-inventory-2be91)]
    Mail[SMTP / SES / Postmark / Resend]
    Staff -->|HTTPS, cookie session| App
    Shell -.->|CSP frame-ancestors only| App
    subgraph App[Stockroom — Laravel 12]
        Web[Blade workspace + JSON endpoints]
        Auth[OnePassAuthController<br/>OAuth+PKCE]
        Hook[OnePassWebhookController<br/>HMAC-verified]
        Sched[Scheduler<br/>onepass:push-analytics]
        Store[FirestoreStore<br/>REST client]
        Web --> Store
        Auth -->|token exchange + userinfo| OP
        Web -.->|notifications| OP
        Sched -.->|metrics/health/CardShell| OP
        OP -.->|revocation webhooks| Hook
        Store -->|service-account JWT| FS
        Web -->|supplier email| Mail
    end
    Staff -->|authorize redirect| OP
    OP -->|code + state| Auth
```

## 2. Layers and responsibilities

| Layer | Location | Responsibility |
|---|---|---|
| Routes | `routes/web.php`, `routes/console.php` | URL → controller mapping; `onepass.auth` group for everything except login/callback/webhook; health endpoint `/up` (auto-registered) |
| Middleware | `app/Http/Middleware/` | `EnsureOnePassAuthenticated` (session + revocation guard), `AllowAdminShellFraming` (CSP framing) |
| Form Requests | `app/Http/Requests/` | Input validation before controllers run (products, stock in/out) |
| Controllers | `app/Http/Controllers/` | Thin orchestration: validate → service/store → redirect-with-flash or JSON |
| Services | `app/Services/` | `FirestoreStore` (REST client + atomic commits), `InventorySettings` (shared thresholds), `OnePassNotificationService`, `OnePassAnalyticsService`, `OnePassOperatorService`, `OnePassAccessGuard`, `FirestoreValue` (typed values) |
| Models | `app/Models/` | Eloquent-shaped DTOs (`Product`, `Supplier`, `StockMovement`) hydrated from Firestore arrays for views; **not** SQL-persisted |
| Views | `resources/views/` | `layouts/app`, `partials/*` (sidebar, topbar, alerts, mobile tabs), single-page `inventory.blade.php` workspace, `auth/login.blade.php` |
| Frontend assets | `public/css`, `public/js` | Served directly (cache-busted by `filemtime`); `public/css/onepass-button.css` is the official OnePass button component |
| Build assets | `resources/css`, `resources/js` via Vite (`vite.config.js`) | `app.css/app.js` + hardware-scanner entry; built to `public/build` in Docker |

### Controllers

| Controller | Routes | Notes |
|---|---|---|
| `OnePassAuthController` | `/login`, `/auth/onepass`, `/auth/onepass/callback`, `POST /logout` | PKCE S256 + `state`; stores `onepass_user` profile **and** server-side-only access token in session |
| `OnePassWebhookController` | `POST /webhooks/onepass` | HMAC-SHA256 + 5-minute replay window; feeds `OnePassAccessGuard` |
| `InventoryController` | `/`, `/dashboard`, `/inventory`, `/purchase-orders` | Dashboard aggregates; `renderView()` composes every tab from Firestore |
| `ProductController` | `/products*` | Catalog CRUD, SKU lookup JSON (`show`, `lookup`) |
| `StockController` | `/stock`, `/stock/in`, `/stock/out`, `/stock/{id}/reorder` | Atomic stock adjustment + PO creation |
| `SupplierController` | `/suppliers*` | Directory CRUD + privacy-preserving email campaigns |
| `ReportController` | `/reports` | Delegates to `InventoryController::renderView('reports')` |
| `SettingController` | `/settings` | Shared workspace settings (Firestore) + session-only display identity |
| `NotificationController` | `/api/notifications*` | Polling feed (60 s) + mark-read |

## 3. Request lifecycle

```mermaid
sequenceDiagram
    actor U as Staff browser
    participant R as routes/web.php
    participant M as onepass.auth middleware
    participant FR as Form Request
    participant C as Controller
    participant S as FirestoreStore (REST)
    U->>R: GET /products (session cookie)
    R->>M: onepass_user in session? revoked?
    alt Not signed in / revoked
        M-->>U: 302 /login (intended URL remembered)
    else Signed in
        M->>C: next()
        C->>S: all('products') etc. (service account)
        S-->>C: decoded documents
        C-->>U: Blade workspace (InventoryController composes all tabs on the products page model)
    end
    U->>FR: POST /stock/out
    FR->>FR: validate sku/quantity/dispatch fields
    FR->>C: validated data
    C->>S: recordMovement() — one atomic :commit
    Note over S: product update (updateTime precondition)<br/>+ movement + PO update + notification
    S-->>C: committed
    C-->>U: 302 back with success flash (+ optional OnePass notification, fire-and-forget)
```

Design rules that follow from this:

- **All inventory reads/writes go through `FirestoreStore`.** Controllers never
  call the Firestore REST API or Firebase SDK directly.
- **Stock writes are single atomic commits** (`recordMovement`): the product
  quantity update carries an `updateTime` precondition, so two operators
  racing on the same product cannot silently overwrite each other — the second
  commit fails and the user is told to retry. The audit movement, any
  purchase-order receipt update, and the notification document commit together.
- **List-style reads** (`all()`) page through collections (pageSize 1000) and
  filter in PHP. Correct and simple at current scale; see *Scaling* in
  [Operations](operations.md#scaling-notes).

## 4. Authentication and session design

- OnePass OAuth 2.0 **authorization code + PKCE (S256) + state**; the client
  secret is used only server-side in the token exchange
  (`OnePassAuthController`). See the sequence diagram in
  [Data flow](data-flow.md#2-onepass-sign-in-sequence).
- The session holds `onepass_user` (`sub`, name, email, HTTPS-only picture),
  `admin_name`/`admin_email` display copies, the OAuth verifier/state
  transiently during the flow, and `onepass_access_token` (server-side only,
  never rendered) for operator-access checks.
- Session ID is **regenerated** on sign-in; logout invalidates the session and
  rotates the CSRF token.
- Production (Render blueprint): `SESSION_DRIVER=cookie`,
  `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`
  — logins survive container restarts on the ephemeral filesystem.
- **Authorization model:** any successfully authenticated OnePass user gets the
  full shared workspace (single-tenant deployment). There are no per-user
  roles in the app itself; OnePass Tool Operator permissions are *detected*
  (`OnePassOperatorService`, cached seconds) and displayed in the profile
  panel, and webhook revocations (`app.revoked`, `user.deleted`, suspended,
  `token.revoked`) can force sign-out. See [Security](security.md).

## 5. Frontend architecture

The authenticated UI is a single Blade page (`inventory.blade.php`) whose tabs
(Dashboard, Products, Stock, Suppliers, Reports, Purchase Orders, Settings)
are rendered server-side and switched client-side without full reloads
(`public/js/modules/navigation.js`). Modules: `sidebar`, `topbar`
(notification polling + profile), `product-manager`, `supplier-manager`,
`events`, `mega-menu`, plus `hardware-scanner.js` (Vite entry) and
`onepass-adminshell.js` (AdminShell bridge v1: `ready`/`auth`/`resize`/
`navigate`, origin-validated; hides app chrome when embedded).

The login page is standalone Blade (`auth/login.blade.php`) with the official
OnePass button component (`public/css/onepass-button.css`, crimson variant,
44 px / 4 px radius) linking to the Laravel PKCE redirect route.

## 6. Deployment topology

| Target | Entry point | Sessions/cache | Scheduler |
|---|---|---|---|
| **Render (primary)** | Docker image, Apache serving `public/`, `render.yaml` Blueprint, health `/up` | Encrypted cookie sessions; file cache in container | **Not built in** — add a Cron Job (or external trigger) running `schedule:run` every minute; see [Operations](operations.md#scheduler-required) |
| **Vercel (alternative)** | `api/index.php` PHP function, temp-dir storage bootstrap | Cookie sessions required (filesystem is ephemeral) | Not available without an HTTP trigger endpoint; see [deployment-vercel](deployment-vercel.md) |

Both targets talk to the same external systems (Firestore, OnePass, mail) —
there is no target-specific application code path except the bootstrap in
`api/index.php` (Vercel) and the Docker entrypoint (Render).

## 7. Key architectural decisions

1. **Firestore as the only inventory store, accessed server-side.**
   `firestore.rules` denies all direct client access; Google Cloud IAM on the
   service account is the real access control. The Firebase web SDK config is
   intentionally unused.
2. **Atomic commits over transactions-in-controller.** Multi-document stock
   changes are expressed as one Firestore `:commit` with preconditions
   (`FirestoreStore::recordMovement`), giving all-or-nothing auditability.
3. **Fail-safe OnePass side-effects.** Notifications, analytics pushes, and
   operator checks never block or roll back an inventory transaction; failures
   are logged without tokens or PII.
4. **Shared workspace, identity from OnePass.** Stockroom stores no passwords
   and no user table; identity claims come from `/oauth/userinfo` per sign-in.
5. **Official OnePass button, local assets.** The sign-in button uses the
   official component CSS/classes, a locally-hosted copy of the official logo,
   and the app's own PKCE redirect route as the `href` — not a hotlinked image
   or a placeholder authorize URL. See
   [firebase-onepass-setup](firebase-onepass-setup.md#the-sign-in-button).

## 8. Observability

- Laravel logs (`LOG_CHANNEL=stderr` in production → host log viewer).
- Health: `GET /up`; the optional OnePass health push additionally verifies
  real Firestore reachability and reports latency
  (`OnePassAnalyticsService::pushHealth`).
- Warning-only logging for OnePass delivery failures (status codes only —
  never tokens, emails, or product PII beyond internal IDs already in logs).
