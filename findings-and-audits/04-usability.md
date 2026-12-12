# 04 — Usability Report

## What is consistent

- One Blade shell, one stylesheet system (“Lyra” square-corner layer on
  top of older layers), one icon set (bundled FontAwesome, solid glyphs in
  navigation; JS only emits glyphs that exist in the bundled free CSS —
  verified by `NotificationIconsTest`).
- Buttons/modals follow shared classes (`btn`, `btn-primary`, `btn-outline`,
  `modal`, `modal-dialog`); modals share backdrop-dismiss, Escape handling
  (centralized in `initSupplierManager`/product-manager inits), and
  focus-visible rings.
- Error feedback is human-readable and specific: validation redirects with
  itemised errors (alerts partial), stock errors name the product and
  available quantity, mailer/audience refusals state the exact missing
  configuration. No raw exception text is rendered to users in the paths
  inspected.
- Navigation depth: Login → (OAuth) → Dashboard is one click; Dashboard →
  any section is one sidebar click (`showPage`, no reload); Settings is one
  click from the sidebar. Core task “record a dispatch”: sidebar *Issue
  stock* → scan/type SKU → quantity → submit (2 screens, no confirmation
  modal). Stock receive against a purchase order adds one optional
  dropdown.

## Inconsistencies and issues found

1. **Layered CSS drift.** `style.css` (2,254 lines) contains multiple
   full redesign layers stacked over the years. The same selectors are
   redefined repeatedly (e.g. `.stats-grid` ×4, `.topbar` ×4,
   `.simple-table` ×3, `.modal-dialog` ×3) with later layers partially
   overriding earlier ones. Corners/regular radii differ by layer
   (square “Lyra” final layer vs rounded legacy rules still present
   underneath). Visually coherent today because the final layer wins, but
   any edit risks unearthing an older rule — maintenance hazard, see
   [07-maintainability.md](07-maintainability.md).
2. **Reports KPI orphan (fixed in working tree, undeployed at audit).**
   Generic stats grid is 3 columns; Reports has 4 cards, leaving a lone
   4th card on its own row. A `.reports-kpis` 4-column rule for wide
   screens is in the working tree but not yet in production.
3. **Mixed primary-action placement.** Some pages put the primary action in
   the page header (Suppliers → Add Supplier), others inside the card or
   form footer (stock forms). Learnable, but not uniform.
4. **Two navigation models to learn:** sidebar buttons switch SPA sections
   without URL change (back button does not move between sections), while
   sidebar “Public Docs” and post-submit redirects do full loads. The
   browser Back button therefore does not walk the section history.
5. **Chart fallback duplication:** the analytics chart is server-rendered
   bars that JS immediately replaces with an SVG line chart. With JS
   disabled/cached-broken, users see bars; labels differ (“by month” vs
   line chart). Acceptable progressive enhancement, but two chart
   presentations to maintain.
6. **Dead/placeholder affordances:** none found by static audit — every
   inline `onclick` handler resolves to a defined `window.*` global
   (21 handlers checked). The former disabled “Send email” button was the
   only visibly dead control and the feature was removed.
7. **Long forms on mobile:** product/stock forms collapse to one column
   ≤560 px (good), but Add Product remains a long scroll with barcode
   preview interleaved; acceptable, not exemplary.

## Navigation audit result

No dead links or “coming soon” pages were found in the sidebar/topbar:
Dashboard, Inventory (Overview/Products/Stock levels/Low stock/Purchase
orders/Management), Receive/Issue/Add product, Suppliers, Analytics,
Notifications, Public Docs, Settings all resolve to real sections/routes.
The only external-style link, Public Docs, resolves to `/docs` internally
with an allowlisted guide list.
