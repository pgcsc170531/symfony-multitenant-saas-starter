---
title: Branch network — branch tenants, the read API, and the supply chain
status: PROPOSAL — for discussion, nothing implemented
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
> the group also carries a **supply chain**: linked tenants exchange goods either as **purchases** or as
> **transfers**.

This document proposes replacing the DB coupling with a **GET-only read API** between tenants, and it
settles how purchases and transfers travel over the same link. It is a discussion document: no code is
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
| **Purchase** | Goods sold by one tenant to another: a real sale at the seller's till, a real PO and payable at the buyer | Seller: `orders`; buyer: `purchase_order*`, `supplier_ledger` |
| **Transfer** | Goods moved between linked tenants with **no sale and no payment**; item + amount are shown in the transfer view for valuation only | `stock_transfers` + `stock_transfer_items` in both tenants |
| **Document** | An outbound purchase delivery or transfer, exposed by its owner for the other side to pull | Sender's `supply_outbox` / `stock_transfers` |

```mermaid
flowchart TB
    HQ["Tenant: Head Office<br/>(its own DB)"] --> O1["Outlet: Main Shop"]
    HQ --> O2["Outlet: Warehouse"]
    B1["Tenant: Goruba Branch<br/>(its own DB)"] --> O3["Outlet: Goruba Shop"]
    B2["Tenant: Jibia Branch<br/>(its own DB)"] --> O4["Outlet: Jibia Shop"]
    HQ -. "branch link (GET API)" .-> B1
    HQ -. "branch link (GET API)" .-> B2
    B1 <-. "supply: purchases / transfers" .-> HQ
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
| D4 | **The receiver pulls documents from the sender** | Purchases and transfers are eventually consistent; a branch being offline only delays them |
| D5 | **A transfer never creates a purchase record** | No `purchase_order`, no `supplier_ledger`, no sale; items + amount appear in the **transfer view** |
| D6 | **Transfers are inventory + a movement log only** | They never touch revenue, payables or receivables |
| D7 | The link registry is the **landlord `tenant_links` table** | One place knows every branch; no per-branch credentials in code |
| D8 | Tokens live in the registry, **never in a URL or in code** | HTTPS + bearer token, rotatable, scoped |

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

- **The branch computes, HQ aggregates.** Opening/closing use the branch's own `StockWalk`; the price
  column is `amount / qty_sold` (weighted average). HQ never re-derives a branch's stock.
- **Dates are plain `Y-m-d`, interpreted in the branch's timezone.** `generated_at` carries the offset.
- **Money is a decimal string** (`"7500.00"`); quantities are numbers. No JSON floats for money.
- **Currency is returned.** If it differs from HQ's, the branch is marked `currency_mismatch` and is
  **not** added to the grand total (adding NGN and GHS would be a lie).
- **No customer data, no costs beyond the sale amount** — the minimum that answers the report.
- `contract` is the version. HQ refuses a major it does not know and reports the branch unavailable with
  a reason (not a silent zero).

## 6.2 Documents (purchases and transfers)

The sender exposes its outbound documents; the receiver pulls them. This is the one mechanism for both
kinds, so there is one place to debug.

```http
GET /api/branch/v1/documents?kind=delivery|transfer&since=<cursor>&limit=50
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
need the opposite direction (HQ → branch), which assumes branch hosts are reachable — see Q1.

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
-- name for discussion; exact migration numbering comes with the build
ALTER TABLE tenant_links
  ADD COLUMN link_kind        ENUM('branch','supply') NOT NULL DEFAULT 'supply',
  ADD COLUMN api_base_url     VARCHAR(255) NULL,
  ADD COLUMN api_token_cipher VARBINARY(512) NULL,   -- encrypted with APP_SECRET
  ADD COLUMN api_token_rotated_at DATETIME NULL,
  ADD COLUMN api_scopes       VARCHAR(255) NOT NULL DEFAULT 'report:read,documents:read,status:read',
  ADD COLUMN last_ok_at       DATETIME NULL,
  ADD COLUMN last_error       VARCHAR(255) NULL;
