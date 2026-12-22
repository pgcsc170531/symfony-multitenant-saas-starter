---
title: Online store (customer storefront)
route: shop, shop/home, shop/login, shop/order, shop/unavailable
summary: What your customers see when the Online Store is switched on — browsing stock, ordering for pickup or delivery, and sending a payment proof.
---

# Online store (customer storefront)

When **Online Store** is switched on in *Business Profile*, your customers get
a shop page of their own. It shows what is actually in stock at your online
outlet, lets them order for pickup or delivery, and lets them send you a payment
proof for a bank transfer.

The storefront is a separate door from your back office: a customer who signs in
there **cannot** see your sales, your customers or your settings.

## Switching it on

Open **Business Profile → Online Store**:

| Field | What it does |
|---|---|
| **Enable online store** | Shows the storefront at `/shop`. Off: the page says the store is closed. |
| **Online outlet** | Which outlet fulfils online orders — the stock shown is that outlet's stock. Empty: the first active outlet. |
| **Delivery fee** | Added to a **delivery** order. |
| **Free delivery above** | A delivery whose goods subtotal reaches this figure has no delivery fee. 0 turns the rule off. |
| **Low stock threshold** | At or below this quantity a product shows "Only a few left". |
| **Checkout stock policy** | **Block** refuses an order that asks for more than the stock; **allow** takes the order and marks the line for you to review. |
| **Show product images** | Off: a cart placeholder is shown instead of photos. |
| **Landing page** | What the base address of your shop shows: the storefront, the customer login, or your own login. |
| **Customer price** | Retail, or wholesale when a product has a wholesale price (a single customer can be set to wholesale in the shop admin). |
| **Payment guidelines** | The WhatsApp number and bank details shown to a customer paying by transfer. |
| **Welcome title / message** | The heading and sentence on the customer login page. Default: your business name. |

## How a customer gets in

There are no open sign-ups. A customer asks for access, you activate the
request and hand over the PIN:

1. The customer opens `/shop`, presses **Login**, types their phone number and
   is told the number is not set up yet — then sends the request with their name.
2. You open **Online Store → Access requests**, link the request to an existing
   customer (or let it create one), and press **Activate**. A four-digit PIN is
   shown once — pass it to the customer.
3. The customer signs in with that PIN and is asked to choose their own before
   continuing.

Five wrong PINs for the same number in ten minutes block further tries for ten
minutes. **Disable** access on a customer to stop them signing in; their history
stays.

## Ordering

- The catalogue shows the online outlet's stock. A product with no stock is
  listed as **Out of Stock** and cannot be added to the cart.
- **Pickup** needs nothing more; **Delivery** asks for an address and a city.
- **Bank transfer** shows your bank details and marks the order *pending
  confirmation*; **Pay on pickup/delivery** marks it *unpaid*.
- After **Place order** the customer lands on the order page, which tracks the
  order and (for a transfer) carries the **Send payment proof on WhatsApp**
  button and an upload box (JPG, PNG or WEBP, up to 2 MB).

## What the shop sees

The order arrives in **Online Store → Orders** with its items, its customer and
its fulfilment. **Payments** holds the transfer proofs to confirm or decline;
**Shipping** assigns a shipper and marks the order shipped or delivered. The
customer can follow every step on their order page and gets a bell notification
when it moves.

Nothing is written to your POS **sales** or **stock** until you confirm the
order in the shop admin — an order is a request, not a sale.

## Related

- [Online Store (store admin)](help/online-store)
- [Online Store — Orders](help/online-store-orders)
- [Online Store — Payments](help/online-store-payments)
- [Online Store — Shipping](help/online-store-shipping)
- [Business profile](help/settings-business-profile)
