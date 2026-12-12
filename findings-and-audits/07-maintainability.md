# 07 — Maintainability Report

## Size inventory (lines, working tree)

| File | Lines | Assessment |
|---|---|---|
| `public/css/style.css` | 2,254 | **God-file.** Three+ stacked redesign layers; `.stats-grid`, `.topbar`, `.simple-table`, `.modal-dialog` each redefined 3–4 times. Final cascade wins, but every edit must reason about archaeology. |
| `resources/views/inventory.blade.php` | 1,504 | **God-view.** All 12 workspace sections + all modals in one file, driven by inline `onclick` globals. Controllers stay thin because logic migrated here. |
| `public/js/modules/product-manager.js` | 421 | Largest JS module; still coherent (filter, barcode, modals, export) |
| `app/Http/Controllers/InventoryController.php` | 359 | Largest controller; analytics bucketing + view-data assembly |
| All other controllers/services | ≤250 each | Healthy — business logic in services (`FirestoreStore`, `InventorySettings`, `OnePass*`, `StockAutomationService`, `XlsxWriter`) |

No file approaches the “2,000-line controller” failure mode except the
view and stylesheet, which are the de-facto architecture.

## Hygiene — Pass

Searched `app/`, `resources/views/`, `public/js/` (excluding vendor):

- `console.log`: **none**. `dd()` / `dump()` / `var_dump()`: **none**.
- `TODO` / `FIXME` / `XXX`: **none**.
- Commented-out code blocks: none found by inspection pattern search.

## Tests — the honest picture

`php artisan test`: **69 passed, 24 failed (405 assertions)**.

Every failure is in five legacy files written before the current
auth/Firestore-mock patterns existed:

- `ExampleTest` (1), `InventoryControllerTest` (7): expect HTTP 200 with
  no session → get 302 to `/login`. The tests are wrong for the current
  system, not evidence the pages are broken (newer view tests render the
  same pages green with a session + mocked Firestore).
- `ProductControllerTest` / `SupplierControllerTest` / `StockControllerTest`
  (16): same missing-auth pattern, plus `UrlGenerationException` from
  route names the old tests still reference.

Why this still matters (not just cosmetic): the suite is permanently red,
so **a real regression in product/stock/supplier CRUD would hide inside
the noise**. The newer tests (categories, analytics payloads, audience,
supplier details, thresholds, inbox-removal guard) prove the current
patterns work — the legacy files should be rewritten to that pattern or
deleted. Until then, “tests pass” cannot be claimed for the system.

Coverage shape: strong on notifications/analytics/categories/exports,
thin on full HTTP CRUD for products/stock (the core domain) precisely
because those tests are the broken legacy ones.

## Documentation & setup

- `README.md` + `docs/` (architecture, data flow, API reference, security,
  operations, deployment, OnePass setup) are unusually thorough — but they
  describe the system as *intended*; several claims lag removals (supplier
  email was documented as a feature until removed this period). This
  audit pack now records the deltas.
- Setup is not “3 commands”: it needs a Firebase service account, OnePass
  OAuth registration (client id/secret, exact redirect URI, scopes),
  optional Resend/token configuration, and a host scheduler. `.env.example`
  enumerates everything; the ops docs sequence it. Realistic verdict:
  documented but multi-step, external-account-dependent onboarding.

## Debt summary

1. Split `inventory.blade.php` per section and dedupe `style.css` layers
   (highest-leverage maintainability work).
2. Rewrite-or-delete the 5 legacy test files; make the suite green.
3. Replace inline `onclick` globals with proper event wiring over time
   (works today, invisible to tooling, and is what made the stale-module
   freeze total rather than partial).
