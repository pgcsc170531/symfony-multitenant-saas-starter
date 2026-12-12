---
title: Settings — Payment Methods
route: setting/payment_methods, setting/addpaymentmethod, setting/editpaymentmethod
permission: settings.payment_methods
summary: The ways customers can pay, and which ones exist on the till.
---

# Settings — Payment Methods

The list the cashier chooses from when taking payment. Each one is also a bucket in
every report, so the names matter.

## The built-in methods

| Method | Behaves as |
|---|---|
| **Cash** | Money in the drawer. |
| **Transfer** | Money into the bank/account. |
| **POS / Card** | Card terminal. |
| **Debit** | The customer does **not** pay now: the sale goes on their account. |
| **Deposit used** | The customer pays with money already held on their account. |

> Debit and Deposit used look like ordinary methods in the list but behave
> completely differently on the books. Do not delete them, and do not add a second
> "credit" method next to Debit — every report would split.

## Adding a method

Use it for a real channel you use (for example mobile money). Give it a name staff
say out loud. New methods appear on the POS payment list and get their own bucket in
the payment mix.

Two methods cannot share a name: the receipts print the name only, so "Cash" twice
would be indistinguishable. The screen refuses the second one.

## Removing one

A method that a sale, a payment or a ledger row already uses cannot be deleted. The
screen says how many records use it and takes the **Delete** button away — open the
method and set **Status** to *Inactive* instead. An inactive method disappears from
the POS payment list but keeps explaining the payments already recorded with it.

A method nothing has used yet can be deleted, and its row goes with it.

## Common mistakes

- Adding "Credit" alongside Debit — two credit buckets, neither adds up.
- Renaming Cash to something like "Cash (counter)" mid-year: reports keep the old
  name for past sales, so the mix shows both.
- Deleting a method to tidy the dropdown, then finding the payment mix no longer
  reconciles.

## Related

- [Point of Sale](help/pos)
- [Sales Report](help/sales-report)
