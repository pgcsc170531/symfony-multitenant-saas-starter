---
title: Inter-tenant trade, stock transfer, and sale recipient changes
status: PROPOSAL — for review, nothing implemented
author: design conversation, 2026-12-08
audience: product owner + engineering
related:
  - docs/online/MULTITENANT.md (§5 resolution, §6 isolation matrix, §20.7 PaySync reference)
  - docs/online/PROVISIONING.md (additive migrations, protected tables)
  - docs/online/BRANCH_NETWORK.md (2026-12-13 — replaces the transport in §4.5/§6.5 with a GET pull)
  - docs/STATUS.md (§2.11–2.13 the flows these features extend)
  - AGENTS.md (§2 non-negotiable rules, §7 feature specs, §10 security)
---

> **Transport superseded (2026-12-13).** The links, tables, payloads and state machines below are
> still the design. The transport in §4.5 option C and §6.5 (a privileged worker writing the other
> tenant's database) is replaced by the GET-only branch API in
> [`BRANCH_NETWORK.md`](BRANCH_NETWORK.md): the receiver pulls documents, the sender polls the
> receiver's status, and no request ever writes into another tenant's database. Read this document's
> data model with that transport.

# 1. The ask, in one paragraph

A group owns several Salepoint tenants (five to ten shops). One tenant is the **superior** — it
supplies the others. At its till the cashier hand-picks goods, and at payment chooses a **linked tenant**
as the buyer instead of a person. The sale is rung exactly as it is today (cash or debit, receipt,
ledger). Instantly — or as soon as the network allows — those items appear in the **buyer's purchase
order**, listing the superior as the supplier. When the buyer receives that PO the goods enter its
inventory and a payable appears in its **supplier ledger**. Separately: a sale is sometimes filed to the
wrong customer, and today the workaround is *delete the sale and re-enter it*; we want a first-class
**change-of-recipient** that moves the sale, its items, its history and its ledger effect to the right
customer without destroying the record. And where two shops belong to the same owner, goods may move
between them **without a sale and without a payment at all** — a plain **stock transfer** with a
movement log: A's stock goes down, B's goes up, nobody owes anybody.

Three features, one document, because they share the same plumbing (why the goods moved, who is owed,
what the audit trail looks like).

---

# 2. What already exists (measured, not assumed)

Everything below was read from the running code and the live `sp_demo` schema on 2026-12-08.

| Piece | Reality today | What it gives us |
|---|---|---|
| Tenancy | `application/hooks/TenantBoot.php` → `Tenancy/TenantResolver` → `SP_TENANT_DB`; `config/database.php` builds `default` from that constant | One request = one tenant. **A runtime request can never reach another tenant's DB.** |
| Privileged DB access | `Tenancy/TenantSchema::connect($database)` | A *worker* can open any tenant DB by name. This is the only place cross-tenant writes may happen. |
| Registry | `tenants` (`tenant_key`, `name`, `db_name`, `status`, `plan_id`…), `tenant_domains`, `platform_hosts`, `subscriptions` | Identity of every tenant; nothing links two of them commercially yet. |
| Worker | `controllers/Worker.php` → `run`, `migrate`, `enforce`, `dunning`, `status` (CLI only) | The natural home for a `supply` / `deliver` command. |
| Purchase order | `purchase_order` (supplier snapshot, `subTotal`, `tax`, `grandTotal`, `sale_value`, `return_change`, `status` 2 = sent, 3 = received); `purchase_order_items` (`ordered_qty`, `received_qty`, `cost`, `price`) | The buyer-side receiving machine already exists and works (verified end-to-end today). |
| Supplier ledger | `supplier_ledger` (`entry_type` debit/credit, `amount`, `reference_id`, `note`, `balance_after`, `payment_date`) | The "money we owe the supplier" record already exists. |
| Customer ledger | `customer_ledger` (debit/credit, `reference_id`, `balance_after`, `deleted_at`) + `Constant_model::customer_balance()` — the single balance rule | A linked tenant's receivable can ride on this unchanged. |
| Sales edit audit | `sale_edits` (`order_id`, `edited_user_id`, `old_grandtotal`, `new_grandtotal`, `before_json`, `after_json`, `note`, `settle_mode`) | Already the audit trail for sale edits — the natural home for recipient changes. |
| Payments | `order_payments` (per order, method, `unpaid_amt`) | Belong to the order, not the customer — so a recipient change moves no payment rows. |
| Sale receipt | `print_invoice.php` / `print_invoice_a4.php` — paid = receipt, debit = invoice | Document type already distinguishes money now vs money later. |

**Conclusion:** we do not need a new commerce engine. We need (a) a **link** between two tenants, (b) a
**transport** that carries goods facts from A to B, and (c) three **additive** tables plus a handful of
columns. Everything the shopkeeper sees — PO, receive, inventory, supplier ledger, customer ledger,
statement, repayment list, aging — already works on data those tables produce.

### 2.1 PaySync reference (AGENTS.md §2 rule 10)

`/home/ibrahim/projects/paysync` has **no** equivalent feature: it is a payroll product and its
multi-tenancy answers isolation, provisioning and billing, not goods movement between two tenants of the
same owner. So this design is new ground, with one deliberate borrowing: the **step-logged, retryable
worker job** shape of `app/Commands/TenantWork.php` + `TenantEnqueue.php` (claim → do → log a step →
retry with a reason). Isolation rules from `docs/MULTI-TENANCY.md` are respected unchanged: a request
never resolves another tenant's tables.

---

# 3. Glossary

| Term | Meaning |
|---|---|
| **Superior tenant** | A tenant allowed to sell to other tenants. It is *also* an ordinary shop — it sells to people all day. |
| **Linked (buyer) tenant** | A tenant that buys from a superior. |
| **Link** | The registry record joining one superior to one buyer, with its own status and product-matching mode. |
| **Supply sale** | A sale rung at the superior's till whose recipient is a linked tenant. |
| **Delivery** | The act of pushing a supply sale into the buyer's purchase order. |
| **Transfer** | Goods moved between two tenants of the same owner with **no sale and no payment**. |
| **Recipient change** | Re-pointing an existing sale from one customer to another, moving its ledger effect. |

---

# 4. Part A — the supply network (superior sells to linked tenants)

## 4.1 The flow the owner described

```mermaid
sequenceDiagram
    actor Cashier
    participant A as Superior tenant (till)
    participant Q as Supply outbox (in A's DB)
    participant W as Worker (CLI, every minute)
    participant B as Buyer tenant DB
    actor StoreB as Buyer's storekeeper

    Cashier->>A: pick 10 items, Payment
    Cashier->>A: recipient = "Green Valley Stores" (linked tenant)
    Cashier->>A: Cash  or  Debit
    A->>A: order + order_items + order_payments (unchanged)
    A->>A: receipt printed (unchanged)
    A->>Q: enqueue delivery (sale_ref, items, prices)
    A-->>Cashier: "Sale complete — goods sent to Green Valley"
    W->>Q: claim pending row
    W->>B: INSERT purchase_order (status 2) + items  (idempotent on sale_ref)
    W->>Q: mark delivered + step log
    StoreB->>B: sees PO "Supplied by HQ"
    StoreB->>B: Receive → inventory + (auto-created supplier) supplier_ledger credit
```

Two independent guarantees matter and are the whole point of the design:

1. **The till never waits on another tenant.** A sale completes even if the buyer's tenant is suspended,
   asleep, or being migrated. Delivery is a job, not part of the till's transaction.
2. **Delivery is exactly-once.** A unique key (`purchase_order.supply_ref`) in the *buyer's* database
   makes a duplicate delivery impossible even if the worker crashes between the write and the
   acknowledgement.

## 4.2 Who is the "customer" on a supply sale? — the key modelling decision

The buyer is a **company**, not a person. Two candidate models:

| | Model 1 — buyer is a customer row (`kind='linked_tenant'`) | Model 2 — buyer is a separate receivable table |
|---|---|---|
| Ledger | Reuses `customer_ledger`, `customer_balance()`, repayment list, statement, aging — all unchanged | New ledger, new balance rule, new screens |
| Screens | The buyer appears in **Customers** with a badge, like the walk-in account does today | New "inter-company" screens |
| Risk | A person and a tenant could be confused if not labelled | Duplicate concepts, double maintenance |
| Fits "integrate the previous development" | Yes — that is exactly how the old system behaved (the tenant was picked as a customer) | No |

**Recommendation: Model 1.** When a link is activated we create (or adopt) one `customers` row in the
superior's tenant DB:

```
customers.kind            ENUM('person','walkin','linked_tenant')  NOT NULL DEFAULT 'person'
customers.linked_link_id  INT NULL          -- registry tenant_links.id
customers.linked_tenant   VARCHAR(40) NULL  -- registry tenants.tenant_key (display only)
```

That row is created locked: not deletable, not editable to a different kind, excluded from "receive
payment from a person" quick pickers *unless* the shop is settling that tenant's account (it should be,
actually — see 4.8). The existing `customers.kind = 'walkin'` pattern (the walk-in account badge) is the
precedent to copy, not invent.

