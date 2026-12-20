---
title: Receive Payment List
route: debit/deposit_today, debit/repayment_list
permission: debit.deposit_list
summary: Every payment received against customer balances — today's, or any range.
---

# Receive Payment List

The money customers paid against their balances. It is the record behind the
"Repayments" figure on the dashboard and the sales report footnote.

## Reading it

| Column | Meaning |
|---|---|
| Date / time | When the money was recorded. |
| Customer | Who paid. |
| Description | The receipt number (`RCP000123`) and the note typed when the payment was taken. |
| Method | Cash, transfer, card… |
| Received by | The staff member who took it. |
| Amount | How much. |
| Print | Opens the printable receipt for that payment. |

The **total** at the bottom is the repayment money for the period — this is *not*
sales money, which is why it is reported separately from the Sales Report.

## Filters

- Today (default) or a date range.
- The filters sit in the address bar, so a bookmark or a link you send to the
  accountant opens exactly the same range.

## Editing or voiding

Only the **super admin** sees the Delete button here, and only the super admin can
call the endpoints behind it. Delete is a **soft delete**: the row stays in the
ledger, marked as reversed, and stops counting in the customer's balance. A
reversed receipt can be put back — the restoration is written on the same row, so
the receipt shows both moves.

> Reverse a payment when it was recorded by mistake. Do not "correct" it by
> recording a second negative payment — that leaves two wrong rows instead of one.

## Common mistakes

- Reading this list as "sales". A repayment settles an **old** balance; the sale it
  belongs to was recorded when the customer bought.
- Expecting a deposit used at the till to appear here. Paying *with* a deposit moves
  money inside the customer's account — it is not a repayment.

## Related

- [Receive Payment](help/receive-payment)
- [Customer Statement](help/customer-statement)
- [Sales Report](help/sales-report)
