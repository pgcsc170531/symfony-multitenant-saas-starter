---
title: Symfony migration — domain map (what exists, where it goes)
status: inventory measured 2026-12-08 from the CI3 tree and the live schema
---

# 1. The size of the job (measured, not estimated)

| Thing | Count | Notes |
|---|---|---|
| Controllers | **32** | 25 are the shop (AGENTS.md §9 tasks); the rest are platform (Landlord, Console, Home, Signup, Subscription, Billing, Worker, Help, Notification, LangSwitch, Restaurant, Shop, Shopadmin, Tests) |
| Public methods (= routes) | **369** | includes AJAX endpoints; every one must have an owner after P6 |
| Views | **112** | page views + print windows + partials |
| Models | **30** | `Constant_model` is the shared one; `models/landlord/*` is the registry |
| Tenant tables | **65** | per tenant database; registry adds ~12 more |
| Language keys | **979** | preserved verbatim (D7) |
| Helpers / libraries | 7 / 5 | `api_helper` becomes `JsonResponder`; `Tenancy/*` becomes `App\Tenancy\*` |

Do **not** read 369 as "369 hand-written endpoints". Most are thin: a page route plus `/api/<noun>`
list/detail/save/delete. The per-controller table in §3 is the real unit of work.

# 2. Route ownership model

`config/parity.yml` (committed, generated initially from the CI3 router and reviewed by hand):

```yaml
# path pattern            owner        phase   notes
customers/view:           symfony      P2
customers/addCustomer:    symfony      P2
customers/insertCustomer: symfony      P2
customers/customer_history: ci3        —       waits for the ledger services
pos:                      ci3          —       P3
pos/insertSale:           ci3          —       P3
health:                   symfony      P0      internal only
```

`bin/console app:parity:check` fails CI when:

- a CI3 route is listed in neither column (`ci3` or `symfony`),
- a route is claimed by both,
- a `symfony` route returns HTML where the contract says JSON (checked by a smoke test).

# 3. Per-controller map (the unit of work)

Phase letters are from `00-PLAN.md` §5. "Views" counts files in `application/views/` whose route lives in
that controller. Every line is one task with the checklist in `01` §12.

