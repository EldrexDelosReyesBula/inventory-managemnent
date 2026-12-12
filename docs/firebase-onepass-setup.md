# OnePass & Firestore Setup

Step-by-step registration and configuration for the two external systems
Stockroom depends on. Behavior contracts for the deeper integrations are in
[OnePass deep integration](onepass-integration.md); the security rationale is
in [Security](security.md).

## Part 1 — OnePass sign-in

Stockroom uses the **OAuth 2.0 authorization-code flow with PKCE (S256)**.
The client secret is used only server-side; never add it to Blade,
JavaScript, or a committed file.

### Register the app in the OnePass Developer Console

1. Create/register the Stockroom app and copy its **Client ID** and
   **Client Secret** into the host's env (`ONEPASS_CLIENT_ID`,
   `ONEPASS_CLIENT_SECRET`).
2. Register this **exact** redirect URI (must match `ONEPASS_REDIRECT_URI`
   and the `APP_URL` origin byte-for-byte):

   ```text
   {APP_URL}/auth/onepass/callback
   ```

   Examples: local `http://127.0.0.1:8000/auth/onepass/callback` ·
   Render `https://inventory-managemnent.onrender.com/auth/onepass/callback`.
3. Request scopes `openid profile email` (configurable via `ONEPASS_SCOPES`).
   The app exchanges the code server-side, reads `/oauth/userinfo`, and
   stores the verified `sub` + profile in the Laravel session.

### The sign-in button

The login page uses the **official default OnePass button** — crimson
variant, 44 px height, 4 px radius (`public/css/onepass-button.css`,
classes `onepass-btn onepass-btn--crimson`, label “Sign in with OnePass”,
20×20 logo). Two deliberate deviations from the raw copy-paste snippet, both
required for a secure production deployment:

| Snippet detail | Stockroom implementation | Why |
|---|---|---|
| Authorize URL with `YOUR_CLIENT_ID` / `YOUR_REDIRECT` placeholders, no PKCE/`state` | `href="{{ route('onepass.redirect') }}"` → `OnePassAuthController` builds the authorize URL with PKCE S256 + `state` and exchanges the code server-side | Placeholder links cannot work and would bypass CSRF/PKCE protections; secrets must never reach the browser |
| Hotlinked logo `https://ebula.neocities.org/onepass/assets/onepass-logo.png` | Local copy at `public/images/login/onepass-logo.png` (same official mark, whitened by the official `brightness(0) invert(1)` filter) | No third-party hotlink dependency, consistent CSP, works offline/behind proxies. To switch back to the hosted asset, change only the `img src` in `resources/views/auth/login.blade.php` |

`target="_top"` is kept so the OAuth redirect escapes the OnePass AdminShell
iframe correctly when the login page is embedded. The button is stretched to
the login card width by one scoped rule (`.login-card .onepass-btn`); the
official base component remains auto-width for reuse elsewhere.

### Verify sign-in

Open `/login` → click the button → OnePass consent → you land on the
dashboard and the topbar shows your OnePass profile. Failure path: generic
error on `/login`; details are in server logs only.

## Part 2 — OnePass notifications (optional)

Stockroom can send in-app OnePass notifications to the signed-in user for
stock movements and low/critical threshold crossings. Disabled by default;
inventory updates continue if delivery fails.

