# Operations & Administration

Production runbook for Stockroom. Setup walkthroughs:
[OnePass & Firestore](firebase-onepass-setup.md) ·
[Render](deployment-render.md) · [Vercel](deployment-vercel.md) ·
[Security](security.md)

## Environment variables (complete)

Source of truth: [`.env.example`](../.env.example) (annotated) and
`config/services.php`. Set these in the host's secret store — never in git.

### Application & sessions

| Variable | Production value | Notes |
|---|---|---|
| `APP_ENV` | `production` | |
| `APP_DEBUG` | `false` | Never `true` in production |
| `APP_KEY` | `base64:…` (44-char secret) | Changing it invalidates encrypted cookie sessions — keep stable; rotate only in a planned window (everyone signs in again). The Render entrypoint adds the `base64:` prefix automatically |
| `APP_URL` | `https://<public-origin>` | Must match `ONEPASS_REDIRECT_URI` origin and the OnePass console registration |
| `APP_TIMEZONE` | `Asia/Manila` | Set by the Render blueprint |
| `LOG_CHANNEL` | `stderr` | Production logs to the host viewer (Render/Vercel) |
| `LOG_LEVEL` | `warning` | Raise temporarily for incident debugging |
| `SESSION_DRIVER` | `cookie` | Ephemeral filesystems on both hosts; database sessions would need a real SQL DB, which production does not use |
| `SESSION_ENCRYPT` | `true` | With cookie driver, session data is encrypted in the cookie |
| `SESSION_SECURE_COOKIE` | `true` | HTTPS only |
| `SESSION_SAME_SITE` | `lax` | |
| `SESSION_LIFETIME` | `120` | Minutes |
| `CACHE_STORE` | `database`/`redis` recommended | `file` works single-instance. **Revocation + operator caches need persistence**: a cache flush/redeploy forgets webhook revocations until OnePass re-sends or users re-authenticate — acceptable, but prefer a persistent store for exactly this reason |
| `QUEUE_CONNECTION` | `sync` | No queued jobs are required today |

### OnePass

| Variable | Required? | Notes |
|---|---|---|
| `ONEPASS_BASE_URL` | default `https://onepass-gdbe.onrender.com` | IdP origin |
| `ONEPASS_CLIENT_ID` / `ONEPASS_CLIENT_SECRET` | **Required to sign in** | Developer Console app credentials; secret also HMAC-signs webhooks |
| `ONEPASS_REDIRECT_URI` | default `{APP_URL}/auth/onepass/callback` | Must match the console registration byte-for-byte |
| `ONEPASS_SCOPES` | default `openid profile email` | |
| `ONEPASS_NOTIFICATIONS_ENABLED` | optional (`false` default) | Master switch for in-app OnePass notifications |
| `ONEPASS_ACCESS_TOKEN` | when notifications on | Server token with approved `notification.send` scope; category (`ONEPASS_NOTIFICATION_CATEGORY`, default `inventory`) must be declared in the console manifest |
| `ONEPASS_NOTIFICATION_SOURCE_APP` | default `Stockroom` | |
| `ONEPASS_ANALYTICS_ENABLED` | optional (`false` default) | Gates the scheduled push; `--force` overrides once |
| `ONEPASS_SERVICE_TOKEN` | when analytics on | `op_srv_…` service token with `admin.analytics.push` / `admin.cardshell.register`, or Admin System token. Falls back to `ONEPASS_ACCESS_TOKEN` |
| `ONEPASS_APP_ID` | optional | Defaults to `ONEPASS_CLIENT_ID` |
| `ONEPASS_ADMINSHELL_ENABLED` / `ONEPASS_ADMINSHELL_ORIGIN` | defaults `true` / OnePass host | CSP `frame-ancestors` embedding control |
| `ONEPASS_OPERATOR_CACHE_SECONDS` | default `30` | Operator-access cache TTL (seconds — do not raise to session lengths) |

### Firebase / Firestore

| Variable | Notes |
|---|---|
| `FIREBASE_PROJECT_ID` | `ics-inventory-2be91` |
| `FIREBASE_DATABASE` | `(default)` |
| `FIREBASE_CREDENTIALS` | Path to service-account JSON (`storage/app/firebase/service-account.json` locally; `/etc/secrets/firebase-service-account.json` on Render) **or** the JSON content itself. Missing/invalid credentials make every inventory page fail with “Firestore is not configured…” — this is the #1 deployment mistake |

### Mail

