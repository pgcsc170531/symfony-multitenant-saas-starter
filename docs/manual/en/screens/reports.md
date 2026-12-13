---
title: Reports
route: reports, reports/sold_by_products, reports/daily_stock, reports/product_movement, reports/multi_branch_sales, reports/retail_sales
permission: reports.view
summary: The reporting menu — what sold, what moved, what stock you should have.
---

# Reports

The reporting menu groups the operational reports. The money report is
[Sales Report](help/sales-report); these answer different questions.

| Report | Question it answers |
|---|---|
| **Sold by Products** | Which products sold, in what quantity, at what value. Shows **Opening** and **Closing** stock, **Qty sold**, **Returned Qty** and the **Final Qty** net of returns — so the total on this report matches the Sales Report after returns. |
| **Daily Stock** | What the stock level was on a given day, per outlet. |
| **Product Movement** | Every movement of a product: sold, received, returned, adjusted. Use it when stock does not match the shelf. |
| **Product Report (Purchases)** | What was bought, from which supplier, at what cost. |
| **Return Report** | Goods that came back, and why. |
| **Multi-Branch** | Sales per branch side by side, with opening and closing stock. A branch whose database cannot be reached is named, not silently shown as zero. |
| **Daily Report** | The end-of-day summary, printable and exportable. |

## How they behave

- Every report takes a date range with presets.
- Where a report offers **Export**, it downloads the rows you are looking at.
- Empty results state the range they searched — "no records" with no dates is
  almost always the wrong range, not a missing sale.

## Multi-Branch in detail

Pick **All Branches** or one branch, a start date and an end date, then **Get
Report**. The screen answers in three parts:

1. **Total sales · units sold · branches reporting** — the headline for the period.
2. **Branches** — one line per branch: opening stock, closing stock, units sold and
   sales value. A branch with no sales reads **0**, not a blank. A branch whose
   database cannot be reached is marked *(Unavailable)* and named in the warning
   above the table.
3. **Product detail** — one line per product per branch: opening, closing, sold
   quantity, price and total, with the grand total at the foot.

*Opening* is the stock at the end of the day before the period; *closing* is the
stock at the end of the last day. Both are worked backwards from today's stock, so
they include sales, purchases and returns made after that date.

## Reading stock reports honestly

| Symptom | Likely cause |
|---|---|
| Stock lower than the shelf | Unrecorded sale, a return not booked in, or a stock take not applied. |
| Stock higher than the shelf | Goods received but not entered, or a sale deleted after the goods left. |
| One product with two stock rows | Duplicate inventory rows for the same product/outlet — a data issue to fix, not a counting issue. |

[Product Movement](help/reports) is the report that settles these: it lists every
transaction behind the current figure.

## Common mistakes

- Reporting on "All Outlets" when you meant one branch.
- Using a report to change data — reports only read.
- Comparing a sales report for a period with a stock report for a different period.

## Related

- [Sales Report](help/sales-report)
- [Daily Report](help/daily-report)
- [Profit & Loss](help/profit-and-loss)