*Consequence to accept:* the group's books will show "Green Valley Stores" as a debtor of HQ inside HQ's
customer list. That is correct — from HQ's point of view it **is** a debtor. The landlord console still
sees nothing of it (§6).

## 4.3 Product identity — the rule the old system forced, and what I propose instead

The old system required **every linked tenant to keep identical product IDs** so items could be posted.
That works, and it is fragile: it forces one catalogue on every shop, and a single edited code silently
breaks the chain.

Proposal: **per-link matching mode**, chosen when the link is approved.

| Mode | Behaviour | Use when |
|---|---|---|
| `code` *(default, = the old behaviour)* | Supplier's `product_code` must exist in the buyer's `products.code`. Missing codes are **not** auto-created; the PO arrives with those lines flagged `unmatched` and the buyer must create or map them before receiving. | Shops already standardised on shared codes. |
| `map` | The buyer keeps a mapping table; unmatched codes are offered a "create local product" action on receipt (name, prices copied from the delivery). | Different catalogues, same owner. |

Additive table in the **buyer's** tenant DB (only used by `map` mode):

```sql
CREATE TABLE `link_product_map` (
  `id`            INT NOT NULL AUTO_INCREMENT,
  `link_id`       INT NOT NULL,             -- registry tenant_links.id
  `supplier_code` VARCHAR(499) NOT NULL,
  `buyer_code`    VARCHAR(499) NOT NULL,
  `status`        TINYINT NOT NULL DEFAULT 1,
  `created_user_id` INT NOT NULL,
  `created_datetime` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_link_supplier_code` (`link_id`, `supplier_code`)
);
```

Either way the buyer's PO keeps both codes (`supplier_code`, `local_code`) so the audit trail survives a
later re-mapping.

## 4.4 Registry: the link itself

New table in the **landlord** database (`sql/landlord_schema.sql`, new migration):

```sql
CREATE TABLE IF NOT EXISTS `tenant_links` (
  `id`                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_tenant_id` INT UNSIGNED NOT NULL,
  `buyer_tenant_id`    INT UNSIGNED NOT NULL,
  `status`             ENUM('invited','active','paused','revoked') NOT NULL DEFAULT 'invited',
  `match_mode`         ENUM('code','map') NOT NULL DEFAULT 'code',
  `price_source`       ENUM('retail','wholesale','supplier') NOT NULL DEFAULT 'wholesale',
  `credit_limit`       DECIMAL(15,2) NOT NULL DEFAULT 0.00,   -- 0 = no limit enforced
  `auto_deliver`       TINYINT(1) NOT NULL DEFAULT 1,
  `notes`              VARCHAR(255) NULL,
  `invited_by`         INT UNSIGNED NULL,
  `approved_by`        INT UNSIGNED NULL,
  `approved_datetime`  DATETIME NULL,
  `created_datetime`   DATETIME NOT NULL,
  `updated_datetime`   DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pair` (`supplier_tenant_id`, `buyer_tenant_id`),
  KEY `idx_buyer` (`buyer_tenant_id`, `status`)
);
```

Rules:

- **Both sides must consent.** A buyer requests (or a landlord operator creates the pair as `invited`);
  the supplier approves → `active`. Symmetrically the buyer can revoke without the supplier's consent
  (nobody should be forced to keep buying).
- `paused` stops new supply sales but keeps history and the ledger intact.
- A buyer may have **several** suppliers; a supplier may serve several buyers. Nothing here assumes one.
- Only `active` links appear at the till and in the buyer's PO source list.
- The **landlord console** may create/activate/revoke links (that is a commercial/tenancy fact) but it
  never reads either tenant's sales.

## 4.5 Transport: how the goods facts reach the other tenant

Three candidates were considered; the third is recommended.

| Option | What it is | Why not / why |
|---|---|---|
| **A. Direct cross-DB write inside the sale request** | During `Pos::insertSale`, `TenantSchema::connect($buyer_db)` and insert the PO there | Couples a till sale to another tenant's availability; a slow/offline buyer DB makes the cashier wait; the sale could half-commit. **Rejected.** |
| **B. HTTP push to the buyer's host** | `POST https://buyer.host/internal/supply` with a signed payload | Needed when the two tenants are on **different installations/servers**. Same coupling, plus secret rotation and SSRF surface. **Keep as an adapter for later**, not the default. |
| **C. Outbox + worker (recommended)** | Sale writes one row to the supplier's `supply_outbox`; a CLI worker delivers it into the buyer's DB | Sale never blocks; retries are natural; a suspended buyer just means the job waits; one privileged component instead of many. |