| Variable | Notes |
|---|---|
| `MAIL_MAILER` | `smtp`/`ses`/`postmark`/`resend` in production. `log`/`array`, a missing provider API key, or a placeholder From address make the supplier composer refuse to send (by design, with the specific reason shown) |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD` | SMTP credentials |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Sender identity shown to suppliers. The address must be verified with the provider (sending domain verified via SPF/DKIM); `hello@example.com`-style placeholders are refused. Supplier **replies** go to the signed-in member's OnePass email (Reply-To), so From stays the verified app sender |
| `POSTMARK_API_KEY` / `RESEND_API_KEY` / `AWS_*` | Only for the matching mailer |

> Supplier email is ordinary SMTP/API mail and is unrelated to OnePass
> `notification.send`, which only pushes notifications inside OnePass to
> signed-in ICS members (no email is involved). On Render the blueprint sets
> `MAIL_MAILER=resend`; an operator still has to add `RESEND_API_KEY` and a
> verified `MAIL_FROM_ADDRESS` in the Render dashboard before campaigns send.

SQL `DB_*` variables are **not** needed in production (Firestore is the
store); they exist only for legacy migrations/tests.

## Production checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` set and stored in the host secret store (backed up outside the host)
- [ ] `APP_URL` = public HTTPS origin; `ONEPASS_REDIRECT_URI` set to `{APP_URL}/auth/onepass/callback` and **identically** registered in the OnePass Developer Console
- [ ] `ONEPASS_CLIENT_ID/SECRET` set; test sign-in end-to-end (login → dashboard → logout)
- [ ] Firebase service-account JSON present at `FIREBASE_CREDENTIALS` path (Render secret file / Vercel env), least-privilege IAM, `firestore.rules` deployed (`firebase deploy --only firestore:rules`)
- [ ] Sessions: cookie + encrypted + secure + lax (Render blueprint already sets these)
- [ ] Scheduler running every minute (next section) if analytics push is enabled
- [ ] Optional integrations scoped: `notification.send` approved + category declared; analytics service token with admin scopes; webhook URL registered (`{APP_URL}/webhooks/onepass`); CardShell card approved at OnePass `/admin/cardshell`
- [ ] Mail transport configured and a test supplier email delivered (if campaigns are used)
- [ ] Scheduled Firestore exports enabled + one test restore completed (next section)
- [ ] Smoke test: sign in, add product, stock in, stock out, PO create/receive, notification bell, supplier email, settings save, sign out
- [ ] Custom domain? Update `APP_URL`, `ONEPASS_REDIRECT_URI`, **and** the OnePass console together, then re-test sign-in

## Scheduler (required for scheduled pushes)

`routes/console.php` schedules `onepass:push-analytics --health` every 15
minutes (only when analytics are enabled *and* a token is configured). The
Laravel scheduler requires **`php artisan schedule:run` to execute every
minute** on the host:

- **Render:** the web service does not run cron. Add a **Cron Job** in the
  same project/Blueprint running `php artisan schedule:run` on a `* * * * *`
  schedule — or invoke the command directly on that cron:
  `php artisan onepass:push-analytics --health` every 15 minutes (simpler;
  `schedule:run` is only needed if you add more scheduled tasks).
