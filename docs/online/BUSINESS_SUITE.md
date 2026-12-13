# Online business suite — investments, balance sheet, true profit

> **Status:** proposal. **Nothing here is shipped.** It starts only after the
> multi-tenant platform is live (`ONLINE_MULTITENANT_MIGRATION.md` stage S10).
> Date: 2026-12-05.
>
> Purpose: the hosted edition should feel like a real business system, not only a
> till. This document defines those words before any screen is drawn.

---

## 1. First, the words — agreed definitions

Ambiguous words make wrong software. These are the definitions this suite uses.

| Term | Definition | Never means |
|---|---|---|
| **Capital** | Money or assets the owner puts **into** the business | a sale, a loan repayment |
| **Drawing** | Money the owner takes **out** for personal use | an expense |
| **Investment** | A capital contribution **or** a long-lived asset bought to earn (shop fittings, freezer, generator) | stock bought for resale |
| **Stock value** | `SUM(inventory.qty × products.purchase_price)` — what the shelf cost | retail price |
| **COGS** | Cost of the units actually sold = `SUM(order_items.qty × order_items.cost)` | purchases in the period |
| **Gross profit** | Revenue − COGS | Revenue − expenses |
| **Operating profit** | Gross profit − operating expenses | after drawings |
| **True business profit** | Operating profit (drawings are *not* a cost) | cash in the bank |
| **Receivables** | Customer debit balances owed to the business (ledger) | unpaid invoices only |
| **Payables** | What the business still owes suppliers (purchase orders) | supplier totals ever bought |
| **Balance sheet** | Assets = Liabilities + Equity, at a date | a profit report |

**Rule P5 applies:** money is never a float. New tables use `DECIMAL(15,2)`.
Existing `double` columns are read, not changed, until the conversion stage (D11).

---

## 2. What already exists (verified)

| Capability | Where | Notes |
|---|---|---|
| Profit & loss report + graph + Excel export | `Pnl.php` (`index`, `pnl_report`, `pnl_graph_json`, `pnl_report_json`, `exportpnlReport`) | must be **reused**, not duplicated |
| Expenses with categories, per outlet, 30-day usage ordering | `Expenses.php`, `expense_categories` | operating costs live here |
| Cost per sold unit | `order_items.cost` | this is the COGS source; already stored per line |
| Purchase price and retail price per product | `products.purchase_price`, `retail_price` | wholesale added by `db_upgrade_005` |
| Stock quantity per outlet | `inventory` (`product_code`, `outlet_id`, `qty`) | duplicate rows are a known legacy issue |
| Customer ledger (debits/credits, outstanding) | `customer_ledger`, `orders.vt_status`, `paid_amt` | receivables source |
| Supplier purchase orders and payments | `purchase_order*`, `suppliers` | payables source |
| Returns (sales + purchase) | `return_items`, `return_purchases` | must be deducted from both revenue and COGS |
| Multi-outlet consolidation | `Reports::multi_branch_*` (legacy groups) | outlet vs branch: branches are separate tenants — see `BRANCH_NETWORK.md` |

**Not present anywhere in the app:** investment register, owner drawings, fixed
asset register, balance sheet, cash/bank accounts, stock valuation report, stock
turnover. (A search for `balance sheet` / `investment` finds only PHPExcel's
financial functions.)

**Unconfirmed:** whether `Pnl_model` already deducts `order_items.cost`. That is
the first thing to check when we start F1 — if it does, "true profit" is a
presentation change, not a new calculation.

---

## 3. The four screens this suite adds

### 3.1 Investments & capital (`/investments`)

What the owner has put in, and what the business owns long-term.

| Column | Meaning |
|---|---|
| Date | when it happened |
| Type | `capital_in` · `capital_out` (drawing) · `asset` · `valuation` |
| Description | e.g. "Freezer for drinks", "Opening capital" |
| Amount | `DECIMAL(15,2)` |
| Method / account | cash, bank, transfer |
| Status | active / disposed (assets only) |
| Who, when | audit |

Totals shown: capital in, drawings to date, net capital, fixed assets at cost,
fixed assets disposed.

### 3.2 Balance sheet (`/reports/balance-sheet?as_of=`)

Read-only, computed, with the identity check shown on screen
(`Assets − (Liabilities + Equity)` must be `0.00`; a non-zero line is displayed,
never hidden).

| Side | Lines | Source |
|---|---|---|
| **Assets** | Cash & bank · Receivables · Stock at cost · Fixed assets (net of disposed) | sales/expenses ledger, `customer_ledger`, `inventory`, investments |
| **Liabilities** | Supplier payables · Customer credit balances · Loans (manual entry) | `purchase_order*`, ledger credit, investments |
| **Equity** | Capital in · Retained profit · Less drawings | investments + P&L |

v1 derives **cash** as `receipts − payments` from the existing tables. A proper
cash/bank account ledger (`cash_accounts`, `cash_movements`) is F4 — not v1.

### 3.3 True profit (`/reports/profit?from=&to=`)

A single page, one column, no chart noise:

