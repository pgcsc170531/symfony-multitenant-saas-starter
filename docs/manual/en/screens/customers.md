---
title: Customers
route: customers/view, customers
permission: customers.view
reviewed: 2026-11-29 15:08
summary: The customer register — add a customer, find one, see what they owe.
---

# Customers

Every person or business you sell to on account, plus the walk-in customer used for
cash sales.

## The list

- Search by name, phone or email.
- **Balance** is what the customer owes you. A negative balance means you are
  holding their money.
- **Add**, **Edit** and **Delete** are separate permissions — a cashier may search
  customers without being able to change them.
- **Export** downloads the register as a spreadsheet.

## Adding a customer

1. **Add Customer** → full name (required), email and phone.
2. Save. The customer is created at **zero balance** and can buy on credit
   immediately.

> Deleting a customer who has sales, invoices or ledger entries is refused — the
> history has to stay. Deactivate or rename instead.

## What each customer screen is for

| Screen | Use |
|---|---|
| **Customer History / Statement** | Everything that happened on the account: sales, payments, running balance. This is the screen you print when a customer disputes what they owe. |
| **Report** | Every customer's balance in one list — the full debtors book. |
| **Search** | Find a customer fast at the counter. |

## Credit limits and walk-ins

- **WALK IN CUSTOMER** cannot buy on credit. The POS blocks it; that is deliberate,
  because nobody can chase an anonymous debt.
- Credit is not capped by the software. If a customer should have a limit, that is a
  shop rule — watch the statement.

### The walk-in account

The walk-in row at the top of the list, marked **Walk-in account**, is a real
customer account with a real history — not a placeholder:

- Every anonymous counter sale is filed on it, so **History** shows all of them,
  with the same sales, ledger and payments tabs as any other customer.
- The receipt for such a sale carries the name **Walk-in Customer**.
- It can never take a credit sale, and it cannot be deleted (the till needs it as
  its starting point).
- The shop chooses which account that is in **Settings → Business Profile →
  walk-in customer**. Rename it if you prefer "Counter sale"; the till labels it
  *Walk-in customer* on screen either way.

## Common mistakes

- Creating a second record for a customer who already exists (search first — two
  records means two balances).
- Taking a payment against the wrong customer. There is no undo; the receipt has to
  be edited or voided by the super admin.
- Deleting a customer to "clear" a balance. It does not clear anything, and the
  system refuses it.

## Who can do what

| Action | Permission |
|---|---|
| See the register | `customers.view` |
| Add a customer | `customers.add` |
| Edit a customer | `customers.edit` |
| Delete a customer | `customers.delete` |
| Open a statement | `customers.statement` |

## Related

- [Customer Statement](help/customer-statement)
- [Receive Payment](help/receive-payment)
- [Repayment List](help/repayment-list)
