---
title: Online store (customer storefront)
route: shop, shop/home, shop/login, shop/order, shop/product, shop/my_orders, shop/unavailable
summary: What your customers see when the Online Store is switched on — browsing stock, opening a product, ordering for pickup or delivery, and sending a payment proof.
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
| **Show product images** | Off: a cart placeholder is shown instead of photos. **On by default.** |
| **Instant customer accounts** | On: a new customer is active the moment they type their name and can order at once. Off: requests wait for you (see below). **On by default.** |
| **Show prices to visitors** | Off: visitors see the catalogue and prices appear once they sign in. |
| **Storefront discount (%)** | Taken off every price on the online store and on the order it writes. 0 = none, 90 is the maximum. |
| **Landing page** | What the base address of your shop shows: the storefront, the
customer login, or your own login. |
| **Customer price** | Retail, or wholesale when a product has a wholesale price (a single customer can be set to wholesale in the shop admin). |
| **Payment guidelines** | The WhatsApp number and bank details shown to a customer paying by transfer. |
| **Welcome title / message** | The heading and sentence on the customer login page. Default: your business name. |

## How a customer gets in

**Instant accounts (default).** One screen, two fields:

1. The customer presses **Sign in or create account**, types their phone number
   and continues.
2. A **new** number asks for their name only. The account is active at once, a
   four-digit **PIN is shown once** for their other devices, and they land on
   the shop already signed in.
3. A **known** number asks for its PIN.

**Remember me** is ticked by default: the device stays signed in, so a returning
customer only types the PIN (their phone is already filled in). Changing or
resetting a PIN quietly signs every remembered device out.

**Manual approval.** Switch *Instant customer accounts* off in Business Profile
when you want to vet people yourself:

1. The customer sends a request with their name and phone.
2. You open **Online Store → Access requests**, link the request to an existing
   customer (or let it create one), and press **Activate**. The PIN is shown once
   — pass it to the customer.
3. The customer signs in with that PIN and is offered a PIN of their own; they
   can put that off with **Not now** and still order.

Five wrong PINs for the same phone in ten minutes block further tries for ten
minutes. **Disable** access on a customer to stop them signing in; their history
stays.

## Install it as an app

A customer on a phone can keep the shop on the home screen: the storefront
carries its own web-app manifest (`/shop/manifest.webmanifest`, named after the
business, coloured with its accent, scoped to `/shop`) and a service worker
(`/shop/sw.js`).

- Visitors who can install see a small **Install the shop app** card above the
  catalogue — **Install** opens the browser's own prompt, and the card stays
  quiet for seven days after **Dismiss**. On an iPhone the card explains
  *Share → Add to Home Screen* instead.
- Opened from the home screen the shop runs without a browser chrome. With no
  connection the worker shows a short *You are offline* page instead of a
  browser error.

## Live order updates and notifications

- The order page **updates itself** — it asks the server every few seconds (and
  immediately when the customer comes back to the screen), so *Payment
  confirmed → Ready for pickup → Picked up* ticks over without a reload.
- If the customer allowed notifications (the **Enable notifications** strip at
  the top of the shop asks once), each stage change is drawn in the phone's own
  notification bar; tapping it opens that order.
- The bell in the header keeps its unread count fresh the same way.

## Ordering

- The catalogue shows the online outlet's stock as compact cards: photo, name,
  price and a **+** button that adds the product straight to the cart. Tapping the
  photo or the name opens the **product page** — large picture, the price and
  stock, a quantity stepper and **Add to cart**, with "more like this" from the
  same category underneath.
- The **search field** stays at the top of the page while you scroll, so a
  product can be found by name or code from anywhere in the list. The categories
  sit in the panel above it as a slider: swipe them, tap the edge arrow, or use
  the chevron to open the whole list at once.
- The **cart** is a slide-over: the cart button beside the search (or the bar at
  the bottom of a phone) opens it over the page. It shows one line per item
  (name, quantity, line total, remove), scrolls inside its own panel, and holds
  the fulfilment, payment and **Place order** controls at the bottom. A quantity
  cannot go above the stock on the shelf, and the availability wording stays
  quiet — "Only a few left" appears only near the threshold.
- **Pickup** needs nothing more; **Delivery** asks for an address and a city.
- **Pay on pickup/delivery** is the first choice and marks the order *unpaid*;
  **Bank transfer** shows your bank details and marks it *pending
  confirmation*.
- After **Place order** the customer lands on the order page: the reference, a
  coloured status pill (amber = waiting, emerald = settled, red = cancelled), the
  track from *Order placed* to *Picked up* (a vertical track on a phone so no
  label is cut off), the lines and the totals. For a
  transfer it also carries the **Send payment proof on WhatsApp** button and an
  upload box (JPG, PNG or WEBP, up to 2 MB). **My Orders** lists every order the
  customer has placed with the same status pill.

## Credit balance and payments

**My account** (`/shop/account`, reachable from the account menu and from the
balance on the storefront home) is where a customer who buys on credit sees
their position and pays it down.

- The dark card on top is the **balance**: *You owe this amount*, *Credit the
  shop holds for you* or *You are fully settled*. It is the same figure the till
  shows — carried balances, orders on credit and ledger entries alike.
- The payment form opens **first**, so there is one action on the page: pick a
  tab to look at something else and the balance card grows a single **Pay now**
  button that brings the form back.
- Two tabs keep it short on a phone:
  - **Payments** — every payment the customer has sent and what you did with it.
  - **Statement** — the account movements: goods on credit (+), payments
    received (−).
- The payment form asks for the amount (pre-filled with the balance), *bank
  transfer* (your bank details are shown) or *cash at the shop*, and an optional
  note.
- Sending a payment **does not move the balance**. It queues a request, and the
  shop confirms the money arrived on **Online Store → Deposits** — that writes
  the credit into the customer ledger through the same funnel as the till's
  *Receive payment*, produces a receipt number (`RCP…`) and tells the customer.
  A payment that never arrived is simply declined.

### Statement of account

**Search by date range** on the Statement tab opens `/shop/statement`: the
customer's own journal, oldest first, with the balance after every line — so it
is plain what each payment took off what was owed.

| Column | What it holds |
|--------|---------------|
| **Date** | When the movement was posted |
| **Description** | *Goods on credit*, *Payment received · Bank transfer · RCP000154* |
| **Debit** | Added to the account |
| **Credit** | Paid off the account |
| **Balance** | What was left after that line — the account's running balance, never re-started by the filter |

- **From / To** narrow the list to a period (either end may be left empty).
  The first row is the **opening balance** — everything before *From* — and the
  last is the **closing balance**, with the period's debit and credit totals.
  A period with nothing in it says so.
- **Download statement** saves the same rows as a `.csv` file (the range in
  force is included), which opens in Excel or Sheets. **Print** gives a paper
  copy with the storefront chrome left off.
- The figures come from the same journal as the back-office statement
  (Customers → statement), so the two can never disagree.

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
