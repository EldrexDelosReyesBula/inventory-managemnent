# Deployment — Render (primary)

The repository ships a Render Blueprint (`render.yaml`) and a multi-stage
Docker image. The image builds Vite assets (Node 24 stage), installs
production PHP dependencies (PHP 8.3 Apache stage), serves only `public/`,
and binds to Render's assigned `PORT` (entrypoint rewrites the vhost port,
normalizes Render's `APP_KEY`, and runs `php artisan optimize`).

## Before you deploy

- [ ] Push the repo to GitHub; grant Render access.
- [ ] OnePass app exists (client ID/secret ready) — see
  [Part 1 of the setup guide](firebase-onepass-setup.md#part-1--onepass-sign-in).
  You will register the callback URL below *after* the service URL exists.
- [ ] Firebase service-account JSON file ready to upload as a secret file.
- [ ] Decide on optional integrations now (they are env toggles):
  notifications token + approved scope/category, analytics service token,
  webhook registration. See [setup guide](firebase-onepass-setup.md).

## Deploy steps

1. **Create the Blueprint:** Render Dashboard → New → Blueprint → connect
   this repo → review the plan in `render.yaml` (web service
   `inventory-management`, Docker runtime, plan `0.5c-512mb` — paid; a free
   plan would spin down and cold-start logins). Apply.
2. **Provide prompted secrets:** `ONEPASS_CLIENT_ID`,
   `ONEPASS_CLIENT_SECRET` (`sync: false` in the Blueprint — supplied at
   creation or added afterwards under Environment).
3. **Add the Firebase secret file:** service settings → Secret Files →
   filename `firebase-service-account.json` with the service-account JSON
   contents. The Blueprint sets
   `FIREBASE_CREDENTIALS=/etc/secrets/firebase-service-account.json`.
4. **Verify generated/preset env** (from `render.yaml`): `APP_ENV=production`,
   `APP_DEBUG=false`, `APP_NAME=Stockroom`, `APP_URL` +
   `ONEPASS_REDIRECT_URI` = `https://inventory-managemnent.onrender.com`
   (+ `/auth/onepass/callback`), `APP_TIMEZONE=Asia/Manila`,
   `LOG_CHANNEL=stderr`, cookie/encrypted/secure/lax sessions,
   `ONEPASS_BASE_URL`, `ONEPASS_SCOPES=openid profile email`,
   `FIREBASE_PROJECT_ID`, `FIREBASE_DATABASE=(default)`, `DB_CONNECTION=sqlite`
   (legacy only — inventory data is in Firestore; no SQL migrations to run).
   `APP_KEY` is Render-generated; the entrypoint adds the `base64:` prefix.
   **Keep this value stable forever** (changing it invalidates sessions).
5. **Register the callback** in the OnePass Developer Console:
   `https://inventory-managemnent.onrender.com/auth/onepass/callback`
   — identical to `ONEPASS_REDIRECT_URI`. Also register the webhook URL
   (`…/webhooks/onepass`) if you use revocation webhooks.
6. **Wait for health:** health check path `/up`. First deploy takes a few
   minutes (image build). Watch Logs for `optimize` errors.
7. **Smoke test** (see checklist below) before announcing the URL.

## Scheduler (analytics push)

The Docker web service does **not** run cron. If you enable OnePass
analytics, add a **Cron Job** to the same project (Blueprint or Dashboard)
running, every minute:

```bash
php artisan schedule:run
```

(or every 15 minutes: `php artisan onepass:push-analytics --health`).
Without it, scheduled pushes silently never happen. See
[Operations](operations.md#scheduler-required).

## Optional env to add after first deploy

| Variables | Enables |
|---|---|
| `ONEPASS_NOTIFICATIONS_ENABLED=true`, `ONEPASS_ACCESS_TOKEN=…`, `ONEPASS_NOTIFICATION_CATEGORY=inventory` | In-app OnePass notifications (needs approved scope + declared category) |
| `ONEPASS_ANALYTICS_ENABLED=true`, `ONEPASS_SERVICE_TOKEN=…` (+ scheduler cron) | Admin Dashboard metrics/health + CardShell |
| `MAIL_MAILER=smtp` + `MAIL_*` (or SES/Postmark/Resend keys) | Supplier email campaigns |
| `CACHE_STORE=database\|redis` (+ backing service/URL) | Persistent revocation/operator caches across deploys |

Redeploy (or “Manual Deploy”) after env changes so Laravel reloads config.

## Custom domain

1. Attach the domain in Render (service → Settings → Custom Domains) and
   complete DNS/TLS per Render's instructions.
2. Update **together**: `APP_URL=https://<domain>`,
   `ONEPASS_REDIRECT_URI=https://<domain>/auth/onepass/callback` in Render env.
3. Update the **OnePass Developer Console** redirect URI (and webhook URL)
   to the new origin. Old and new must not diverge — sign-in breaks on mismatch.
4. Smoke-test sign-in/logout before removing the old hostname.

## Runtime notes

- **Data:** Firestore only. Container restarts lose nothing but caches/views
  (rebuilt automatically); cookie sessions survive via the encrypted cookie driver.
- **Logs:** Laravel → stderr → Render Logs. Look for the warning signatures
  listed in [Operations](operations.md#monitoring--health).
- **Backups:** enable Firestore scheduled exports separately — Render deploys
  do not back up your data ([Operations](operations.md#backup--restore)).

## Rollback

- **Code:** Render → service → Deploys → redeploy the previous successful
  commit (or revert in git and push). Env/secret changes are **not** rolled
  back by a code redeploy — revert those manually if they caused the fault.
- **Data:** Firestore restores are point-in-time overwrites (see Operations);
  code rollbacks do not undo stock movements.

## Post-deploy smoke checklist

- [ ] `GET /up` healthy; `/login` renders with the crimson OnePass button
- [ ] Sign in via OnePass → dashboard loads with real Firestore data (or empty workspace, no errors)
- [ ] Add product → Stock In → Stock Out → ledger entries appear; notifications bell updates
- [ ] Create + receive a purchase order (partial receipt), supplier add/edit, one test supplier email
- [ ] Settings save persists across sign-out/sign-in
- [ ] Sign out → protected URL redirects to `/login`
- [ ] (If enabled) OnePass notification received; analytics visible in Admin Dashboard; webhook test event returns 200
