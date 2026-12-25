# 07 — Groups of companies (HQ + branches) and group billing

**Status:** G0 (registry + attach/detach), G1 (group invoice + settle fan-out), G2 (ladder propagation), **G3 (the head office's band on its dashboard)** and **G4's tooling** (`app:tenant:adopt-group`, `09` §3.1, 2026-12-25) are **built**. G4 itself is now a run per real customer. Builds on what is already built.
**Read with:** `docs/online/BRANCH_NETWORK.md` (B0–B4 **built**: branch API,
Settings → Branches, transfers, supply), `06-ECOSYSTEM.md` §4–§5,
`05-LANDLORD-BILLING.md`, `09-LEGACY-CUSTOMERS.md` §3.

---

## 1. What a "group" is here

> **A branch is a tenant, not an outlet.** An outlet is a till inside one
> business (one database). A branch is its **own tenant**: its own database,
> catalogue, users and stock, created under a parent.

| Term | Meaning |
|---|---|
| **Group** | a parent tenant and the branch tenants under it |
| **HQ (parent)** | the tenant that owns the group; the group's **payer** |
| **Branch** | a tenant with `parent_tenant_id = HQ.id` |
| **Group link** | `tenant_links` row with `grade='group'` — the token'd GET API between HQ and a branch |
| **Supply link** | `tenant_links` row with `grade='network'` — any two tenants, free request/accept |

Depth is **1** in v1: a branch cannot itself be a parent (E11).

---

## 2. What already exists (do not rebuild)

| Piece | Where | State |
|---|---|---|
| Branch as its own tenant, created under a parent | `Settings → Branches` (B2) + `app:branch:link` | **built** |
| Branch GET API (report / documents / status), token per link, scopes, rotation | `src/Branch/*`, `ApiBranchSource`, `BranchTokenAuth` | **built** |
| Multi-branch report comparing tenants | `MultiBranchController`, `BranchDirectory` | **built** |
| Transfers (sender dispatches, receiver confirms) | `StockTransferRepository` | **built** |
| Supply (a real sale that lands in the buyer's PO) | `SupplyRepository`, PO auto-create | **built** |
| Plan feature `branches` gating the capability | `plans.features` | **built** |
| Link table | `tenant_links` (`grade`, `api_*`, status) | **built** |

**Not built, and what this document adds:** a first-class parent pointer, the
ability to **adopt tenants that already exist** into a group, and **one invoice
per group**.

---

## 3. The gap, stated plainly

Today a group can be *created* (HQ makes a branch) but it cannot be:

1. **named** — there is no `parent_tenant_id`; "the group" is only a set of
   `tenant_links` rows, so the console cannot list a group as a thing;
2. **extended** — the customers we are migrating already own 5–8 databases
   (`config/database.php` group names). Those tenants must be linked to an HQ
   **after the fact**, not created under it;
3. **billed as one** — `subscriptions` and `invoices` are per tenant. The owner
   pays nothing for a group today; each child would be invoiced separately.

---

## 4. Data model (additive — `landlord_011_groups.sql`)

```sql
ALTER TABLE `tenants`
  ADD COLUMN `kind`            ENUM('business','agency') NOT NULL DEFAULT 'business' AFTER `status`,
  ADD COLUMN `parent_tenant_id` INT UNSIGNED NULL AFTER `kind`,
  ADD COLUMN `billing_mode`    ENUM('self','group') NOT NULL DEFAULT 'self' AFTER `parent_tenant_id`,
  ADD KEY `ix_parent` (`parent_tenant_id`);

ALTER TABLE `invoices`
  ADD COLUMN `payer_tenant_id` INT UNSIGNED NULL AFTER `tenant_id`,
  ADD KEY `ix_payer` (`payer_tenant_id`);

ALTER TABLE `invoice_lines`
  ADD COLUMN `tenant_id` INT UNSIGNED NULL AFTER `invoice_id`;
```

- `kind` — a business or a delivery agency (`10`). One registry, one
  provisioner, one billing engine; the tier decides the surface.
- `parent_tenant_id` — the HQ. `NULL` = not in a group (an HQ itself is
  `NULL`). Index only; no FK (the registry has never had FKs between tenants).
- `billing_mode` — `self`: the tenant is invoiced on its own (today);
  `group`: its line appears on the HQ's invoice and it is never invoiced
  directly.
- `invoices.payer_tenant_id` — who pays. `NULL` = `tenant_id` (today's
  behaviour). For a group invoice `tenant_id = payer_tenant_id = HQ` and each
  line carries the child in `invoice_lines.tenant_id`.

**Invariant:** `subscriptions` stay per tenant, always. A group invoice buys
periods for children; it never invents a "group subscription".

---

## 5. Group membership

### 5.1 Create a branch (exists, B2) — now sets the parent

`POST /landlord/tenants/create` gains `parent_tenant_id`; when set:
tenant row gets `parent_tenant_id`, `billing_mode='group'`, and the provisioner
creates the `tenant_links` group link (unchanged).

### 5.2 Adopt a tenant that already exists into a group (new)

`POST /landlord/tenants/{id}/attach` — body `{ parent_tenant_id }`; permission
`console.tenant.manage`. Effects, in one transaction where possible:

1. refuse if `parent_tenant_id == id`, or the target is not an HQ
   (`kind='business'`, `parent_tenant_id IS NULL`), or the tenant already has a
   parent (E11), or depth would be 2;
2. `tenants.parent_tenant_id = HQ.id`, `billing_mode='group'`;
3. create/refresh the `tenant_links` row `grade='group'` with a new token
   (same token lifecycle as B0);
4. audit `tenant.attached`.

`POST /landlord/tenants/{id}/detach` reverses 2–3 (the link goes `revoked`,
the child keeps trading, its next invoice is its own again).

### 5.3 Who may see branch figures

The multi-branch report is a **HQ-side** screen. It reads branches through the
group link. Access on HQ: the owner role plus the permission
`branches.report.view` (BRANCH_NETWORK Q13). A branch's own user never sees
sibling figures.

---

## 6. Group billing

### 6.1 One invoice, one line per child

The monthly run (`PlatformBilling`) already computes each tenant's period end.
For a group it does this (new `PlatformBilling::proposeGroupRenewal(HQ)`):

1. select children: `parent_tenant_id = HQ.id AND billing_mode = 'group' AND
   status = 'active'` with an open subscription;
2. for each child compute the next period price from the child's own plan
   snapshot (`subscriptions.price_snapshot` — never re-priced by editing `plans`);
3. build **one draft invoice** on the HQ: `payer_tenant_id = HQ.id`,
   `tenant_id = HQ.id`, `due_days`/`vat_rate` from `BillingSettings`, and one
   `invoice_lines` row per child: `tenant_id = child.id`,
   `description = "Starter — Goruba Branch (2027-01-01 → 2027-01-31)"`,
   `unit_price = price_snapshot`;
4. if HQ has its own subscription in `self` mode it is one more line.

Review stays what it is today: the draft is invisible to the business until an
operator presses **Issue** (`/landlord/invoices/issue`). No new screen.

### 6.2 Paying a group invoice

Unchanged machinery, one difference — **settle fans out**:

```
invoice paid  →  PlatformBilling::settle()  →  for each line with tenant_id:
                     subscriptions.period_start/period_end extended
                     subscriptions.status = 'active'
                     tenants.status = 'active' (pending_activation → active too)
                 HQ: 'billing.group_paid' audit row
```

Claims (`/subscription/claim` from HQ's own desk), the bank-transfer path and
the Paystack webhook all settle the **same** invoice, so nothing else changes.
A group invoice cannot be settled twice (the existing 409 row lock).

### 6.3 When the group does not pay

The ladder (`BillingEnforcer`) currently walks businesses. A group invoice is
an agreement on the HQ with children behind it:

- `decide()` must treat a group invoice like any other agreement **for the HQ**;
- when the HQ is suspended for money, **every child with
  `billing_mode='group'` is suspended with the same reason** (`billing.group_suspended`
  audit, `status_reason` copied) — one decision, one bill, one consequence (E6);
- a child in `self` mode is never touched by the HQ's state;
- paying the group invoice resumes the HQ **and** the children it suspended
  (`billing.group_resumed`), never a child an operator suspended by hand
  (reuse the existing "never relabel a manual suspension" rule).

### 6.4 Reminders

`Dunning` already chases invoices. For a group it must chase **once**, to the
HQ's contact (not once per child): the invoice is one, so the notice is one.
`invoice_chase_*` keeps working as-is because it is keyed on the invoice.

---

## 7. Migration of the customers who already have 5–8 databases

This is the `09-LEGACY-CUSTOMERS.md` §3 procedure seen from the group's side:

| CI3 today | Symfony after |
|---|---|
| `config/database.php` groups (`db_kofarguga`, `db_duara`, `db_jibia`, `db_dutsinma`, …) | each becomes a **tenant** with its own `sp_*` database (adopted, §M1) |
| the main `kyahi` database = the head office | becomes the **HQ tenant** (`parent_tenant_id = NULL`) |
| `Constant_model` per-branch helpers (multi-branch writes) | **no longer needed**: each branch has its own tenant app; the branch writes its own database |
| the multi-branch report | the **group report** over the group links (built, B1) |

So the customer ends with: one HQ login, N branches under it, one invoice, and
the same report they had before.

---

## 8. Phases

| Phase | Delivers | Gate / acceptance |
|---|---|---|
| **G0** | `landlord_011` (kind, parent, billing_mode, payer, line tenant); console shows a group on the tenant page; `attach`/`detach` | unit: attach refuses self/depth-2; a tenant can list its children |
| **G1** | group invoice draft + issue + settle fan-out; `Dunning` unchanged | e2e: one HQ + 2 children → one invoice, 2 lines → settle → both children's periods extended |
| **G2** | ladder: group suspension/resume propagates to children | unit in `BillingEnforcerTest`: group rung for HQ moves children; a manual child suspension is not relabelled |
| **G3** — **built** | HQ dashboard band: "N branches · next group invoice · paid" | screen check 1280/390; manual page |

**G3 — built (2026-12-25).** `DashboardController::groupBand()` reads the registry
(never the shop's books) and the band is drawn on `dashboard.html.twig`
(`data-group-band`, `data-group-branches`, `data-group-band-state`) **only when the
business has branches**:

| Shows | From |
|---|---|
| *N branches* (or *1 branch*) | `TenantGroupRepository::children(hqId)` |
| *Next group invoice* — number, what is still owed, the due date, or how long it is overdue | `LandlordInvoiceRepository::search('', 'issued', hqId)` — **issued only**: a draft is the console's proposal and is invisible to the business (05 §4). An invoice issued *before* the group formed has no line per branch, so it is labelled *Next invoice* rather than *Next group invoice* |
| *Nothing invoiced yet · this period ends …* | `LandlordSubscriptionRepository::current(hqId)` when no invoice is open |
| **Paid** / **Not paid** | paid = no open invoice, the agreement is not `past_due`, and `period_end` is today or later |
| *Billing and plan* | `/subscription`, the group's own desk (hidden while the subscription notice already offers the same button) |

A business with no branches gets **no band** — `groupBand()` returns null, so a solo
shop is never told about a group it does not have. e2e: `tests/e2e/groups.spec.ts`
attaches a real branch through the console, reads the band as the HQ's owner, and
detaches it again (chromium + mobile-390). Manual: `dashboard.md` § "The group
band (head office)", cross-referenced from `branches.md`.
| **G4** | migration of the live multi-DB customers (with `09`) — the tooling is **built** (`app:tenant:adopt-group`), what is left is running it per customer | adopt + one group invoice on the real data |

**Definition of done** for each phase: the standing gates (`lint:twig`,
`lint:container`, `app:i18n:check --strict`, `app:parity:scan --check`,
phpunit, e2e on chromium + mobile-390) and a manual page update.

---

## 9. Open questions

| # | Question | Recommendation |
|---|---|---|
| G-Q1 | Can a branch buy its own plan while in a group? | yes, but `billing_mode='self'` — then it is not on the group invoice (E5) |
| G-Q2 | Does the group invoice include the HQ's own subscription? | yes, as one more line |
| G-Q3 | What is the HQ's plan when it has 8 branches? | HQ pays the sum of its children's plans; a per-branch plan (users/outlets limits) is still each child's own |
| G-Q4 | When a branch is detached, does the current period continue? | yes — the period already paid runs to its end; the next one is the branch's own |
| G-Q5 | Do branch numbers roll up into group reports only, or also into the group invoice usage? | reports only in v1 |
| G-Q6 | Can an operator create a group from the console (pick children)? | yes — `attach` is the console action; no HQ login needed |
