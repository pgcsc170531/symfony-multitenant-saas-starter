---
title: Stock transfers
route: stock_transfers
permission: stock.transfer.view
summary: Move stock between a head office and its branches — sender dispatches, receiver confirms.
---

# Stock transfers

A **transfer** moves goods between a head office and its own branches (branch
links). It is not a sale and not a purchase. Independent businesses use POS
supply instead, not transfers:

- no sale is recorded at either business,
- no purchase order, supplier ledger or customer ledger is created,
- the line value is shown for valuation only (`quantity × unit cost`).

Stock leaves the sender when it is **dispatched** and enters the receiver only
when the receiver **confirms** it.

## Creating a transfer

Press **New transfer** and choose:

| Field | Meaning |
|---|---|
| Linked business | The head office or branch that will receive the goods. |
| Outlet | The outlet the stock leaves from. |
| Note | Optional reference for the people handling the goods. |
| Products | One line per product: product, quantity sent and unit cost. The cost defaults to the product's purchase price and can be changed. |

**Save draft** stores the transfer. It moves no stock until it is dispatched.

## Dispatch and receipt

1. **Dispatch** (sender) takes the quantities out of the chosen outlet and writes
   the movement log. Dispatch is refused if the outlet does not have enough
   stock. The status becomes *Dispatched*.
2. The receiving business pulls the transfer on its next scheduled check
   (`branch:pull`). It appears in their list as an **Incoming** transfer waiting
   for receipt.
3. **Confirm receipt** (receiver) chooses the receiving outlet and the quantity
   received on each line. Entering less than the quantity sent records a
   **shortage**; the received quantity is what enters stock.
4. The sender's next status check (`branch:poll-status`) marks the transfer
   *Received*.

A dispatched transfer that has not been received can be **cancelled** by the
sender: the sent quantities return to the sender's outlet and the receiver sees
the cancellation on its next pull. A received transfer cannot be cancelled.

## Related

- [Branches and supply links](help/branches)
- [Inventory](help/inventory)
- [Product movement](help/product-movement)
