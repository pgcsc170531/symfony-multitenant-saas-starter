---
title: Sales List
route: sales/list_sales, sales
permission: sales.view
summary: Every sale recorded, with its receipt, edit and delete controls.
---

# Sales List

The register of everything sold, filtered by date, outlet, staff and payment
method.

## The list

| Column | Meaning |
|---|---|
| Sale ID | Click through to the receipt. |
| Date / time | When the sale was made. |
| Customer | Walk-in or named customer. |
| Payment | How it was paid (cash, transfer, card, debit, deposit used). |
| Total | What the customer paid or owes. |
| Staff | Who rang it up. |

**Print** opens the receipt again. **Edit** and **Delete** appear only for the
**super admin** — a sale is a financial record, not a draft.

## The summary cards

They answer **two different questions**, which is why they do not add up to the same
number.

| Group | Cards | Scope |
|---|---|---|
| **Money received today** | Collected today · Cash · POS Amount · Transfer Bank · Repayments received | Payments **recorded today**, whatever sale they settle |
| **Sales recorded today** | Total Amount · Discount · Debit (unpaid) · Total Return · Total Margin | Rows of **orders dated today** |

Real example: a customer settles a 2,600 balance today on an invoice from last month.
Today's **Total** shows only today's sales, while **Cash** shows that 2,600 — and
**Repayments received** names it, because it is money against an older balance. Both
figures are right; they describe different things.

| Card | Meaning |
|---|---|
| **Collected today** | Cash + Transfer + POS actually received today, **minus refunds paid out**. That is what the drawer should hold. |
| **Sold on credit** | Value of *today's* sales that went on account. It does not fall when the customer later pays — the payment is a repayment, and the customer's balance is where the debt lives. |
| **Deposit used** | A customer's existing balance paying for a sale. No new money, so it is not in Collected. |
| **Repayments received** | Money taken against older balances today. Already inside Cash/Transfer/POS — shown so you can see how much of today's cash was old debt. |
| **Total Return** | Value of returns today (money paid back out). |
| **Total Margin** | Sales − cost of goods, same definition as Profit & Loss. Only shown to roles with the margin permission. |

## Filters

Date range (with presets: today, last 7 days, this month…), outlet, sales person
and payment method. The last set you used is remembered in this browser.

**Export To Excel** downloads today's sales with the outlet and search filters
currently on screen, with a total line. It only ever contains the outlet the
export is for.

## Editing a sale

Editing goes back into the POS with that cart loaded. Change the items, then save.

- Stock is adjusted correctly in both directions — the old lines come back, the new
  ones go out.
- Payments already taken are kept unless you change them, and the customer's
  balance follows.
- Every edit is written to the **sale edits** log with who changed what, so an
  altered sale always has an audit trail.

> Editing a sale is for genuine mistakes found the same day. A customer bringing
> goods back is a **Return Order**, not an edit.

## Deleting a sale

Super admin only. The sale, its items and its payments are removed and stock is
restored. Use it for test entries and genuine mistakes — never to "fix" a return or
to make a day's figures look better.

## Opened bills

Held carts are not sales and never appear here. They live in
[Opened Bills](help/opened-bills).

## Related

- [Opened Bills](help/opened-bills)
- [Sales Report](help/sales-report)
- [Return Order](help/return-order)
