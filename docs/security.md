# Security Model

Stockroom's security rests on three pillars: **OnePass verifies identity**,
**the Laravel server is the only path to data**, and **secrets never leave
the server**. This document states the model, the controls, and the known
limits — read it before changing auth, framing, or data access.

## Trust boundaries

```mermaid
flowchart LR
    subgraph Untrusted
        B[Browser]
        OP[OnePass pages]
    end
    subgraph Trusted server
        L[Laravel app]
        FS[(Firestore via IAM<br/>service account)]
    end
    B -->|"session cookie, CSRF token"| L
    L -->|"OAuth code exchange<br/>client_secret server-side"| OP
    OP -->|"signed webhooks"| L
    L -->|"REST + service-account JWT"| FS
    B -.->|"direct Firebase SDK: DENIED by firestore.rules"| FS
```

## Authentication

- OAuth 2.0 authorization code + **PKCE S256** + unguessable `state`
  (verified with `hash_equals`); code verifier held only in the server session.
- The `client_secret` is used solely in the server-side token exchange. The
  sign-in button links to the app's own `/auth/onepass` route — there is no
  client-side authorize URL and no secret in any page.
- Session ID **regenerated** after sign-in (fixation protection); logout
  invalidates the session and regenerates the CSRF token.
- Profile claims are trusted only from `/oauth/userinfo` over HTTPS;
  `sub` is required or sign-in fails. Profile pictures are accepted only if
  they are valid **HTTPS** URLs.
- Production cookie flags (Render): encrypted, `Secure`, `SameSite=lax`,
  `HttpOnly` (Laravel default). Keep `APP_DEBUG=false` (error pages leak
  configuration).

## Authorization (current model — read this)

Any user who completes OnePass sign-in receives the **full shared workspace**:
there are no app-level roles, per-user data partitioning, or read-only mode.
This is a deliberate single-depot design. Consequences and controls:

- **Revocation:** signed OnePass webhooks (`app.revoked`, `user.deleted`,
  suspended/disabled statuses, `token.revoked`) revoke user identifiers
  server-side (`OnePassAccessGuard`); the next request signs the user out.
  A fresh sign-in (re-consent) clears the entry. Requires a persistent
  `CACHE_STORE` to survive deploys (see Operations).
- **Tool Operator detection** (`OnePassOperatorService`) reports effective
  OnePass permissions in the profile panel. It is *detection/display only* —
  it does not gate any Stockroom action. If you add privileged actions,
  enforce permissions server-side before acting (fail-closed), and treat the
  cached result (default 30 s TTL) accordingly.
- **Multi-tenancy/shared data:** all signed-in users share one catalog,
  settings, and notification read-state. Do not deploy this build as a
  multi-workspace product without adding tenancy + authorization first.

## Firebase / Firestore security

- `firestore.rules`: **`allow read, write: if false` for all paths** —
  browsers and mobile SDKs can never reach the data, even with a leaked
  Firebase web config (which this app does not even use).
- Server access is authorized by **Google Cloud IAM** on the service
  account. Grant the minimum Firestore read/write role on this project only;
  never project Owner/Editor, never share the JSON key.