Recommended DDL — **in the supplier's tenant DB**:

```sql
CREATE TABLE `supply_outbox` (
  `id`             BIGINT NOT NULL AUTO_INCREMENT,
  `kind`           ENUM('sale_delivery','sale_reversal','stock_transfer') NOT NULL,
  `sale_ref`       VARCHAR(64) NOT NULL,        -- idempotency key (orders.id + tenant key)
  `link_id`        INT NOT NULL,                -- registry tenant_links.id
  `buyer_tenant`   VARCHAR(40) NOT NULL,        -- registry tenants.tenant_key
  `payload`        LONGTEXT NOT NULL,           -- JSON snapshot (§4.6)
  `status`         ENUM('pending','sending','sent','failed','skipped') NOT NULL DEFAULT 'pending',
  `attempts`       INT NOT NULL DEFAULT 0,
  `last_error`     VARCHAR(255) NULL,
  `step_log`       LONGTEXT NULL,               -- [{at, step, ok, note}] — the PaySync job shape
  `created_user_id` INT NOT NULL,
  `created_datetime` DATETIME NOT NULL,
  `sent_datetime`  DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_kind_ref` (`kind`, `sale_ref`),
  KEY `idx_status` (`status`)
);
```

Worker command (new): `php index.php worker supply [--limit=20] [--retry=5]`

1. claim up to N `pending`/`failed` rows older than a minute (`UPDATE … SET status='sending'` guarded by
   the row id, so two workers cannot take the same row);
2. resolve the buyer's DB name from the **registry** (`tenants.db_name`, must be `active` — a suspended
   tenant is `skipped` with a reason, retried later);
3. `TenantSchema::connect($buyer_db)` → insert PO + items inside one transaction;
4. on success `status='sent'`; on failure `attempts++`, `last_error`, back to `pending` with backoff;
5. every step appended to `step_log` so the supplier can see exactly where a delivery stopped.

**The mirrored side** (in the buyer's DB) for audit and for the reverse direction:

```sql
ALTER TABLE `purchase_order`
  ADD COLUMN `supply_ref`       VARCHAR(64) NULL,           -- idempotency key from the supplier
  ADD COLUMN `supplier_tenant`  VARCHAR(40) NULL,           -- registry tenant_key
  ADD COLUMN `supplier_link_id` INT NULL,
  ADD COLUMN `delivery_status`  ENUM('pending_review','ready','received') NOT NULL DEFAULT 'ready',
  ADD UNIQUE KEY `uniq_supply_ref` (`supply_ref`);
