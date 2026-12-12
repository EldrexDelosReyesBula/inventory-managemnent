# 02 — System Overview: How ICS IMS Works

## What it is

ICS IMS is the inventory workspace of the Integrated Computer Society (ICS)
at Navotas Polytechnic College. It tracks a product catalog (SKUs/barcodes,
categories, suppliers, warehouse locations, prices), stock movements
(receive/issue with an audit ledger), purchase orders, low-stock alerts,
and analytics. Single-page workspace: one Blade shell
(`resources/views/inventory.blade.php`, ~1,500 lines) renders every section
(dashboard, products, stock levels, low stock, purchase orders, management,
receive/issue/add-product, suppliers, analytics, notifications, settings);
sidebar buttons switch sections client-side via `showPage()`. Public
member guides live at `/docs` (`PublicDocsController`, Markdown in
`docs/public/`, allowlisted slugs only).

## Identity (OnePass OAuth 2.0/OIDC + PKCE)

- **No local accounts, passwords, registration, or password reset.**
  Sign-in is exclusively “Sign in with OnePass” → authorization-code flow
  with PKCE (`OnePassAuthController`). Scopes: `openid profile email`.
- The access token is kept **server-side in the session only**; browsers
  never see OnePass credentials. Session is regenerated at login.
- Every workspace route sits behind `onepass.auth`
  (`EnsureOnePassAuthenticated`): guests are redirected to `/login`.
  Public exceptions: `/login`, OAuth redirect/callback, `/docs`,
  `/ping` + `/healthz`, and the signed OnePass webhook.
- Webhooks (`OnePassWebhookController`) verify `X-OnePass-Signature`
  (HMAC-SHA256 of `"{t}.{body}"`, replay window) for revocation events.
- **Push-only notifications:** the app may *send* in-OnePass notifications
  (`OnePassNotificationService`, scope `notification.send`, category
  `inventory`, disabled unless `ONEPASS_NOTIFICATIONS_ENABLED` + server
  token are set). It **never reads** a member's OnePass inbox — the former
  inbox proxy (`/api/onepass/notifications*`, `OnePassInboxService`) was
  deleted; a test now asserts those endpoints 404.
- Analytics/health pushes go to the OnePass Admin Dashboard
  (`POST /api/v1/admin/analytics/push`, service token
  `ONEPASS_SERVICE_TOKEN`); aggregates only, no PII.
- Members directory: at each sign-in a minimal record (sub, display name,
  last-seen; email **not** stored) is upserted into Firestore `members`
  (doc ID = SHA-256 of sub) so critical alerts can be pushed to all members.

## Data (Firebase Firestore via REST, service account)

One generic client (`FirestoreStore`: `all/find/create/update/delete` +
atomic `recordMovement` commit). Collections: `products`, `categories`,
`suppliers`, `stock_movements`, `purchase_orders`, `notifications`,
`members`, `settings/system`. Document IDs are UUIDs; timestamps are ISO
strings. Client-side Firestore access is denied by rules — all access is
server-side with the service account.

Key flows:

- **Stock in/out** (`StockController`): validate SKU/quantity → load
  product → atomic commit of *product quantity + movement + optional
  purchase-order receipt + in-app notification* in one Firestore
  transaction-like commit, preconditioned on the product's update time
  (concurrent edits fail safe rather than silently overwriting). Stock-out
  beyond on-hand is refused. Threshold crossings (early warning ≤2×
  reorder point, low ≤ reorder point, critical ≤½ reorder point) select
  the notification type; routine movements are actor-targeted
  (`user_id` = actor sub), threshold alerts broadcast (`user_id` null).
  OnePass push mirrors this: critical → all known members, everything
  else → actor only.
- **Products** (`ProductController` + FormRequests): SKU auto-generated
  when blank, unique (case-insensitive); reorder point = custom value or
  category default or workspace default; location falls back to category
  default then workspace default.
- **Categories** (`CategoryController`, Inventory → Management): managed
  list with optional default location/reorder point; merged with
  product-derived categories for dropdowns. Rename cascades to products
  (non-atomic loop); delete refused while products use the category.
- **Purchase orders:** manual create from low-stock; stock-in against an
  order caps at the ordered quantity and flips status
  pending → partial → received. Receiving never implicitly changes stock —
  only Stock In does.
- **Alerts:** stored notifications + live-computed threshold alerts
  (deduplicated against stored ones by product/type/quantity/threshold)
  + legacy movement fill-in, served by `GET /api/notifications`
  (polling + topbar panel). Broadcast items are shared; actor-targeted
  routine notices are filtered per user.
- **Automations** (`StockAutomationService`, scheduled): daily low-stock
  digest 08:00, auto purchase orders 08:05, stale-stock alerts Mondays —
  all toggleable in Settings, all require the host to run Laravel's
  scheduler every minute.
- **Export:** dependency-free pure-PHP `.xlsx` writer for the product
  catalog (`XlsxWriter`, `ExportController`).
- **Search:** server-side global search API (`/api/search`) for the topbar,
  plus client-side table filtering.

## Frontend

No framework/build pipeline for the main UI: Blade + hand-written CSS
(`public/css/style.css`, ~2,250 lines across layered redesigns) + vanilla
ES modules (`public/js/script.js` orchestrator + `modules/*`), dynamically
imported with a shared `?v=` cache-bust token (newest mtime across JS
files, set in the layout). Charts are hand-rolled: SVG line chart with
Linear/Log toggle for analytics periods, diverging log bars for the 7-day
dashboard chart, horizontal bars for category distribution. JsBarcode is
vendored locally for barcode preview/labels; FontAwesome is bundled.

## Deployment

Docker (PHP 8.3 + Apache) on Render (`render.yaml`, `Dockerfile`),
Vercel config also present; production origin
`https://inventory-managemnent.onrender.com`. Secrets live only in host
environment variables (`ONEPASS_CLIENT_SECRET`, service/access tokens,
Firebase credentials); `.env` is gitignored (only `.env.example` tracked).
Health: lightweight `/ping` + `/healthz` for uptime monitoring.
