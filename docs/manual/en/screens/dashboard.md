---
title: Dashboard
route: dashboard, dashboard/out_of_stock, dashboard/low_stock, dashboard/expiring_soon, dashboard/top_performing
permission: dashboard.view
summary: The first screen after login — today at a glance, and what needs attention.
---

# Dashboard

What is happening today, and what is about to go wrong. Nothing on this screen
changes the books; it only reads.

## The top cards

| Card | Meaning |
|---|---|
| **Today's Sales** | Value of sales recorded today, all outlets you can see. |
| **Today Purchases (Stock-In)** | Stock received/bought today. |
| **Expenses** | Money spent today. |
| **Repayments / Cash Flow** | Money customers paid against their balance today. |
| **Returns** | Goods returned today. |
| **Supplier payable** | What you still owe suppliers, and the last payment made. |

The money figures start masked (••••••). One **Show value / Hide value** button
next to the *Dashboard* title reveals or hides **every** figure on the page at
once — so the dashboard can be left open on a shop counter without showing
takings to customers, and one press puts it back before you read it.

Whether they start masked or showing is a business decision: *Settings → Business
Profile → Hide dashboard figures on load*. The button always works either way.

On a phone the four daily cards become four **tabs** — tap a tab to see that card.
That keeps the top of the screen short and leaves the stock warnings reachable
without scrolling past four cards.

> Big numbers are per **outlet**. A manager sees their own outlet; the super admin
> sees all of them.

## The lists underneath

| List | What to do with it |
|---|---|
| **Out of Stock** | Reorder now. A cashier cannot sell what is not there. |
| **Low Stock Warning** | Reorder this week. The threshold is set in the business profile. |
| **Expiring Soon** | Only when expiry tracking is on: sell or return these first. |
| **Top Performing Items** | What actually makes the money — keep it in stock. |
| **Logged In Today** | Who is on shift, and when they signed in. |

## Notifications

The bell in the menu bar lists everything the system raised: low stock, an online
order waiting, a payment to confirm, a sale edited. Press it to read, or
**View all** for the full list. An admin also gets a summary popup on the first
login of the day.

When another business requests a **supply link** with you, a banner at the top of
the dashboard and an entry in that popup say so. Click either one to open
*Settings → Branches* and accept or reject the request.

When a linked business sells goods to you from their POS, the dashboard shows a
**Supply received** banner with a **Receive purchase** button. It opens the
purchase order's receive screen, where you add the stock and choose whether to
pay the supplier now or settle later.

## Common mistakes

- Reading **Today's Sales** as profit. It is turnover; cost of goods is on
  **Profit & Loss**.
- Assuming an empty chart means no data — the figures are masked until you press
  **Show value**.
- Ignoring **Low Stock** until the shelf is empty.

## Who can do what

| Action | Permission |
|---|---|
| Open the dashboard | `dashboard.view` |
| See gross margin | `dashboard.gross_margin` |

## Related

- [Sales Report](help/sales-report)
- [Daily Report](help/daily-report)
- [Read the numbers](help/read-the-numbers)

## The subscription notice

If the platform has issued an invoice for your subscription, this screen opens with a
coloured card at the top: the invoice number, the amount and the due date, with a
**Review and pay** button that opens *Subscription & billing*. It turns red once the
date has passed.

**Turn on alerts** lets your browser show the same message as a notification on the
phone — one a day per invoice, and only after you press the button. The card disappears
as soon as the invoice is settled.

## The group band (head office)

When this business is the **head office of a group of companies**, the dashboard
carries one more card — and a standalone business never sees it:

| What it shows | What it means |
|---|---|
| **N branches** | How many businesses sit under this head office. A branch is a business of its own: its own database, users and stock — not an outlet |
| **Next group invoice** | The invoice number, the amount still owed and the due date (or how long it is overdue). One invoice covers the head office **and** every branch under it |
| **Paid** / **Not paid** | Whether this period is settled. *Paid* means nothing is open and the period still runs |
| **Billing and plan** | Opens *Subscription & billing*, where the group invoice is paid |

If nothing has been invoiced yet the line says so and shows when the current
period ends — nothing is owed in that case.

The band is read from the platform's records only; it never changes your own
books. Attaching or removing a branch is an operator action on the console, not
something a shop does itself (see [Branches and supply links](help/branches)).
