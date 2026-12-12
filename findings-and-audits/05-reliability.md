# 05 — Reliability Report

## Confirmed failures / incidents

1. **Navigation freeze from stale JS modules (occurred in production,
   fixed in working tree, undeployed at audit).** Symptoms: sidebar and
   all buttons dead, diverging chart invisible. Root cause: the entry
   script was cache-busted but module imports were not; a browser holding
   a cached older `product-manager.js` (missing newly added exports)
   failed ES-module linking for the entire graph, so no `window.*`
   handlers were ever defined. Production assets were verified healthy
   (all modules 200, correct content, `must-revalidate` header present) —
   the fault was client-cache mixing during a deploy. Fix in tree:
   entry version = newest mtime across all JS files, modules imported
   dynamically with the same token, the one static cross-import removed,
   init failures isolated per-module. **Must be verified in production
   after deploy** (hard refresh) before calling this closed.
2. **OnePass inbox exposure (occurred, fixed in working tree).** The app
   proxied and displayed members' entire OnePass inboxes (other apps'
   notifications, security sign-in alerts with IPs). Proxy, UI tab, and
   routes are deleted; a test asserts 404. Same deployment caveat as (1).
3. **Analytics chart clipping (occurred, fixed in working tree).** The SVG
   line chart inherited the fixed-height bar-chart container, clipping
   bulk-spike peaks and Log-axis labels. Fixed via `is-line-chart`
   container reset + sparser Log ticks. Verified in jsdom, not in a real
   browser by this audit.

## Form validation and error handling — Pass by construction

- Product/stock writes use FormRequests; supplier/category use inline
  `validate()`. Empty/invalid submissions redirect back with itemised
  errors and preserved input — no 500 path found by inspection, and
  validation/redirect behaviour is asserted in the passing newer suites.
- Business refusals are explicit: insufficient stock (names available
  qty), duplicate SKU/name, PO receipt over quantity, category delete
  while in use, sign-in failures return to `/login` with an error banner.
- Client-side fetch failures (notifications, search) degrade to empty/
  error states instead of hanging spinners; forms are classic POSTs, so a
  dead network surfaces the browser's own offline error — there is no
  retry/offline queue (see missing features).

## Data consistency

- **Stock movements: strong.** Quantity update, movement ledger entry,
  optional PO receipt, and notification commit atomically in one Firestore
  commit preconditioned on the product's update time. A concurrent edit
  fails the commit instead of silently overwriting; insufficient-stock is
  also pre-checked. This is the most reliable part of the system.
- **Category rename: weak.** Cascade is a loop of individual product
  updates after the category update. A failure mid-loop leaves products
  split between old and new names (dropdowns merge both, so it degrades
  gracefully, but counts split). No transaction.
- **Broadcast notification read-state: shared.** Marking a broadcast alert
  read sets one `read_at` for everyone — one member acknowledging a
  critical alert clears it for all. Live-computed alerts reappear only
  when quantity/threshold changes (dedupe key), so a critical item can go
  visually quiet for everyone after a single acknowledgement.
- **Background work:** automations and analytics pushes are scheduler
  commands. They survive web deploys, but **only if the host runs
  `schedule:run` every minute** — nothing in the repo proves the Render
  cron exists; `.env.example`/ops docs describe it as an operator task.
  If it is not running in production, digest/auto-reorder/stale-stock/
  analytics silently never happen while the UI implies they do. Queue
  connection is `sync`, so any future queued work blocks the request.
- **Crash-free mobile:** not device-tested by this audit. CSS provides
  drawer sidebar, bottom tab bar, single-column forms, and scrollable
  tables; the one verified mobile-class failure was the stale-asset
  freeze above (all viewports equally).
