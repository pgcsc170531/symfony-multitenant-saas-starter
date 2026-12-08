---
title: Opened Bills (Held Carts)
route: sales/opened_bill
permission: sales.opened_bill
reviewed: 2026-11-29 15:08
summary: Bills that were put on hold — not sales, nothing owed, nothing off stock.
---

# Opened Bills

Carts saved for later with **Hold** on the POS. A held bill is **not a sale**.

## What a hold is not

- It does not reduce stock.
- It does not appear in sales, in the sales report or in the customer's balance.
- It is not paid, even if a deposit is shown on it.

The moment it matters is when you complete it as a sale.

## Using this screen

| Action | Result |
|---|---|
| Open a bill | Returns to the POS with the cart restored exactly as it was. |
| Complete it | Take payment as usual — the hold closes itself. |
| Delete | Removes a stale hold. It never touches stock or money. |

Held bills are per outlet: a till at one branch cannot pull another branch's held
bill into its counter, but the head office can see all of them.

## When to hold, and when not to

| Situation | Do this |
|---|---|
| Customer went back for something | **Hold** |
| Customer wants a bill to think about it | **Hold**, print the hold slip |
| Customer has paid and will collect later | **Sell it now**, then hold the goods physically — a hold is not a receipt |
| Table still eating (restaurant) | **Hold** |

## Common mistakes

- Handing the hold slip to a customer as proof of payment. The slip says *Order
  Bill*, not *Payment Receipt*.
- Leaving holds open for weeks — they clutter the list and the prices may have
  changed. Complete or delete them.
- Holding while the till is offline: the software refuses, because held bills live
  on the server. Finish the sale instead, or write it on paper.

## Related

- [Point of Sale](help/pos)
- [Sales List](help/sales-list)
