---
title: Edit sale and audit
route: pos/edit_sale, pos/sale_edits, sales/sale_edits_list, pos/updatesale
permission: sales.edit
summary: The owner can correct a completed sale, and every correction is recorded in the sale edit audit.
---

# Edit sale and audit

A completed sale can be corrected by the **owner** only. The screen opens from
the receipt's **Edit Sale** button (`/pos/edit_sale?id=<sale>`). The change is
not erased — every edit writes a row in **Sale Edit Audit**.

## Correcting a sale

1. Open the sale receipt and press **Edit Sale**.
2. Change quantities with **− / +** or type in the quantity box. Remove a line
   with **×**. Add a product with the **Add product** search.
3. Read **Balance impact** before saving:

| Figure | Meaning |
|---|---|
| Old total | What the sale was worth before the edit |
| Already paid | Money already recorded against the sale |
| New total | The edited total (the sale's original discount is kept) |
| Difference | New total minus old total |

4. Choose how a paid sale's difference is settled:

| Difference | Choice | Result |
|---|---|---|
| Higher | **Collect the difference now at the counter** | Records a payment in the chosen method and keeps the sale fully paid |
| Higher | **Add the difference to the customer's balance** | The sale becomes partly unpaid; collect it later with Receive Payment |
| Lower | **Keep it as a customer credit** | The paid amount stays as tendered |
| Lower | **Refund the difference in cash** | The amount recorded as paid is reduced to the new total |

An unpaid (credit) sale needs no choice: the customer's outstanding balance
simply moves by the difference between the old and new totals.

5. Press **Save changes**. The receipt reopens with the new figures.

## Sale Edit Audit

**Sales → Sale Edit Audit** (`/pos/sale_edits`) lists every edit, newest first:
the sale, customer, outlet, who edited it, the old and new totals, the
difference, and a **View** block showing the items before and after the edit
plus how the difference was settled.

> Stock is corrected with the sale: the old lines are put back on the shelf and
> the edited lines are taken out again, in the same transaction.

## Who can do what

| Action | Permission |
|---|---|
| Edit a sale and open the audit | Super admin (role 1) |

## Related

- [Point of Sale](help/pos)
- [Today's Sales](help/sales-list)
- Receive Payment (money against a customer's balance)
