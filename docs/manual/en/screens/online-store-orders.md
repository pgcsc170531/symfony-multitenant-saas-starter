---
title: Online Store — Orders
route: shopadmin/orders, shopadmin/order_detail
permission: shop_orders
summary: Orders placed on the customer-facing shop, from new to delivered.
---

# Online Store — Orders

Orders customers placed on the shop website. They arrive here, not in the POS: an
online order is a request until you accept it.

> This section only exists when the online store is enabled in the business profile.

## The order states

| State | Meaning | Next step |
|---|---|---|
| **New / pending** | Placed, not yet looked at. | Confirm, or hold if stock is short. |
| **Confirmed** | You accepted it. | Prepare and hand to shipping. |
| **Ready / available only** | Part of the order could be met. | Tell the customer what is missing. |
| **Shipped** | Handed to the shipper. | Mark delivered when it arrives. |
| **Delivered / picked up** | Complete. | Nothing. |
| **Cancelled** | Not happening. | Stock is not touched. |

## Working an order

1. Open **Orders** and read the customer, items, delivery fee and payment proof.
2. **Confirm** when the stock exists — the sale is written into the shop's sales at
   the outlet set in the business profile.
3. Hand over to **Shipping** and assign the shipper.
4. **Mark shipped**, then **Mark delivered** when the customer has it.

## Payments

Online payments land in **Payments** for confirmation. Confirm only when the money is
actually visible in your account or the proof sent is genuine — a confirmed payment
is recorded as money received.

## Common mistakes

- Treating "order placed" as a sale: until you confirm it, no stock has moved.
- Confirming stock you do not have — the customer is then owed an apology and a
  refund.
- Shipping without marking shipped: the customer never gets their tracking state, and
  the delivery report has gaps.

## Related

- [Online Store — Shipping](help/online-store-shipping)
- [Online Store — Payments](help/online-store-payments)
- [Deliver an order](help/deliver-an-order)