- **Vercel:** no persistent cron host. Use Vercel Cron against an admin-only
  HTTP trigger you add yourself, or accept manual pushes. See
  [deployment-vercel](deployment-vercel.md#scheduler-limitation).
- **Any other host:** `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1`

Verify with `php artisan schedule:list` locally. Manual one-off:
`php artisan onepass:push-analytics [--health] [--register-card] [--force]`.

## Backup & restore

Firestore data is the product — protect it as such.

1. **Enable scheduled managed exports** (Google Cloud Console → Firestore →
   Backups, or `gcloud firestore export gs://<bucket>` on a schedule) to a
   versioned, access-controlled Cloud Storage bucket. Retention: keep at
   least 7 daily + 4 weekly exports.
2. **Test restore quarterly**: restore the latest export into a scratch
   project/database, point a staging deploy's `FIREBASE_PROJECT_ID`/
   `FIREBASE_CREDENTIALS` at it, sign in, and verify products/movements.
   An untested backup is a hope, not a backup.
3. **Before risky changes** (rules deploy, service-account rotation, bulk
   edits), take a manual export first.
4. Secrets backups are separate: export `APP_KEY`, OnePass client secret,
   and service-account JSON into your team's secret manager (never git/email).
   Losing `APP_KEY` does not lose data, but forces all sessions to re-login.

Restoring overwrites the target database — there is no merge. Announce
maintenance, stop writes (or accept the delta), restore, then smoke-test.

## Monitoring & health

- Host health check: `GET /up` (Render blueprint uses it).
- OnePass health push (when enabled) really reads Firestore and reports
  `online`/`degraded` + latency every 15 minutes — watch the Admin Dashboard
  instead of guessing.
- Logs: production `stderr` → Render Logs / Vercel logs. Key warning
  signatures: `OnePass inventory notification could not be delivered`,
  `OnePass admin push was rejected`, `OnePass sign-in could not be completed`.
  Logs contain IDs/statuses only — tokens and the client secret are never logged.
- Alerts worth wiring: Firestore quota/billing, repeated 5xx on `/up`,
  analytics push `failed` twice in a row, webhook `401` spike (secret mismatch).

## Secret rotation

| Secret | Rotation | Blast radius |
|---|---|---|
| `APP_KEY` | Generate new key, deploy, expect all cookie sessions to require re-login | Active logins; queued/encrypted payloads if any |
| `ONEPASS_CLIENT_SECRET` | Rotate in Developer Console, deploy new value, re-test sign-in **and** a webhook test event (same secret signs webhooks) | Sign-in + webhook verification until deployed |
| Firebase service account | Create new key → deploy → verify Firestore reads → disable/delete old key in IAM | Inventory pages if misconfigured — do it in that order |
| `ONEPASS_ACCESS_TOKEN` / `ONEPASS_SERVICE_TOKEN` | Mint new token with same scopes, deploy, verify a test notification/analytics push, revoke old | Notifications/analytics pushes only |
| Firestore rules | Deploy via `firebase deploy --only firestore:rules`; keep deny-all | Client SDK access (must remain denied) |

## Incident runbook (selected)

| Symptom | First checks |
|---|---|
| Everyone bounced to login / “not configured” | `ONEPASS_CLIENT_ID` present? `ONEPASS_REDIRECT_URI` == console? `APP_URL` changed? OnePass itself reachable (`/oauth/authorize`)? |
| Inventory pages error, login works | `FIREBASE_CREDENTIALS` file present/readable? Service account disabled/key deleted? Firestore quota/billing? This is a data-layer outage — site stays up, stock work is blocked |
| Notifications stop, stock works | `ONEPASS_NOTIFICATIONS_ENABLED`, token scopes, `inventory` category declared in console (403/422 in logs) |
| Analytics stale in Admin Dashboard | Scheduler actually running? `ONEPASS_ANALYTICS_ENABLED` + token? Run `onepass:push-analytics --force` manually and read output |
| User says “access revoked” but shouldn't be | Check webhook receiver logs; re-consent sign-in clears revocation; verify `CACHE_STORE` persistence (revocations vanish on cache flush) |
| Webhooks get 401 | Console signing uses current `ONEPASS_CLIENT_SECRET`; clock skew >5 min on server |
| Supplier emails fail | `MAIL_MAILER` is a real transport (`log/array` refuse by design); check provider credentials/quota; sent/failed counts in the flash message |

## Scaling notes

- Reads are collection-wide lists filtered in PHP (`FirestoreStore::all()`,
  pageSize 1000). Fine for a single-depot catalog; at ~10k+ products or a
  multi-year movement ledger, add targeted queries/indexes (by `sku`,
  `product_id`, `created_at`) before complaining about bill/latency.
- Dashboard, notifications poll, and analytics snapshot each re-list several
  collections — watch Firestore read units as data grows.
- Single-instance file cache is fine on Render's current plan; move to
  `database`/`redis` cache before running multiple instances (also preserves
  revocations across deploys).

## Known issues

Snapshot taken 12 December 2026; verify before relying on numbers.

- **Test suite is not green.** `php artisan test` (62 tests) reports
  **38 passed / 24 failed**. All failures are in legacy test classes written
  for the pre-Firestore SQL implementation (`ExampleTest`,
  `InventoryControllerTest`, `ProductControllerTest`, `StockControllerTest`,
  `SupplierControllerTest`): they expect `200` responses and SQL behavior
  where the current app correctly returns `302` (auth redirect) or generates
  route URLs with Firestore IDs. Firestore commit/settings, alerts, purchase
  orders, settings, webhooks, analytics push, operator service, and the
  OnePass notification payload tests pass. **Do not treat the suite as a
  merge gate until the legacy tests are retired/rewritten** — use the smoke
  checklist above for releases.
- **Scheduler is not part of the Docker image** — a stock Render deploy will
  not push analytics until a Cron Job/external trigger is added (above).
- **Vercel scheduled pushes** need a custom trigger endpoint (see Vercel doc).
- **Local `.env` skeleton**: a fresh `cp .env.example .env` still requires
  `php artisan key:generate` and real OnePass/Firestore values before pages
  render; missing `APP_KEY`/sqlite session DB surfaces as 500s locally
  (the example now defaults to cookie sessions to avoid the sqlite trap).
