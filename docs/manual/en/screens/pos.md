---
title: Point of Sale
route: pos
permission: pos.use
summary: Selling at the counter — add items, take payment, hold a bill, print the receipt.
---

# Point of Sale (POS)

This is the till. Everything you sell from the counter starts here, and nothing
you do on this screen reaches the books until you press **Payment → Submit** (or
**Hold** to park the bill).

## Before you start

- The right **outlet** must be selected. If the screen shows *Choose Outlet*, pick
  the branch you are standing in — stock and sales are recorded against it.
- If the network is down the till keeps working offline (see *Working offline*
  below); sales are queued on the device and sent up when the connection returns.

## Adding items

1. Scan the barcode, or type a name/code in **Search Product by Name OR Code**.
2. Tap the product tile to put one in the cart. Tap again for another.
3. Change the quantity with **−** / **+**, or type directly in the quantity box.
4. Remove a line with the **✕** on its row.

> A product with **Qty: 0** on the tile is out of stock. It can still be sold if
> your shop allows it, but the stock figure will go negative — tell the manager.

## Prices and discount

- **Per Item** on a cart row is the selling price. Changing it adjusts that line.
- **Dis. Amt./%** at the bottom takes an amount, or a percentage if you type
  `5%`. Discount needs the *Apply Discount* permission.
- Selling **below the purchase price** is refused. If a price really is wrong,
  the product must be fixed in **Products**, not forced at the till.
- The same rule applies to the whole cart: a discount can take out profit, but it
  can never take the sale below what the goods cost. The till refuses the figure
  and tells you the largest discount that sale allows.

## Choosing the customer

The **Customer** field sits at the top of the cart. Click it and the name that
was there clears itself, so you can type a name or number straight away; the list
narrows as you type and tapping the row bills that customer. Leaving the field
without choosing puts the previous name back, and the **×** on the right goes
back to a walk-in.

The till **opens on Walk-in customer** and returns to it after every completed
sale. That is deliberate: most counter sales go to a face, not to a file, and a
name left in the field from the previous sale is how a bill ends up on the wrong
person's account. Change it whenever you like — by picking a customer or with
**Add Customer** — and the next sale starts from walk-in again.

Leave it on **Walk in customer** for a cash sale. Pick a customer when:

- the sale goes on their account (**Debit**), or
- they are paying from a deposit they already have with you.

**Add Customer** next to the field creates a new customer without leaving the
till — the new name is selected for this sale straight away.

If the customer is a **Linked business** (a business linked to yours through
Settings → Branches), the sale is a supply sale: completing it creates a purchase
order in the buyer's Purchase Orders. The buyer receives the stock and chooses
when receiving it whether to pay now or settle later from their supplier ledger.

> **Walk-in sales are still filed.** Every anonymous sale is recorded against the
> shop's walk-in account, so it appears in **Customers → History** like any other
> account, and the receipt carries the name.

**Credit needs an account.** Debit is not offered while the field says *Walk-in
customer*, and asking for it is refused with an explanation. A credit sale is a
promise to pay later, so it can only go to a customer you can chase: pick the
customer, or add them first, then take the sale on **Debit**.

## Taking payment

Press **Payment**. The dialog shows the total payable, any available deposit and
the payment methods your shop has enabled.

| Method | What happens |
|---|---|
| **Cash** | Type the money received; change is shown. |
| **Transfer** | Record the amount that landed in the bank/account. |
| **POS / Card** | Record the card amount. |
| **Debit** | The customer does **not** pay now — the whole sale goes on their account, the dialog shows **On credit** and the button reads **Complete credit sale**. A deposit the customer already holds is applied automatically first. |
| **Deposit used** | Pay from the customer's existing balance. Nothing new arrives; the balance goes down. |

**Taking a deposit before a debit sale.** With **Debit** chosen and no deposit on
the account, **Take a deposit first** saves the basket, opens **Receive Payment**
with the customer chosen and the credit amount filled in. Record the payment,
print its receipt, then press **Proceed to complete sale** — the till comes back
with the basket restored, the dialog open on Debit and the deposit already
applied; the **On credit** line shows only what remains owed.

> **Watch the deposit field.** If *Use Deposit* already holds the full amount, the
> sale is being paid entirely from the customer's balance. Paying cash on top of
> that overpays the bill and the **Submit** button stays disabled. Clear the
> deposit field if the customer is paying cash.

