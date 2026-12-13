---
title: Product Movement
route: reports/product_movement
reviewed: 2026-12-13 02:10
summary: What came in, what went out, and what that leaves on the shelf.
---

# Product Movement

The stock question this report answers is not "what did we sell" but **what moved**:
what came in through purchases, what left through the till, and what is left on the
shelf after both.

## Reading the screen

Four figures across the top:

| Figure | What it means |
|---|---|
| **Sale out** | Units sold in the period (the count under it is how many sale lines). |
| **Stock in** | Units received in the period, with the **current quantity** on the shelf beside it. |
| **Sale amount** | What those sales were worth, with the **cost amount** of the same goods under it. |
| **Gross profit** | Sale amount − cost amount, with the margin percentage. |

Under them, **By product** is the summary: one row per product with stock in, sale out,
the net change, the sales value and the margin. A negative **Net** means you sold more
of that product than you received in the period — usually because the stock was
already on the shelf, not because anything is wrong.

Below that, **Sale out** and **Stock in** are two tabs. The selected table takes the whole
width, keeps its headings in place while you scroll it, and carries its own totals at the
bottom. Sale out lists every sold line with its cost, its sale value and its margin.

On a phone the same three tabs (**By product**, **Sale out**, **Stock in**) are the only
way through the report, because three tables will never fit on one small screen.

## Filtering

- **Product** — type a code or pick a product from the list. This is the code printed
  on the packet, so a barcode scanner works here.
- **Customer** — one customer's purchases only. *All customers* includes walk-in sales,
  which is what you want when checking a stock discrepancy.
- **Start / End date** — the whole of both days are included. The quick range buttons
  (Today, Last 7 days, Last 30 days, This month, Last month) fill both fields and run
  the report in one click.
- The period the report is showing is always printed under the title, so a screenshot
  cannot be mistaken for a different week.

## Exporting and printing

**Export** downloads the part you are looking at as a spreadsheet — the by-product
summary, the sale lines, or the stock-in lines. The workbook opens with your business
name and the period, and the money columns are real numbers, so you can add them up in
Excel. The export always carries **more** columns than the screen: cost per line is
there, which the screen leaves out to stay readable.

**Print** prints the page as it stands, without the filters and buttons.

## What this report does not include

- **Returns.** A customer return is recorded as its own order type, and its lines are
  not part of "sale out". Read the return report beside this one when a product looks
  short.
- **Transfers between outlets.** The Stock screens own those.

## Common mistakes

- Reading **Net** as "profit". Net is a *quantity*; profit is the margin column.
- Comparing a period's stock in with the current quantity on the shelf and expecting
  them to match. The shelf figure is what exists **now**, whatever the period was.
- Filtering by customer to check stock. Sales to one customer are not the stock
  movement; leave the customer on *All customers*.

## Related

- [Daily Stock](help/daily-stock)
- [Customers](help/customers)
