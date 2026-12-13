---
title: Retail Sales
route: reports/retail_sales
permission: reports.view
reviewed: 2026-12-13 01:40
summary: What sold at retail price in a period, by product and category.
---

# Retail Sales

What left the shop at **retail** price in the period, product by product, biggest value
first.

## What it shows

| Column | Meaning |
|---|---|
| **Product** | The product and its code. |
| **Category** | Its category, so you can read the mix at a glance. |
| **Qty** | Units sold in the period. |
| **Price** | The product's retail price today. |
| **Total amount** | Quantity × retail price. |

The three figures above the table are the period's total value, the total quantity and
how many products sold.

## Why this report can be empty

It counts only lines the shop marks as **retail lines** (the product's line category).
An install that sells everything through one category has nothing to separate, so the
report is empty **by design** — it is not broken. The stock side of the same question is
on [Sold By Products](help/sold-by-products).

## Filters

**Start / End date**, with the usual presets. A branch operator sees their own outlet's
sales.

## Exporting

**Export** downloads the table with a total row — quantity and value — with the business
name and the period at the top.

## Common mistakes

- Comparing the total here with the Sales Report: that one is every sale, this one is
  retail lines priced at the *current* retail price.
- Reading the value as money received. Some of these were sold on account, and some were
  paid with a deposit.

## Related

- [Sold By Products](help/sold-by-products)
- [Sales Report](help/sales-report)
