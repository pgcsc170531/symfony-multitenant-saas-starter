---
title: Inventory
route: inventory/view, inventory, inventory/view_detail, inventory/searchInventory, inventory/exp_date
permission: inventory.view
summary: Stock on hand per product and outlet — and how to correct it.
---

# Inventory

What you have, where you have it. One row per product per outlet.

## Reading the list

| Column | Meaning |
|---|---|
| Product | Name and code. |
| Outlet | Which branch holds this stock. |
| Quantity | Units on hand. |
| Low stock | Flagged when the quantity falls under the threshold set in the business profile. |
| Expiry | Only when expiry tracking is on. |

**Search** filters by product name or code. **Export** downloads an inventory
workbook: one row per product per outlet with that outlet's quantity, plus a total
line. The workbook ignores the on-screen filter — it is the whole stock list, which
is what the shop needs when it reconciles shelves.

## Expiring stock

When the shop records expiry dates (Products shows an **Expiry Date** field), the
products list also links to **Expiring Soon** (`/inventory/exp_date`).

| Column | Meaning |
|---|---|
| Product Code / Name | What is expiring. |
| Total Quantity | Units on hand across every outlet. |
| Total Cost | Quantity × the product's purchase price. |
| Expiry Date | The date printed on the batch. |
| Days left | Days from today. **Expired · 12** means it passed 12 days ago. |

The window defaults to **within 6 months** and always includes stock that has already
expired. Choose 1, 3, 6 or 12 months, and narrow the list by product code or name.
The four figures at the top (products, units, value at cost, already expired) follow
the filter.

Sell or return expiring stock first — the list is ordered by the nearest expiry date,
because that is the order the shelf should be worked in. If expiry dates are not
tracked, the screen says so and points to Products instead of showing an empty table.

## Correcting stock

Stock changes by itself when you sell, receive a purchase order, take a return or
apply a stock take. Manual adjustment is the exception, not the routine.

Use **Adjust Stock** when:

- goods arrived without paperwork,
- breakage or theft was found,
- a count proved the system wrong by a small amount.

> Every manual adjustment should have a reason you can say out loud next month. If
> you cannot, it is hiding a bigger problem — use
> [Stock Take](help/stock-take) instead.

## Negative stock

A negative quantity means you sold more than the system thought you had. It is not
blocked, because the shop must keep selling. Fix the cause:

1. Check [Product Movement](help/reports) for that product.
2. Look for a purchase order received but not entered, or a return booked twice.
3. If the shelf agrees with the system, adjust; if it does not, do a stock take.

## Duplicate rows

If one product shows two rows for the same outlet, that is a data fault, not
something you created. Report it — the two rows must be merged, or sales and
adjustments will keep splitting between them.

## Common mistakes

- Adjusting stock to match the shelf every day instead of finding out why it
  drifted.
- Adding stock at the wrong outlet: the branch that needs it still shows zero.
- Editing the quantity on a **product** screen and assuming both outlets changed —
  stock is per outlet.

## Related

- [Products](help/products)
- [Stock Take](help/stock-take)
- [Purchase Orders](help/purchase-order)