1. In the Developer Console, get the app approved for the
   **`notification.send`** scope and declare the **`inventory`** notification
   category in the app manifest (undeclared category → OnePass 403/422 — the
   #1 cause of “notifications don't work”).
2. Set server-side env (never browser code):

   ```env
   ONEPASS_NOTIFICATIONS_ENABLED=true
   ONEPASS_ACCESS_TOKEN=your-approved-server-access-token
   ONEPASS_NOTIFICATION_SOURCE_APP=Stockroom
   ONEPASS_NOTIFICATION_CATEGORY=inventory
   ```

3. Redeploy/restart so Laravel reloads config. OnePass delivers only to users
   with an active connection who haven't blocked/unsubscribed the category;
   failures are logged without exposing the token. Payload/limits contract:
   [api-reference](api-reference.md#outbound-onepass-contracts-implemented-client-side)
   and [onepass-integration](onepass-integration.md).

## Part 3 — Analytics, health & CardShell (optional)

`OnePassAnalyticsService` + `php artisan onepass:push-analytics` publish
aggregate metrics (counts only, ≤25, no names/SKUs/PII), a real Firestore
health snapshot, and the `inventory-overview` CardShell card (pending admin
approval at OnePass `/admin/cardshell`).

```env
ONEPASS_ANALYTICS_ENABLED=true
ONEPASS_SERVICE_TOKEN=op_srv_your-service-token   # admin.analytics.push / admin.cardshell.register, or Admin System token
ONEPASS_APP_ID=                                     # optional; defaults to ONEPASS_CLIENT_ID
```

The push is scheduled every 15 minutes — **the host scheduler must run**
(`schedule:run` every minute or a matching cron job), see
[Operations](operations.md#scheduler-required). Manual: 
`php artisan onepass:push-analytics --health [--register-card] [--force]`.

## Part 4 — Signed webhooks (revocation)

Register `{APP_URL}/webhooks/onepass` as the app webhook URL in the
Developer Console. OnePass signs payloads with the app client secret
(`X-OnePass-Signature: t=…,v1=…`, 5-minute replay tolerance); Stockroom
verifies and revokes access for `app.revoked`, `user.deleted`,
`token.revoked`, and deactivating `user.status_changed` events (see
[Data flow](data-flow.md#9-onepass-webhook-flow-revocation) and
[API contract](api-reference.md#webhook-post-webhooksonpass)).
Requires a persistent `CACHE_STORE` so revocations survive deploys.
No extra env vars — verification reuses `ONEPASS_CLIENT_SECRET`.

## Part 5 — AdminShell embedding & Tool Operator detection

- **Embedding:** allowed only from `ONEPASS_ADMINSHELL_ORIGIN` (default
  `https://onepass-gdbe.onrender.com`) via CSP `frame-ancestors`;
  disable with `ONEPASS_ADMINSHELL_ENABLED=false`. The bridge script
  (`public/js/onepass-adminshell.js`, protocol v1) handles
  ready/auth/resize/navigate with strict origin checks.
- **Operator detection:** with a signed-in session token, the topbar shows
  effective permissions from `GET /api/v1/operator-access` (cached
  `ONEPASS_OPERATOR_CACHE_SECONDS`, default 30 s). Detection only — no env
  required beyond normal sign-in. See
  [onepass-integration](onepass-integration.md).

---

## Part 6 — Firebase / Firestore

1. Create a Firestore database in **Native mode** in the Firebase project.
2. Create a service account with permission to read/write Firestore
   documents (least privilege — e.g. the Datastore/Firestore user role on
   this project only; never Owner/Editor). Download its JSON key:
   - Local: `storage/app/firebase/service-account.json` (git-ignored)
   - Render: secret file `firebase-service-account.json`
     (`FIREBASE_CREDENTIALS=/etc/secrets/firebase-service-account.json`)
3. Set in `.env` / host env:

   ```env
   FIREBASE_PROJECT_ID=ics-inventory-2be91
   FIREBASE_DATABASE=(default)
   FIREBASE_CREDENTIALS=storage/app/firebase/service-account.json
   ```

   `FIREBASE_CREDENTIALS` may also contain the raw JSON content, though a
   file path is preferable. **Do not commit either form.**

4. Deploy the deny-all client rules (the Laravel server must be the only
   data path; its service account bypasses rules and is governed by IAM):

   ```bash
   firebase deploy --only firestore:rules --project ics-inventory-2be91
   ```

The Firebase **web** SDK config (`apiKey`, `authDomain`, `appId`, …) is not
used by this app and is not a substitute for the service-account credential.
Inventory reads/writes run server-side via Firestore REST
(`FirestoreStore`) with a service-account access token.

### Collections created by the app

`products` · `suppliers` · `stock_movements` · `purchase_orders` ·
`notifications` · `settings/system` — fields, relationships, and atomic-write
semantics are documented in [Database design](database.md). Firestore creates
collections on first write; no manual migration or browser SDK setup exists.

### Supplier email transport

Configure Laravel mail before using the supplier email composer
(`MAIL_MAILER=smtp` + `MAIL_HOST/PORT/USERNAME/PASSWORD/FROM_*`, or
ses/postmark/resend keys). The composer sends one message per recipient
(addresses never exposed to others) and caps campaigns at 100 recipients;
with a `log`/`array` mailer it refuses to send. Details:
[User guide](user-guide.md#suppliers) · [Operations](operations.md#mail).

### Barcode camera note

Camera scanning uses the rear-facing camera when available and requires a
secure context: HTTPS in production, `localhost` for development. Manual SKU
entry and handheld scanners remain as fallbacks.

## Registration checklist (all systems)

- [ ] OnePass app: client ID/secret in host secrets; redirect URI registered exactly; scopes approved
- [ ] Notifications: `notification.send` scope + `inventory` category declared (if enabled)
- [ ] Analytics service token with admin scopes (if enabled) + scheduler running
- [ ] Webhook URL registered; test revocation event received (200)
- [ ] CardShell card approved at OnePass `/admin/cardshell` (if used)
- [ ] Firestore Native DB + least-privilege service account; key file placed; deny-all rules deployed
- [ ] `APP_URL` == redirect origin == console registration (all three)
- [ ] End-to-end smoke test passed ([Operations checklist](operations.md#production-checklist))