- Credential locations: local `storage/app/firebase/service-account.json`
  (git-ignored) or host secret storage (Render secret file). Rotate per
  [Operations](operations.md#secret-rotation); audit `gcloud iam service-accounts keys list` regularly.

## Secrets inventory

| Secret | Lives in | Never in |
|---|---|---|
| `APP_KEY` | Host secret store / server `.env` | Git, client code, logs |
| `ONEPASS_CLIENT_SECRET` | Host secret store | Blade/JS, authorize URLs, logs |
| `ONEPASS_ACCESS_TOKEN`, `ONEPASS_SERVICE_TOKEN` | Host secret store | Anything browser-visible |
| Firebase service-account JSON | `storage/app/firebase/` (local) or `/etc/secrets/` (Render) | Git (ignored patterns), issues/chat |
| Mail/SMTP passwords, API keys | Host secret store | Supplier email content |

The session holds `onepass_access_token` **server-side only** (used for
operator-access checks); it is never rendered into Blade/JS. `.env` files are
git-ignored (`.env*` minus the template) — verify with `git status` before
every commit/deploy.

## Webhook security

- HMAC-SHA256 over `"{t}.{raw body}"` with the client secret, compared with
  `hash_equals`; header format strictly `t=<unix>,v1=<hex>`.
- **Replay window:** timestamps >300 s old are rejected.
- The route is CSRF-exempt (`webhooks/*`) *because* signature verification
  replaces the CSRF token for a non-browser caller. Do not widen that
  exemption; do not add session auth to the route (OnePass has no session).
- Failures return 400/401/503 without state changes; revocation-store
  failure returns 500 so OnePass retries.

## Embedding / clickjacking

- `AllowAdminShellFraming` emits `Content-Security-Policy: frame-ancestors
  'self' {ONEPASS_ADMINSHELL_ORIGIN}` and removes `X-Frame-Options`, only
  when AdminShell embedding is enabled. The sign-in button uses
  `target="_top"` so the OAuth redirect escapes any frame correctly.
- The Apache vhost (`docker/apache-vhost.conf`) additionally restricts
  framing on dashboard/login to the OnePass origin and sends `SAMEORIGIN`
  elsewhere, plus `nosniff` and a strict referrer policy. Keep both layers
  consistent when changing origins; never use `frame-ancestors *`.
- The AdminShell bridge JS validates message origin **and** `event.source`
  exactly; standalone visits are unaffected.

## Application-layer controls

- **Validation:** Form Requests + controller rules (lengths, ranges, enums);
  SKU/supplier uniqueness enforced case-insensitively in the app; stock-out
  quantity guard; PO receipt caps. Invalid input → redirect with errors, no
  partial writes (stock commits are atomic).
- **XSS:** Blade `{{ }}` escaping throughout; notification `icon`, `colour`,
  and `page` fields are allowlisted on read before reaching the browser.
- **CSRF:** all browser mutations are POST/PUT/DELETE with Laravel tokens;
  the sole exemption is the signed webhook above.
- **Supplier email privacy:** campaigns send one message per recipient (no
  Cc/Bcc/group send), capped at 100; a `log`/`array` mailer refuses instead
  of pretending to deliver.
- **Camera:** barcode scanning uses `getUserMedia` only in secure contexts
  (HTTPS/localhost); denial falls back to manual/scanner entry — no data is
  sent anywhere until a SKU lookup is submitted.
- **Logging:** failures log status codes/IDs only. Never add tokens, secrets,
  email addresses, or request bodies to log lines.

## Dependencies & updates

- `composer audit` and `npm audit` in the release checklist; rebuild the
  Docker image for PHP/Node base updates (PHP 8.3, Node 24 pinned in the
  Dockerfile). Vendored JsBarcode ships its license in
  `public/js/vendor/JSBARCODE-LICENSE.txt`.

## Pre-production security checklist

- [ ] `APP_DEBUG=false`, `APP_ENV=production`, HTTPS everywhere, HSTS at the host edge if available
- [ ] `ONEPASS_CLIENT_SECRET` only in host secrets; redirect URI exactly registered; scopes minimal (`openid profile email`)
- [ ] Firestore rules deployed deny-all; service account least-privilege; key rotation scheduled
- [ ] Session cookie encrypted + Secure + Lax; `APP_KEY` backed up in secret manager
- [ ] Webhook secret matches console; test a revocation event in staging
- [ ] AdminShell origin is exactly the OnePass host (no wildcard)
- [ ] Notifications/analytics tokens scoped minimally (`notification.send`, admin scopes) and category declared
- [ ] `git status` clean of `.env`, `*.json` keys, and logs before deploy; `.env.example` contains placeholders only
- [ ] Backups enabled + restore tested ([Operations](operations.md#backup--restore))