```

- `link_kind='branch'` is the group relationship: it enables the multi-branch report and documents.
- `link_kind='supply'` is a trading relationship only (the `INTER_TENANT_TRADE` case).
- A branch link is created when the branch tenant is created under the parent (Q2).
- **The parent's UI**: Settings → Branches (list, status, URL, test connection, rotate token, remove).
- **The landlord console** sees link statuses only — never a tenant's numbers (isolation matrix).

Token lifecycle:

1. Created with the link, 32 random bytes, stored **encrypted** in the registry (both sides read the same
   row; neither stores it in code or in `database.php`).
2. Scope-limited: reports and documents only.
3. The branch validates the token against the link row and resolves **its own tenant** from it. A caller
   cannot name a tenant key; the token *is* the tenant (prevents cross-tenant reads).
4. Rotation: new token, both sides switch at the same read, previous valid for 24 h.
5. Every call is audited (`link_id`, route, status, duration) — not the payload.

Hardening:

- HTTPS required in production; plain HTTP allowed only for `localhost`/`*.localhost` in dev.
- `api_base_url` host must be under the platform's branch domain **or** explicitly approved by an
  operator (on-prem branches are a supported case — Q1).
- Rate limit per link (e.g. 60 requests/min), response size cap.
- Never put the token in a query string, log or error message.

---

# 8. Supply chain over the same link

## 8.1 Purchases (a real sale from one tenant to another)

Reuses `INTER_TENANT_TRADE` Part A, with the pull transport:

1. Seller rings the supply sale (unchanged: `orders`, `order_items`, receipt, ledger on the shadow
   customer).
2. Seller writes a `supply_outbox` row `kind='sale_delivery'`, `payload` as in §4.6, `status='pending'`.
3. Buyer runs `branch:pull`, GETs `/api/branch/v1/documents?kind=delivery`, creates the PO locally with
   `supply_ref` unique (exactly once), shows "Supplied by HQ".
4. Buyer receives the PO (existing screen) → inventory up, `supplier_ledger` credit.
5. Seller's `branch:poll-status` sees `received` and marks its outbox row sent.

The sale never waits on the buyer. A suspended/offline buyer leaves the row `pending`; the seller sees why.

## 8.2 Transfers (no sale, no payment, no purchase)

Reuses `INTER_TENANT_TRADE` Part C tables and state machine, with two deliberate clarifications:

- **No purchase record anywhere.** No `purchase_order`, no `purchase_order_items`, no `supplier_ledger`,
  no `orders`. The transfer is stock out (`direction='out'` at the sender) and stock in
  (`direction='in'` at the receiver), plus a movement log.
- **The transfer view shows items and amount.** The amount is `qty × unit_cost` (valuation), stored on the
  line; it is a document value, **not** a payable. This is the "item and amount are seen in the transfer
  view" requirement, and it is why the transfer view must not be mixed into purchase lists.

Flow: dispatch (stock leaves sender) → receiver pulls → receiver confirms (stock enters) → sender polls
status. A shortage is recorded as `qty_received < qty_sent`; the difference is a variance line, not a sale.

## 8.3 What must never happen

- A transfer appearing in a sales report, P&L revenue, purchase report or supplier ledger.
- A purchase appearing in the transfer view.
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

---

# 10. Phases (additive, each gated on approval)

| Phase | Delivers | Touches |
|---|---|---|
| **B0 — seam** | `BranchSource` interface, `BranchDirectory` reading registry, `DbBranchSource` wrapping today's code, feature flag | Symfony only; behaviour unchanged |
| **B1 — report API** | Branch-side `ping` + `report` endpoints, token validation, `ApiBranchSource`, unavailable/currency handling, contract tests | New branch API controller; no UI change |
| **B2 — directory UI** | Settings → Branches (status, URL, test, rotate), branch creation under a parent, landlord oversight | Permission, i18n, manual |
| **B3 — transfers** | Transfer tables, dispatch/receive/cancel, `branch:pull` + status polling, transfer view, movement log source column | Migrations, screens, manual |
| **B4 — purchases** | Supply sale, delivery payload, buyer PO/receive/ledger, outbox + retries | Migrations, POS, PO screens |
| **B5 — hardening** | snapshots/“as of”, rate limits, isolation + contract tests, i18n sweep, handouts | — |

Every phase ends with the existing gates: `php -l`, `lint:twig`, `app:i18n:check --strict`,
`app:parity:scan --check`, PHPUnit, 390/360 px, and a manual page for any new screen.

---

# 11. Open questions (the review agenda)

| # | Question | My recommendation |
|---|---|---|
| Q1 | **Network topology:** are branch tenants hosted by the platform with reachable HTTPS hosts, or can they be on-prem behind NAT? | Platform-hosted. If on-prem is required, HQ→branch GET needs a tunnel, or the report direction flips to branch-push (a different design). |
| Q2 | Who creates a branch: the HQ owner (Settings → Branches) or a signup + invite from the branch? | HQ owner creates it; provisioning creates the tenant DB and owner login; link auto-active. Invite flow later. |
| Q3 | Transfer approval: dispatch → receive confirmation (two-step), or auto-receive? | Two-step; the receiver confirms quantity, shortages are recorded. |
| Q4 | Transfer amount basis: `unit_cost`, retail or wholesale? | `unit_cost` (valuation), clearly labelled "value" — not a price owed. |
| Q5 | Do linked tenants need identical product codes, or mapping? | `code` default, `map` per link (as `INTER_TENANT_TRADE` proposes). |
| Q6 | Do you want **purchases** between branches at all now, or only transfers? | Build transfers first (B3); purchases after (B4). The link already supports both. |
| Q7 | Group currency: is every branch in the same currency? | Require one currency for the report; a mismatch is shown and excluded from the total, never silently added. |
| Q8 | When a branch is offline, show its **last snapshot** with “as of …”, or only “unavailable”? | Snapshot in B5; until then, unavailable with a reason. |
| Q9 | Who at HQ may see branch figures? | Owner role only (`reports.view` + a new `branches.report.view`). |
| Q10 | Should the report show only sales + stock (as today), or also payments/expenses/profit per branch? | v1 = sales + stock; the contract version leaves room to add totals later. |
| Q11 | Transfer direction: can a branch transfer **back** to HQ? | Yes — the receiver is whichever side is receiving; the link is symmetric for documents. |
| Q12 | Are branches and outlets ever the same thing in the owner's mind? | No. The UI must say **Branch** for a linked tenant and **Outlet** for a location inside one, and never mix the two words. |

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

## 12.3 Pull sequence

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
```

---

# 13. Definition of done for this design

- [ ] Q1–Q12 answered and recorded here.
- [ ] The report contract (§6.1) agreed, including money-as-string and currency handling.
- [ ] The document contract (§6.2) agreed for transfers and purchases.
- [ ] Token storage/rotation approved (§7).
- [ ] Phases B0–B5 approved, with B0/B1 as the first implementation slice.
