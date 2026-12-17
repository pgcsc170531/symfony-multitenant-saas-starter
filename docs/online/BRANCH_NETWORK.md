---
title: Branch network — branch tenants, the read API, and the supply chain
status: PROPOSAL — B0/B1 (branch API) and B2 (Settings screen) built 2026-12-13; B3 (transfers) built 2026-12-17; B4–B5 proposed
author: design conversation, 2026-12-13
audience: product owner + engineering
related:
  - docs/online/INTER_TENANT_TRADE.md (links, transfers, purchase delivery — this doc replaces its transport)
  - docs/online/MULTITENANT.md (§5 resolution, §6 isolation matrix, §20.7 PaySync reference)
  - docs/online/PROVISIONING.md (additive migrations, protected tables)
  - docs/symfony/03-TENANCY-DATA-CUTOVER.md (§7)
  - symfony/config/docs/backlog/F3.4-multi-branch.md (the interim implementation this replaces)
---

# 1. Why this document exists

The legacy multi-branch report joins branches by **database settings**: `config/database.php` carries a
group per branch (`db_kofarguga`, `db_duara`, …) and `Reports::multi_branch_sales()` connects to each
one. The Symfony port (F3.4) replaced the per-branch credentials with a naming rule
(`{tenant_db}_{suffix}`), but it is still a **direct database connection** to every branch.

That is the wrong long-term coupling, and it also models the wrong thing:

> **A branch is not an outlet.** An outlet is a row in one tenant's `outlets` table — a till inside one
> business, sharing its database, products and users. **A branch is a separate tenant** with its own
> database, catalogue, users and stock. A tenant is created *under* another tenant to form a group, and
> the group also carries a **supply chain**: linked tenants exchange goods either as **supply** (a real
> purchase, buyer pays now or settles later) or as **transfers** (no sale, no payment).

This document proposes replacing the DB coupling with a **GET-only read API** between tenants, and it
settles how supply and transfers travel over the same link. It is a discussion document: no code is
changed by it.

---

# 2. Vocabulary (this is the part that must be unambiguous)

| Term | Meaning | Lives in |
|---|---|---|
| **Tenant** | One business: its own database, login, settings, catalogue, users | Its own DB (`sp_<key>`), identity in the registry |
| **Outlet** | One physical till/location **inside** a tenant; stock is per outlet | `outlets`, `inventory.outlet_id` — same DB as the tenant |
| **Group** | A parent tenant and the branch tenants created under it | Registry links |
| **Parent tenant** | The tenant that created / owns the group (HQ) | Its own DB |
| **Branch tenant** | A tenant created under a parent — its own DB, own users, own catalogue | Its own DB + registry link |
| **Link** | The registry record joining two tenants; carries status, URL, token, and what the link may do | Registry `tenant_links` |
| **Supply** (purchase) | Goods bought from a linked supplier tenant: a real sale at the supplier's till, a real PO at the buyer; the buyer chooses at receipt to pay now or settle later. The goods land in the buyer's PO automatically | Supplier: `orders`; buyer: `purchase_order*`, `supplier_ledger` |
| **Transfer** | Goods moved between a head office and its branches with **no sale and no payment**; item + amount (`qty × unit_cost`) are shown in the transfer view for valuation only; **sender dispatches, receiver confirms** | `stock_transfers` + `stock_transfer_items` in both tenants |
| **Branch capability** | A **plan feature** (`plans.features` contains `branches`): the tenant may create other tenants under it as a group, and gets branch links, transfers and supply inside the group without any separate request | Landlord `plans` + tenant settings |
| **Supply link** | The **free** request/accept relationship any tenant may create with another; once accepted, both may **supply** to each other through the POS (transfers stay inside a branch group) | Registry `tenant_links` |
| **Document** | An outbound purchase delivery or transfer, exposed by its owner for the other side to pull | Sender's `supply_outbox` / `stock_transfers` |

```mermaid
flowchart TB
    HQ["Tenant: Head Office<br/>(its own DB)"] --> O1["Outlet: Main Shop"]
    HQ --> O2["Outlet: Warehouse"]
    B1["Tenant: Goruba Branch<br/>(its own DB)"] --> O3["Outlet: Goruba Shop"]
    B2["Tenant: Jibia Branch<br/>(its own DB)"] --> O4["Outlet: Jibia Shop"]
    HQ -. "branch link (GET API)" .-> B1
    HQ -. "branch link (GET API)" .-> B2
    B1 <-. "supply / transfers" .-> HQ
```

Two rules fall out of this picture and are not negotiable:

