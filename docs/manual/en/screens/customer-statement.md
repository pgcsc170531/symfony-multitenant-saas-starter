---
title: Customer Statement
route: customers/customer_history
permission: customers.history
summary: One customer's whole account — sales, payments and the running balance.
---

# Customer Statement

The full history of one customer's account, and the figure you settle an argument
with.

## What it shows

Three tabs, one account:

| Tab | Contents |
|---|---|
| **Sales** | Every sale on account, with its total and what is still unpaid. |
| **Payments** | Money the customer handed over, with the receipt link. The **Total** here is money received; a deposit used for a sale appears on this tab too, as a negative line, because it explains the balance — but it is not a payment. |
| **Ledger** | The running account: each debit (credit sale or deposit used) and credit (payment) in date order, with a Balance column. |

The header shows the **outstanding balance** — the single number the customer owes
today.

## Printing it

Use the print button on the statement: it produces a dated document showing the
period, the transactions and the closing balance, with the shop's logo. This is
what you hand over when a customer says "I already paid".

> A payment receipt reprints the balance **as it stood on that receipt's date**, not
> today's balance. That is intentional: a reprint must match the slip the customer
> was given.

## Editing or voiding a payment

Only the **super admin** sees the Edit and Delete buttons on a payment row, and only
the super admin can call the endpoint behind them. A manager can read the statement
and issue a receipt but cannot change history.

Deleting a payment is a **soft delete** — the row stays with a timestamp, so the
account can still be explained later.

## Common mistakes

- Giving a customer a fresh receipt instead of a reprint for an old payment — the
  two will show different balances and look like an error.
- Editing a payment amount to "correct" change given at the counter. Correct the
  amount only when the money itself was wrong; a drawer difference is a cash
  problem, not a customer problem.

## Related

- [Customers](help/customers)
- [Receive Payment](help/receive-payment)
- [Repayment List](help/repayment-list)