Submit sends the sale once — the button locks while it is saving. Then you get the
receipt screen.

## Holding a bill (Save to Opened Bills)

Press **Hold** to park a cart: a customer went back for something, or a table is
still eating.

1. Choose the customer (walk-in is fine), give a **Bill Number** (the software
   suggests one), add a description if it helps.
2. **Submit** → the hold slip opens.

A held bill is **not a sale**: no stock leaves, nothing is owed on the books.
Bring it back with **Opened Hold** in the top bar → tap the bill → the cart
returns exactly as it was. Completing it as a sale closes the hold for good.

The window lists every bill held **at this till** the moment it opens — it does not
wait for the network, so it still shows the list on a slow link or the offline page.
**Search Opened Bills** filters it by bill number, customer name or phone.

Held bills are per outlet: a cashier at one branch cannot pull another branch's
held bill into their till.

## The receipt

After a sale you land on the receipt screen:

| Button | Use |
|---|---|
| **Print Small Receipt** | 80 mm slip for the customer. |
| **Print A4** | Full-page invoice, when a customer needs one. |
| **Share** | Sends the receipt to the customer's phone. |
| **Back to Point of Sales** | Next customer. |

A cash/transfer/card sale prints as a **Payment Receipt**; a credit sale prints as
a **Sale Invoice**; a held bill prints as an **Order Bill**. Same layout, three
different documents — check the title before you hand it over.

**Cash deposit slip.** The ledger lists (Repayment list, Deposit today) open
`/pos/deposit?id=<order>` for a sale. It prints the order's **last payment**
(method, date, amount), the customer's **account balance** as frozen on that
sale, and a sign-and-stamp line — the paper a customer signs when they pay part
of a credit balance. It is the same sale, the same figures; it does not take a
new payment (use **Receive Payment** for that).

## Working offline

If the internet drops, the top bar shows **Offline POS** and sales are stored on
the till.

- The sale is still printed and given to the customer.
- It is sent to the server automatically when the connection returns.
- The pill turns emerald **NOT SYNCED** with a count while the queue uploads.
- **Credit, deposits, gift cards and opened bills need the server**, so they are
  refused offline with a sentence that says why — take cash, transfer or card.
- Stock and today's figures may be out of date on the till until it syncs.

See [Selling offline (till queue and devices)](help/pos-offline) for the queue,
the imports, the conflicts and the device list.

## Common mistakes

- **Sale on the wrong outlet** — the stock and the sales report will disagree with
  the shop's own count. Check the outlet before the first item.
- **Using Debit when the customer paid** — the money never reaches the drawer and
  the customer keeps a balance they do not have. Use Cash/Transfer/Card.
- **Paying cash while a deposit is applied** — see the note above; the bill is
  overpaid.
- **Holding a bill and telling the customer it is paid** — a hold is not a sale.
- **Editing a price instead of a quantity** — a low price on a line is how margin
  disappears; the change is recorded against your name.

## When something goes wrong

Every refusal says what happened, whether the sale was saved, and what to do next.
Read it before pressing the button again — a second Submit on a sale that is only
slow creates a duplicate.

| Message | What it means |
|---|---|
| **Saved on this till** | The line was down, so the sale is held on the device: the receipt is printed and the sale uploads itself when the connection returns. Check [Pending Sync](help/pos-offline) if you are unsure. |
| **The server could not be reached… nothing was saved** | The till could not talk to the shop's server *and* could not hold the sale on the device (queue switched off, or the browser blocked it). Do not hand over the goods twice; wait for the connection, then press Payment again. |
| **Your session has expired** | You have been signed out. Sign in again and repeat the sale — nothing was saved. |
| **Your account is not allowed to do this** | A permission is missing (discount, price change, hold). Ask an administrator. |
| **The server could not complete the action** | The server met an error. Nothing was saved. Retry once; if it repeats, tell support the time it happened. |

## Who can do what

| Action | Permission |
|---|---|
| Use the till | `pos.use` |
| Apply a discount | `pos.discount` |
| Change a line price | `pos.price_adjust` |
| Hold a bill | `pos.hold` |
| Edit or delete a completed sale | Super admin only (on the Sales list) |

## Related

- [Cashier — day at the till](help/cashier-day-at-the-till)
- [Selling offline (till queue and devices)](help/pos-offline)
- Receive Payment (taking money against a customer's balance)
- Returns (goods coming back)
- Sales Report (checking the day's takings)
