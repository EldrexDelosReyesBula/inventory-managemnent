# Deployment — Vercel (alternative)

Vercel is a secondary target. The repo's `vercel.json` routes all requests
to the Laravel PHP function at `api/index.php` (`vercel-php@0.9.0`, 30 s
max duration), builds Vite assets, and serves `public/` as static output.
`api/index.php` bootstraps Laravel storage under the system temp directory
because the function filesystem is ephemeral/read-only outside `/tmp`.

> **Data note:** production inventory data is in **Cloud Firestore** on
> every target. There is **no SQL database to provision and no migration
> to run** for Vercel (older versions of this document described MySQL —
> that is obsolete). SQLite in `.env` is legacy/test scaffolding only.

## Environment variables

Set these in Vercel → Project → Settings → Environment Variables (all
environments that will serve traffic), then redeploy:

| Variable | Value |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Generate with `php artisan key:generate --show` locally; add as a secret. Keep stable — changing it invalidates cookie sessions |
| `APP_URL` | The deployed Vercel URL with `https://` (custom domain if attached) |
| `APP_TIMEZONE` | `Asia/Manila` |
| `LOG_CHANNEL` | `stderr` |
| `SESSION_DRIVER` | `cookie` (required — file/database sessions do not survive serverless) |
| `SESSION_ENCRYPT` | `true` |
| `SESSION_SECURE_COOKIE` | `true` |
| `SESSION_SAME_SITE` | `lax` |
| `CACHE_STORE` | `database`/`redis` if you need persistent revocation caches; `array` forgets revocations between invocations (see limitations) |
| `FIREBASE_PROJECT_ID` | `ics-inventory-2be91` |
| `FIREBASE_DATABASE` | `(default)` |
| `FIREBASE_CREDENTIALS` | The service-account **JSON content** as a secret env value (Vercel has no secret files; the path form only works where the file exists) |
| `ONEPASS_BASE_URL` | `https://onepass-gdbe.onrender.com` |
| `ONEPASS_CLIENT_ID`, `ONEPASS_CLIENT_SECRET` | From the Developer Console |
| `ONEPASS_REDIRECT_URI` | `{APP_URL}/auth/onepass/callback` — register the identical value in OnePass |
| `ONEPASS_SCOPES` | `openid profile email` |
| `MAIL_*` / provider keys | Only if supplier email is used |

Register `{APP_URL}/auth/onepass/callback` (and `{APP_URL}/webhooks/onepass`
for revocations) in the OnePass Developer Console after the production
domain is known. See [setup guide](firebase-onepass-setup.md).

## Deploy

Push the branch connected to Vercel, or deploy with the CLI:

```powershell
npm install --global vercel
vercel login
vercel --prod
```

The build command (`npm run build`) must succeed and the function must boot
with temp-dir storage. Then run the smoke checklist in
[deployment-render](deployment-render.md#post-deploy-smoke-checklist)
(sign-in is the critical one — it exercises cookies, PKCE, and Firestore).

## Limitations vs. the Render deployment

### Scheduler limitation

`onepass:push-analytics` is scheduled via Laravel's scheduler, which needs
a per-minute `schedule:run` process. **Serverless functions cannot run it.**
Options:

1. Skip scheduled analytics on Vercel (manual pushes need a host with CLI
   access — effectively unavailable), or
2. Add a Vercel Cron job hitting a **new admin-only HTTPS trigger
   endpoint** that invokes the command (a route you must add + protect with
   a shared secret; it does not exist today), or
3. Run the scheduler on a tiny external cron service against a long-lived
   host — at which point Render is simpler.

Until route (2) exists, treat analytics/CardShell scheduled pushes as
**Render-only**. Notifications, sign-in, webhooks, and all inventory
features work identically on Vercel.

### Cache persistence

With `CACHE_STORE=array`/`file`, revocation entries and operator caches
live only within a warm function instance and vanish on cold starts.
Webhook revocations will still be *received* (200) but may not stick.
Use a shared store (`database` needs a real SQL DB; `redis` via
`REDIS_URL` is the practical choice) if revocations must be durable —
otherwise prefer the Render deployment.

### Other constraints

- 30 s function limit: Firestore list-heavy pages are fine at current
  scale, but very large catalogs/ledgers will eventually time out —
  see [scaling notes](operations.md#scaling-notes).
- `storage:link`/uploads are not used by this app; nothing user-uploaded
  is stored locally, so ephemeral storage is acceptable beyond Laravel's
  own cache/views bootstrap (handled in `api/index.php`).
- Camera barcode scanning works (Vercel URLs are HTTPS).

## Recommendation

Use **Render** for production (scheduler, persistent cache options, logs,
Blueprint-managed secrets). Use Vercel only if your team standardizes on it
and accepts the scheduler/cache limitations above.
