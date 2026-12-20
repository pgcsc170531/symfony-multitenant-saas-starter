---
title: Sales Report
route: reports/sales_report
permission: reports.view
summary: What was sold in a period, how it was paid, and whether the figures agree.
---

# Sales Report

The report you read at the end of a day, a week or a month.

## The four cards

| Card | Meaning |
|---|---|
| **Grand total** | Value of sales in the period, before returns are taken off. The invoice count sits under it. |
| **Paid** | Part that has been paid: cash, transfer, card or deposit used. The discount given sits under it. |
| **Unpaid** | Part sold on account. It stays the same when the customer later pays — a payment is a repayment, not a change to what was sold. |
| **Returns** | Value of goods returned in the period, and how many return slips that is. |

**Paid + Unpaid = Grand total**, always. If that ever fails, it is a bug, not a reading
mistake.

## The payment mix strip

One chip per payment method used in the period — Cash ₦4,500.00, Transfer ₦2,000.00,
and so on — straight from the payments that were actually recorded. It is how the money
arrived, not what the orders were worth: a sale kept on account has no chip because
nothing arrived.

> On an old import a sale can show a paid amount with no payment row behind it. The mix
> is then smaller than **Paid** by exactly that amount — that is the import's history,
> not a miscount.

> **Deposit used** is a customer paying with money they already had with you. No new
> cash arrives — it moves from their balance to this sale. Do not count it as
> takings.

## What is NOT in this report

Customer **repayments** against old balances. They are money in, but they are not
sales, so they live on [Receive Payment List](help/repayment-list). The footnote under the
mix says so on screen.

## Filters

Outlet, sales person, payment method and a date range with presets (today, last 7
days, last 30, this month, last month). The range you chose is remembered in this
browser.

**Export** downloads exactly what the filters show, with a total row the shop can check
against the cards.

## Using the table

Each row is one sale **or one return**. Order number, customer (and who served them),
how it was paid, the discount, the total, what was paid and what is still owed.

A return carries a **Return** badge, so the Returns total always has a line behind it.

A sale kept on account shows its method (**Debit**) even though no money was received —
that is what the customer owes, not a missing payment row.

## Common mistakes

- Comparing this report's total with the drawer. The drawer only holds **cash**;
  transfers and card slips are separate, and deposit used brings no money at all.
- Forgetting the outlet filter and reading one branch as the whole business.
- Reading **Grand total** as profit. Cost of goods is in
  [Profit & Loss Report](help/pnl-report).

## Related

- [Receive Payment List](help/repayment-list)
- [Sold By Products](help/sold-by-products)
- [Retail Sales](help/retail-sales)
- [Reports](help/reports)
- [Read the numbers](help/read-the-numbers)
