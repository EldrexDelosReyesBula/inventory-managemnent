# 09 — Critical Blockers and Missing Features

## Critical blockers (resolve or explicitly accept before release)

1. **Red test suite masks regressions.** 24/93 tests fail in five legacy
   files (`ExampleTest`, `InventoryControllerTest`,
   `ProductControllerTest`, `StockControllerTest`,
   `SupplierControllerTest`) — all pre-OnePass-auth tests expecting 200s
   without a session, plus stale route names. Rewrite them to the current
   authenticated/mocked-Firestore pattern (as newer tests do) or delete
   them. Until then, core CRUD has no trustworthy regression signal.
2. **No authorization model.** Any signed-in member can change workspace
   settings, delete products/suppliers/categories, and export everything.
   OnePass operator permissions are fetched for display but enforced
   nowhere (`hasPermission()` has no call sites). If the requirement
   expects Admin vs Member separation, this is a release blocker; if the
   workspace is intentionally single-trust, record that decision in the
   requirements and remove the decorative permission display.
3. **No rate limiting.** No throttle/Limiter anywhere (see
   [08-security.md](08-security.md)). Add throttling at least to
   `/api/*` and all mutations; notifications polling amplifies Firestore
   read cost per call.
4. **Unbounded data scans, no pagination.** Every page load and every
   60-second notifications poll scans entire collections
   (`products`, `stock_movements`, `notifications`, …). Fine at demo
   scale; latency and Firestore cost grow linearly with history. Needs
   server-side limits/pagination and, for movements, date-bounded queries.
5. **1 MB logo on every page.** `ics-logo.svg` is 1,023 KB displayed at
   32–42 px. Recompress/resize (expected saving ~990 KB/view). Also lazy-
   load the three login hero images (currently all eager).
6. **Scheduler dependency is unverified.** Digests, auto-reorders,
   stale-stock alerts, and analytics pushes only happen if the host runs
   `schedule:run` every minute. Nothing in the repo proves the production
   cron exists — verify in Render, or these features silently never run.
7. **Deploy-verify the two security fixes already in the tree.**
   (a) Versioned dynamic JS imports (stale-module freeze fix);
   (b) OnePass inbox proxy deletion (endpoints must 404 in production).
   Both are test-verified locally, neither was production-verified by
   this audit. Hard-refresh after deploy and re-check.
8. **No actor attribution on stock movements.** `stock_movements` records
   carry no user identity — “who received/issued this?” is unanswerable
   from the ledger (routine *notifications* now carry `user_id`, movements
   do not). Add `user_id` at write time if accountability is required.
9. **Shared read-state for broadcast alerts.** One member marking a
   critical alert read clears it for everyone (`read_at` lives on the
   shared document). Per-user read state is needed if all members must
   personally acknowledge critical alerts.
10. **Category rename is non-atomic.** Mid-loop failure splits products
    across old/new names. Either batch via Firestore commit or accept and
    document the recovery path (rename back).

## Missing features (promised, expected, or conspicuously absent)

- **Email sending of any kind.** Supplier campaigns were removed entirely
  this period; there is no password-reset/verification email either (moot
  under OnePass-only auth, but any requirement listing “email supplier
  notifications” now fails). Laravel mail config remains but is unused.
- **Role-based access & dashboards.** Single workspace for all members;
  no admin/member/developer tiers, no per-role landing pages.
- **Local registration & password reset.** Absent by design (OnePass
  OAuth is the only identity path) — flag if requirements assumed local
  accounts.
- **Server-side pagination** for products/movements/notifications lists
  (client filtering over full datasets today).
- **In-app backup/restore.** Spreadsheet product export exists; Firestore
  backup is an external GCP/ops task listed as a checklist item, not a
  product feature — unverified in this audit.
- **Offline support / PWA.** No service worker, no offline queue; actions
  on a dead network fail with the browser's offline page.
- **Per-user notification preferences** (opt in/out per alert type) and
  per-user read state for broadcasts.
- **Product images/attachments.** Catalog is text/barcode only.
- **Rate limiting, audit log screen, and movement attribution UI** (see
  blockers 3 and 8).
- **Automated deployment verification.** No CI workflow was found in the
  repo (`.github` is dockerignored and not tracked in `git ls-files`
  checks performed); test execution is manual via `php artisan test`.

## Smaller items worth recording

- `inventory.blade.php` (1,504 lines) and `style.css` (2,254 lines, ~31
  media queries, repeated selector layers) are the two files future work
  will struggle with; controllers/services are in good shape.
- The analytics chart has two presentations (server bars → JS SVG) to
  maintain; consider rendering the SVG server-side instead.
- `.gitignore`d local `.env` currently sets `APP_NAME` locally; production
  name depends on Render env sync — verify `APP_NAME=ICS IMS` in the
  Render dashboard after the rename deploy.
- Session-authenticated users keep working across deploys; no migration
  renamed any route, collection, or session key during the rename — that
  part is genuinely safe.
