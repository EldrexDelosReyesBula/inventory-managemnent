# OnePass Deep Integration

Stockroom integrates with OnePass in four ways. All secrets stay server-side in `.env`.

## 1. Sign-in (OAuth 2.0 + PKCE) — existing

`OnePassAuthController` runs the authorization-code + PKCE flow, stores the
verified profile in the session, and keeps the access token server-side in the
session (`onepass_access_token`, never rendered) for operator-access checks.

## 2. Notification API — `POST /api/v1/notifications/send`

Already wired (`OnePassNotificationService`) for low-stock thresholds and stock
movements. Payload follows the current Notification API contract:

- `target_audience: user_id`, `target_id` = OnePass `sub`
- `priority` mapped per severity: approaching `low`, low stock `high`,
  critical `urgent`, movements `normal`
- `category` from `ONEPASS_NOTIFICATION_CATEGORY` (default `inventory`) —
  **this category must be declared in the OnePass Developer Console manifest
  and the `notification.send` scope approved**, or OnePass returns 403/422
- `title` ≤ 255 / `body` ≤ 5,000 chars (truncated defensively)
- `action_url` is only sent when the app URL is HTTPS

Env: `ONEPASS_NOTIFICATIONS_ENABLED=true`, `ONEPASS_ACCESS_TOKEN` (token with
the `notification.send` scope), `ONEPASS_NOTIFICATION_SOURCE_APP=Stockroom`.

## 3. Analytics, health & CardShell — Admin Dashboard stack

`OnePassAnalyticsService` + `php artisan onepass:push-analytics`:

```bash
php artisan onepass:push-analytics            # metrics snapshot
php artisan onepass:push-analytics --health   # + health snapshot (really checks Firestore)
php artisan onepass:push-analytics --register-card  # + register CardShell card
php artisan onepass:push-analytics --force    # ignore ONEPASS_ANALYTICS_ENABLED
```

- Metrics are **aggregates only** (≤25): system status, total products/units,
  low-stock / critical / approaching counts, stock in/out today (with trend),
  active suppliers, open purchase orders. No names, SKUs, or personal data.
- A metric with `alert_level: critical` flags the tool degraded in OnePass.
- CardShell registration (`key: inventory-overview`, `details_type: modal`)
  starts **pending** — an administrator approves/orders it at
  OnePass `/admin/cardshell`. Publishing metrics alone never creates a card.
- The command is scheduled every 15 minutes (`routes/console.php`) when
  `ONEPASS_ANALYTICS_ENABLED=true` and a token is set.

Env: `ONEPASS_SERVICE_TOKEN` (or reuse `ONEPASS_ACCESS_TOKEN`) with the
`admin.analytics.push` / `admin.cardshell.register` scope (or Admin System
status), `ONEPASS_APP_ID` (defaults to `ONEPASS_CLIENT_ID`),
`ONEPASS_ANALYTICS_ENABLED=true`.

## 4. Signed webhooks — `POST /webhooks/onepass`

`OnePassWebhookController` verifies `X-OnePass-Signature: t=…,v1=…`
(HMAC-SHA256 of `"{t}.{body}"` with `ONEPASS_CLIENT_SECRET`, 5-minute
timestamp tolerance) and handles `app.revoked`, `user.deleted`,
`user.status_changed`, and `token.revoked` by recording a server-side
revocation (`OnePassAccessGuard`). `EnsureOnePassAuthenticated` signs the
user out on the next request; a fresh sign-in clears the revocation.
Register this URL as the app webhook in the Developer Console.

## 5. AdminShell embedding

- `AllowAdminShellFraming` middleware sends
  `Content-Security-Policy: frame-ancestors 'self' <origin>` and drops
  `X-Frame-Options`, so only the AdminShell origin can embed the app.
  Override with `ONEPASS_ADMINSHELL_ORIGIN` (default
  `https://onepass-gdbe.onrender.com`); disable with
  `ONEPASS_ADMINSHELL_ENABLED=false`.
- `public/js/onepass-adminshell.js` implements bridge protocol v1
  (`ready` → `auth`, `resize` with debounce via ResizeObserver,
  `navigate`). Validates parent origin + `event.source`. When embedded it
  adds `is-embedded` to `<html>`, and CSS hides this app's sidebar/topbar —
  the shell already provides chrome, so the workspace fills the canvas.

## 6. Tool Operator detection

`OnePassOperatorService` calls `GET /api/v1/operator-access` with the
session access token and caches the result for
`ONEPASS_OPERATOR_CACHE_SECONDS` (default 30 — seconds, not sessions).
Effective permissions are shown in the profile panel. Server-side
permission enforcement before sensitive actions remains this tool's job,
per the AdminShell docs.

## Environment variable summary

| Variable | Purpose |
| --- | --- |
| `ONEPASS_BASE_URL` | OnePass origin (default `https://onepass-gdbe.onrender.com`) |
| `ONEPASS_CLIENT_ID` / `ONEPASS_CLIENT_SECRET` | OAuth client (also the webhook HMAC secret) |
| `ONEPASS_REDIRECT_URI` | Exact callback registered in OnePass |
| `ONEPASS_SCOPES` | Requested scopes (default `openid profile email`) |
| `ONEPASS_NOTIFICATIONS_ENABLED` | Enable outbound inventory alerts |
| `ONEPASS_ACCESS_TOKEN` | Notification-scope bearer token (server-side only) |
| `ONEPASS_NOTIFICATION_CATEGORY` | Declared notification category (default `inventory`) |
| `ONEPASS_NOTIFICATION_SOURCE_APP` | `source_app` label (default `Stockroom`) |
| `ONEPASS_ANALYTICS_ENABLED` | Enable scheduled analytics push |
| `ONEPASS_SERVICE_TOKEN` | `op_srv_…` token for analytics/health/CardShell |
| `ONEPASS_APP_ID` | Analytics `app_id` (defaults to client id) |
| `ONEPASS_ADMINSHELL_ENABLED` / `ONEPASS_ADMINSHELL_ORIGIN` | Canvas embedding |
| `ONEPASS_OPERATOR_CACHE_SECONDS` | Operator-access cache TTL (default 30) |
