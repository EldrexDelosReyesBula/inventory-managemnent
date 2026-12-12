# Using Inventory

This guide covers the daily work: products, receiving and issuing stock,
scanning, alerts, purchase orders, and suppliers.

## The stock lifecycle

```mermaid
flowchart TD
    Add["Add product with SKU"] --> Receive["Receive stock (stock in)"]
    Receive --> Available["Available quantity increases"]
    Available --> Issue["Issue stock (stock out)"]
    Issue --> Check{"At or below reorder point?"}
    Check -- Yes --> Alert["Low-stock alert"]
    Alert --> Order["Create purchase order"]
    Order --> Receive
    Check -- No --> Available
```

## Products

- **Add product** asks for a name, SKU, category, quantity, reorder point,
  location (aisle/bin), and supplier. The SKU identifies the item everywhere —
  in search, on labels, and when scanning.
- A generated SKU preview is offered when you register a new item; you may
  also use your own code.
- From the product list you can search by name or SKU, filter by category,
  edit details, and print a barcode label.
- **Categories are managed under Inventory → Management**: add a category
  there (with an optional default warehouse location and reorder point) and it
  appears in the Add/Edit Product dropdowns. A category's default reorder
  point applies to its products unless a product sets a custom one; deleting
  is refused while products still use the category, and renaming a category
  renames it on all its products at once.

A printed label shows the product name, its SKU barcode, and the SKU in text:

```text
+------------------------------+
| Wireless Mouse               |
| ||||||  || ||| | |||| |||    |
| SKU-8F3K2                    |
+------------------------------+
```

## Receiving stock (Stock In)

1. Open **Receive stock** (Operations, or “Receive stock” on the Dashboard).
2. Scan the label with your camera, use a handheld scanner, or type the SKU.
3. Enter the quantity received and confirm. The available quantity increases
   and the receipt is recorded in the movement history.

## Issuing stock (Stock Out)

1. Open **Issue stock** and identify the product the same way.
2. Enter the quantity dispatched. ICS IMS **refuses a dispatch larger than
   the available quantity**, so balances cannot go negative.
3. Add dispatch details (destination, reference, notes) when relevant — they
   are kept with the movement record for accountability.

Every movement is recorded in the same shape, for example:

```json
{
  "product": "Wireless Mouse",
  "sku": "SKU-8F3K2",
  "type": "out",
  "quantity": 5,
  "note": "Issued for the general assembly",
  "recorded_at": "2026-12-12T09:30:00+08:00"
}
```

## Low-stock levels

Each product has a **reorder point**. ICS IMS warns in three tiers:

| Level | Meaning |
| --- | --- |
| Approaching | Quantity is at or below **2×** the reorder point — plan a reorder |
| Low stock | Quantity is at or below the reorder point |
| Critical | Quantity is at or below **half** the reorder point — restock now |

These appear on the Dashboard (“Restock Attention”), in the notification bell,
and under **Inventory → Low stock**.

## Purchase orders

When an item needs restocking, create a **purchase order** for its supplier
with the quantity you intend to order. Ordered stock is **not** counted as
available until the delivery arrives and you record it through Stock In —
so the numbers always reflect what is physically on hand.

## Suppliers

Keep each vendor’s contact details (and what they supply) under **Suppliers**.
Products point to a supplier so restock actions and contact details are one
tap away, including a supplier email composer from the Suppliers page.

## Tips

- Prefer scanning over typing when possible — it avoids SKU typos.
- If a dispatch is refused for insufficient stock, receive a delivery first
  or correct the quantity; never work around the balance.
- Review **Recent activity** on the Dashboard after a busy day to confirm
  every movement was recorded.
