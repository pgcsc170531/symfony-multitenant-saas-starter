---
title: Receive Payment
route: debit/receive_payment
permission: debit.receive_payment
summary: Take money against a customer's outstanding balance and print the receipt.
---

# Receive Payment

One form, one job: a customer hands you money against what they owe.

> This is **not** the till. A normal sale goes through the POS. This screen only
> settles an existing balance.

## Step by step

1. **Search** the customer by name or phone and pick them.
2. The screen shows the **outstanding balance** before this payment.
3. Type the **amount paid** — part payments are allowed.
4. Choose the **payment method** — Cash, Transfer or POS. *Debit* is a credit
   sale, not money, so it is never offered for a deposit.
5. Add a note if it helps later ("paid at the counter, counted by Aisha").
6. **Submit**.

A receipt opens showing:

- customer name and the amount paid **now**,
- the **balance still owed** after this payment,
- the receipt number (`RCP` and six digits), date and time, who received it, and
  the method.

Give the customer the receipt. It reprints exactly the same figures later — the
balance printed is the one recorded at that moment, never today's.

## What the balance means

| Balance | Meaning |
|---|---|
| Positive | The customer owes you that much. |
| Zero | Account settled. |
| Negative | You are holding their money — it will pay their next purchase. |

## Overpaying

Paying more than the balance is allowed: the account goes into credit and the
customer's next purchase can use the **deposit**. The receipt labels the balance
"Deposit — credit in your favour" so the shop sees it as money they hold for the
customer, not a debt.

## Common mistakes

- Recording a payment that was never received — it hides a missing sale and makes
  the day's cash wrong.
- Using the POS to record a repayment. That creates a sale of nothing; use this
  screen.
- Editing a receipt to fix a typo in the *note* — fine. Editing the **amount**
  changes the customer's balance; only do it when the money really was different.

## Who can do what

| Action | Permission |
|---|---|
| Receive a payment | `debit.receive_payment` |
| Edit a receipt | **Super admin only** |
| Reverse a receipt | **Super admin only** |
| Put a reversed receipt back | **Super admin only** |

Reversing does not delete anything: the entry stays in the ledger marked as
reversed, it stops counting in the balance, and the slip prints `Reversed` on it.
Putting it back restores the money **and** writes the restoration (date and who
did it) next to the original note. Both moves are visible on the receipt.

## Related

- [Receive Payment List](help/repayment-list)
- [Customer Statement](help/customer-statement)
- [Customers](help/customers)