1. **The multi-branch report compares tenants, not outlets.** Outlet selection stays inside one tenant's
   own reports.
2. **A branch can have several outlets; an outlet can never be a branch.** No new "outlet" rows are
   created for branches.

---

# 3. What exists today

## 3.1 F3.4 (built, interim)

`MultiBranchRepository` hard-codes four suffixes, opens `Registry::connectionFor('{tenant_db}_{suffix}')`,
probes it with `SELECT 1`, and reads `order_items`, `inventory`, `purchase_order_items` and
`return_items` from that database. The controller, screen, JSON and tests consume one shape:

```text
branches[] : key, name, available, opening_qty, closing_qty, qty_sold, sales, lines
rows[]     : branch_key, branch_name, product_code, product_name,
             opening_qty, closing_qty, qty_sold, price, subtotal
summary    : qty_sold, sales, lines, reporting
unavailable[]
```

That shape, the screen, the `unavailable` semantics and `App\Repository\StockWalk` (opening/closing is
the reverse walk: `current + sold after − received after − returned after`) are **kept**. Only the way a
branch's numbers are fetched changes.

## 3.2 `INTER_TENANT_TRADE.md` (proposal, 2026-12-08)

That document designed the links (`tenant_links`), the purchase delivery payload, the transfer tables and
their state machine — all still valid. Its **transport** is not: option C has a privileged worker open the
buyer's database and insert the purchase order. That is a cross-tenant write and it needs database
credentials for every tenant on one server.

## 3.3 What this document supersedes

| From `INTER_TENANT_TRADE.md` | Disposition |
|---|---|
| §4.4 `tenant_links` registry table | **Kept**, extended with the API fields (§7) |
| §4.5 transport option C (worker writes buyer DB) | **Replaced** by the GET pull in §6 |
| §4.6 payload, §4.7 buyer receiving, §4.8 money | **Kept** — the payload gains a `contract` field |
| Part B sale-recipient change | **Unaffected** |
| Part C transfer tables + state machine | **Kept**; transport becomes GET pull (§6.4) |

---

# 4. Decisions locked by this conversation

| # | Decision | Consequence |
|---|---|---|
| D1 | **A branch is a tenant**, not an outlet | Registry link per branch; own DB, users, catalogue |
| D2 | **All cross-tenant traffic is GET** in v1 | No POST/PUT between tenants, no privileged writes into another tenant's DB |
| D3 | **HQ pulls branch data** for the multi-branch report | A branch that is offline is marked `unavailable`; the screen still answers |
| D4 | **The receiver pulls documents from the sender** | Supply and transfers are eventually consistent; a branch being offline only delays them |
| D5 | **A transfer never creates a purchase record** | No `purchase_order`, no `supplier_ledger`, no sale; items + amount appear in the **transfer view** |
| D6 | **Transfers are inventory + a movement log only** | They never touch revenue, payables or receivables |
| D7 | The link registry is the **landlord `tenant_links` table** | One place knows every branch; no per-branch credentials in code |
| D8 | Tokens live in the registry, **never in a URL or in code** | HTTPS + bearer token, rotatable, scoped |
| D9 | **Branch capability is a plan feature** (`branches`) | A tenant that has it creates child tenants in-app; group links are created with them — no separate API/activation screen |
| D10 | **A supply link is free** — request + accept | Any tenant may trade with another; it grants supply **and** transfers |
| D11 | **Branch hosts are HTTPS-reachable** (answered 2026-12-13) | HQ → branch GET is the report transport; no push/tunnel needed |
| D12 | **Transfer amount = `qty × unit_cost`** | The transfer view shows a valuation, never a price owed |
| D13 | **Transfer is two-step**: sender dispatches, receiver confirms | The receiver is explicitly aware; stock enters only on its confirmation |
| D14 | **Supply is the commercial kind**: goods land in the buyer's PO; the buyer decides at receipt whether to pay now or settle later | Supply appears in purchase views and the supplier ledger, never in the transfer view |
| D15 | **Transfers first, supply later** (build order) | B3 ships transfers; B4 adds supply on the same transport |

## 4.1 Two ways a link is born — and what each one may do

| | **Group link** (`grade='group'`) | **Supply link** (`grade='network'`) |
|---|---|---|
| Born from | The **branch capability** (plan feature `branches`): the tenant creates a child tenant under it | A **free request** one tenant sends and the other **accepts** |
| Creates tenants? | Yes — the child branch tenant (its own DB, owner login) | No |
| Who approves | The parent creates the group link with the branch; it is active immediately | The target tenant accepts the request |
| Multi-branch report | **Yes** — the report is about the group's branches | **No** — a trading partner is not entitled to the other's financials |
| Transfers | **Yes**, inside the group | **No** — transfers only move stock between branches/head office |
| Supply (goods → PO) | **Yes**, inside the group | **Yes**, once accepted (sold from the POS) |
| Registry row | `tenant_links.grade = 'group'` | `tenant_links.grade = 'network'` |

