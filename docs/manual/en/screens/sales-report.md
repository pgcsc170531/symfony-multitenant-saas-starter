---
title: Sales Report
route: reports/sales_report
permission: reports.view
summary: What was sold in a period, how it was paid, and whether the figures agree.
---

# Sales Report

The report you read at the end of a day, a week or a month.

## The five cards

| Card | Meaning |
|---|---|
| **Total** | Value of sales in the period (before returns are taken off). |
| **Discount** | Discount given away. |
| **Returns** | Value of goods returned in the period. |
| **Sold on credit** | Part of those sales that went on account. It stays the same when the customer later pays — a payment is a repayment, not a change to what was sold. |
| **Paid (settled)** | Part that has been paid: cash, transfer, card or deposit. |

**Paid + Sold on credit = Total**, always. If that ever fails, it is a bug, not a reading
mistake.

## The payment mix strip

Cash · Transfer · POS · Deposit used · Other. Together they equal **Paid**.

The badge on the right says whether the mix agrees with the sales total. It should
always read *Reconciles with sales*.

> **Deposit used** is a customer paying with money they already had with you. No new
> cash arrives — it moves from their balance to this sale. Do not count it as
> takings.

## What is NOT in this report

Customer **repayments** against old balances. They are money in, but they are not
sales, so they live on [Repayment List](help/repayment-list). The footnote under the
mix says so on screen.

## Filters

Outlet, sales person, payment method and a date range with presets (today, last 7
days, last 30, this month, last month). The range you chose is remembered in this
browser.

**Export to Excel** downloads exactly what the filters show.

## Using the table

Each row is one sale **or one return**, with its receipt link. A return shows negative
figures and links to the return slip, so the Returns total always has a line behind it.

A sale sold on account shows its method (**Debit**) even though no money was received —
that is what the customer owes, not a missing payment row.

The super admin also gets **Edit** and **Delete** here, with the same rules as the Sales List.

## Common mistakes

- Comparing this report's total with the drawer. The drawer only holds **cash**;
  transfers and card slips are separate, and deposit used brings no money at all.
- Forgetting the outlet filter and reading one branch as the whole business.
- Reading **Total** as profit. Cost of goods is in
  [Profit & Loss](help/profit-and-loss).

## Related

- [Repayment List](help/repayment-list)
- [Reports](help/reports)
- [Read the numbers](help/read-the-numbers)