```
Revenue                (sales − sales returns)
− COGS                 (order_items.cost × qty, net of return items)
= Gross profit         ____ %
− Operating expenses   (expenses in period)
= Operating profit     ____ %
− Owner drawings       (shown, NOT deducted)
= Cash kept in business
```

Drawings sit **below** the profit line and are labelled as a distribution, because
subtracting them would understate profit and mislead a lender.

### 3.4 Stock value & dead stock (`/reports/stock-value`)

| Figure | Formula |
|---|---|
| Stock at cost | `SUM(qty × purchase_price)` |
| Stock at retail | `SUM(qty × retail_price)` |
| Potential margin | retail − cost |
| Dead stock | qty > 0 and no sale in 90 days |
| Turnover | COGS ÷ average stock value |

This is the report an owner actually uses to decide what to stop buying — and it
ties the inventory module to the investment story.

---

## 4. Data model (additive only)

```sql
-- Capital, drawings and long-lived assets. Nothing is ever updated in place;
-- a correction is a new row (immutable-ledger rule).
CREATE TABLE investments (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  entry_type      ENUM('capital_in','capital_out','asset','valuation') NOT NULL,
  name            VARCHAR(190) NOT NULL,
  amount          DECIMAL(15,2) NOT NULL,
  entry_date      DATE NOT NULL,
  payment_method_id INT NOT NULL DEFAULT 0,
  account_label   VARCHAR(60) NOT NULL DEFAULT 'cash',
  asset_id        INT NULL,              -- links a valuation/disposal to its asset
  note            TEXT NULL,
  status          TINYINT NOT NULL DEFAULT 1,
  created_user_id INT NOT NULL,
  created_datetime DATETIME NOT NULL,
  updated_user_id INT NOT NULL DEFAULT 0,
  updated_datetime DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE loans (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  lender          VARCHAR(190) NOT NULL,
  principal       DECIMAL(15,2) NOT NULL,
  balance         DECIMAL(15,2) NOT NULL,
  due_date        DATE NULL,
  note            TEXT NULL,
  status          TINYINT NOT NULL DEFAULT 1,   -- 1 open, 0 settled
  created_user_id INT NOT NULL,
  created_datetime DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

`site_setting` gets one additive flag pair:

```sql
ALTER TABLE site_setting
  ADD COLUMN finance_suite_enabled TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN fiscal_year_start CHAR(5) NOT NULL DEFAULT '01-01';
```

No existing table changes shape. No existing query is rewritten.

---

## 5. Where it sits in the product

- **Business types** (AGENTS.md §7.4) decide visibility, not code paths:
  - `general_merchant` — all four screens;
  - `wholesale_distributor` — balance sheet + receivables emphasised;
  - `pharmacy` — stock value/dead stock emphasised;
  - `restaurant_food`, `fashion_boutique`, `building_materials` — stock value only in v1.
- **Permissions**: new keys `finance.investments`, `finance.balance_sheet`,
  `finance.profit`, `finance.stock_value` in the existing `roles` /
  `role_permissions` system. Owner/super-admin only by default.
- **Language**: every label goes to `english/french/arabic` packs; Arabic RTL uses
  the same logical utilities as the rest of the app.
- **Help**: one manual page per screen in `docs/manual/{en,fr,ar}/screens/`
  (AGENTS.md §12), plus `tools/check_help.php` green.

---

## 6. Phases

| Phase | Deliverable | Acceptance |
|---|---|---|
| **F0** | Confirm what `Pnl_model` already computes; write one page of formulas | your sign-off on the definitions in §1 |
| **F1** | `stock-value` + `profit` reports, computed from existing data only | figures reconcile with PnL and with 3 hand-checked days |
| **F2** | Investments/capital register + permissions + audit | add/edit/dispose, balance carries to F3 |
| **F3** | Balance sheet with the identity check | `Assets − (Liabilities + Equity) = 0` on 30 days of real data |
| **F4** | Cash/bank accounts ledger (optional) | only if F3 shows the derived cash line is not trusted |

Each phase is one reviewable change, after the platform is live.

---

## 7. Decisions I need

| # | Decision | Options | Recommendation |
|---|---|---|---|
| **F-A** | Does an owner drawing reduce profit? | yes / **no, it is equity** | no — show it below the line |
| **F-B** | Stock valuation | purchase price / weighted average / **purchase price in v1** | purchase price first; weighted average later |
| **F-C** | Cash source | derive from transactions / **add cash accounts in F4** | derive first, measure, then decide |
| **F-D** | Fixed asset depreciation | none / straight line / manual valuation | **none in v1** — record disposals only |
| **F-E** | Fiscal year | calendar / configurable month | configurable (`fiscal_year_start`) |
| **F-F** | Do these reports open to staff? | **owner only** / role-based | owner only by default, grantable |

---

## 8. One clarification I need

You said the suite should cover *"investment, balance sheet, business profit"* and
also *"things that have to do with pleasure"*. I have read "pleasure" as a
transcription of **treasury** (cash and bank movement), which is why §3.2 derives
cash and F4 proposes cash accounts. If you meant something else — entertainment
spend, owner's personal use, or a customer-loyalty idea — say which, and I will
write it as its own small spec instead of guessing.
