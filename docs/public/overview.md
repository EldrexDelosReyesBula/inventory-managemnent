# Stockroom Overview

**Stockroom** is the inventory workspace of the Integrated Computer Society (ICS)
at Navotas Polytechnic College. It helps officers and members track products,
receive and issue stock, watch low-stock alerts, and prepare restock orders —
from a desktop, tablet, or phone.

## Who this documentation is for

These public guides are written for **organization members and the public**.
They only cover how to use Stockroom. Internal development, deployment, and
system-administration material is intentionally not published here.

## What you can do

- **Dashboard** — see total products and units, low-stock alerts, critical
  restocks, today's received stock, suppliers, and recent activity at a glance.
- **Products** — register items with a SKU, category, quantity, reorder point,
  location, and supplier. Print barcode labels from the product list.
- **Stock in / stock out** — record deliveries received and items dispatched.
  Every movement is logged so history stays auditable.
- **Barcode scanning** — scan a label with a device camera, or type / paste a
  SKU, or use a handheld scanner.
- **Low-stock alerts** — products at or below their reorder point are flagged,
  with earlier warnings so restocking is never a surprise.
- **Purchase orders** — create a restock order for a supplier; the ordered
  stock only counts once a delivery is recorded through Stock In.
- **Suppliers** — keep vendor contacts in one place.
- **Reports & Analytics** — monthly stock-in/out charts, category share, and
  stock-health indicators.
- **Notifications** — the bell in the top-right header summarises alerts, and
  your profile menu (also top-right) shows your verified OnePass identity.

## How a typical request flows

```mermaid
flowchart LR
    Member["Member / officer"] --> SignIn["Sign in with OnePass"]
    SignIn --> Workspace["Stockroom workspace"]
    Workspace --> Dashboard["Dashboard & alerts"]
    Workspace --> Ledger["Stock movements"]
    Ledger --> Reports["Reports & analytics"]
```

## Access and privacy

- Stockroom uses **OnePass** single sign-on. You never make a separate
  Stockroom password — your verified campus identity is used only to sign you
  in.
- Inventory data belongs to the ICS workspace and is only visible to signed-in
  members.
- Signing out ends your session on this device.

## Start here

1. Read [Getting Started](getting-started) to sign in and find your way around.
2. Read [Using Inventory](using-inventory) for day-to-day stock work.
3. Read [Reports & Analytics](reports-and-analytics) to interpret the numbers.
