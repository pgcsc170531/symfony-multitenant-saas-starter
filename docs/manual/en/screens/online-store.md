---
title: Online Store (Store Admin)
route: shopadmin, shopadmin/access_requests, shopadmin/customers
permission: shop_orders
summary: The console for the customer-facing shop — orders, payments, shipping, access requests.
---

# Online Store

The back office of the shop website. Only present when the online store is enabled in
the business profile.

## The sections

| Section | What you do there |
|---|---|
| **Orders** | See new orders, confirm them, hold them, cancel them. |
| **Payments** | Confirm or decline the money customers say they sent. |
| **Deposits** | Confirm or decline payments a customer sent towards their credit balance; confirming writes the ledger credit. |
| **Shipping** | Assign a shipper, mark shipped and delivered. |
| **Access Requests** | People asking to create an account on your shop — approve or reject. |
| **Customers** | Who can shop with you, their price mode and access. |

## How an online order becomes a sale

```
Customer orders  →  you Confirm  →  sale is written at the shop outlet
                 →  Payment confirmed  →  money recorded
                 →  Shipped / Delivered  →  order complete
```

Nothing is stock or money until you confirm. That is the single most important rule
on this screen.

## Customer access

- A shop customer signs up; you approve the request.
- You can switch a customer between **retail** and **wholesale** pricing, or remove
  access.
- Removing access does not delete their orders.

## Common mistakes

- Confirming an order you cannot fulfil — refunds and apologies follow.
- Approving every access request without checking: spam accounts make the order list
  useless.
- Leaving orders unconfirmed for a day. Customers assume the shop is closed.

## Related

- [Online Store — Orders](help/online-store-orders)
- [Online Store — Payments](help/online-store-payments)
- [Online Store — Shipping](help/online-store-shipping)
