---
title: Platform console
route: landlord/login, landlord/dashboard
roles: 99
summary: Salepoint's own console — the operator sign-in and the figures the overview shows. Not part of any business's back office.
---

# Platform console

The platform console is **Salepoint's own tool**, not part of a business's back
office. It answers on the platform host only (`app.salepoint.ng`), signs in
against its own operator table, and never opens a business database.

It is written for Salepoint's operators, so it is English only and it is hidden
from the in-app manual of every business.

## Signing in

Open `/landlord/login` on the console host.

- **Email and password** of an *operator* account (`landlord_users`). A
  business's own login does not work here, and an operator login does not open
  a business.
- The console keeps its own session cookie (`sp_sess_landlord`) for 12 hours.
  Signing in at a shop — or signing out of one — leaves it untouched.
- Every attempt is written to the audit trail: `auth.signed_in` for a success,
  `auth.failed` for a refusal (with the email, never the password), and
  `auth.signed_out` when the operator leaves.
- An operator account that is disabled (`status` not 1) is refused on the next
  request, even if its cookie is still valid.

A business host answers `404` for every console path, and the console host
answers `404` for every business path — including `/dashboard`.

## Getting around

The console has a sidebar on the left: the brand at the top, a **filter field**
under it, the screens, and the operator's name with **Sign out** at the bottom.

- **Type in the filter** and the list narrows as you go — by the section's name.
  A word that matches nothing says *No matching records found*.
- **Overview** is the screen that exists today. *Businesses*, *Provisioning*,
  *Plans*, *Invoices*, *Payment claims* and *Audit trail* are listed muted with a
  **soon** tag until their screens arrive; they are not links yet, on purpose.
- On a phone the sidebar is off-canvas: the menu button in the top bar brings it
  out, and tapping the dark area behind it closes it.

## The overview

`/landlord/dashboard` (also the landing point of `/console` and `/landlord`)
shows four figures, all read from the registry:

| Card | What it counts |
|------|----------------|
| **Active businesses** | Tenants with status `active`; the line under it names how many are suspended and how many are waiting for provisioning |
| **Monthly run rate** | Each tenant's latest trialing/active/past-due agreement, a yearly price divided by twelve — one figure per currency |
| **Outstanding** | Invoices with status `issued`: how many and how much |
| **Collected this month** | Invoices marked `paid` since the 1st of the month |

Then the two lists that need action:

- **Periods ending within 14 days** — active businesses whose paid period runs
  out inside a fortnight, soonest first.
- **Recent activity** — the last eight audit rows, newest first.
- **Fleet by status** — how many tenants sit in each state (`requested`,
  `provisioning`, `active`, `suspended`, `closed`, `failed`).

## Health probe

`GET /api/landlord/health` is the console's liveness check: it runs one
statement against the registry and answers the usual JSON envelope.

- `200` — `{"ok": true, "data": {"console": true, "registry": true, "time": "…"}}`
- `503` — the registry could not be reached. No counts and no credentials are
  ever in the answer.

## Related

- [Online Store (store admin)](help/online-store)
- [Business profile](help/settings-business-profile)