| # | CI3 controller | Routes (rough) | Views | Key tables | Phase | Notes / traps |
|---|---|---|---|---|---|---|
| 1 | `Auth` | login, logout | 1 | `users`, `site_setting` | P0 | session contract (`sessionid,user_id,user_email,user_role,user_outlet`) must survive |
| 2 | `Dashboard` | index, notifications, out_of_stock, low_stock, expiring_soon, top_performing, dashboard_data | 1 | orders, inventory, expenses, products | P2 | masked values + tab widget are the reference UI |
| 3 | `Customers` | view, add/edit/insert/update/delete, search, report, customer_history + 3 history AJAX | 7 | customers, orders, customer_ledger, inventory | P2 | the ledger/services land here first |
| 4 | `Debit` | view, receive_payment, submit_ledger_payment, deposit_today, repayment_list, print_receipt, make_payment, exportDebit | 9 | customer_ledger, order_payments, customers | P2b | receipt PDF/print snapshot gate |
| 5 | `Sales` | list_sales, list_bills, retail_sales, sold_product_report, opened_bill, deleteSale, exportSales | 6 | orders, order_items, order_payments | P3 | large tables → server pagination + Alpine |
| 6 | `Pos` / `Pos1` | index, insertSale, hold, loadCustomer, getProductDetail, offline_* , edit_sale, view_invoice(_a4), print_hold, print_deposit, printBarcode | 14 | orders, order_items, order_payments, inventory, products, daily_inventory, suspend | P3 | the hardest one: sale maths + offline PWA + printing. Do not split mid-way |
| 7 | `Products` | list, add/edit/insert/update/delete, category*, sets, barcode/label, print_price_list | 12 | products, category, inventory, product_sets | P4 | barcode file naming; `_posted_decimal/_posted_exp_date` rules become domain validators |
| 8 | `Inventory` | view, view_detail, searchInventory, ajax_search, exp_date, updateInventoryQty, export | 7 | inventory, products, daily_inventory | P4 | |
| 9 | `Stock_take` | index, start_new, count_interface, save_count, apply_inventory, view_report | 3 | stock_takes, stock_take_items, inventory | P4 | variance maths is a domain service |
| 10 | `Purchase_order` | po_view, create_purchase_order, insertNewPO, editpo, receivepo, ReceiveItemsPO, settleReceivedPO, return_purchase_order, report, product_report, exportPurchaseOrder | 11 | purchase_order, purchase_order_items, return_purchases, suppliers, supplier_ledger, inventory | P5 | the record paths I repaired (NOT NULL columns) must be ported exactly |
| 11 | `Returnorder` | create_return, return_confirmation, print_return, return_report | 3 | orders, order_items, inventory, return tables | P6 | |
| 12 | `Expenses` | view, add/edit/insert/update, expense_category*, searchExpenses | 9 | expenses, expense_categories | P6 | category typeahead is the reference Alpine pattern |
| 13 | `Expenseorder` | (expense order views) | 2 | orders, expenses | P6 | |
| 14 | `Gift_card` | list_gift_card, add_gift_card, insert, delete | 3 | gift_card | P6 | |
| 15 | `Pnl` | pnl_graph_view, pnl_report | 2 | orders, order_items, expenses | P6 | charts: Highcharts → keep the library, feed it JSON |
| 16 | `Reports` | sales_report, daily_stock, product_movement, sold_by_products, retail_sales, multi_branch_sales + JSON + exports | 8 | many | P6 | multi-branch reads one connection per branch (`{tenant_db}_{suffix}`); a missing branch is listed, never silently zero — see `03` §7 |
| 17 | `Dailyreport` | index, view, compile, pdf, sales_slip | 5 | orders, order_items, inventory, daily_inventory | P6 | the slip overflow fix must survive |
| 18 | `Setting` | outlets*, users*, payment_methods*, suppliers*, supplier_ledger, business_profile, system_setting, roles, changePassword, editor | 20 | outlets, users, payment_method, suppliers, supplier_ledger, site_setting, role_permissions | P6 | biggest CRUD surface; `insertOutlet`-class NOT NULL drift already fixed in CI3 — port the fix |
| 19 | `LangSwitch` | switchLanguage/{lang} | 0 | — | P1 | must stay a redirect, not JSON |
| 20 | `Help` | help, help/{slug}, help?q= | 1 | (files) | P6 | reads `docs/manual/**` — copy the loader, keep the Markdown subset |
| 21 | `Notification` | index, mark read, list | 0 | notifications | P6 | |
| 22 | `Restaurant` | running_cost, report | 3 | expenses, expense_categories | P6 | gated by business type — keep the gate |
| 23 | `Shop` | storefront (public) | 5 | products, shop_orders | P6 | separate shell (customer-facing) |
| 24 | `Shopadmin` | orders, access_requests, payments, shipping | 6 | shop_* | P6 | |
| 25 | `Tests` | tests/{group} | 0 | — | P0 | port to PHPUnit; CI3 version deleted at P9 |
| 26 | `Landlord` + `controllers/landlord/*` | dashboard, tenants, plans, invoices, audit, jobs, auth | 12 | registry | P7 | its own shell and session (§`03` §8) |
| 27 | `Console` | console door | 1 | registry | P7 | host-based entry |
| 28 | `Home` | marketing homepage on apex host | 1 | — | P7 | 3 languages, phrase book → translations |
| 29 | `Signup` | self-service signup | 1 | registry | P7 | |
| 30 | `Subscription` | plan, invoices, claim, pay | 1 | registry | P7 | |
| 31 | `Billing` | webhook | 0 | registry | P7 | Paystack signature — must stay raw-body verified |
| 32 | `Worker` | provision, migrate, enforce, dunning, status | 0 | registry + tenants | P8 | becomes Symfony console + Messenger worker |

# 4. What must be ported *identically* (the "do not improve" list)

These carry money or paper. Port them literally, then (and only then) refactor behind the invariant
services of `01` §7:

1. **Sale maths** — `Pos::insertSale`: subtotal, discount (amount/percentage), tax, grand total, deposit
   use, change, `vt_status`, `order_payments.unpaid_amt`, the four payment arrays, the price floor and the
   discount floor.
2. **The ledger** — `customer_ledger` rows and `Constant_model::customer_balance()` (the single rule), the
   deposit funnel, soft-delete semantics (`deleted_at`).
3. **Stock** — `inventory.qty`, `new_qty/new_qty_date/updatetime`, `daily_inventory` rows, the
   widen-to-`VARCHAR(499)` product-code rule.
4. **Purchase receiving** — `purchase_order` + items + `supplier_ledger`, including the NOT NULL columns
   we repaired (`sale_value`, `return_change`, `price`, `received_qty`, `cost`, `inventory.new_qty`).
5. **Printing** — every `print_*.php` markup and CSS.
6. **Walk-in / credit rules** — walk-in default on the till, debit refused for walk-in, discount floor.
7. **Multi-branch writes** — whichever branch helper a controller used, it uses still (AGENTS.md §6).

# 5. Order of work inside a controller

1. Read the CI3 controller end to end; write down every route and every table it writes.
2. Create `src/Controller/XController.php` with the **same routes**, each returning the envelope; bodies may
   start as "not implemented" (`501` + message) so the parity check is honest from day one.
3. Extract the rules it needs into `src/Domain/*` with a PHPUnit test computing the expected number from
   SQL.
4. Build the shell (`templates/x/*.html.twig`) and the Alpine page (`assets/js/pages/x.js`).
5. Wire the `/api` endpoints.
6. Run the gate: golden figures, print snapshot (if any), 390/360 px, i18n, permissions, isolation.
7. Flip `parity.yml` from `ci3` to `symfony`.
