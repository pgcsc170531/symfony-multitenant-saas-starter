---
title: Settings — Roles & Permissions
route: setting/roles
permission: settings.roles
summary: What each role may see and do — the permission matrix.
---

# Settings — Roles & Permissions

A role is a named set of permissions. Users get a role; the role decides what the
software lets them do.

## The matrix

Each row is a module; each column is an action (**View**, **Add**, **Edit**,
**Delete**, or a **Special** action such as *Receive Payment* or *Apply Discount*).

Tick what the role needs. The system re-checks the same permission on the server for
every write, so hiding a button is never the only protection.

## Default roles

| Role | Typical use |
|---|---|
| **Super Admin** | Everything, including editing/deleting a completed sale and voiding a receipt. |
| **Admin** | Runs the shop: prices, stock, purchases, settings (except ownership-only actions). |
| **Manager** | Sales, stock take, reports, receiving payments — no role editing. |
| **Staff** | The till only. |
| **Shipper / Delivery** | Online store deliveries. |

## Permissions that deserve thought

| Permission | Give to | Why |
|---|---|---|
| `pos.discount` | Trusted cashiers | Discounts are the easiest way to leak margin. |
| `pos.price_adjust` | Supervisors | Changing a line price is a discount in disguise. |
| `sales.edit` | Nobody by default | Editing a sale rewrites history. |
| `debit.receive_payment` | Whoever handles money | It changes customer balances. |
| `settings.roles` | Super admin only | A role can grant itself anything. |

## Editing roles safely

1. Look at **Users** on the role first — it shows how many people you are changing.
2. Change one module at a time.
3. Ask the affected user to reload; permissions apply on the next page load.

## Deleting a role

- The five built-in roles (Super Admin, Admin, Manager, Staff, Shipper) have no
  **Delete** button: the software itself relies on them.
- A role that still has users on it cannot be deleted either — the screen refuses
  and tells you how many accounts are on it. Move those users to another role
  first, then delete it. Deleting a role that people still use would leave them
  with no permissions at all.
- When you delete an unused role, its ticked permissions go with it.
4. For a destructive permission, remove it rather than trusting people with it.

## Common mistakes

- Giving **Staff** the `receive_payment` permission so they can "help at the
  counter" — now anyone can change balances.
- Creating a role with View but no Add, then wondering why the button is missing.
- Deleting a role that users still have.

## Related

- [Settings — Users](help/settings-users)
- [Point of Sale](help/pos)
