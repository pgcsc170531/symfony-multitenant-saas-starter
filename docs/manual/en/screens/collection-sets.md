---
title: Collection Sets
route: products/sets
permission: collection_sale.manage
summary: Sell several products together as one set at the till (only when enabled).
---

# Collection Sets

A **set** is a fixed group of products sold as one line — a hamper, a starter pack,
a bundle. It appears on the POS as a single tile so the cashier does not have to
remember what goes in it.

> This screen only exists when **Collection Sale** is switched on in the business
> profile. Off, the menu entry is not there at all.

## Building a set

1. **Define a set** → give it a name and a price.
2. Add the member products and the quantity of each.
3. Save. The POS shows the set as one tile.

## Selling a set

At the till the cashier taps the set tile; the members come into the cart as their
own lines, tagged with the set, so stock leaves the right products and the receipt
still shows what was actually sold.

## What a set does not do

- It does not change stock on its own — the member products carry the stock.
- It does not lock the member prices: the set price is what the customer pays.
- It does not create a new product record.

## Common mistakes

- Editing a member product's price expecting the set price to follow. It does not;
  change the set price.
- Deleting a member product while the set still references it. Remove it from the
  set first.
- Building a set whose members are out of stock — it will sell and push stock
  negative.

## Related

- [Products](help/products)
- [Point of Sale](help/pos)
