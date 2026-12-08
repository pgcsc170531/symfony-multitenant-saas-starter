---
title: Settings — Outlets
route: setting/outlets, setting/addoutlet, setting/editoutlet
permission: settings.outlets
summary: The branches. Each one has its own stock, sales and receipt details.
---

# Settings — Outlets

An outlet is a branch: a shop, a store, a counter. Stock, sales, staff and reports
are all recorded against an outlet.

## What an outlet carries

| Field | Used on |
|---|---|
| Name, address, telephone | Receipts and invoices |
| Receipt footer | The line printed at the bottom of every slip |
| Branch database | Where that branch's data is written (multi-branch installs) |

## Adding one

1. **Add Outlet** → name and address a customer would recognise.
2. Set the receipt footer — this is your thank-you line and any return policy.
3. Save, then give stock to the outlet in [Inventory](help/inventory).

A new outlet starts empty: no stock, no sales, and nobody assigned to it until you
set it on a user.

## Multi-branch behaviour

- Sales, stock and reports are per outlet.
- A till only sees its own outlet's held bills and stock.
- The super admin can report across all outlets; everyone else sees their own.

## Common mistakes

- Creating a second outlet for the same physical shop ("Shop" and "Shop 2"): sales
  split in two and every report is wrong.
- Renaming an outlet to reflect a new address — old receipts keep the name they were
  printed with, which is correct, but tell staff the name on screen has changed.
- Opening an outlet and assigning nobody to it.

## Related

- [Settings — Users](help/settings-users)
- [Inventory](help/inventory)
- [Multi-outlet playbook](help/run-the-shop)
