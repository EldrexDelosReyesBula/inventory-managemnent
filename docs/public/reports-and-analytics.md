# Reports & Analytics

Analytics summarise the same movement history you record day to day — no
separate data entry.

## Dashboard cards

| Card | What it means |
| --- | --- |
| Total Products | Number of registered items, with total units on hand underneath |
| Low Stock Alerts | Items at or below their reorder point |
| Critical Restocks | Items at or below half their reorder point |
| Approaching Reorder | Items within 2× their reorder point (early warning) |
| Stock In Today | Units received today |
| Suppliers | Active vendor contacts |

## Last 7 days & recent activity

The dashboard activity chart compares **stock received vs. dispatched per
day** for the last week as diverging bars — received above the axis,
dispatched below it — on a log scale so one bulk receive doesn't flatten
ordinary days. Hover any bar for the exact In, Out, and Net figures. The
activity feed lists the newest movements
with a signed quantity (`+` received, `−` dispatched). Use it to spot
unusual spikes — for example a large dispatch during an event day.

## Period switcher: daily, weekly, monthly, yearly

The stock movement chart can be viewed by **period** using the tabs above it:

- **Daily** — the last 30 days, one point per day, so activity on a specific
  day is visible on its own instead of being folded into the month.
- **Weekly** — the last 12 weeks (Monday–Sunday), one point per week.
- **Monthly** (default) — the current calendar year, one point per month.
- **Yearly** — one point per calendar year.

The movement chart is a **line chart with markers** for Stock In and Stock
Out; quiet periods sit on the baseline instead of disappearing, and hovering
a point shows exact In, Out, and Net units. Use the **Linear/Log toggle**:
Log compresses a single bulk receive so ordinary movements stay readable
alongside it. Switching periods also updates the Stock In / Stock Out KPI
totals to match the selected window.

## Reports page KPIs

- **Stock In / Stock Out this year** — total throughput for the calendar year.
- **Stock Health %** — the share of products above their reorder point.
  A falling percentage means more of the catalogue is drifting toward
  restock territory.
- **Needs Restock** — the live count of products at or below reorder point.
- **Monthly chart** — stock in/out by month for the current year.
- **Category distribution** — horizontal bars sorted largest-first showing
  the share of products per category and the units behind it, useful when
  planning purchases for a project (e.g. accessories vs. hardware).

## How restock levels are decided

```mermaid
flowchart TD
    Q["Product quantity"] --> C{"qty ≤ ½ × reorder point?"}
    C -- Yes --> Critical["Critical — restock now"]
    C -- No --> L{"qty ≤ reorder point?"}
    L -- Yes --> Low["Low stock"]
    L -- No --> A{"qty ≤ 2 × reorder point?"}
    A -- Yes --> Approaching["Approaching — plan a reorder"]
    A -- No --> Healthy["Healthy"]
```

The workspace default reorder point can be adjusted in **Settings**;
individual products may carry their own custom reorder point.

## Reading the numbers responsibly

- Analytics reflect **recorded movements only**. If a delivery or dispatch
  was not recorded, the charts cannot know about it.
- Quantities are units, not money — use the product list prices elsewhere
  for valuation questions.
- Check stock health before major events so critical items can be ordered
  ahead of time.
