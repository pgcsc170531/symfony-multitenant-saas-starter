---
title: Branches and supply links
route: setting/branches
permission: settings.branches
summary: Create branch tenants, test their link, and manage the free supply links between businesses.
---

# Branches and supply links

**A branch is a separate business with its own database, users and stock — not an outlet.**
An outlet is a till inside *this* business. A branch is another tenant created under this
one; the multi-branch report compares the branches.

**A group pays once.** When this business is the head office of a group, one
invoice covers it and every branch under it — the dashboard shows that invoice in
its *group band* (see [Dashboard](help/dashboard)). A branch in a group is not
invoiced on its own.

This screen has two parts.

## Branches

Only available when your plan includes the **Branches** capability.

**Add branch** creates the new business and its owner sign-in. Enter:

| Field | Meaning |
|---|---|
| Name | The branch's business name, as it appears on its receipts. |
| Branch address | Lower-case letters, numbers and dashes. It becomes the branch web address. |
| Owner name / email / password | The first sign-in for the branch. The owner can change the password after signing in. |
| Branch URL | Where the branch app answers. Leave blank to use the platform address. |

While the branch is being prepared its status reads **Preparing…**. When it is live, the
row shows **Active**.

| Action | What it does |
|---|---|
| **Test** | Calls the branch and records the last successful check. |
| **Rotate token** | Replaces the link token immediately; the old one stops working. |
| **Pause** | The branch disappears from the multi-branch report until you activate it again. Its data is untouched. |
| **Remove** | Ends the link. The branch business and its data are not deleted. |

> A branch that is paused or unreachable is shown in the report as unavailable — never as
> a silent zero.

## Supply links

**Free for any business**, with or without the Branches capability.

Request a link by entering the other business's **address or owner email**. They see a
notification on their dashboard the next time they sign in; clicking it opens this screen
at *Requests received*, where they can accept or reject it. Once accepted, the link
appears under *Active supply links* on both sides and either side can pause or remove it.
A removed or rejected link can be requested again later.

Once a link is active, either side can **sell goods to the other from the POS**:
select the linked business as the customer; completing the sale creates a purchase
order in the buyer's Purchase Orders, where the buyer receives the stock. When the
buyer receives the order they choose whether to pay in full now or settle it later
from the supplier ledger — the supplier's till does not decide that for them.

[Stock transfers](help/stock-transfers) are different: they are only between a
head office and its own branches, with no sale and no payment.

## Related

- [Stock transfers](help/stock-transfers)
- [Multi-Branch report](help/reports)
- [Settings — Outlets](help/settings-outlets)
