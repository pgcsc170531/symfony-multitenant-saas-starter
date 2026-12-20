---
title: Unpaid Sales (Legacy Debit List)
route: debit/view, debit/repayment_today, debit/make_payment
permission: debit.view
summary: The old per-invoice list of unpaid sales. Kept for history — pay from Receive Payment.
---

# Unpaid Sales (legacy list)

Before the ledger, a repayment was always attached to **one invoice**. This screen
still lists the sales that carry an unpaid balance, and it is how you find *which
sale* a customer's debt came from.

## What it shows

| Column | Meaning |
|---|---|
| Sale ID | The invoice. |
| Date / outlet / customer | Who bought what, where. |
| Grand total | What the sale was worth. |
| Unpaid amount | What is still owed **on that invoice**. |

The rows are sales with a remaining balance — a customer with three unpaid invoices
appears three times.

## Paying today

Do **not** pay per invoice. Use [Receive Payment](help/receive-payment): it records the
money against the **customer**, not the invoice, and that is what the balance,
the statement and the repayment list all read.

> The per-invoice payment form still exists for old links, but it splits the same debt
> across two records. If a customer insists on paying "that invoice", record it in
> Receive Payment and write the invoice number in the note.

## When to use this screen

- "Which sale is this balance from?"
- "How old is this debt?"
- Checking that a settlement actually cleared the right account.

## Common mistakes

- Paying an invoice directly and then paying the customer balance too — the customer
  is credited twice.
- Reading the list total as money owed: one customer with three invoices is counted
  three times. The **customer balance** is the money owed.

## Related

- [Receive Payment](help/receive-payment)
- [Receive Payment List](help/repayment-list)
- [Customer Statement](help/customer-statement)
