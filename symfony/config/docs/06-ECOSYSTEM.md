# 06 — The Salepoint ecosystem (map, tiers, actors, January plan)

**Status:** **built, except for the slices named below** (2026-12-25). This was
a proposal on 2026-12-24; it is now the record of what exists, so read the tables
as "what the platform does", not "what we might do".

| Slice | State | Doc |
|---|---|---|
| Groups of companies | **G0–G3 built**; G4 (the real multi-DB customers) open | `07` |
| Custom domains | **D1–D3 built**; the ACME certificate itself is deployment work | `08` |
| Legacy adoption | **M0–M3 built** (M3 = cutover runbook + `app:retire:check` + `app:tenant:resync`); only F8.2, the deletion, is left and it is gated | `09` |
| Delivery agencies | **A0–A4 built** | `10` |
| Retiring CodeIgniter | F8.1 **built** (golden figures, print snapshots, isolation sweep — 2026-12-25); F8.2 (the deletion) waits on the last customers being adopted (M3) and the 14-day soak | §7 below |
| Billing (one engine, three payers) | built | `05`, `docs/online/BILLING.md` |
| Branch / supply network | built (B0–B4) | `docs/online/BRANCH_NETWORK.md` |

**Author:** design conversation, 2026-12-24.
**Read with:** `00-PLAN.md`, `04-BACKLOG.md`, `05-LANDLORD-BILLING.md`,
`07-GROUP-COMPANIES.md`, `08-CUSTOM-DOMAINS.md`, `09-LEGACY-CUSTOMERS.md`,
`10-DELIVERY-AGENCIES.md`, and `docs/online/BRANCH_NETWORK.md` (already partly
built — B0–B4).

---

## 1. What changed

Salepoint today is one product with three surfaces:

| Surface | Host (one port, 8091) | Who |
|---|---|---|
| Website | apex `localhost:8091` | a visitor → signs up |
| Business app | `<key>.localhost:8091` or a custom domain | one shop, its staff |
| Platform console | `app.localhost:8091` | the vendor (us) |

What the owner asked for next turns it into an **ecosystem**:

1. **Groups of companies** — one owner, several businesses (5, 8 databases today
   on the CI3 installs), paying **one** subscription from the group.
2. **Custom domains for existing customers** — they already own `shopx.com` and
   must keep using it.
3. **Adopting existing CI3 customers** — their data moves into tenants, without
   a reinstall.
4. **A delivery-agency tier** — agencies sign up, pay a monthly subscription,
   submit legal documents, get endorsed by shops, and take undelivered orders.
5. **Retire the CI3 app** once its surface is fully covered (audit: §7 and
   `09-LEGACY-CUSTOMERS.md`).

Deadline that decides the order: **15 January** — the group-of-companies
customers go live first, paying from the group.

---

## 2. The map

```mermaid
flowchart TB
    subgraph PLATFORM["Platform tier — app.<base>"]
      CONSOLE["Console<br/>tenants · plans · invoices · claims · jobs · billing · audit"]
      REG[("Registry DB<br/>tenants · domains · links · subscriptions<br/>invoices · delivery_requests")]
    end

    subgraph PUBLIC["Public tier — apex"]
      SITE["Website (home)"]
      SIGNUP["Sign up: shop / agency"]
    end

    subgraph SHOPS["Seller tier — <key>.<base> or a custom domain"]
      HQ["HQ tenant<br/>(its own DB)"]
      B1["Branch tenant<br/>(own DB)"]
      B2["Branch tenant<br/>(own DB)"]
    end

    subgraph AGENCIES["Agency tier — <key>.<base>, kind=agency"]
      AG["Delivery agency<br/>(own DB: riders, jobs)"]
      RIDER["Rider (phone)"]
    end

    SITE --> SIGNUP
    SIGNUP -->|"creates tenant + queue"| REG
    CONSOLE --> REG
    REG -->|"host → tenant"| HQ
    REG --> B1
    REG --> B2
    REG --> AG
    HQ -. "group link (GET API, token)" .-> B1
    HQ -. "group link" .-> B2
    B1 <-. "supply / transfer link" .-> B2
    HQ -- "delivery request" --> REG
    REG -- "board" --> AG
    AG -- "status back (partner API)" --> HQ
    RIDER --> AG
    HQ -- "group invoice (payer = HQ)" --> CONSOLE
    AG -- "agency subscription" --> CONSOLE
```

