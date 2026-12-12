# 03 — Functional Suitability Report

Method note: verdicts are from the automated suite (93 tests: **69 passed,
24 failed** — see [07-maintainability.md](07-maintainability.md)) plus code
inspection. No authenticated production account was available to the
auditor, so “Pass” means *demonstrated by tests/inspection*, not clicked
through live. The 24 failures concentrate in five legacy test files
(`ExampleTest`, `InventoryControllerTest`, `ProductControllerTest`,
`StockControllerTest`, `SupplierControllerTest`) written before the
OnePass-auth + Firestore-mock pattern; they were verified identical on the
untouched baseline, i.e. pre-existing, not regressions from recent work.

| Feature | Verdict | Evidence / notes |
|---|---|---|
| Sign-in via OnePass (OAuth+PKCE), sign-out, session regeneration | **Pass** (inspection) | Callback verifies state, regenerates session, stores profile server-side; new sign-in-recording test passes |
| Registration / password / password reset | **N/A by design** | No local accounts exist; identity is OnePass-only. Any requirement expecting local registration or reset flows: **Fail (absent)** |
| Dashboard: totals, alerts, 7-day chart, recent activity | **Pass** | Rendered-view tests pass; chart tooltips carry exact In/Out/Net |
| Products: create/edit/delete, SKU generation + uniqueness | **Pass** (newer tests) / **Unverified** (legacy tests red) | Legacy `ProductControllerTest` fails on auth/route-name drift, not product logic; validation path itself is FormRequest-based |
| Categories: add/edit/delete, defaults, rename cascade, delete protection | **Pass** | 6 dedicated tests pass, incl. cascade and in-use refusal |
| Suppliers: CRUD | **Pass** (newer tests) | `SupplierDetailsTest` passes; legacy supplier tests red for the same pre-auth reasons |
| Stock in/out: atomic commit, insufficient-stock refusal, PO receipt caps | **Pass** | Atomic multi-write commit with update-time precondition; alert-tier tests pass |
| Purchase orders: create, partial/full receipt states | **Pass** | Covered by `PurchaseOrderTest` (except legacy reorder route-name failure inside `StockControllerTest`) |
| Low-stock tiers (approaching/low/critical) + notifications feed | **Pass** | Tier tests pass; synthetic-alert dedupe verified |
| Notification audience: critical → all, routine → actor | **Pass** (working tree) | New `NotificationAudienceTest` (4 tests) passes; **not yet deployed** at audit time |
| OnePass push notifications (`notification.send`) | **Pass, disabled by default** | Payload tests pass; requires approved scope + category + server token + `ONEPASS_NOTIFICATIONS_ENABLED=true` in host env — none verifiable in-repo |
| OnePass inbox reading | **Removed** | Proxy deleted; endpoint-404 test passes. Any requirement expecting an in-app OnePass inbox: **Fail (absent by design decision)** |
| Supplier email campaigns | **Removed** | Whole feature deleted this period (button, modal, endpoint, JS, tests, render env). Any requirement expecting email sending: **Fail (absent)** |
| Analytics: period switcher (daily/weekly/monthly/yearly), KPI totals, Linear/Log | **Pass** | jsdom run: SVG renders (60 markers daily), Log toggle works, tabs update KPIs; view tests pass |
| Category distribution chart | **Pass** | Sorted horizontal bars with share + units |
| Spreadsheet export (.xlsx) | **Pass** | Dependency-free writer; search/export tests pass |
| Global search | **Pass** | Server `/api/search` + client table filter tests pass |
| Settings: currency, threshold, default location, automation toggles | **Pass** | Settings tests pass. **Caveat:** any signed-in member can change workspace settings — see security report |
| Role-based dashboards (Admin vs Member vs Developer) | **Fail** | One workspace for every signed-in member. “ICS Executive Admin” is the user's OnePass display name, not an app role. Operator permissions are fetched and *displayed* in the profile panel but **never enforced** (`hasPermission()` has zero call sites) |
| Empty states | **Pass** | 25 empty-state branches in the main view (e.g. “No suppliers registered yet”, “Nothing here yet”); no crashes expected by construction |
| Data accuracy (create→edit→delete reflected immediately) | **Pass with caveat** | Server-rendered from Firestore on each load, so reads are fresh; **caveat:** every page load re-reads entire collections (see performance) |
| Public docs (`/docs`, allowlisted guides) | **Pass** | `PublicDocsTest` passes; internal docs slugs 404 by design; login page links to docs |

**Data-accuracy caveat worth stating plainly:** because product quantity is
only ever changed by stock movements, and movements commit atomically with
the quantity update, counts cannot silently drift through the UI paths
inspected. They *can* drift if anyone edits Firestore directly — there is
no reconciliation job.