The practical consequence the owner asked for: a tenant that pays for/has the **branch capability** never sees a
"request a link" step for its own branches — creating the branch is the activation. A tenant without it can
still trade with another shop through the free **request → accept** supply link: the supplier sells to
the linked buyer from its POS, and the buyer pulls the sale into a purchase order. A supply link does
not permit stock transfers and does not expose the group's financial report.

Feature gating:

- `plans.features` is a comma-separated key list (landlord `plans` table). The branch capability adds the
  key `branches`; the landlord plan editor toggles it. A tenant may also **activate** it as a module when
  its plan permits self-activation — the same key answers both paths.
- A small `App\Tenancy\PlanFeatures` helper (or an extension of `PlanLimits`) answers
  `has('branches')` for the current tenant. Settings → Branches, branch creation and group links are hidden
  and refused when it is absent; the free supply link is not gated.
- `tenant_links` carries the link kind, so a supply link can never silently grow into a report relationship.

---

# 5. Target architecture

```mermaid
flowchart LR
    subgraph HQ["HQ tenant request"]
        R["MultiBranchController"]
        D["BranchDirectory<br/>(registry)"]
        S["ApiBranchSource<br/>(HTTP client)"]
        C["Snapshot cache<br/>(optional)"]
        R --> D --> S
        S --> C
    end

    subgraph B1["Branch tenant (Goruba)"]
        A1["GET /api/branch/v1/report"]
        K1["StockWalk + order_items"]
        A1 --> K1
    end

    subgraph B2["Branch tenant (Jibia)"]
        A2["GET /api/branch/v1/report"]
    end

    S -- "GET + bearer token" --> A1
    S -- "GET + bearer token" --> A2
```

Five components, each independently testable:

| Component | Responsibility |
|---|---|
| `BranchDirectory` | Reads `tenant_links` for this tenant: branch list, base URL, token, status |
| `BranchSource` (interface) | `report(from, to): BranchReport` — one implementation per transport |
| `ApiBranchSource` | HTTP GET with timeout, maps responses/errors, returns `unavailable` on failure |
| `DbBranchSource` | The current F3.4 code, kept for **development only** behind a flag |
| Report cache (phase 2) | Last successful snapshot per link+period, with `generated_at` |

The controller, Twig, Alpine and e2e tests do not change: they already consume the shape in §3.1.

---

# 6. The GET API

## 6.1 Reporting (used by the multi-branch screen)

```http
GET /api/branch/v1/ping
Authorization: Bearer <link token>
```

```json
{ "ok": true, "data": { "tenant_key": "goruba", "name": "Goruba Branch",
                        "contract": 1, "timezone": "Africa/Lagos", "currency": "NGN" } }
```

```http
GET /api/branch/v1/report?from=2026-12-01&to=2026-12-13
Authorization: Bearer <link token>
```

```json
{
  "ok": true,
  "data": {
    "contract": 1,
    "tenant": { "key": "goruba", "name": "Goruba Branch" },
    "period": { "from": "2026-12-01", "to": "2026-12-13" },
    "timezone": "Africa/Lagos",
    "currency": "NGN",
    "generated_at": "2026-12-13T11:31:02+01:00",
    "lines": [
      { "product_code": "DEMO001", "product_name": "Demo Product",
        "opening_qty": 100, "closing_qty": 96, "qty_sold": 5,
        "amount": "7500.00" }
    ],
    "totals": { "qty_sold": 5, "sales": "7500.00" }
  }
}
```

Rules the contract fixes:

- **Only a group link can call this endpoint.** Its token carries `report:read`; a supply link's token
does not, and the branch answers 403. A trading partner is never entitled to the other tenant's
financials (Q15).
- **The branch computes, HQ aggregates.** Opening/closing use the branch's own `StockWalk`; the price
  column is `amount / qty_sold` (weighted average). HQ never re-derives a branch's stock.
- **Dates are plain `Y-m-d`, interpreted in the branch's timezone.** `generated_at` carries the offset.
- **Money is a decimal string** (`"7500.00"`); quantities are numbers. No JSON floats for money.
- **Currency is returned.** If it differs from HQ's, the branch is marked `currency_mismatch` and is
  **not** added to the grand total (adding NGN and GHS would be a lie).
