# 08 — Security Attack Simulation Report

Scope note: simulations were performed by code-path analysis and existing
tests, **not** by live attacks against production. Where a control is
delegated (OnePass login), that boundary is stated.

## Rate limiting — **FAIL**

No `throttle` middleware and no Laravel `RateLimiter` definitions exist
anywhere in `routes/` or `bootstrap/` (searched). Consequences:

- Authenticated APIs (`/api/search`, `/api/notifications*`, stock/product/
  supplier mutations) can be hammered by any signed-in member with no
  429 ever returned. Each notifications poll already costs 3 full
  collection scans — abuse multiplies Firestore read cost directly.
- Login brute-force is delegated to OnePass OAuth (the app has no
  credential check of its own) — acceptable delegation, but it is the
  *only* throttled surface, and it is throttled by OnePass, not by ICS IMS.

## XSS — **PASS by construction (not live-tested)**

- Blade `{{ }}` escaping is used for all user-supplied fields (product
  names, supplier names, notification bodies). The single raw echo in the
  codebase is `{!! $contentHtml !!}` in public docs, fed by a Markdown
  renderer configured with `html_input: strip` and safe-link restrictions
  — author-controlled docs, not user input.
- JS-rendered content (notifications, charts, feed) passes through an
  `escapeHtml` helper before `innerHTML` insertion; notification
  icon/colour/page values are allowlisted server-side before reaching the
  browser. A product named `<script>alert(1)</script>` would render as
  text in both paths by inspection.
- Residual risk: the allowlist approach depends on every future JS
  `innerHTML` site remembering to escape. No CSP header beyond
  frame-ancestors (set only on embedded routes) was found — a
  `default-src` CSP would be cheap layered protection.

## SQL injection — **PASS (not applicable)**

There is no SQL in the request path: no `DB::raw`/`whereRaw`/`statement`
anywhere in `app/`. Data access is Firestore REST via one audited client;
lookups are exact-match (e.g. SKU) over fetched collections. `' OR 1=1 --`
in a field is stored/echoed as a literal string. (SQLite exists only for
legacy migrations/tests per `.env.example`.)

## IDOR / authorization — **FAIL for role expectations; PASS for authentication**

- **Authentication boundary is solid:** every workspace route requires a
  OnePass session (`onepass.auth`); guests get a 302 to `/login`
  (demonstrated by the legacy tests failing with exactly that). Session
  cookie is encrypted/secure/lax in production config; the session is
  regenerated at login; the OAuth access token never reaches the browser.
- **Authorization inside the workspace does not exist.** Any signed-in
  member can: edit/delete any product or supplier, change workspace
  Settings (currency, thresholds, automation toggles), manage categories,
  mark anyone's broadcast alerts read, export the catalog, and trigger
  stock movements. There are no Admin/Member/Developer roles in the app;
  the “ICS Executive Admin” label seen in screenshots is the member's
  OnePass display name.
- **Operator permissions are decorative:** `OnePassOperatorService`
  fetches effective permissions for the profile panel, and its
  `hasPermission()` helper has **zero call sites** — nothing is gated on
  the result. The service's own docblock says the tool “must still enforce”
  them; it doesn't.
- **IDOR in the classic sense is limited** because records are shared
  workspace assets with UUIDs behind authentication — but if the
  requirement is per-user data isolation (User B must not see/edit User
  A's records), the system **fails by design**: there is no ownership on
  any document.
- **Notifications audience (fixed this period):** routine notices are now
  actor-targeted server-side (filtered in `NotificationController`, not
  just hidden in UI), critical alerts broadcast, and the OnePass inbox
  read-proxy was deleted outright — the app can push to OnePass but can
  no longer enumerate a member's notifications from any source.

## Other controls verified

- **CSRF:** all browser mutations carry Laravel tokens; JSON mark-read
  calls require the `X-CSRF-TOKEN` header. The sole exemption is the
  OnePass webhook, which instead verifies HMAC-SHA256 signatures with
  `hash_equals` and a timestamp.
- **Secrets:** `.env` is gitignored (only `.env.example` is tracked);
  tokens are host-environment only. One exposure occurred during
  development (a service token was pasted into a chat transcript) —
  rotation was advised; the auditor cannot verify from the repo whether
  the replacement token was the one deployed. Treat any token that has
  ever been pasted into chat/tickets as burned.
- **Public surface:** `/ping`/`/healthz` return static JSON (no data,
  `no-store`); `/docs` serves only allowlisted Markdown slugs (traversal
  and internal-doc slugs 404, tested).
- **Uploads:** none. No file-upload endpoints exist to abuse.

## Summary table

| Simulation | Result |
|---|---|
| Rate limiting | **Fail** — no throttling anywhere in-app |
| XSS | Pass by construction (Blade escaping + JS escapeHtml + allowlists) |
| SQL injection | Pass — no SQL surface |
| IDOR / cross-user access | **Fail** — no ownership or roles; any member reaches everything |
| Authentication bypass | Pass — all workspace routes behind OnePass session |
| CSRF | Pass — tokened mutations; signed-webhook exemption verified |
