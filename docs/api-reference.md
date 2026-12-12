# API & Route Reference

ICS IMS is a server-rendered app, not a public REST API. “Endpoints” below
are its web routes: HTML pages + redirects for humans, and four JSON/webhook
contracts for the browser and OnePass. All routes except login, the OAuth
callback, the webhook, and `/up` require a valid OnePass session
(`onepass.auth`); unauthenticated browser requests redirect to `/login`.

Base URL: `{APP_URL}` (e.g. `https://inventory-managemnent.onrender.com`).

## Authentication routes

| Method | URI | Name | Auth | Behavior |
|---|---|---|---|---|
| GET | `/login` | `login` | — | Login page; redirects to dashboard if already signed in |
| GET | `/auth/onepass` | `onepass.redirect` | — | Starts PKCE flow → 302 to OnePass `/oauth/authorize`; “not configured” error back to `/login` if client ID/redirect URI unset |
| GET | `/auth/onepass/callback` | `onepass.callback` | — (state-verified) | Exchanges code, loads `/oauth/userinfo`, regenerates session → intended URL/dashboard; generic error → `/login` on any failure |
| POST | `/logout` | `logout` | session | Invalidates session, rotates CSRF token → `/login` with success flash |
| POST | `/webhooks/onepass` | `onepass.webhook` | HMAC (no session/CSRF) | See webhook contract below |
| GET | `/up` | — | — | Laravel health endpoint (hosting health checks) |

## Workspace pages (session required)

