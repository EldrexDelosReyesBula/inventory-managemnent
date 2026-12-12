# 06 — Performance Report

Measurements taken 2026-12-13 from the auditor's network against
production (warm samples; authenticated dashboard pages could not be
timed without a test account — treat those as estimates from query counts).

## Page load (public pages, production)

| Page | TTFB (3 samples) | HTML size |
|---|---|---|
| `/login` | 0.40–0.63 s | 4,539 B |
| `/docs` | 0.26–0.45 s | 13,915 B |

Warm TTFB is comfortably under 2 s. Cold-start behaviour (free-tier
spin-up) was not measured and will dominate real first visits after idle
periods; `/ping` exists precisely to keep the instance awake.

## Frontend weight — the real problem is one image

| Asset | Size | Note |
|---|---|---|
| `public/images/ics-logo.svg` | **1,023 KB** | Displayed at 32–42 px in sidebar/topbar/login/docs. **The single worst performance defect in the system.** |
| `public/images/login/hero-1.jpg` | 175 KB | Slideshow; all 3 heroes load eagerly (no `loading="lazy"` anywhere) |
| `public/images/login/onepass-logo.png` | 64 KB | Login button |
| `hero-2.jpg` / `hero-3.jpg` | 64 / 51 KB | Eager |
| `public/css/style.css` | 104 KB (2,254 lines, unminified) | Single render-blocking file, cache-busted by mtime |
| `public/js/**` total | ~140 KB | ES modules, no bundling/minification; entry is cache-busted, modules revalidate via `Cache-Control: private, max-age=0, must-revalidate` |

Mitigations already present: CSS/JS are versioned by file mtime, static
assets are served with revalidation headers, and public pages are tiny.
Outstanding: the 1 MB logo (recompress/resize — expected saving ~990 KB
per page view), eager slideshow images, and no minification.

## Backend throughput — full-collection scans everywhere

There is **no pagination anywhere**. Inventory of collection scans:

- Every workspace page render (`InventoryController::renderView`) scans
  **all** of: settings (1 doc), suppliers, products, stock_movements,
  purchase_orders, categories — each `all()` pages through Firestore at
  1,000 docs/page and hydrates everything into memory, then computes
  charts/alerts in PHP.
- The notifications feed additionally scans products + notifications +
  stock_movements, and the topbar polls it every 60 s per open tab.
- Product/stock/supplier writes also scan the target collection to check
  uniqueness/existence.

At demo scale (2 products) this is invisible. At operational scale
(10⁴ products, 10⁵ movements) every page load and every 60-second poll
degrades linearly in both latency and Firestore read cost. The products
table renders **all** rows server-side and filters client-side — there is
no server pagination or virtualization to fall back on.

## Browser storage

Clean. No `localStorage` usage at all; `sessionStorage` holds only a
session-start timestamp for the topbar session timer. No storage bloat.

## Verdict

Fast today because the dataset is tiny and the host is warm. The design
does not scale: first fix the logo, then introduce pagination/limits
(notifications already cap output, but still scan everything to do it).
