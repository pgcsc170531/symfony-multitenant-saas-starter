---
title: Sold By Products
route: reports/sold_by_products
permission: reports.view
reviewed: 2026-12-13 01:40
summary: What each product sold in a period, what came back, and what that leaves on the shelf.
---

# Sold By Products

The bridge between sales and stock. For every product that moved in the period: what
was on the shelf when it started, what sold, what came back, and what was left.

## The four figures

| Figure | Meaning |
|---|---|
| **Qty sold** | Units sold in the period, and how many products that is out of the list. |
| **Returns** | Units returned, with the net (**Balance**) under it. |
| **Total amount** | The net quantity at the product's retail price. |
| **Grand total** | The value of the invoices in the same period, and how many there were. |

## The table

| Column | Meaning |
|---|---|
| **Opening** | What the shelf held when the period began. |
| **Qty sold** | Units sold in the period. |
| **Return** | Units that came back. |
| **Balance** | Sold − returned: what actually left the shop. |
| **Closing** | What the shelf held at the end of the period. |
| **Unit price** | The product's retail price today. |
| **Total amount** | Balance × unit price. |

Biggest movers first. A product with a **Not sold** badge is one you asked to see even
though nothing of it moved.

### Why Opening and Closing can differ from Inventory

They are a **reverse walk**: today's stock, plus what has sold since, minus what was
received since, minus what came back. That is the shop's own definition of "what was on
the shelf that evening" — and it is why **Closing** is not simply today's quantity when
the period ends before today.

> If the shop never records purchases against a product, the walk has less to go on and
> the closing figure drifts towards today's stock. Enter received quantities on the
> purchase orders and the report becomes exact.

## Filters

- **Outlet** — all outlets or one; a branch operator only sees their own.
- **Paid by** — one salesperson's sales only.
- **Start / End date** — the whole of both days.
- **Include products that did not sell** — widens the list to everything in stock. This is
  how you find the shelf-warmers; leave it off to see only what moved.

## Exporting

**Export** downloads the same table as a spreadsheet, with a total row. Money columns are
real numbers.

## Common mistakes

- Reading **Total amount** as profit. It is the retail *value* of the goods that left;
  what they cost you is on [Profit & Loss](help/pnl-report).
- Filtering by one salesperson and expecting the stock figures to match: the sales are
  filtered, the shelf is not.
- Expecting **Closing** to equal the Inventory screen when the period is an old one.

## Related

- [Product Movement](help/product-movement) — the same question, transaction by transaction.
- [Retail Sales](help/retail-sales)
- [Daily Stock](help/daily-stock)