Form submissions redirect back with `success`/`error` flash messages or
validation errors (with old input). Validation rules are in
`app/Http/Requests/*` and the controllers cited in [Architecture](architecture.md#controllers).

| Method | URI | Name | Purpose |
|---|---|---|---|
| GET | `/`, `/dashboard` | `inventory.index`, `dashboard` | Dashboard workspace |
| GET | `/inventory` | `inventory.overview` | Inventory overview / notification action target |
| GET | `/products` | `products.index` | Catalog tab |
| GET | `/products/create` | `products.create` | Add-product tab |
| POST | `/products` | `products.store` | Create product |
| GET | `/products/lookup/{sku}` | `products.lookup` | **JSON** SKU lookup (below) |
| GET | `/products/{product}` | `products.show` | **JSON** product by Firestore ID (404 if absent) |
| PUT | `/products/{product}` | `products.update` | Update product |
| DELETE | `/products/{product}` | `products.destroy` | Delete product |
| GET | `/stock` | `stock.index` | Stock tab + movement ledger |
| POST | `/stock/in` | `stock.in` | Receive stock (optional PO receipt) |
| POST | `/stock/out` | `stock.out` | Dispatch stock (destination/reference/notes) |
| POST | `/stock/{product}/reorder` | `stock.reorder` | Create purchase order for a product |
| GET | `/purchase-orders` | `purchase-orders.index` | Purchase orders list |
| GET | `/suppliers` | `suppliers.index` | Supplier directory |
| POST | `/suppliers` | `suppliers.store` | Create supplier |
| POST | `/suppliers/email` | `suppliers.email` | Send individual campaign emails (≤100) |
| PUT | `/suppliers/{supplier}` | `suppliers.update` | Update supplier |
| DELETE | `/suppliers/{supplier}` | `suppliers.destroy` | Delete supplier |
| GET | `/inventory/manage` | `categories.index` | Inventory Management tab (categories) |
| POST | `/inventory/categories` | `categories.store` | Create category (name, optional default location/reorder point) |
| PUT | `/inventory/categories/{category}` | `categories.update` | Update category; rename cascades to products |
| DELETE | `/inventory/categories/{category}` | `categories.destroy` | Delete category (refused while products use it) |
| GET | `/reports` | `reports.index` | Reports & analytics tab |
| GET | `/settings` | `settings.index` | Settings tab |
| POST | `/settings` | `settings.update` | Save workspace settings + session display identity |

## JSON: product lookup

`GET /products/lookup/{sku}` — case-insensitive exact SKU match.

```json
// 200
{ "found": true,
  "product": { "id": "…", "name": "Wireless Mouse", "sku": "SKU-1",
               "quantity": 42, "reorder_point": 10, "price": 19.99,
               "supplier_id": "…", "supplier": { "id": "…", "name": "Apex", "email": "…" } } }

// 404
{ "found": false, "message": "No product found with SKU '…'." }
```

Internal fields (`__firestore_update_time`) are stripped before responding.
`GET /products/{product}` returns the bare product document (404 via
`abort_unless` when missing).

## JSON: notifications

`GET /api/notifications` (polled by the topbar every 60 s):

```json
{ "count": 3, "unread": 2,
  "notifications": [
    { "id": "…", "type": "low_stock", "icon": "fa-triangle-exclamation",
      "colour": "danger", "title": "Low stock: Wireless Mouse",
      "body": "8 pcs left (reorder at 10)", "time": "2026-…Z",
      "page": "low-stock", "product_id": "…", "read_at": null }
  ] }
```

At most 20 items (8 live stock alerts take precedence). `icon`, `colour`,
and `page` are allowlisted server-side before serialization.

`POST /api/notifications/{notification}/read` → `{ "id": "…", "read": true }`
(404 if the document does not exist; idempotent — re-reading changes nothing).

## Webhook: `POST /webhooks/onepass`

OnePass → ICS IMS revocation events. No session; CSRF-exempt by route
pattern (`webhooks/*`), protected instead by signature verification.

**Headers**

```
Content-Type: application/json
X-OnePass-Signature: t=<unix-seconds>,v1=<hex HMAC-SHA256 of "{t}.{raw-body}">
```

Signed with `ONEPASS_CLIENT_SECRET`; timestamps more than 300 s from server
time are rejected (replay protection).

**Events handled** (identifiers read from `sub` / `user_id` / `id` /
`student_id` / `member_number` at payload top level or under `data`):

| Event | Effect |
|---|---|
| `app.revoked`, `user.deleted`, `token.revoked` | Revoke access for all identifiers present |
| `user.status_changed` → non-active (`suspended`, `deleted`, `disabled`, `inactive`, `revoked`, `banned`) | Revoke |
| `user.status_changed` → `active` | Clear revocation |

**Responses**

| Status | Meaning |
|---|---|
| `200 {status:"received", event:"…"}` | Accepted (incl. unknown events — acknowledged, no state change) |
| `400` | Bad signature format, expired timestamp, or invalid/missing-event JSON |
| `401` | Signature mismatch |
| `500` | Revocation store unavailable — OnePass should retry with backoff |
| `503` | Webhook not configured (`ONEPASS_CLIENT_SECRET` unset) |

Revoked users are signed out on their next request
(`EnsureOnePassAuthenticated`); a fresh OnePass sign-in clears the revocation.

## Outbound OnePass contracts (implemented client-side)

| Call | Where | Purpose |
|---|---|---|
| `POST {ONEPASS_BASE_URL}/oauth/token` | `OnePassAuthController` | Authorization-code exchange (server-side secret) |
| `GET {ONEPASS_BASE_URL}/oauth/userinfo` | `OnePassAuthController` | Profile (`sub` required) |
| `POST {ONEPASS_BASE_URL}/api/v1/notifications/send` | `OnePassNotificationService` | Stock notifications (only when `ONEPASS_NOTIFICATIONS_ENABLED` + token) |
| `GET {ONEPASS_BASE_URL}/api/v1/operator-access` | `OnePassOperatorService` | Tool Operator permissions for the signed-in user (cached seconds) |
| `POST {ONEPASS_BASE_URL}/api/v1/admin/analytics/push` | `OnePassAnalyticsService` | Aggregate metrics (≤25, no PII) |
| `POST {ONEPASS_BASE_URL}/api/v1/admin/health/push` | `OnePassAnalyticsService` | Health snapshot (real Firestore check + latency) |
| `POST {ONEPASS_BASE_URL}/api/v1/admin/cardshell/register` | `OnePassAnalyticsService` | Register `inventory-overview` CardShell card (pending approval) |

Notification payload essentials: `target_audience:"user_id"`,
`target_id:<sub>`, `title ≤255`, `body ≤5000`,
`category` (`ONEPASS_NOTIFICATION_CATEGORY`, default `inventory`),
`priority ∈ low|normal|high|urgent`, `source_app`, `meta{product_id,sku}`,
and `action_url`/`action_label` only when the app URL is HTTPS. Details and
the pitfalls (undeclared category → 403/422) are in
[OnePass deep integration](onepass-integration.md).

## Error behavior summary

- Browser form errors → redirect back with errors/flash; never partial writes
  (stock adjustments are single atomic commits).
- Unknown product/supplier/notification IDs → 404.
- Insufficient stock, PO over-receipt, PO/product mismatch → validation-style
  errors with the quantity unchanged.
- OnePass/mail/analytics failures → logged, user-facing flow unaffected
  (except supplier-email counts, which report sent/failed honestly).
