# ICS IMS — Findings & Audits

Read-only release-readiness audit of the ICS IMS inventory workspace,
performed 2026-12-13 against the working tree at that date (which includes
the notification-audience and supplier-email-removal changes made the same
day, not yet committed at audit time).

## Scope and method

This folder is **additive only**. The audit changed no code, existing
documentation, or UI text. Findings were gathered by:

- Running the full automated test suite (`php artisan test`).
- Static inspection of controllers, services, routes, views, CSS, and JS
  (line counts, duplicate-rule detection, debug-leftover search).
- Static dead-button audit: every inline `onclick` handler in Blade was
  cross-checked against the `window.*` globals the JS assigns.
- Timed production requests for the public pages (`/login`, `/docs`) and
  asset-size measurement of everything under `public/`.
- Route/auth/CSRF/throttle inspection across `routes/web.php`,
  `bootstrap/app.php`, and middleware.

**Limits (read before quoting results):** the auditor had no test OnePass
account, so there was **no authenticated click-through of production** and
no device-lab mobile pass. “Pass” below therefore means *verified by tests
or code inspection*, not *clicked through live*. Security items were
simulated by code-path analysis and existing tests, not by attacking the
production deployment. Performance numbers are warm-cache samples from one
network on one day.

## Contents

| File | Covers |
|---|---|
| [01-executive-summary.md](01-executive-summary.md) | Verdict and top risks |
| [02-system-overview.md](02-system-overview.md) | How the system works (architecture, flows, data, integrations, deployment) |
| [03-functional-suitability.md](03-functional-suitability.md) | Feature-by-feature Pass/Fail |
| [04-usability.md](04-usability.md) | Interface consistency and navigation |
| [05-reliability.md](05-reliability.md) | Crashes, freezes, validation, recovery |
| [06-performance.md](06-performance.md) | Load times, asset sizes, query behaviour |
| [07-maintainability.md](07-maintainability.md) | Code organisation and test health |
| [08-security.md](08-security.md) | Rate limiting, XSS, injection, IDOR, auth boundaries |
| [09-blockers-and-missing-features.md](09-blockers-and-missing-features.md) | Prioritized blockers and absent features |

## How to use this pack

1. Start with **01** for the verdict, **09** for what to fix first.
2. Use **02** as the system briefing when onboarding or presenting.
3. Treat every “Fail” as still true until a fix lands **and** is re-audited —
   several items (JS cache freeze, inbox exposure) were fixed in the working
   tree during the audit period but are not yet deployed/verifiable in
   production from this audit's evidence.
