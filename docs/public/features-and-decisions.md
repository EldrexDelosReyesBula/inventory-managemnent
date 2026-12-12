# Features, Capabilities & Decisions

A member-facing map of what ICS IMS can do, who can do it, and the design
decisions behind the system.

## Capabilities by area

| Area | Capabilities |
| --- | --- |
| **Identity** | OnePass single sign-on; verified profile in the header; server-side session revocation via signed webhooks; Tool Operator permissions shown in the profile when assigned |
| **Catalogue** | Products with SKU, category, price, location, supplier, and per-product reorder points; generated SKUs; printable Code-128 barcode labels |
| **Stock operations** | Receive (with partial purchase-order receipts) and dispatch with insufficient-stock protection; camera scanning, handheld scanners, typed SKUs, and live SKU search; full movement audit trail |
| **Alerts** | Three-tier low-stock warnings (approaching → low → critical), topbar bell with unread counts, a dedicated Notifications page, and delivery to the member's OnePass inbox |
| **Restocking** | Purchase orders with received/remaining tracking; one-tap restock orders from low-stock lists; optional automatic purchase orders for critical items |
| **Suppliers** | Vendor directory with contacts and supplied items; individual email campaigns that never expose recipient addresses to each other |
| **Analytics** | Dashboard KPIs, 7-day activity chart and feed, and a Reports page with **daily / weekly / monthly / yearly** movement charts plus category share and stock health |
| **Search** | System-wide live search (topbar) across products, suppliers, and purchase orders, jumping straight to the matching row |
| **Export** | Real spreadsheet (.xlsx) export of the visible product rows, including a summary sheet |
| **Automations** | Daily low-stock digest (08:00), optional auto purchase orders (08:05), weekly stale-stock alerts (Mondays), and OnePass analytics publishing — all toggleable in Settings |
| **Documentation** | These public guides, rendered in-app at `/docs` |
| **Accessibility & UX** | Skip link, labelled landmarks, keyboard-operable menus and dialogs, visible focus rings, status shown with icon + text (never colour alone), and fully responsive mobile layouts |

## The stock lifecycle, end to end

```mermaid
flowchart TD
    A["Add product (SKU, reorder point, supplier)"] --> B["Receive stock — quantity up, movement logged"]
    B --> C["Issue stock — quantity down, dispatch logged"]
    C --> D{"Crossed a threshold?"}
    D -- "≤ ½ reorder point" --> E["Critical alert"]
    D -- "≤ reorder point" --> F["Low-stock alert"]
    D -- "≤ 2× reorder point" --> G["Approaching warning"]
    E --> H["Purchase order (manual or automatic)"]
    F --> H
    G --> H
    H --> B
```

## Design decisions

| Decision | Why | Trade-off accepted |
| --- | --- | --- |
| **Firestore document store** accessed via server-side REST | Simple operations on free-tier hosting; flexible product documents; atomic multi-document commits for stock movements | No SQL joins — relationships are modelled with references and denormalized display fields (see [Database Design](database-design)) |
| **Single-page workspace** (sections in one shell) | Fast navigation between dashboard, stock forms, and lists without full page reloads; one notification/search layer everywhere | Larger initial page; mitigated by server-side rendering per workspace load |
| **OnePass for identity, local mirror for alerts** | Verified campus identity with PKCE; tokens never reach the browser. Alerts also live in ICS IMS so the bell works even if OnePass delivery is delayed or disabled | Alerts are **pushed** to OnePass (`notification.send`) but ICS IMS deliberately **never reads a member's OnePass inbox** — other apps' and OnePass security notifications are not visible to this app |
| **Aggregates-only analytics to OnePass** | The Admin Dashboard gets operational visibility without any personal or product-level data leaving the workspace | Dashboard cards are counts/trends, not drill-downs |
| **Square “Lyra” interface** | Sharp, technical, print-friendly styling with mono numerals suits a warehouse tool used on many screen sizes | Less “soft” than rounded consumer UIs — intentional for a staff tool |
| **Dependency-free .xlsx writer** | Spreadsheet export works on any PHP host without extra packages or the zip extension | A deliberately small feature slice of the XLSX format (two sheets, inline values) |
| **In-app scheduler** for automations | One deployable service runs digests, auto-reorders, stale-stock checks, and analytics pushes on a timetable | Requires the host's scheduler/cron to invoke Laravel's schedule runner |
| **Lightweight `/ping` health endpoint** | UptimeRobot keeps the free-tier instance awake with a tiny JSON response instead of repeatedly rendering the login/dashboard pages | Monitors should point at `/ping`; page-render monitors can be retired |

## Roles at a glance

- **Signed-in member** — day-to-day stock work: movements, products,
  suppliers, purchase orders, reports, settings display preferences.
- **OnePass-verified identity** — the same person, authenticated by the
  campus identity provider; profile facts (name, email, photo) come from
  OnePass.
- **Tool Operator** (when assigned in OnePass) — additional operational
  permissions granted per tool/resource by an administrator; ICS IMS
  displays the effective permissions in the profile menu and re-checks
  them server-side.
