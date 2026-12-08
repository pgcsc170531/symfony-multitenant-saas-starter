---
title: Return Order
route: returnorder/create_return, returnorder, returnorder/confirmation, returnorder/return_report
permission: return_order.view
summary: Goods coming back in — refund, exchange, and what happens to the stock.
---

# Return Order

A customer brings something back. A return is its own document; it never edits or
deletes the original sale.

## Creating a return

1. **Create Return** → find the original sale (invoice number, customer or barcode).
2. Choose the items and the **quantity** coming back — part returns are normal.
3. Mark each item **Good** (goes back into stock) or **Not good** (damaged, not
   resellable).
4. Choose how the customer is refunded:

| Refund to | Effect |
|---|---|
| **Cash / method** | Money leaves the drawer; the customer's account is untouched. |
| **Customer account** | The balance falls (or goes into credit). No cash leaves. |

5. Confirm, then print the return slip.

The **Remark** you type is saved on the return and printed on the slip — use it for
"wrong size", "damaged in transit", or the customer's name if it was a walk-in.

## What the return does to the books

- Sales go **down** by the return value.
- Stock goes **up** for goods marked *Good*; not for *Not good*.
- The customer's balance follows whichever refund you chose.

## Return slip vs payment receipt

The return slip says **Return**. Do not hand a customer a payment receipt for a
return — the figures look similar and it is how double refunds happen.

## Rules worth knowing

- You cannot return more than was sold on that invoice.
- A return needs a real sale behind it. Goods bought before the software existed are
  handled with a stock adjustment, not a return.
- Returns are reported separately in [Reports](help/reports) — they do not silently
  reduce a day's sales in the till, they show as their own lines.

## Common mistakes

- Deleting or editing the original sale instead of making a return. That erases the
  evidence and the stock movement.
- Marking damaged goods as *Good*: they go back on the shelf and get sold again.
- Refunding cash for something that was bought on credit. Refund to the account
  instead, or the customer is paid money they never gave you.

## Related

- [Sales List](help/sales-list)
- [Inventory](help/inventory)
- [Point of Sale](help/pos)
