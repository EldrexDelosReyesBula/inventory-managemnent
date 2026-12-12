# Database Design

ICS IMS stores its workspace data in **Firestore** (accessed server-side
through the REST API with a service account). This page documents the data
model every member can rely on: collections, fields, and relationships.

## Collections

| Collection | Purpose | One document represents |
| --- | --- | --- |
| `products` | The catalogue | One stock item |
| `categories` | Managed product categories | One category |
| `suppliers` | Vendor directory | One supplier |
| `stock_movements` | Audit ledger | One receive/issue event |
| `purchase_orders` | Restock orders | One order to a supplier |
| `notifications` | In-app alerts | One alert (broadcast, or targeted at one user via `user_id`) |
| `members` | Known app members | One signed-in member (recorded at sign-in for critical-alert broadcasts) |
| `settings` | Workspace preferences | The single `system` document |

Document IDs are generated UUIDs (except `settings/system`). All timestamps
are ISO-8601 strings, which keeps cross-collection sorting stable.

## products

| Field | Type | Notes |
| --- | --- | --- |
| `sku` | string | Unique human-facing code; printed on labels and used for scanning |
| `name` | string | Display name |
| `category` | string | Category name (e.g. Accessories, Hardware); managed categories come from the `categories` collection |
| `quantity` | integer | On-hand units — only changed by stock movements |
| `reorder_point` | integer | Restock threshold (workspace default or per-product custom value) |
| `reorder_point_custom` | boolean | Whether `reorder_point` overrides the workspace default |
| `price` | number | Unit price used in listings and spreadsheet exports |
| `location` | string | Aisle / shelf / bin |
| `supplier_id` | string (ref) | Supplier document this product is ordered from |
| `created_at`, `updated_at` | timestamp | Audit fields |

## categories

Managed from **Inventory → Management**. Products reference a category by
name; renaming a category updates every product that uses it.

| Field | Type | Notes |
| --- | --- | --- |
| `name` | string | Unique (case-insensitive) category name shown in product dropdowns |
| `default_location` | string \| null | Prefilled warehouse location for new products in this category |
| `reorder_point` | integer \| null | Default restock threshold for the category's products (workspace default when null) |

## suppliers

| Field | Type | Notes |
| --- | --- | --- |
| `name` | string | Vendor / store name |
| `email` | string | Contact email (used by the supplier email composer) |
| `phone` | string | Contact number |
| `store_address`, `owner_name`, `owner_email`, `owner_phone` | string | Location and owner contact details |
| `supplied_items` | string | Free-text summary of what they supply |

## stock_movements

| Field | Type | Notes |
| --- | --- | --- |
| `product_id` | string (ref) | The product moved |
| `type` | `in` \| `out` | Received or dispatched |
| `quantity` | integer | Units moved (always positive; direction comes from `type`) |
| `notes` | string | Receiving note, or combined dispatch details |
| `dispatch_to`, `reference` | string | Recipient and order reference for dispatches (optional) |
| `created_at` | timestamp | When the movement was recorded |

Stock changes are committed **atomically**: the product quantity update, the
movement document, any purchase-order receipt progress, and the generated
notification are written together — or not at all.

## purchase_orders

| Field | Type | Notes |
| --- | --- | --- |
| `product_id`, `supplier_id` | string (ref) | What is ordered, from whom |
| `product_name`, `sku`, `supplier_name` | string | Denormalized copies so history stays readable even if a product is later re-assigned |
| `quantity` | integer | Quantity ordered |
| `received_quantity` | integer | Quantity received so far (partial receipts supported) |
| `status` | `pending` \| `partial` \| `received` | Lifecycle state |
| `notes` | string | Order notes (auto-created orders are marked as such) |

Ordering never changes on-hand stock; only a Stock In receipt does.

## notifications

| Field | Type | Notes |
| --- | --- | --- |
| `type` | string | `stock_in`, `stock_out`, `low_stock`, `critical_stock`, `approaching_low_stock`, `daily_digest`, `auto_reorder`, `stale_stock` |
| `title`, `body` | string | Member-facing message |
| `icon`, `colour`, `page` | string | Presentation hints for the bell and Notifications page |
| `product_id`, `movement_id` | string (ref, optional) | Links back to the source records |
| `quantity`, `threshold` | integer (alerts) | Stock level and threshold that triggered the alert |
| `read_at` | timestamp or null | `null` means unread |

## settings (single document: `system`)

| Field | Type | Notes |
| --- | --- | --- |
| `currency` | string | Display currency for prices |
| `low_stock_threshold` | integer | Default reorder point |
| `default_location` | string | Default aisle/bin for new products |
| `daily_digest_enabled` | boolean | 08:00 digest automation |
| `auto_reorder_enabled` | boolean | 08:05 auto purchase orders (off by default) |
| `stale_stock_alerts_enabled` | boolean | Monday stale-stock alerts |

## Relationships

```mermaid
erDiagram
    suppliers ||--o{ products : "supplies"
    products ||--o{ stock_movements : "moves"
    products ||--o{ purchase_orders : "ordered in"
    suppliers ||--o{ purchase_orders : "fulfils"
    products ||--o{ notifications : "alerts about"
    stock_movements ||--o{ notifications : "generated from"
```

## Example documents

```json
{
  "sku": "SKU-8F3K2",
  "name": "Wireless Mouse",
  "category": "Electronics",
  "quantity": 42,
  "reorder_point": 10,
  "reorder_point_custom": false,
  "price": 45.00,
  "location": "Aisle 2, Bin 4",
  "supplier_id": "7c9e…",
  "created_at": "2026-12-01T08:00:00+08:00",
  "updated_at": "2026-12-12T09:30:00+08:00"
}
```

```json
{
  "product_id": "…",
  "type": "out",
  "quantity": 5,
  "notes": "Dispatch to: General Assembly | Reference: GA-2026-014",
  "created_at": "2026-12-12T09:30:00+08:00"
}
```

## Design decisions

- **Document model over tables** — inventory data is naturally
  document-shaped (a product with its attributes, a movement ledger), and a
  managed store keeps operations simple on free-tier hosting.
- **Denormalized display names** on purchase orders and notifications —
  historical records remain readable even after products or suppliers are
  edited later.
- **String statuses** (`pending`, `partial`, `received`) instead of codes —
  members read them directly in the UI and exports.
- **Thresholds stored per product when custom** — the workspace default
  applies to most items, with explicit overrides where needed.