```

The unique key is the **exactly-once** guarantee. A redelivered job fails harmlessly on the key and is
marked `sent`.

## 4.6 What the payload carries (and what it must not)

```json
{
  "sale_ref": "hq-21",
  "supplier": { "key": "hq", "name": "Head Office", "phone": "...", "address": "..." },
  "buyer":    { "key": "green_valley" },
  "po_number": "SUP-hq-21",
  "po_date": "2026-12-08",
  "currency": "NGN",
  "lines": [
    { "supplier_code": "DEMO001", "name": "Demo Product",
      "qty": 10, "unit_price": 1400.00, "unit_cost": 1000.00 }
  ],
  "totals": { "subtotal": 14000.00, "tax": 0.00, "grand_total": 14000.00 },
  "payment": { "type": "cash" | "debit", "method": "Cash", "paid": 14000.00, "unpaid": 0.00 },
  "issued_at": "2026-12-08T13:35:00+01:00"
}
```

Never in the payload: the supplier's customer list, its other sales, its cost of goods beyond the line
cost the buyer is charged, or any customer's personal data. The buyer learns *what it bought and at what
price* — nothing more (isolation matrix, MULTITENANT.md §6).

## 4.7 On the buyer's side: receiving

Receiving is the **existing** `purchase_order/receivepo` screen — no new flow:

1. The PO appears with status "Sent to Supplier"; the status label becomes **"Supplied by HQ"** when
   `supplier_tenant` is set, and the detail shows the supplier tenant name.
2. `delivery_status='pending_review'` is used when `match_mode='code'` found unknown product codes: the
   Receive button explains which lines need a local product first.
3. Receive → `purchase_order_items.received_qty`, `inventory.qty` up (the paths I just repaired), and a
   **`supplier_ledger` credit** for the supplier tenant's shadow supplier row.
4. The shadow supplier row (`suppliers.kind='linked_tenant'`) is created on first delivery, exactly once
   (unique on `linked_link_id`), so the payable is traceable and the supplier never appears twice.

Additive columns so nothing else needs to change:

```sql
ALTER TABLE `suppliers`
  ADD COLUMN `kind`            ENUM('local','linked_tenant') NOT NULL DEFAULT 'local',
  ADD COLUMN `linked_link_id`  INT NULL,
  ADD COLUMN `linked_tenant`   VARCHAR(40) NULL;
```

## 4.8 Money between tenants (what we do *and do not* build now)

| Question | Answer in this proposal |
|---|---|
| Cash supply sale | Ordinary cash sale at the till. Buyer's PO is created; **no** payable in the buyer's ledger (it is already paid — `grand_total` arrives as a paid PO, `supplier_ledger` row only if the buyer records it as paid). |
| Debit supply sale | HQ carries a receivable on the shadow customer row; the buyer carries a payable on the shadow supplier row. Both ledgers exist today. |
| Settlement | **Out of scope for stage 1.** The buyer records a supplier payment in its own ledger; HQ records a receipt on the tenant's customer account. They are two independent documents that a human reconciles. True two-way settlement (one action crediting both books) is its own feature, listed in §8 as a decision. |
| Credit limit | Optional per link (`credit_limit`). When set and exceeded, the till refuses Debit for that buyer with a clear message (same "say why" pattern as the walk-in credit rule). |

---

# 5. Part B — change the recipient of a sale

## 5.1 Why not "delete and re-enter" (the current workaround)

Deleting a sale destroys the audit trail, breaks the receipt number sequence, orphans `order_payments`
and any `customer_ledger` rows already written, and — if the goods were delivered to a linked tenant —
leaves a purchase order in another tenant's database pointing at nothing. A recipient change must be a
**recorded movement**, not an erasure.

## 5.2 What "moving the record" means, precisely

| Record | Moves? | How |
|---|---|---|
| `orders.customer_id`, `customer_name`, `customer_email`, `customer_mobile`, `fullname` | yes | updated in place |
| `order_items` | no | they belong to the order, not the customer |
| `order_payments` | no | belong to the order; the payer is not a column today (see 5.5) |
| `customer_ledger` | **yes — by two new rows** | a `credit` on the old customer for the amount that was owed, and a `debit` on the new customer for the same amount. *Nothing is deleted, nothing is edited* — which is what makes the correction auditable and what keeps `customer_balance()` honest. |
| Deposit used on the sale | yes, if any | reverse the deposit `credit`-consumption entry on the old customer, re-apply on the new one |
| The receipt | new document | a *corrected* receipt prints (same sale id, "Revised" marker); the original stays printable from history |
| Supply delivery (4.x) | only while `pending` | after delivery the change needs a reversal (§5.6) |
| `sale_edits` | new row | `change_kind='recipient'`, `before_json`/`after_json` = old/new customer + balances |

## 5.3 The operation, step by step (one tenant, one transaction)

```mermaid
flowchart TD
  A[POST /sales/change_recipient] --> B{permission sales.reassign}
  B -- no --> X[403 / toast]
  B -- yes --> C[SELECT order FOR UPDATE]
  C --> D{order exists and belongs to this tenant}
  D -- no --> X
  D -- yes --> E{sale is not a delivered supply sale}
  E -- delivered --> Y[Refuse: reverse first]
  E -- ok --> F[Compute owed = grandtotal - paid_amt]
  F --> G[Insert credit row: old customer, owed]
  G --> H[Insert debit row: new customer, owed]
  H --> I[Move any deposit consumption]
  I --> J[Update orders.customer_id + snapshot columns]
  J --> K[Insert sale_edits change_kind=recipient]
  K --> L[Return revised receipt URL + both balances]
```

Contract of the endpoint (the §3.3 JSON shape):

```json
// POST sales/change_recipient  { order_id, new_customer_id, reason }
{ "success": true,
  "message": "Sale 21 moved from Zainab Yusuf to Green Valley Stores",
  "data": { "order_id": 21, "from": { "id": 46, "balance": 0 },
                              "to":   { "id": 61, "balance": 1500 },
            "moved": 1500, "receipt_url": "…/pos/view_invoice?id=21&revised=1" },
  "redirect": null }
