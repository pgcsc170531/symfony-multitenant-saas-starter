---
title: Purchase Orders
route: purchase_order/po_view, purchase_order, purchase_order/create_purchase_order, purchase_order/editpo, purchase_order/viewpo, purchase_order/receivepo
permission: purchase_order.view
summary: Ordering stock from a supplier, receiving it, and settling what you owe.
---

# Purchase Orders

Buying stock properly: the order, the delivery, and the payment to the supplier are
three separate facts, and the software keeps them apart.

## The life of a purchase order

| Stage | What happens | Stock moves? |
|---|---|---|
| **Created** | You list what you are ordering and from whom. | No |
| **Received** | The goods arrived; you confirm the quantities that actually came. | **Yes** — stock goes up |
| **Settled** | You paid the supplier. | No |

An order can be received and settled the same day, or received now and settled next
week — the supplier ledger keeps what you owe.

## Creating one

1. **Create Purchase Order** → choose the supplier (add them first in
   [Suppliers](help/suppliers)).
2. Add products, quantities and the **purchase cost** you agreed.
3. Save. Nothing has moved yet.

## Receiving

1. Open the order → **Receive**.
2. Enter the quantity that actually arrived — it can be less than ordered.
3. Confirm.

Stock increases at the outlet you receive into, and the supplier ledger shows the
invoice you now owe.

> Receive what arrived, not what you hoped for. A short delivery is normal; entering
> it as complete quietly creates phantom stock.

## Settling (paying the supplier)

From the order or from [Suppliers](help/suppliers): enter the amount paid, the date
the money left the shop and the method. Part payments are fine — the ledger keeps
the balance.

## Supplies from a linked business

When a business you are linked with sells to you from their POS, the sale arrives
here automatically as a purchase order marked **Supplied by** the linked
business's name. Receive it like any other order: the stock goes up and the supplier ledger records
the payable. On the receive screen you choose **Paid in full** if you settled the
supplier now, or **Not paid - settle later** to keep it on the supplier ledger —
the supplier's original sale does not force either choice.

## Returning to a supplier

**Create Purchase Order Return** does the reverse: goods go back, stock goes down,
and what you owe the supplier falls. It needs the return permission.

## Editing and deleting

- Edit only before the goods arrive.
- Delete removes an order that was created by mistake.
- A **received** order cannot simply be deleted — return the goods instead, or the
  stock figure will lie.

## Common mistakes

- Marking an order received before the goods land, to "get it out of the way".
- Settling a supplier without a date — the payment lands on the wrong day and the
  cash figures drift.
- Ordering the same delivery twice because the first one was not saved.

## Related

- [Suppliers](help/suppliers)
- [Inventory](help/inventory)
- [Reports](help/reports)
