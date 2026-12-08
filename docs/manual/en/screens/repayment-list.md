---
title: Repayment List
route: debit/deposit_today, debit/repayment_list
permission: debit.deposit_list
summary: Every payment received against customer balances — today's, or any range.
---

# Repayment List

The money customers paid against their balances. It is the record behind the
"Repayments" figure on the dashboard and the sales report footnote.

## Reading it

| Column | Meaning |
|---|---|
| Date / time | When the money was recorded. |
| Customer | Who paid. |
| Description | The note typed when the payment was taken, or **Payment received** when none was given. |
| Method | Cash, transfer, card… |
| Received by | The staff member who took it. |
| Amount | How much. |
| Receipt | Opens the printable receipt for that payment (from the customer's statement). |

The **total** at the bottom is the repayment money for the period — this is *not*
sales money, which is why it is reported separately from the Sales Report.

## Filters

- Today (default) or a date range.
- The range is remembered in this browser, so returning to the screen shows the
  last thing you looked at.

## Editing or voiding

Only the **super admin** sees Edit and Delete here, and only the super admin can
call the endpoints behind them. Delete is a **soft delete**: the row remains,
marked, for the audit trail.

> Void a payment when it was recorded by mistake. Do not "correct" it by recording a
> second negative payment — that leaves two wrong rows instead of one.

## Common mistakes

- Reading this list as "sales". A repayment settles an **old** balance; the sale it
  belongs to was recorded when the customer bought.
- Expecting a deposit used at the till to appear here. Paying *with* a deposit moves
  money inside the customer's account — it is not a repayment.

## Related

- [Receive Payment](help/receive-payment)
- [Customer Statement](help/customer-statement)
- [Sales Report](help/sales-report)