- **No customer data, no costs beyond the sale amount** — the minimum that answers the report.
- `contract` is the version. HQ refuses a major it does not know and reports the branch unavailable with
  a reason (not a silent zero).

## 6.2 Documents (supply and transfers)

The sender exposes its outbound documents; the receiver pulls them. This is the one mechanism for both
kinds, so there is one place to debug.

```http
GET /api/branch/v1/documents?kind=supply|transfer&since=<cursor>&limit=50
Authorization: Bearer <link token>
```

- `since` is an opaque cursor (sender's `updated_at|id`); the receiver stores it in
  `tenant_sync_state.last_pull_cursor` per link.
- Each document carries `contract`, `ref` (idempotency key), `kind`, `issued_at`, `lines[]`, `totals`.
- The receiver writes the document into **its own** database with `supply_ref = ref` unique. A repeated
  pull is harmless.

Status without writes between tenants:

```http
GET /api/branch/v1/documents/{ref}/status      # on the RECEIVER
Authorization: Bearer <link token>
→ { "ok": true, "data": { "ref": "...", "status": "received", "at": "..." } }
```

The sender polls the receiver's status endpoint on the same schedule and updates its own row. Every hop is
a GET; nothing writes into another tenant's database.

## 6.3 Who runs the pulling

A tenant-side scheduled command (Symfony console command, run by cron/worker per tenant):

```text
bin/console branch:pull           # pull new documents from every active link
bin/console branch:poll-status    # ask each receiver what it has received
bin/console branch:report? (no)   # reports are pulled on demand by the screen
```

Because the receiver pulls, a branch behind NAT still works: it only makes **outbound** requests. Reports
need the opposite direction (HQ → branch); the owner confirmed on 2026-12-13 that **every branch tenant is
HTTPS-reachable**, so that direction is available (D11).

## 6.4 Failure semantics

| Failure | Report | Documents |
|---|---|---|
| Connection refused / DNS | Branch `unavailable`, screen answers | Retry next tick; sender shows "waiting for branch" |
| HTTP 401/403 | `unavailable` with a reason (`token rejected`) | Retry stops; alert operator — a wrong token will not fix itself |
| Timeout (4 s) | `unavailable` | Retry next tick |
| 5xx | `unavailable` | Retry with backoff |
| Unknown `contract` | `unavailable` (`branch is on a newer version`) | Skip, alert |
| Branch offline for days | Last snapshot (phase 2) or `unavailable` | Documents queue on the sender; nothing is lost |

No request ever waits on another tenant inside a user action. The till and the report must never block on
a branch.

---

# 7. Registry: the link and the branch list

`tenant_links` (landlord DB) grows the fields this design needs. It is **additive**; the
`INTER_TENANT_TRADE` fields (`match_mode`, `price_source`, `credit_limit`, …) stay.

```sql
-- Built 2026-12-13: sql/landlord_schema.sql + landlord_002_branch_api.sql.
-- `grade` already existed from S11: 'group' = branch/group link,
-- 'network' = the free supply link. No second kind column was added.
ALTER TABLE tenant_links
  ADD COLUMN api_base_url     VARCHAR(255) NULL,
  ADD COLUMN api_token_cipher VARCHAR(255) NULL,   -- AES-256-GCM, key from APP_SECRET
  ADD COLUMN api_token_hash   CHAR(64) NULL,       -- sha256, the branch-side lookup (unique)
  ADD COLUMN api_token_rotated_at DATETIME NULL,
  ADD COLUMN api_scopes       VARCHAR(255) NOT NULL DEFAULT 'report:read,documents:read,status:read',
  ADD COLUMN last_ok_at       DATETIME NULL,
  ADD COLUMN last_error       VARCHAR(255) NULL;
```

- `grade='group'` is the branch-capability relationship: it enables the multi-branch report and
  documents.
- `grade='network'` is the free request/accept trading relationship: documents only, **no report**.
- The branch capability itself is the plan feature `branches` (§4.1); a supply link is never gated by it.
- Scopes follow the kind: a group link gets `report:read,documents:read,status:read`; a supply link gets
  `documents:read,status:read` only. A branch refuses a scope its link was not granted.
- A branch link is created when the branch tenant is created under the parent (Q2). Until the B2 screen
  exists, the operator command is `bin/console app:branch:link <parent> <branch> --url=…`.
- **The parent's UI** (B2): Settings → Branches (list, status, URL, test connection, rotate token, remove).
- **The landlord console** sees link statuses only — never a tenant's numbers (isolation matrix).

Token lifecycle (as built):

1. Created with the link, 32 random bytes. Only the **hash** is used for lookup; a reversible **cipher**
   (AES-256-GCM, key derived from `APP_SECRET`) is stored for the parent to send. Neither token nor key
   lives in code or `database.php`.
2. Scope-limited: reports and documents only.
3. The branch validates the hash against a link whose `buyer_tenant_id` is **its own** tenant and whose
   status is `active`. The caller cannot name a tenant key; the token *is* the tenant.
4. Rotation replaces both hash and cipher, so the old token stops working immediately.
5. `last_ok_at`/`last_error` are reserved for the B2 screen; no payload is ever logged.

Hardening:

- HTTPS required in production; plain HTTP allowed only for `localhost`/`*.localhost` in dev.
- `api_base_url` host must be under the platform's branch domain **or** explicitly approved by an
  operator; all branch tenants are HTTPS-reachable (D11).
- Rate limit per link (e.g. 60 requests/min), response size cap.
- Never put the token in a query string, log or error message.

---

# 8. Supply chain over the same link

The group has **two ways goods move**, and they must never be confused:

| | **Transfer** | **Supply** |
|---|---|---|
| What it is | Internal movement between branches/head office (`grade='group'` only) | A real purchase from a linked supplier tenant (`grade='group'` or `network`) |
| Sale at the sender? | No | Yes — a supply sale at the till |
| Document at the receiver | Transfer view (items + amount) | **PO created automatically**, then received |
| Payment | None, ever | **Buyer's choice at receipt**: pay now or settle later (supplier ledger) |
| Ledger rows | None | Supplier payable (buyer), customer receivable at the supplier when on credit |
| Amount | `qty × unit_cost` (valuation only) | The sale's real prices and totals |
| Affects sales/P&L? | Never | Only at the supplier, as a normal sale |

## 8.1 Supply (a real sale that lands in the buyer's PO)

Reuses `INTER_TENANT_TRADE` Part A, with the pull transport:

1. Supplier rings the supply sale (unchanged: `orders`, `order_items`, receipt; a customer row represents
   the buyer tenant).
2. Supplier writes a `supply_outbox` row `kind='supply'`, `payload` as in §4.6, `status='pending'`.
3. Buyer runs `branch:pull`, GETs `/api/branch/v1/documents?kind=supply`, creates the PO locally with
   `supply_ref` unique (exactly once). The PO appears in the buyer's purchase list as **"Supplied by
   <tenant>"** — this is the "push directly to their PO" the owner described.
4. Buyer receives the PO (existing screen) → inventory up, `supplier_ledger` credit.
5. **Payment is the buyer's choice at receipt.** Nothing forces the PO to be paid on arrival:
   the buyer either pays in full now or settles later through its supplier ledger, and the
   supplier records the receipt on the buyer's shadow customer account. Two documents, human
   reconciliation (as `INTER_TENANT_TRADE` §4.8).
6. The buyer dashboard shows a **Supply received** banner for the waiting PO and links straight to
   its Receive screen. Until receipt is acknowledged back to the supplier (B5 hardening), the
   supplier's outbox row remains `pending`; the buyer's PO is the source of truth.

The sale never waits on the buyer. A suspended/offline buyer leaves the row `pending`; the supplier sees
why. Payment never blocks the goods.

## 8.2 Transfers (no sale, no payment, no purchase record)

Reuses `INTER_TENANT_TRADE` Part C tables and state machine, with the review's decisions:

- **Sender dispatches, receiver confirms.** Dispatch takes the stock out of the sender. The receiver must
  explicitly confirm before the goods enter its stock — the confirmation is what makes the receiving shop
  aware of what arrived. A shortage is recorded as `qty_received < qty_sent`; the difference is a
  variance line, not a sale.
- **Amount = `qty × unit_cost`.** The transfer view shows the items and that valuation; it is a document
  value, **not** a payable, and it never creates a purchase record.
- **No purchase record anywhere.** No `purchase_order`, no `purchase_order_items`, no `supplier_ledger`,
  no `orders`. The transfer is stock out (`direction='out'` at the sender) and stock in
  (`direction='in'` at the receiver), plus a movement log.

Flow: dispatch (stock leaves sender) → receiver pulls → receiver confirms (stock enters) → sender polls
status.

## 8.3 What must never happen

- A transfer appearing in a sales report, P&L revenue, purchase report or supplier ledger.
- A supply document appearing in the transfer view.
- A transfer creating a payable, or a supply moving stock without a PO.
- A cross-tenant database write (no `TenantSchema::connect()` from a request; the worker may still use it
  for provisioning/migrations, never for goods).
- A report total silently including a branch that failed or uses another currency.

---

# 9. What this means for the code we have (F3.4)

| Piece | Fate |
|---|---|
| `MultiBranchRepository::BRANCHES` const | Replaced by `BranchDirectory` (registry) |
| `connection()` + `soldLines()` on a branch DB | Moved into `DbBranchSource` (dev fallback only) |
| `StockWalk` | **Kept** — used by the branch API to compute opening/closing, and by F3.2 |
| `report()` row shape, `unavailable[]` | **Kept** |
| Controller, Twig, Alpine, e2e | **Unchanged** |
| `{tenant_db}_{suffix}` connections | Retired from production; remain a dev/test adapter behind `SP_BRANCH_SOURCE=db|api` |

This is deliberately a swap behind one interface, so the screen that shipped in F3.4 does not get a second
rewrite later.

## 9.1 What shipped in B0–B3 (2026-12-13 / 2026-12-17)

| Piece | Where |
|---|---|
| Branch DTO, directory, sources | `src/Branch/{Branch,BranchDirectory,DbBranchSource,ApiBranchSource,BranchReportReader}.php` |
| Transport | `BranchTransport` + `CurlBranchTransport` (curl_multi, 4 s, no redirects, TLS on) |
| Branch API | `src/Controller/BranchApiController.php` — `GET /api/branch/v1/ping`, `GET /api/branch/v1/report` |
| Auth | `src/Branch/BranchTokenAuth.php` + `src/Security/LinkToken.php` (sha256 lookup, AES-GCM copy) |
| Feature helper | `src/Tenancy/PlanFeatures.php` (`has('branches')`); Settings → Branches is hidden/refused without it |
| Registry | `sql/landlord_schema.sql`, `sql/landlord_migrations/landlord_002_branch_api.sql`, grant in `docker/initdb/05-grants.sh` |
| Operator tool | `bin/console app:branch:link <parent> <branch> --url=… [--grade=group|network] [--rotate] [--show-token]` |
| Aggregator | `MultiBranchRepository` keeps the F3.4 row shape; adds `excluded[]` for currency mismatches |
| Settings screen | `BranchAdminController` + `BranchLinkRepository` + `templates/setting/branches.html.twig` + `pages/branches.js`: add branch (tenant + provisioning job + link), test/rotate/pause/remove, free supply request/accept/reject |
| Permission | `settings.branches` in the catalogue + rail; role 1 bypasses |
| B3 transfers (tenant) | `sql/migrations/db_upgrade_049_branch_transfers.sql`: `stock_transfers`, `stock_transfer_items`, `tenant_sync_state`, `inventory_movement` |
| B3 code | `src/Branch/StockTransferRepository.php` (dispatch/receive/cancel, mirror, documents), `BranchDocument` + `BranchDocumentPuller`, `BranchApiController` documents/status GETs, `branch:pull` + `branch:poll-status`, `StockTransferController` + `/stock_transfers` screen |
| B3 permissions | `stock.transfer.view`, `stock.transfer.send`, `stock.transfer.receive` |

Runtime switches:

- `SP_BRANCH_SOURCE` — unset/`auto`: API as soon as one active `grade='group'` link exists, otherwise the
  dev DB adapter. `db`/`api` force one. The existing demo has no links, so it keeps the four legacy
  branches.
- Development only: `PHP_CLI_SERVER_WORKERS` is set in `docker-compose.yml` because `php -S` is
  single-process and would deadlock calling its own tenant host.

Evidence: with `demo → acme` and `acme → demo` links, acme pulled demo over HTTPS-style GET and got
**opening 100, closing 96, 5 sold, ₦7,500**; a corrupted hash produced `token rejected`; a dead port
produced `unreachable`; GHS on the branch produced `excluded (GHS)` and a zero total. Links and changed
settings were removed afterwards. PHPUnit: 29 tests (LinkToken + the API contract).

B2 evidence: **Add branch** created `testbranch` (tenant + queue job + active link); the CI3 worker
provisioned it (database → schema → migrations → identity → grant → domain → active); **Test** answered;
Pause removed it from the report and Activate restored it. A **free supply request** from demo to acme was
accepted by acme and appeared active on both sides. The branch database, tenant, domain, queue job, links
and the temporary `branches` plan flag were removed afterwards.

B3 evidence (2026-12-17): migration `db_upgrade_049` applied to `demo` and `acme` through the CI3 worker.
A draft transfer of 2 × DEMO001 (unit cost 1000) dispatched from demo: stock fell 96 → 94 and
`inventory_movement` gained the out row. `branch:pull --tenant=acme` fetched it over GET and created the
mirror row (`direction='in'`, same `supply_ref`, cursor saved). Acme confirmed 1 of 2: stock rose
100 → 101, the shortage was recorded, and `branch:poll-status --tenant=demo` moved the sender row to
`received`. A second transfer (1 unit) dispatched then cancelled returned the stock exactly (94 → 93 → 94).
All transfer rows, movements, sync state, the temporary link and stock changes were removed afterwards.
PHPUnit 37/37 (including 8 document-contract cases); `lint:twig` 131; i18n 1185 keys clean; parity 231
routes.

---

# 10. Phases (additive, each gated on approval)

| Phase | Delivers | Touches |
|---|---|---|
| **B0 — seam** | `BranchSource` interface, `BranchDirectory` reading registry, `DbBranchSource` wrapping today's code, feature flag | **Built 2026-12-13** |
| **B1 — report API** | Branch-side `ping` + `report` endpoints, token validation, `ApiBranchSource`, unavailable/currency handling, contract tests | **Built 2026-12-13** |
| **B2 — directory UI** | Settings → Branches (status, URL, test, rotate) behind the `branches` plan feature; branch creation under a parent; free supply-link request/accept screen; landlord oversight | **Built 2026-12-13** (create queues the existing worker; landlord panel is later) |
| **B3 — transfers** | Transfer tables, dispatch/receiver-confirm/cancel, `branch:pull` + status polling, transfer view (items + unit-cost amount), movement log source column | **Built 2026-12-17** |
| **B4 — supply** | Supply sale, supply payload, buyer PO auto-created, receive → ledger (pay now or settle later), outbox + retries | **Built 2026-12-17** (migration 050, POS linked customer + supply outbox, PO auto-create, dashboard notification) |
| **B5 — hardening** | snapshots/“as of”, rate limits, isolation + contract tests, i18n sweep, handouts | — |

Every phase ends with the existing gates: `php -l`, `lint:twig`, `app:i18n:check --strict`,
`app:parity:scan --check`, PHPUnit, 390/360 px, and a manual page for any new screen.

---

# 11. Decision log and what is still open

## 11.1 Decided in the 2026-12-13 review

| # | Question | Answer |
|---|---|---|
| Q1 | Are branch tenants reachable? | **Yes — every branch tenant is reachable over HTTPS.** HQ pulls reports directly; no tunnel/push. |
| Q2 | Who creates a branch? | The **branch capability** (plan feature `branches`) lets a tenant create child tenants under it. Creating the branch creates the group link; no separate activation/API step. |
| Q3 | Transfer approval | **Sender dispatches, receiver confirms.** Stock enters only on the receiver's confirmation, so the receiving shop is aware of what arrived. |
| Q4 | Transfer amount basis | **`unit_cost`** — the transfer view shows a valuation, not a price owed. |
| Q5 | Supply links | **Free request + accept** for any tenant; grants supply and transfers, but **not** the group financial report. |
| Q6 | Build order | **Transfers first (B3), supply later (B4)** on the same transport. |
| Q7 | Supply payment | Goods land in the buyer's **PO**; the **buyer** chooses at receipt to pay now or settle later through the supplier ledger. |
| Q8 | Transfer direction | Symmetric: a branch may transfer to HQ as well. |
| Q9 | Branch vs outlet wording | **Branch** = linked tenant; **Outlet** = a location inside one. Never mixed. |

## 11.2 Still open (each blocks only the phase named)

| # | Question | Blocks | My recommendation |
|---|---|---|---|
| Q10 | Are product codes identical across linked tenants, or mapped? | B4 (supply) | `code` default, `map` per link (`INTER_TENANT_TRADE` §4.3) |
| Q11 | Is every branch in the same currency? | B1 (report) | Require one currency; a mismatch is shown and excluded from the total |
| Q12 | Offline branch: last snapshot (“as of …”) or only “unavailable”? | B5 | Snapshot in B5; until then, unavailable with a reason |
| Q13 | Who at HQ may see branch figures? | B1/B2 | Owner role plus a new `branches.report.view` permission |
| Q14 | Does the report stay sales + stock only? | B1 | Yes for v1; the contract version leaves room for totals later |
| Q15 | Does a supply link also see the partner's multi-branch report? | B1 | **No** — financials stay inside the group link |

---

# 12. Appendix — examples

## 12.1 Unavailable + currency mismatch in the screen

```json
{
  "ok": true,
  "data": {
    "branches": [
      { "key": "goruba", "name": "Goruba Branch", "available": true,
        "currency": "NGN", "opening_qty": 100, "closing_qty": 96,
        "qty_sold": 5, "sales": "7500.00", "lines": 1 },
      { "key": "jibia", "name": "Jibia Branch", "available": false,
        "reason": "timeout", "opening_qty": 0, "closing_qty": 0,
        "qty_sold": 0, "sales": "0.00", "lines": 0 },
      { "key": "accra", "name": "Accra Branch", "available": true,
        "currency": "GHS", "excluded_reason": "currency_mismatch",
        "opening_qty": 10, "closing_qty": 8, "qty_sold": 2,
        "sales": "40.00", "lines": 1 }
    ],
    "rows": [ "… only NGN branches …" ],
    "summary": { "qty_sold": 5, "sales": "7500.00", "lines": 1, "reporting": 1 },
    "unavailable": ["Jibia Branch"],
    "excluded": ["Accra Branch (GHS)"]
  }
}
```

## 12.2 Transfer document (receiver pulls)

```json
{
  "ok": true,
  "data": {
    "contract": 1,
    "ref": "TRF-hq-0007",
    "kind": "transfer",
    "from": { "key": "hq", "name": "Head Office" },
    "to":   { "key": "goruba" },
    "issued_at": "2026-12-13T10:02:00+01:00",
    "currency": "NGN",
    "lines": [
      { "product_code": "DEMO001", "product_name": "Demo Product",
        "qty_sent": 12, "unit_cost": "1000.00", "amount": "12000.00" }
    ],
    "totals": { "amount": "12000.00" }
  }
}
```

No `purchase_order`, no `supplier_ledger`, no `orders`: on receipt it becomes `stock_transfers`
(`direction='in'`) + `stock_transfer_items` + a movement log entry.

## 12.3 Supply document (receiver pulls, PO appears, buyer settles now or later)

```json
{
  "ok": true,
  "data": {
    "contract": 1,
    "ref": "SUP-hq-21",
    "kind": "supply",
    "from": { "key": "hq", "name": "Head Office" },
    "to":   { "key": "goruba" },
    "issued_at": "2026-12-13T13:35:00+01:00",
    "currency": "NGN",
    "lines": [
      { "supplier_code": "DEMO001", "name": "Demo Product",
        "qty": 10, "unit_price": "1400.00", "unit_cost": "1000.00", "amount": "14000.00" }
    ],
    "totals": { "subtotal": "14000.00", "tax": "0.00", "grand_total": "14000.00" },
    "payment": { "status": "pending", "settle": "buyer_choice" }
  }
}
```

On pull the buyer creates the PO with `supply_ref` unique (exactly once), shows **"Supplied by HQ"**, and
receives it into stock + supplier ledger. **Payment is never assumed on arrival**: on the receive
screen the buyer either marks it **Paid in full** or **Not paid - settle later** on the supplier ledger.

## 12.4 Pull sequence

```mermaid
sequenceDiagram
    participant HQ as HQ tenant
    participant BR as Branch tenant
    Note over HQ,BR: Report (on demand)
    HQ->>BR: GET /api/branch/v1/report?from&to
    BR-->>HQ: lines + totals (or timeout → unavailable)
    Note over HQ,BR: Transfer (scheduled)
    HQ->>HQ: create transfer, stock out, status=dispatched
    BR->>HQ: GET /api/branch/v1/documents?kind=transfer&since=cursor
    HQ-->>BR: transfer document
    BR->>BR: mirror row (supply_ref unique), confirm → stock in
    HQ->>BR: GET /api/branch/v1/documents/TRF-hq-0007/status
    BR-->>HQ: received
    Note over HQ,BR: Supply (scheduled, same pull)
    BR->>HQ: GET /api/branch/v1/documents?kind=supply&since=cursor
    HQ-->>BR: supply document
    BR->>BR: create PO (supply_ref unique) → receive → supplier ledger
    Note over BR: buyer pays now or settles later in their own ledger
```

---

# 13. Definition of done for this design

- [x] Q1–Q9 answered and recorded (§11.1).
- [ ] Q10–Q15 answered (§11.2).
- [x] The report contract (§6.1) implemented and contract-tested.
- [x] The document contract (§6.2) implemented for transfers (**B3**); supply (**B4**) still proposed.
- [x] Token storage/rotation implemented (§7).
- [x] B0/B1 built; B2 built (branch creation + supply links); B3–B5 remain (§10).