```

## 5.4 Guards and edge cases (each one is a decision the review must confirm)

| Case | Proposed behaviour |
|---|---|
| Sale fully paid in cash | No ledger movement (nothing owed); only the name/history moves. Balance of both customers unchanged. |
| Sale on debit, partly paid | Move the **outstanding** amount only (credit old, debit new), never the paid part. |
| Deposit was spent on this sale | Reverse on old, re-apply on new (two rows each). Refuse if the new customer has no deposit left — with an explanation, since the money already left the old customer's balance. |
| Sale already returned / part-returned | Refuse by default; offer "move the return too" as a second, separate action in a later stage. |
| Sale created offline and not yet synced | Refuse until it syncs (the device owns the row). |
| Sale delivered to a linked tenant | Refuse with a pointer to §5.6. |
| New customer is the walk-in account | Allow, but warn: the receivable lands on the walk-in account, which cannot be chased. |
| New customer is a linked tenant | Allow (it is just a customer row of `kind='linked_tenant'`), and offer "also deliver to them" when the link is active. |
| Reason | **Required** free text (max 255), stored in `sale_edits.note`. |
| Who may do it | New permission `sales.reassign` (default: super admin + manager role, never a plain cashier). |
| Accounting period | If the sale predates the current financial period, still allow but flag it in the audit row (`period_note`). |

## 5.5 One gap this exposes

`order_payments` has no payer column: the table records *how much by which method*, not *from whom*. For
a fully-paid sale that is fine (the customer is the payer). If the shop ever takes money from a
third party (a relative pays), we cannot move "whose cash it was". **Proposal:** add
`order_payments.payer_customer_id INT NULL` at the same time — today it is simply filled with the sale's
customer, so the column is truthful from day one and future-proof.

## 5.6 A delivered supply sale must be reversed, not re-pointed

Once the buyer has a purchase order, changing the recipient would leave that PO lying. The correct
sequence is two audited actions:

1. **Reverse the delivery** (new action): writes a `supply_outbox` row of `kind='sale_reversal'`; the
   worker sets the buyer's PO to `delivery_status='reversed'` (never deletes it) and, if the buyer
   already received it, writes a compensating return PO rather than mutating history.
2. **Change the recipient** (§5.3), which then enqueues a **fresh delivery** for the new buyer.

Both steps are visible in the supplier's audit trail and in the buyer's PO history. This is deliberately
two actions: one clicks are cheap, wrong stock is not.

---

# 6. Part C — stock transfer between two tenants (no sale, no payment)

## 6.1 When this is the right tool

Same owner, two shops, goods physically moved. **Nobody sold anything**, so:

- no customer receivable,
- no supplier payable,
- no purchase order with a price,
- but there **must** be a movement log, and both inventories must change.

Calling it a transfer (not a purchase) also means it must not inflate either shop's sales, P&L revenue, or
supplier exposure.

## 6.2 Data model (both tenants get the same tables; each is the mirror of the other)

In the **sender's** DB:

```sql
CREATE TABLE `stock_transfers` (
  `id`               BIGINT NOT NULL AUTO_INCREMENT,
  `transfer_no`      VARCHAR(40) NOT NULL,
  `direction`        ENUM('out','in') NOT NULL,
  `counter_tenant`   VARCHAR(40) NOT NULL,          -- registry tenant_key
  `counter_name`     VARCHAR(190) NOT NULL,         -- snapshot
  `link_id`          INT NULL,                      -- the same tenant_links row
  `outlet_id`        INT NOT NULL,                  -- which shop/branch moved it
  `status`           ENUM('draft','dispatched','received','cancelled') NOT NULL DEFAULT 'draft',
  `note`             VARCHAR(255) NULL,
  `supply_ref`       VARCHAR(64) NULL,              -- pairs the two rows, idempotency key
  `created_user_id`  INT NOT NULL,
  `created_datetime` DATETIME NOT NULL,
  `dispatched_datetime` DATETIME NULL,
  `received_datetime`   DATETIME NULL,
  `received_user_id`    INT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_supply_ref` (`supply_ref`),
  KEY `idx_status` (`status`)
);

CREATE TABLE `stock_transfer_items` (
  `id`            BIGINT NOT NULL AUTO_INCREMENT,
  `transfer_id`   BIGINT NOT NULL,
  `product_code`  VARCHAR(499) NOT NULL,
  `product_name`  VARCHAR(499) NOT NULL,
  `qty_sent`      DECIMAL(11,3) NOT NULL DEFAULT 0,
  `qty_received`  DECIMAL(11,3) NOT NULL DEFAULT 0,
  `unit_cost`     DECIMAL(11,2) NOT NULL DEFAULT 0,   -- for valuation only, NOT a payable
  PRIMARY KEY (`id`),
  KEY `idx_transfer` (`transfer_id`)
);
```

Mirror rows land in the receiver with `direction='in'`, same `supply_ref`, `status='dispatched'` until
its storekeeper confirms.

## 6.3 State machine

```mermaid
stateDiagram-v2
    [*] --> draft: sender builds the list
    draft --> dispatched: Dispatch (stock leaves A)
    draft --> cancelled: discard
    dispatched --> received: B confirms (stock enters B)
    dispatched --> cancelled: A cancels before B confirms (stock returns to A)
    received --> [*]
    cancelled --> [*]
```

| Transition | Effect on A | Effect on B | Log |
|---|---|---|---|
| dispatch | `inventory.qty -= qty_sent` at `outlet_id` (refuses if it would go below zero unless oversell is allowed); `daily_inventory` row | row created, `status='dispatched'`, **no** stock change yet | `inventory_movement` ref `TRF-…` |
| receive | nothing | `inventory.qty += qty_received` (may differ from sent — shortage recorded); `daily_inventory` row | `inventory_movement` ref `TRF-…` |
| cancel (after dispatch) | `inventory.qty += qty_sent` | row `status='cancelled'` | both sides audited |

## 6.4 What it must never touch

`orders`, `order_payments`, `purchase_order`, `supplier_ledger`, `customer_ledger`, sales reports, P&L
revenue, supplier payables. A transfer is inventory plus a movement log — nothing else. (The "Goods
movement log" report in §7 can show purchase deliveries and transfers side by side without ever mixing
their accounting.)

## 6.5 Transport

Identical mechanism to §4.5 — the same `supply_outbox` with `kind='stock_transfer'`, the same worker
command, the same idempotency key. One transport, three payload kinds. Cheaper to build, one place to
debug.

---

# 7. Screens (new) and where they live

| Screen | Route (new, additive) | Who |
|---|---|---|
| Links list / invite / approve / pause | `setting/supply_links` (+ AJAX CRUD) | Super admin; the supplier side approves |
| Linked-tenant picker at the till | inside `pos_tw.php` payment modal — a second section next to Customers | cashier |
| Delivery queue (what is pending / failed and why) | `setting/supply_outbox` (read-only list + retry button) | super admin |
| Buyer: PO with "Supplied by HQ" | existing `purchase_order/viewpo` (label + supplier block) | buyer |
| Change recipient | button on `pos/view_invoice` + modal | `sales.reassign` |
| Transfers | `stock_transfers` list + `create` + `receive` | `stock.transfer.send`, `stock.transfer.receive` |
| Goods movement log | extend `reports/product_movement` with a `source` column (`sale|purchase|transfer|return`) | any report user |
| Landlord: link oversight | landlord `Tenants → show` gains a "Links" panel (statuses only) | platform operator |

All new screens: Tailwind + Alpine, AJAX with the §3.3 JSON shape, translated EN/FR/AR, verified at
390 px, each with a manual page under `docs/manual/*/screens/`.

---

# 8. Decisions I need from you (the review agenda)

| # | Question | My recommendation |
|---|---|---|
| 1 | Who starts a link — buyer asks, supplier invites, or the platform operator sets it up? | Buyer **requests**, supplier **approves**, operator can do both. |
| 2 | Same product code mandatory, or mapping allowed? | Keep `code` as the default (their old behaviour), switch on `map` when catalogues differ. |
| 3 | Does a linked tenant appear in the supplier's **Customers** list? | Yes, as `kind='linked_tenant'` (same pattern as the walk-in badge). |
| 4 | Can one tenant buy from several superiors? | Yes — nothing in the model forbids it. |
| 5 | Which price does the buyer pay? | `wholesale` by default, configurable per link (`price_source`). |
| 6 | When is the PO created — at sale, at payment, or on a manual "send" click? | Automatically at sale completion; the queue retries; a manual retry lives in the outbox screen. |
| 7 | Do linked-tenant debit sales need a **credit limit**? | Yes, optional per link; refuse Debit with an explanation when exceeded. |
| 8 | Do we build **two-way settlement** now (one action settling both books)? | Not now — two documents, human reconciliation. It is the next feature. |
| 9 | Who may change a sale's recipient, and does it need approval? | Permission `sales.reassign`, mandatory reason, no approval step. |
| 10 | Transfers: same owner only, or any two linked tenants? | Same owner group only (a link with `link_type='group'`); buying is what the other link type is for. |
| 11 | What if a tenant is suspended mid-delivery? | Job waits (`skipped`, retried); the supplier sees the reason. Nothing is lost. |
| 12 | Do transfers affect stock valuation reports? | Yes, at `unit_cost`, both sides — but they must not appear as purchases or sales. |

---

# 9. Stages (each gated on your approval, additive migrations only)

| Stage | What it delivers | Migration |
|---|---|---|
| **S11 — Links** | `tenant_links` registry table, landlord panel, `setting/supply_links` screen, shadow customer/supplier rows, permissions | landlord + `db_upgrade_048` (customers.kind, suppliers.kind) |
| **S12 — Sell to a tenant** | linked-tenant picker at the till, `orders.supply_link_id`/`buyer_tenant`, credit-limit guard, receipt wording, outbox enqueue | `db_upgrade_049` (orders columns, `supply_outbox`) |
| **S13 — Delivery** | `worker supply`, buyer PO creation (idempotent), receive → inventory + supplier ledger, outbox screen + retries, unmatched-code review | `db_upgrade_050` (purchase_order supply columns, `link_product_map`) |
| **S14 — Change recipient** | endpoint, modal, ledger movement, deposit reversal, `sale_edits.change_kind`, revised receipt, delivered-sale reversal (§5.6) | `db_upgrade_051` |
| **S15 — Stock transfer** | transfer tables, dispatch/receive/cancel, movement log source column, report | `db_upgrade_052` |
| **S16 — Polish** | i18n pass, manual pages, handouts, 390 px verification, isolation tests for the new cross-tenant path | — |

Every stage ends with: `php index.php tests all`, `tools/check_help.php`, a new isolation test proving
tenant A still cannot read tenant B, and a manual page for each screen touched.

---

# 10. Risks, and how the design answers them

| Risk | Mitigation baked into this design |
|---|---|
| A delivered PO appears twice | `purchase_order.supply_ref` UNIQUE + idempotent job |
| A sale blocks because the buyer's DB is down | Outbox: the till writes one local row and returns |
| Wrong goods priced to the wrong shop | Payload snapshots name/qty/price at delivery; nothing is re-read later |
| Cross-tenant data leak | Payload carries only what was bought; privileged access is worker-only; new isolation test in S16 |
| Deleting a sale to "fix" the customer | Recipient change replaces it, and the audit row makes both parties (and both balances) visible |
| Transfers inflating revenue | Transfer tables are disjoint from `orders`; report shows a `source` column, never a sale row |
| A shop edits a product code and breaks the chain | `code` mode refuses unmatched lines with a clear message; `map` mode tolerates it |
| Plan limits (max_products) on the buyer | Delivery still arrives; `delivery_status='pending_review'` blocks *receiving* until a slot is free, with the reason shown |

---

# 11. What this proposal deliberately does **not** do

- No change to the POS sale math, the receipt layout logic, or the walk-in/credit rules.
- No change to `purchase_order` statuses (2/3 keep their meaning; we add a *delivery* dimension beside
  them).
- No new ledger engine: both ledgers are used exactly as they are.
- No cross-tenant read of business data from a normal request, ever.
- No deletion anywhere. Corrections are movements.
- Nothing is built until §8 is answered.

---

# 12. Acceptance criteria (how we will know each part is done)

**Supply network**
1. A sale to a linked tenant completes at the till with the buyer's tenant offline; the PO appears within
   one worker cycle after it comes back.
2. Receiving that PO raises the buyer's stock and writes exactly one supplier-ledger row.
3. Re-running the worker never creates a second PO (kill it mid-flight and retry).
4. A debit supply sale appears on the tenant's customer statement, and the balance is `customer_balance()`
   correct.
5. Tenant A's request path still cannot read tenant B's tables (isolation test).

**Recipient change**
6. Moving a debit sale moves the outstanding amount and leaves both customers' balances correct to the
   cent; the old receipt still prints.
7. `sale_edits` holds the before/after and the reason; the ledger shows four rows (reverse × 2, apply × 2)
   for a deposit case.

**Transfer**
8. Dispatch decrements A only; receive increments B only; a shortage (`qty_received < qty_sent`) is
   recorded and visible; cancel restores A exactly.
9. Sales, P&L and supplier payable are provably unchanged by a transfer.

---

# 13. Runtime question — is CodeIgniter 3 enough, or do we move to Symfony?

Raised at review on 2026-12-08, and it is the right question to ask *before* building the engine rather
than halfway through it. This section is the answer, with the evidence it rests on. Everything below was
read on disk, not remembered.

## 13.1 What the two stacks actually give us, measured

| Capability the supply network needs | Salepoint today (CI 3.1.11, PHP 7.4) | Edus / `grade-system` (Symfony 7.4, Doctrine 3.5, PHP ≥ 8.2) |
|---|---|---|
| Run work without a browser | `Worker.php` **already** CLI-only (`if (!is_cli()) exit`) — used today for `provision`, `migrate`, `enforce`, `dunning` | `bin/console`, 9 commands (`ProvisionTenantCommand`, `UpdateTenantSchemaCommand`, seeds…) |
| Recurring background work | none configured — no cron/worker service in `docker-compose.yml`; the worker runs when a human runs it | Messenger transports with `retry_strategy (max_retries 3, multiplier 2)` and a `failed` transport — **configured, but `src/` contains no `MessageBusInterface` / `dispatch()` call**, and no `messenger:consume` in Docker. Ready plumbing, not load-bearing yet. |
| Dependency injection | models loaded ad hoc (`$this->load->model`), no container | full container, constructor injection everywhere |
| Schema change control | ad-hoc `sql/migrations/db_upgrade_*.sql` applied by our own `TenantSchema` (good, but hand-made) | Doctrine migrations (`doctrine/migrations` ^4.0) — 2 migrations on disk |
| Decoupling side-effects from the request | none; a controller does everything inline | `Event` + `EventListener` + `EventSubscriber` (4 files) |
| Long-running daemon (websocket, live sync) | would have to be hand-rolled | `messenger:consume` supervisor |
| Domain tests without booting superglobals | hard — CI3 couples request and logic | straightforward |
| Runtime support | **PHP 7.4 = end-of-life since Nov 2022** | PHP 8.2+ |

## 13.2 The honest answer

**For the product surface: keep CodeIgniter.** It runs 200+ shops, every screen the cashier touches is
already there, and nothing in this proposal asks the shop UI to do anything new beyond one extra picker
and two buttons. Rewriting 25 controllers, ~90 views and three language packs would spend months to arrive
at the same screens, with fresh bugs in the code that takes the money.

**For the engine: CI3 is sufficient for stage 1 and not sufficient at network scale.** Concretely:

- A supply sale per minute across 5–10 tenants is *nothing*. A cron job ticking every minute against
  `supply_outbox` delivers that with room to spare. CI3's CLI bootstrap is already proven here.
- What CI3 does not give us is the vocabulary for the failure modes we are about to have: retry with
  backoff, dead-letter/quarantine of a poison message, per-tenant rate limiting, two workers taking the
  same job, scheduled reconciliation, and event fan-out when one sale must notify several buyers. Each of
  those would be hand-rolled. Hand-rolled queues become the least-tested part of a system — and here the
  queue is where **stock and money correctness** live.
- Note the asymmetry in the Edus evidence: Symfony gives you the *primitives*, but Edus itself has not yet
  routed a single message through its Messenger, and nothing runs `messenger:consume`. So "Symfony has an
  engine" is a statement about capability, not about proven throughput in your own platform either.

So the question is not "old framework vs new framework". It is: **how much of this engine do we want to
hand-roll, and how many tenants will it carry before we stop wanting to?**

## 13.3 Three options, priced

| | **A. Engine inside CI3** | **B. Extract the engine (Symfony service, CI3 keeps the UI)** | **C. Migrate everything to Symfony** |
|---|---|---|---|
| What it means | `supply_outbox` + `php index.php worker supply` on cron, hand-rolled retry/backoff/dead-letter | A second container (PHP 8.2 + Symfony 7.4 + Messenger) that owns delivery, transfers and reconciliation. It never serves a page; it reads/writes tenant DBs with the privileged account. CI3 keeps every screen and every sale. | Rewrite the shop on Symfony |
| Time | days (inside S12–S15) | +1–2 weeks on top of A (second image, kernel, console, shared config) — but it can be *added later without touching the shop* | months; 25 controllers, ~90 views, EN/FR/AR, live installs |
| Risk | hand-rolled queue is the weak spot; single worker; no poison-message quarantine | two runtimes to deploy and monitor; needs a composer.json and its own CI | regression risk in exactly the code that handles money; 200+ installs to support mid-migration |
| Buys us | the feature, now | retries/backoff/failed transport, supervised daemons, DI, testable domain services — for the engine only | a modern stack everywhere, eventually |
| AGENTS.md §2 rule 1 ("do not rewrite business logic") | respects it | respects it — the shop is untouched | **breaks it** in practice |

## 13.4 Recommendation

**A now, B when the network earns it, C not at all for this feature.**

Concretely: S11–S15 as written, with the outbox worker as a CI3 CLI controller. Every part of this design
is written so that the *transport* is the only thing that moves if we later pick B: `supply_outbox` rows
and their payloads are plain JSON, and `SupplyTransport` was already conceived as an adapter (§4.5). A
Symfony worker would consume the same table and write the same POs — no schema change, no shop change.

**The triggers that flip us to B** (any one of these, measured not felt):

1. sustained inbound deliveries above ~50/minute, or `supply_outbox` holding > 20k rows;
2. a real need for exponential backoff + a quarantine queue for poison payloads;
3. a need for long-running daemons (live sync, websockets) that cannot live in a request/CLI-tick cycle;
4. scheduled cross-tenant reconciliation across many timezones;
5. more than one consumer of the same domain event;
6. more than ~3 developers touching the engine at once;
7. wanting to unit-test settlement maths without booting CI3's request layer.

Until one of those is true, a second runtime is cost without benefit.

## 13.5 The more urgent problem is PHP 7.4, not CI3

The app image is `php:7.4-fpm-bullseye` — **out of security support since November 2022**. That is a bigger
risk to a hosted, multi-tenant product than the framework choice, and it is independent of this feature.
Two separate tracks, in this order:

1. **PHP 8.x for the app** (CI 3.1.11 on PHP 8 is workable but needs a compatibility pass: dynamic
   properties, `${var}` string interpolation, implicit nullable parameters, and the extensions we rely on).
   Treat as its own staged task with the test suite as the gate.
2. **Then** the engine decision above — noting that Symfony 7.4 needs PHP ≥ 8.2, so option B implies its
   own image regardless.

Worth recording: this repo still carries a `vendor/` full of **Symfony 7.4 / Doctrine 3.5 / Messenger**
packages (and PHPUnit, Monolog, Twig) from the Symfony application that was removed — with **no
`composer.json`** to go with it. Those files are dead weight: they cannot be updated, they bloat the
release, and they would mislead anyone who tries to run `composer install`. Cleaning that directory (or
restoring a `composer.json` if we go to option B) is a small, separate task.

## 13.6 How we verify this discussion (rather than argue it)

The decision above should be *proved* cheaply before S12, in one day, and the numbers written back into
this section:

**Spike 1 — CI3 worker, half a day.** Build `supply_outbox` + `worker supply` for real against two demo
tenants, then run five injections:

| Injection | Expected result |
|---|---|
| kill the worker between the PO insert and the acknowledgement | on restart: no duplicate PO (unique `supply_ref`) |
| enqueue the same sale twice | one PO |
| suspend the buyer tenant | job `skipped` with a reason, retried, delivered after resume |
| accept a payload with an unknown product code | PO arrives with the line flagged `unmatched`, nothing silently invented |
| queue 1,000 deliveries | measure wall-clock and rows/second; record it |

**Spike 2 — the same job in Symfony, half a day (only if anyone wants B).** `bin/console` command +
Messenger consuming the same `supply_outbox`, same five injections. Compare: lines of code, time to
deliver 1,000, behaviour under the kill test, effort to add a second consumer.

**Invariant tests that matter whatever framework wins** (these become part of `tools/` and CI):

1. **Exactly-once**: for a given `sale_ref`, `SELECT COUNT(*) FROM purchase_order` in the buyer = 1.
2. **Isolation**: a request on tenant A cannot read tenant B's tables (extend `tenant_isolation_test.sh`).
3. **Ledger identity**: `SUM(debits) − SUM(credits)` over `customer_ledger` equals `customer_balance()`,
   before and after a supply sale, a recipient change, and a settlement.
4. **Stock conservation**: for a transfer, `stock_A_before + stock_B_before == stock_A_after +
   stock_B_after` (per product), and no `orders` row exists for it.
5. **No orphan goods**: every received PO has exactly one `supplier_ledger` row.

**The gate**: S12 (the till picker) is not started until Spike 1's five results are in this document and
the option (A or B) is confirmed. Everything in S11 below is framework-neutral and is therefore built
either way.

## 13.7 The network effect — what changes when links open to strangers

"Buyer requests, supplier approves" is not just a permission rule: it turns purchase orders into a
supply graph. Three consequences worth deciding **before** it is built, because each changes what the
product is:

1. **Chains.** Links are pairwise, so `A → B → C` is structurally possible: A supplies B, B resells to
   C. The schema already allows it and nothing needs to change. What must *not* happen is automatic
   cascading — one sale at A must never silently create a PO at B *and* a PO at C. Every hop is a real
   sale someone rang at a till, with its own payment terms. The `tenant_links.grade` column records
   whether a link is `group` (same owner, transfers allowed per §6) or `network` (a commercial
   relationship between different owners — no stock transfer, only sales and purchases).
2. **Discovery and trust.** The moment a tenant can request a link to a tenant it does not know, the
   platform becomes a marketplace: whose price is shown, what happens when a delivery is short, and who
   holds the money while they argue. That is a product and commercial decision, not a technical one.
   Recommendation: phase it. `group` links first (one owner, invited by the owner), `network` links only
   after the delivery path has run in production and the disputes process exists.
3. **Volume and shape.** A network means the buyer list is no longer ten — it is "anyone you are linked
   to". Two design consequences follow and are already in §4.4/§4.6: the till picker must search as you
   type and show recent buyers, and the delivery payload must stay small and self-contained so a job can
   be replayed a day later without re-reading the supplier's catalogue.

**On "this replaces the purchase order":** it does not, and it should not. The PO stays the only door
through which stock enters a shop (§4.7), which is what makes receiving, the payable and the audit trail
work. What changes is who *fills* the PO: today a human types it, after this a delivery job fills it from
a real sale. Removing the PO would remove the receiving step — and with it the only place where a buyer
confirms what actually arrived.


