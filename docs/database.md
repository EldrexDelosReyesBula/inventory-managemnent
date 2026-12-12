# Database Design — Cloud Firestore

Production inventory data lives in **Cloud Firestore (Native mode)**, database
`(default)`, project `ics-inventory-2be91`. The Laravel server is the only
reader/writer, via the Firestore REST API authenticated with a service
account (`app/Services/FirestoreStore.php`). There are **no SQL tables in
production** — the migrations in `database/migrations` are legacy scaffolding
from the pre-Firestore implementation (plus the in-memory SQLite database
used by PHPUnit). Do not run them against production expecting inventory data.

Related: [setup & credentials](firebase-onepass-setup.md#firebase--firestore) ·
[security model](security.md#firebase--firestore-security) ·
[backup/restore operations](operations.md#backup--restore)

## Collections

Firestore creates collections implicitly on first write. Document IDs are
UUID strings (`Str::uuid()`), except the fixed `settings/system` document.
All timestamps are ISO-8601 strings (`now()->toISOString()`), all quantities
integers, prices numbers.

### `products`

| Field | Type | Notes |
|---|---|---|
| `name` | string | Display name, required |
| `sku` | string | Unique (case-insensitive, enforced by the app on create/update); auto-generated `SKU-XXXXXXXX` when blank on create |
| `category` | string | Free-text category (drives filters/report breakdown) |
| `supplier_id` | string \| null | Firestore ID of the official supplier (reorder target) |
| `location` | string | Aisle/bin; defaults to workspace `default_location` when blank |
| `quantity` | int | On-hand units; never negative (enforced in `StockController`) |
| `reorder_point` | int | Effective reorder point stored on the document |
| `reorder_point_custom` | bool | `true` = product keeps its own `reorder_point`; `false` = follows workspace `low_stock_threshold` |
| `price` | number | Unit price (decimal:2 in the model cast) |
| `created_at`, `updated_at` | string | ISO-8601 |

### `suppliers`

| Field | Type | Notes |
|---|---|---|
| `name` | string | Unique (case-insensitive, app-enforced) |
| `email`, `phone` | string | Business contact (required) |
| `supplied_items` | string | Free-text product lines supplied |
| `store_address` | string \| null | Business/store address |
| `owner_name`, `owner_email`, `owner_phone` | string \| null | Owner contact details |
| `created_at`, `updated_at` | string | ISO-8601 |

Deleting a supplier document does **not** cascade: products keep a dangling
`supplier_id` and simply lose their reorder target/refill lookup until edited.

### `stock_movements` (append-only audit ledger)

| Field | Type | Notes |
|---|---|---|
| `product_id` | string | Firestore product ID |
| `type` | `in` \| `out` | Direction |
| `quantity` | int | Units moved (positive) |
| `notes` | string | Context; for `out`, composed as `Dispatch to: … \| Reference: … \| Notes: …` when provided |
| `dispatch_to`, `reference` | string \| null | Stock-out audit fields (null on stock-in) |
| `created_at` | string | ISO-8601 |

### `purchase_orders`

| Field | Type | Notes |
|---|---|---|
| `product_id`, `product_name`, `sku` | string | Snapshot of the product at order time |
| `supplier_id`, `supplier_name` | string | Snapshot of the assigned supplier |
| `quantity` | int | Ordered quantity (immutable after creation) |
| `received_quantity` | int | Cumulative received via Stock In (starts absent/0) |
| `notes` | string | Order notes |
| `status` | `pending` \| `partial` \| `received` | Advances only through Stock In receipts; creating an order never changes on-hand stock |
| `created_at`, `updated_at` | string | ISO-8601 |

Receipts cannot exceed the ordered quantity; a receipt against a mismatched
product is rejected. Partial receipts leave the order `partial`.

### `notifications`

Written in the **same atomic commit** as the stock movement that caused them.

| Field | Type | Values / notes |
|---|---|---|
| `type` | string | `critical_stock`, `low_stock`, `approaching_low_stock`, `stock_in`, `stock_out` |
| `title`, `body` | string | Human-readable alert text |
| `icon`, `colour`, `page` | string | UI metadata — allowlisted again on read in `NotificationController` |
| `threshold` | int \| absent | Threshold crossed (alert types only) |
| `product_id`, `sku` | string | Subject product |
| `quantity` | int | On-hand quantity after the movement |
| `movement_id` | string | Links to the `stock_movements` document (added by `recordMovement`) |
| `created_at` | string | ISO-8601 |
| `read_at` | string \| null | Workspace-wide read timestamp; `null` = unread. Marking read is shared by all signed-in users |

### `settings/system` (single document)

| Field | Type | Default |
|---|---|---|
| `currency` | string | `USD ($)` — one of `USD ($)`, `EUR (€)`, `GBP (£)`, `PHP (₱)` |
| `low_stock_threshold` | int | `10` (range 1–1000) |
| `default_location` | string | `Main warehouse` |
| `updated_at` | string | ISO-8601 |

## Relationships (application-level, no FK enforcement)

```mermaid
erDiagram
    SUPPLIERS ||--o{ PRODUCTS : "supplier_id → official supplier"
    PRODUCTS ||--o{ STOCK_MOVEMENTS : "product_id"
    PRODUCTS ||--o{ PURCHASE_ORDERS : "product_id (+ sku/name snapshot)"
    SUPPLIERS ||--o{ PURCHASE_ORDERS : "supplier_id (+ name snapshot)"
    PRODUCTS ||--o{ NOTIFICATIONS : "product_id (+ sku snapshot)"
    STOCK_MOVEMENTS ||--o| NOTIFICATIONS : "movement_id (0..1)"
```

Integrity is enforced by the application: SKU/name uniqueness checks,
supplier-existence checks on product save, PO–product match checks on
receipt, and quantity guards on stock-out. Firestore/Realtime listeners are
**not** used; the browser never talks to Firebase directly.

## Alert thresholds (derived, not stored)

For each product, the effective reorder point is its custom value or the
workspace `low_stock_threshold` (`InventorySettings::reorderPoint`), and the
critical threshold is `max(1, intdiv(reorder_point, 2))`:

| State | Condition (default threshold 10) | Surfaces |
|---|---|---|
| Approaching reorder | `reorder < qty ≤ 2×reorder` (11–20) | Dashboard badge, notification feed, optional OnePass `low` alert on crossing |
| Low stock | `critical < qty ≤ reorder` (6–10) | Same, OnePass `high` alert on crossing |
| Critical / restock | `qty ≤ critical` (≤5; `qty ≤ 0` shows “Out of Stock”) | Restock prompt/modal, OnePass `urgent` alert on crossing |

Live alert state is recomputed from current product documents on every
notification poll; persisted `notifications` documents are the historical
event feed (legacy movements without a notification document are synthesized
for display only).

## Atomic writes & concurrency

`FirestoreStore::recordMovement()` issues one `:commit`:

1. update `products/{id}` with a `currentDocument.updateTime` precondition
   (optimistic concurrency — a concurrent change fails the whole commit);
2. create `stock_movements/{uuid}` with `exists=false`;
3. optionally update the related `purchase_orders/{id}` (also preconditioned);
4. optionally create `notifications/{uuid}` with `movement_id` set.

Either everything lands (stock + audit + PO + notification are consistent) or
nothing does. Simple CRUD (product/supplier create/update/delete, PO create,
notification mark-read) uses single-document writes via `create()`/`update()`
(update-mask field paths)/`delete()`.

## Query model & scaling

`all()` lists a collection with `pageSize=1000` pagination and filters in PHP
(inventory lookups are case-insensitive scans by SKU). This is exact and fine
for a single-depot catalog, but read volume grows linearly with catalog +
ledger size, and the dashboard/notification/analytics paths list several
collections per request/poll. See *Scaling notes* in
[Operations](operations.md#scaling-notes) before growing the catalog into the
tens of thousands of products or a very long movement history.

## Security: rules + IAM

- `firestore.rules` (deployed to the project) denies **all** client SDK
  access (`allow read, write: if false`). Browser/mobile Firebase access is
  impossible by design.
- The Laravel server authenticates with a **service account**
  (`FIREBASE_CREDENTIALS`): grant only Firestore read/write on this database
  (e.g. the Datastore/Firestore user role scoped to the project), never
  Owner/Editor. Server library/REST access bypasses Security Rules; IAM is
  the control.
- Credentials live only in: local `storage/app/firebase/service-account.json`
  (git-ignored), or the Render secret file
  `/etc/secrets/firebase-service-account.json`. Never in the repo, browser,
  or logs.

## Backup & restore

Firestore managed exports are the backup mechanism (there is no dump file to
copy). Enable scheduled exports to a versioned Cloud Storage bucket and test
a restore into a scratch project/database before you need one — full
procedure in [Operations](operations.md#backup--restore). Note that
`settings/system` and all collections export together; a point-in-time
restore is preferable to merging partial exports by hand.