Three rules hold the picture together:

- **One port, always subdomains** (`AGENTS.md` §2.1). Four hosts, one listener.
- **The registry owns identity, routing and money. A tenant DB owns business
  data.** No request ever opens another tenant's database; cross-tenant reads
  go through a token'd GET API (the branch-network pattern).
- **Every kind of account is a tenant.** A business, a branch, an agency — same
  registry, same provisioning, same billing engine. Only the *tier* (plan
  `tier`), the seeded schema and the surface change.

---

## 3. Actors and what each one may do

| Actor | Surface | Sees | Pays |
|---|---|---|---|
| **Visitor** | apex | website, signup | — |
| **Shop owner / staff** | its tenant host | its own business | its plan, or nothing if the group pays |
| **Group (HQ) owner** | HQ tenant host | HQ + branch reports (group links), branches list | **the group invoice** |
| **Branch manager** | branch tenant host | its own branch only | — |
| **Agency owner / dispatcher** | agency host | the open delivery board for its cities + its own jobs | agency plan (monthly) |
| **Rider** | phone link / agency app | one job at a time | — |
| **Platform operator** | console | the register, money, jobs, health, audit | — |

---

## 4. The objects (registry)

Already exists (unchanged unless noted):

| Table | Role | Change |
|---|---|---|
| `tenants` | one account: `tenant_key`, `name`, `db_name`, `status`, `plan_id`, `trial_ends`, `trial_days`, `contact_*`, `status_reason` | **+ `kind` (`business`\|`agency`)**, **+ `parent_tenant_id`** (group HQ) |
| `tenant_domains` | host → tenant (`is_primary`) | **+ `status`, `verify_token`, `verified_at`, `ssl_status`** (`08`) |
| `tenant_links` | link between two tenants: `grade` = `group` \| `network`, status, API token, scopes | **+ `grade='delivery'`** (`10`) |
| `subscriptions` | one per tenant: plan snapshot, period, status | unchanged |
| `invoices` + `invoice_lines` | the ledger | **+ `payer_tenant_id`** (group payer) (`07`) |
| `provisioning_queue` | provisioning jobs (`payload`, migration 009) | unchanged |
| `billing_notices` | every reminder attempt | unchanged |
| **`delivery_requests`** | the delivery board (new) | (`10`) |
| **`agency_documents`**, **`agency_endorsements`** | KYC + shop endorsements (new) | (`10`) |

---

## 5. The money model (one engine, three payers)

There is exactly one billing engine — plans, subscriptions, invoices, claims,
reminders — and it already exists (`05-LANDLORD-BILLING.md`). What grows is
**who is billed**:

| Payer | What is billed | On |
|---|---|---|
| A business | its own plan | `invoices.tenant_id` (today) |
| **A group** | one invoice, one line per child subscription | `invoices.payer_tenant_id` (`07`) |
| An agency | its agency plan | `invoices.tenant_id` (like a business; plan `tier='agency'`) |

Everything else — issue → claim → operator confirms → settle → period extends →
ladder grace → suspend → remind — stays one pipeline. No second ledger.

---

## 6. Work plan to 15 January

*The plan as written on 24 December; the state of each slice is in the header
table above.*

| # | Slice | Why it is in the date | Doc |
|---|---|---|---|
| **G0** | `tenants.parent_tenant_id` + `kind`; console shows the group | foundation for everything | `07` §4 |
| **G1** | Group creation from HQ (exists, B2) + **link existing** tenants under an HQ | the customers already own 5–8 DBs | `07` §5, `09` §3 |
| **G2** | **Group invoices**: one per group, a line per child, HQ pays | the January requirement | `07` §6 |
| **D1** | Self-serve custom domain (enter → DNS instructions → verify) | existing customers keep their domain | `08` §4 |
| **M1** | `app:tenant:adopt` — copy + verify an existing CI3 database | moves real customers | `09` §2 |
| **M2** | `app:tenant:adopt-group` — one CI3 `database.php` becomes 1 HQ + N branches in one run (**built**) | the multi-DB customers are the ones already paying | `09` §3.1 |
| **A0–A2** | Agency tier: signup, plan, board, dispatch | after the groups are live | `10` |

