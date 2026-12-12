# Frequently Asked Questions

## Who can use ICS IMS?

ICS members and officers signed in with a verified **OnePass** account.
If you cannot sign in, confirm your OnePass account is active and approved
for the organization, then try again from the ICS IMS login page.

## Do I need a separate ICS IMS password?

No. ICS IMS uses OnePass single sign-on, so there is no second password
to create, reset, or remember — and ICS IMS never sees your password.

## Where is inventory data kept?

Stock records live in the ICS workspace storage and are visible only to
signed-in members. These public guides describe features only; they do not
publish any inventory data.

## Can I use it on my phone?

Yes. ICS IMS is responsive: on mobile you get a bottom tab bar (Home,
Inventory, Add, Analytics, Settings) and the notification/profile controls
stay at the top-right of the header. Camera barcode scanning works on
supported mobile browsers.

## Why was my stock-out refused?

ICS IMS will not let a dispatch exceed the available quantity, so counts
can never go negative. Receive the delivery first (Stock In), or correct
the dispatched quantity.

## What do the low-stock levels mean?

- **Approaching** — at or below 2× the reorder point; plan ahead.
- **Low stock** — at or below the reorder point.
- **Critical** — at or below half the reorder point; restock now.

See [Reports & Analytics](reports-and-analytics) for the full chart.

## Does a purchase order increase available stock?

No. A purchase order records intent to order. Available quantity only
changes when the delivery is recorded through **Stock In**, which keeps
numbers equal to what is physically on hand.

## How do I sign out?

Open your profile menu at the top-right of the header and choose
**Sign Out**. This is recommended on shared or laboratory computers.

## Service status and uptime monitoring

Administrators monitor ICS IMS with UptimeRobot. The monitor should ping
the lightweight **`GET /ping`** endpoint (also available as `/healthz`),
which returns a tiny JSON `{"status": "ok"}` response — no page rendering,
no database work. That keeps the free-tier host awake between real visits
without repeatedly rendering the login or dashboard pages.

## Who do I contact for help?

Reach out to the ICS officers responsible for the inventory workspace, or
use the organization’s usual support channels at Navotas Polytechnic
College. For account sign-in problems, check your OnePass account status
first.
