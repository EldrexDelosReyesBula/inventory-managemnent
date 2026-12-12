# User Guide — Day-to-Day Operations

For warehouse staff and inventory operators. You need a campus **OnePass**
account; Stockroom has no separate password.

## Signing in and out

1. Open Stockroom. If you are not signed in, you are sent to the login page.
2. Click **Sign in with OnePass** (the crimson button). You are redirected to
   OnePass to authenticate/consent, then returned automatically.
3. To sign out, use **Logout** in your profile menu (top-right). This clears
   your Stockroom session only; your OnePass account itself is managed in OnePass.

> Display name/email shown in Stockroom come from OnePass at sign-in. You can
> change the *display* copy in Settings for this session, but your verified
> OnePass identity is managed by your campus account.

## Dashboard

The home screen summarizes the workspace: total catalog items, today's stock
movements, low-stock counts, a monthly stock-in/out chart, and recent
activity. Clicking a stat/alert area takes you to the relevant tab.

## Products

**Add a product:** Products → Add Product. Fill in name, category, quantity,
price, location (blank = workspace default location), and optionally assign
the official supplier and a custom reorder point. **SKU may be left blank** —
Stockroom generates a unique one. SKUs are unique (case-insensitive).

**Edit:** row action → Edit. Same rules; SKU uniqueness is re-checked.
**Delete:** removes the catalog entry (its movement history stays in the
ledger but no longer resolves to a live product).

**Custom reorder point:** tick “custom reorder point” to give this product
its own threshold instead of following the workspace-wide low-stock threshold
in Settings.

**Search/filter:** use the search box (name/SKU) and category filter; the
table updates as you type.

### Barcode scanning

Where a SKU field appears, use any of:

- **Camera scan** — prefers the rear camera. Requires a secure context:
  HTTPS in production, or `http://localhost` while developing. Grant camera
  permission when prompted.
- **Handheld barcode scanner** — type/scan as keyboard input, as usual.
- **Manual SKU entry** — always available if the camera is unavailable or
  permission is denied.

After a scan/entry, the product is looked up automatically; unknown SKUs
show a “no product found” message.

## Stock movements

### Stock In (receiving a delivery)

Stock tab → Stock In: enter/scan SKU, quantity received, optional notes.
If the delivery fulfills a purchase order, select that purchase order —
receipts are tracked against the ordered quantity (`partial` until fully
received, then `received`) and over-receipt is refused. On-hand quantity
increases atomically and the movement is written to the audit ledger.

### Stock Out (dispatch)

Stock tab → Stock Out: enter/scan SKU and quantity, plus **dispatch
destination**, **order reference**, and handling **notes** for the audit
trail. Stock-out is hard-stopped when the requested quantity exceeds what is
on hand (“Insufficient stock … Available: N”) — balances can never go
negative, and a refused dispatch changes nothing.

### Low-stock states

Using the product's effective reorder point (workspace default `10` unless
the product has a custom point):

| Badge | Meaning (`qty` vs reorder point `R`) |
|---|---|
| Approaching Reorder | `R < qty ≤ 2R` (e.g. 11–20) — plan a reorder |
| Low Stock | `R/2 < qty ≤ R` (e.g. 6–10) |
| Insufficient Stock | `qty ≤ R/2`, above zero (e.g. 1–5) — restock now |
| Out of Stock | `qty = 0` |

Crossing into a worse tier sends the matching notification (and a OnePass
alert, when the integration is enabled by your administrator).

## Purchase orders

From a low-stock product (it must have an **assigned supplier**), open
**Create order**, enter a custom quantity and notes. The order is created as
`pending` and — by design — **does not change on-hand stock**. When goods
arrive, receive them through Stock In against the order. Track orders under
Purchase Orders (`pending` → `partial` → `received`).

## Suppliers

Suppliers tab → Add Supplier: business name (unique), email, phone, supplied
items, store address, and owner contact details. Edit/Delete from the row
actions. The supplier assigned on a product is its reorder target.

**Email campaigns:** select recipients (or “send to all”, max **100** per
campaign), write subject/body, and send. Each supplier receives an
**individual** email — recipient addresses are never exposed to one another.
If no real mail transport is configured, the composer refuses to send rather
than silently discarding mail; contact your administrator (see
[Operations](operations.md#mail)).

## Reports

Reports tab: monthly turnover (stock in/out over time) and category
distribution for the current catalog/movement history.

## Notifications (bell, top-right)

The bell shows a live feed refreshed every minute: tiered stock alerts plus
recent movements. Opening the panel and marking an item read updates the
shared workspace feed for everyone else. Critical-stock alerts stay visible
while the condition persists (quantity/threshold unchanged).

## Settings

| Setting | Effect |
|---|---|
| Currency (`USD/EUR/GBP/PHP`) | Price display across the workspace |
| Low-stock threshold (1–1000) | Default reorder point for products without a custom point |
| Default stock location | Used when a product's location is blank |
| Display name / email | Session presentation only — does not change your OnePass identity |

## Mobile

On phones the sidebar collapses to a bottom navigation bar and tables scroll
horizontally. Camera scanning works on mobile browsers that grant camera access.

## Troubleshooting

| Symptom | Likely cause / action |
|---|---|
| “OnePass sign-in is not configured yet.” | Administrator has not set `ONEPASS_CLIENT_ID` — contact admin |
| Sign-in loops back to login with an error | OnePass rejected the request (wrong redirect URI/scopes) or OnePass is down — retry, then contact admin with the time |
| “Your OnePass access to Stockroom was revoked.” | OnePass sent a revocation webhook (app disconnected/disabled). Reconnect/re-consent in OnePass, then sign in again |
| Camera won't start | Not HTTPS (or not localhost), permission denied, or no camera — use manual SKU entry or a handheld scanner |
| “No product matches that SKU” | SKU typo or product not yet in catalog — add the product first |
| “Insufficient stock” | Requested > on hand; check the Available figure, receive stock first if needed |
| Purchase order: “Assign a supplier…” | Edit the product and assign its official supplier, then retry |
| Supplier email refused | Mail transport not configured, or >100 recipients — contact admin |
| Session keeps expiring | Normal when cookies/site data expire; sign in again via OnePass |

Still stuck? Note the exact screen, message, time, and SKU/product involved,
then contact your inventory administrator (see [Operations](operations.md)).