Order of work: **G0 → M1 → D1 → G2 → G1** (adopt first so the first group has
something to bill) → then **A0–A2** in January/February.

Two previews nobody gets for free: an agency that is not endorsed cannot see a
single order (A1), and a group invoice that is not paid suspends the children
the same way a single shop is suspended today (no new ladder).

---

## 7. Retiring CodeIgniter

The audit (`09` §1) found **no route left behind**: all 367 CI3 controller
methods are owned (193 `retired`, 123 `screen`, 51 `platform`), printing is
parity-checked, and the ported homepage is byte-for-byte equal to the CI3 page
on :8090. What is left before deleting `application/` and `system/` is not
"porting" — it is the gate:

1. ~~**F8.1** golden figures / printed-document hashes / isolation sweep~~ —
   **built 2026-12-25**: `tests/Golden/FiguresTest.php`,
   `tests/Printing/PrintedDocumentsTest.php` (15 print views + 2 PDF hashes),
   `tests/Isolation/TenantIsolationTest.php`, and the three live cases in
   `tests/e2e/parity-suites.spec.ts` (no `fixme` left).
2. **Adoption of every live customer** (`09` §2–§4) and a **two-week soak**.
3. Delete: `application/`, `system/`, the `:8090` web service, the legacy
   root `print_invoice.php`, `Debit_to_delete.php`, `.DS_Store` files.

See `09-LEGACY-CUSTOMERS.md` §5 for the checklist and the rollback.

---

## 8. Decisions to confirm before building

Each is a fork that changes the code; recommendation in the last column.

| # | Question | Recommendation |
|---|---|---|
| E1 | Is an agency a **tenant with `kind='agency'`** (same registry, provisioning, billing) or a separate table/tier? | `kind='agency'` — one registry, one provisioner, one billing engine |
| E2 | Agency host: `<key>.<base>` (shared namespace with shops) or `<key>.delivery.<base>`? | shared namespace + `kind` decides the surface; a key is unique across both |
| E3 | Who can create a delivery agency account: self-signup on the apex, or console only? | self-signup (trial) + console approval after KYC (`10` §3) |
| E4 | Does an agency choose the shops, or do shops choose the agency? | **shops choose** (offer to a named agency or to the board); the agency only accepts |
| E5 | Who is the payer of a group invoice when one child has its own paid plan already? | the group takes over at the next period (`billing_mode='group'`) — no double charge, no refunds in v1 |
| E6 | Group non-payment: suspend HQ only, or every child? | every child (one invoice, one decision), reason copied to each |
| E7 | Do we keep the `<key>.<base>` address after a custom domain is verified? | yes — it redirects (301) to the custom domain; the subdomain never stops working for support |
| E8 | How is TLS issued for a customer's own domain? | per-domain ACME on demand (Caddy ask-endpoint, or nginx + certbot), `08` §6 |
| E9 | Does a shop's branch (a group member) also get its own custom domain? | yes — domains belong to a tenant, not to a group |
| E10 | Is the delivery fee kept by the shop or split with the agency? | v1: the agency is paid by its **subscription** only; fee split is A3 (later) |
| E11 | Can one tenant be a member of two groups? | no — one parent (`parent_tenant_id`), depth 1 for v1 |
| E12 | Do we delete CI3 before or after the first group goes live? | **after** the soak — it is the rollback |

---

## 9. Definition of done for each slice

Every slice still obeys `01-CONVENTIONS.md` §12: JSON envelope, i18n in the
three packs, host from `helpers.ts` (one port), 390/360, permissions
server-side, `app:parity:scan --check`, and a manual page when a screen
changes. Additive migrations only (`sql/landlord_migrations/landlord_0NN_*.sql`).
