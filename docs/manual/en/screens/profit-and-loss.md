---
title: Profit & Loss
route: pnl/pnl_graph_view, pnl, pnl/pnl_report
permission: pnl.view
summary: Sales minus cost of goods minus expenses — what the business actually kept.
---

# Profit & Loss

The report owners read. It answers the only question the sales report cannot: **did
we make money?**

## The shape of it

```
Sales                      (what customers paid for)
- Returns                  (goods that came back, and their cost)
- Cost of goods sold       (what those items cost you)
= Gross profit             (called "Margin" on screen)
- Expenses                 (rent, wages, fuel, ...)
= Net profit
```

Every line is on the screen: **Grand total · Cost total · Tax · Margin · Expenses · Net profit**.
A return appears as its own row with negative figures, so the month's sales and
margin both come down by the goods that came back.

## Reading the figures

| Figure | Meaning | Typical mistake |
|---|---|---|
| **Sales** | Turnover for the period, returns already taken off. | Confusing it with cash in the drawer. |
| **Cost of goods** | The purchase price of what was sold — not what you bought this month. | Using purchase invoices as the cost. |
| **Gross profit** | Trading margin. | Comparing across months with different mixes and blaming the software. |
| **Expenses** | Running costs recorded on the Expenses screen. | Missing expenses make profit look better than it is. |
| **Net profit** | The bottom line. | Spending it before stock is replaced. |

## The graph view

The graph shows the same numbers over time. Use it for trends (are margins drifting
down?) and the table for exact figures and exports.

## What can make it lie

- Sales below cost — the system blocks prices below purchase price, but stale
  purchase prices are still possible.
- Stock adjustments written off with no note: they land in the cost of goods.
- Stock never counted: the cost figure drifts and nobody notices until year end.
- Expenses recorded late, or not at all.

## Common mistakes

- Treating **net profit** as money in the bank: stock bought but not sold is cash
  that left, and it is not an expense yet.
- Running P&L on one outlet when the shop is multi-branch, then comparing to a
  whole-business bank balance.

## Who can do what

| Action | Permission |
|---|---|
| View P&L | `pnl.view` |
| See gross margin on the dashboard | `dashboard.gross_margin` |

## Related

- [Sales Report](help/sales-report)
- [Expenses](help/expenses)
- [Read the numbers](help/read-the-numbers)
