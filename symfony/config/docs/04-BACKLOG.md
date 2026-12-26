# 04 — Port backlog (the order every remaining feature is built in)

**Purpose:** the single ordered list of what is still CodeIgniter-owned and must be built here
before `application/` and `system/` can be deleted. It supersedes the "not started" rows in
`00-PLAN.md` §10; the phase names there still describe the gates.

**State (2026-12-25): 37 of the 38 are built.** Waves 0–7 are done — the port of every CI3 screen, the online store (F6.1/F6.2), the console (F7.1/F7.2 with the billing desk and console permissions), the worker (F7.3), signup (F7.4) and the subscription desk (F7.5). **Wave 8**: F8.1 (the retirement gate: golden figures, print snapshots, isolation sweep) is **built** — `tests/Golden/FiguresTest.php`, `tests/Printing/PrintedDocumentsTest.php`, `tests/Isolation/TenantIsolationTest.php`, `tests/e2e/parity-suites.spec.ts`. The only one left is **F8.2**, the deletion of CI3: its groundwork is built (M0–M3 — adoption, groups, the T-0 re-copy, the cutover runbook and `app:retire:check`), and the deletion itself waits on that gate being green (every customer adopted + the 14-day soak). Beyond the backlog the ecosystem slices are tracked in `06-ECOSYSTEM.md` (groups G0–G3 built, G4 is a run per customer; domains D1–D3 built; adoption M0–M3 built; agencies A0–A4 built). A scaffold is
**not** a port: the controller and repository stubs register **no routes**, so the legacy app still
owns every remaining URL and `config/parity.yml` stays truthful.

---

## 1. How to work with this list

```bash
# regenerate missing skeletons after editing the manifest (never overwrites)
php bin/scaffold-backlog.php

# run the screen gates after each feature
docker compose exec -T symfony php bin/console app:parity:scan --check
docker compose exec -T symfony php bin/console app:i18n:check --strict
docker compose exec -T symfony php bin/console lint:twig templates
docker compose exec -T symfony php bin/phpunit

# browser tests (specs start as fixme, so this is green while the port is in progress)
cd symfony && npm install && npx playwright install chromium
E2E_EMAIL=... E2E_PASSWORD=... npm run test:e2e
```

Rules that make the order work:

1. **Never skip a dependency.** A feature's `Depends on` row is the minimum set that must be
   *built*, not scaffolded. The waves below already encode this.
2. **One route owner.** Add the route here at the legacy path, then add the move to
   `config/parity.moves.yml` and run the scan. Do not create a second URL.
3. **Fix the fixme.** Each Playwright case starts as `test.fixme`. Remove `fixme` in the commit
   that makes it pass. A shipped screen with a skipped test is not done.
4. **A scaffold file is a promise, not a feature.** If a stub is deleted or renamed, update the
   manifest so `php bin/scaffold-backlog.php` stays truthful.
5. **No feature work mixed into a port.** Same rule as `00-PLAN.md` §6.

---

## 2. Dependency order at a glance

```mermaid
flowchart LR
  W0[Wave 0<br/>auth · lang · help · exports] --> W1[Wave 1<br/>settings]
  W1 --> W2[Wave 2<br/>customers + ledger]
  W0 --> W3[Wave 3<br/>reports + P&L]
  W2 --> W3
  W1 --> W4[Wave 4<br/>POS completion]
  W4 --> W5[Wave 5<br/>money extras]
  W2 --> W5
  W1 --> W6[Wave 6<br/>storefront]
  W4 --> W7[Wave 7<br/>platform]
  W7 --> W8[Wave 8<br/>retire CI3]
```

- **Wave 0** removes the two blockers: there is no login and no export/PDF service yet.
- **Wave 1** builds the configuration every other screen reads (outlets, users, roles, payment
  methods, business profile, password).
- **Wave 2** is the customer-credit feature required by `AGENTS.md` §7.1; history follows the
  ledger because it reads it.
- **Waves 3 and 4** are independent of each other after wave 1/2; they can run in parallel.
- **Waves 5–6** depend on the money/POS foundation; the storefront is isolated.
- **Wave 7** is the platform control plane and must not be started before wave 1 exists as a
  reference for registry/session patterns.
- **Wave 8** is a gate, not a feature: no deletion before every earlier feature is built and
  soaked.

---

## 3. The ordered list

### Wave 0 — foundations (blocks everything)

| ID | Feature | Depends on | Legacy source | Spec |
|---|---|---|---|---|
| F0.1 | Authentication and session | — | `Auth.php` | [spec](backlog/F0.1-auth.md) |
| F0.2 | Language switch URL | F0.1 | `LangSwitch.php` | [spec](backlog/F0.2-language-switch.md) |
| F0.3 | In-app manual and help | F0.1 | `Help.php` | [spec](backlog/F0.3-help.md) |
| F0.4 | Excel and PDF services | — | PHPExcel / print windows | [spec](backlog/F0.4-export-foundation.md) |

### Wave 1 — settings (everything else reads these)

| ID | Feature | Depends on | Legacy source | Spec |
|---|---|---|---|---|
| F1.1 | Outlets | F0.1 | `Setting.php :: outlets…` | [spec](backlog/F1.1-outlets.md) |
| F1.2 | Users and staff | F1.1 | `Setting.php :: users…` | [spec](backlog/F1.2-users.md) |
| F1.3 | Roles and permissions | F1.2 | `Setting.php :: roles…` | [spec](backlog/F1.3-roles.md) |
| F1.4 | Payment methods | F0.1 | `Setting.php :: payment_methods…` | [spec](backlog/F1.4-payment-methods.md) |
| F1.5 | Business profile and system settings | F0.1 | `Setting.php :: business_profile…` | [spec](backlog/F1.5-business-profile.md) |
| F1.6 | Change password | F0.1 | `Setting.php :: changepassword…` | [spec](backlog/F1.6-change-password.md) |

### Wave 2 — customers and credit (the `AGENTS.md` §7.1 feature)

| ID | Feature | Depends on | Legacy source | Spec |
|---|---|---|---|---|
| F2.1 | Customer ledger: receive payment | F0.1, F1.1, F1.4 | `Debit.php` | [spec](backlog/F2.1-ledger-receive-payment.md) |
| F2.2 | Customer history and statement | F2.1 | `Customers.php :: report, history…` | [spec](backlog/F2.2-customer-history.md) |
| F2.3 | Customer screens close-out | F2.2 | `Customers.php :: add/edit/search/export` | [spec](backlog/F2.3-customers-closeout.md) |

### Wave 3 — money and reports

| ID | Feature | Depends on | Legacy source | Spec |
|---|---|---|---|---|
| F3.1 | Profit and loss | F0.4 | `Pnl.php` | [spec](backlog/F3.1-pnl.md) |
| F3.2 | Sales reports | F0.4 | `Reports.php :: sold_by_products, retail, sales` | [spec](backlog/F3.2-sales-reports.md) |
| F3.3 | Inventory reports and expiry | F0.4 | `Reports.php :: product_movement; Inventory.php :: exp_date` | [spec](backlog/F3.3-inventory-reports.md) |
| F3.4 | Multi-branch report | F3.2, F1.1 | `Reports.php :: multi_branch_sales` | [spec](backlog/F3.4-multi-branch.md) |
| F3.5 | Daily report PDF | F0.4 | `Dailyreport.php :: pdf` | [spec](backlog/F3.5-daily-report-pdf.md) |

### Wave 4 — POS completion

| ID | Feature | Depends on | Legacy source | Spec |
|---|---|---|---|---|
| F4.1 | POS deposit and A4 invoice | existing `/pos` | `Pos.php :: deposit, print_*` | [spec](backlog/F4.1-pos-deposit-a4.md) |
| F4.2 | POS edit sale and audit | F4.1 | `Pos.php :: edit_sale, updateSale, sale_edits` | [spec](backlog/F4.2-pos-edit-sale.md) |
| F4.3 | POS offline queue and devices | F4.2 | `Pos.php :: offline_*, devices` | [spec](backlog/F4.3-pos-offline.md) |
| F4.4 | Product printing and photos | F0.4 | `Products.php :: print_*, image upload` | [spec](backlog/F4.4-product-print-media.md) |

### Wave 5 — money extras

| ID | Feature | Depends on | Legacy source | Spec |
|---|---|---|---|---|
| F5.1 | Gift cards | F0.1 | `Gift_card.php` | [spec](backlog/F5.1-gift-cards.md) |
| F5.2 | POS customer, gift card and invoice actions | F5.1, F2.1 | `Pos.php :: send_invoice…` | [spec](backlog/F5.2-pos-extras.md) |
| F5.3 | Notifications | F0.1 | `Notification.php` | [spec](backlog/F5.3-notifications.md) |
| F5.4 | Expense orders | F0.4, F1.1 | `Expenseorder.php` | [spec](backlog/F5.4-expense-orders.md) |
| F5.5 | Restaurant running cost | F0.1, F1.1 | `Restaurant.php` | [spec](backlog/F5.5-restaurant.md) |
| F5.6 | Expenses search and exports | F0.4 | `Expenses.php :: export*` | [spec](backlog/F5.6-expenses-closeout.md) |
| F5.7 | Sales export and suspended bills | F0.4 | `Sales.php :: exportSales, deleteSuspended` | [spec](backlog/F5.7-sales-closeout.md) |

### Wave 6 — storefront (isolated)

| ID | Feature | Depends on | Legacy source | Spec |
|---|---|---|---|---|
| F6.1 | Customer storefront | F0.1 | `Shop.php` | [spec](backlog/F6.1-shop.md) |
| F6.2 | Store admin | F6.1 | `Shopadmin.php` | [spec](backlog/F6.2-shopadmin.md) |

### Wave 7 — platform control plane

| ID | Feature | Depends on | Legacy source | Spec |
|---|---|---|---|---|
| F7.1 | Landlord console: auth and dashboard | — | `Console.php`, `landlord/Auth.php`, `landlord/Dashboard.php` | [spec](backlog/F7.1-landlord-auth.md) |
| F7.2 | Landlord console: tenants, plans, audit, invoices, claims, jobs | F7.1 | `landlord/**` | [spec](backlog/F7.2-landlord-modules.md) · [billing plan](05-LANDLORD-BILLING.md) |
| F7.3 | Platform worker commands | F7.2 | `Worker.php` | [spec](backlog/F7.3-platform-worker.md) |
| F7.4 | Self-service signup | F7.3 | `Signup.php` | [spec](backlog/F7.4-signup.md) |
| F7.5 | Subscription desk and billing webhook | F7.2 | `Subscription.php`, `Billing.php` | [spec](backlog/F7.5-subscription-billing.md) |

### Wave 8 — retirement gate

| ID | Feature | Depends on | Legacy source | Spec |
|---|---|---|---|---|
| F8.1 | Golden, printing and isolation suites | all | `00-PLAN.md` §7 | [spec](backlog/F8.1-parity-suites.md) |
| F8.2 | Flip parity, soak two weeks, delete CI3 | F8.1 | `application/`, `system/` | [spec](backlog/F8.2-retire-ci3.md) |

---

## 4. Progress board

Update the **State** column as each feature moves. States: `scaffold` → `building` → `built` →
`soaking` → `retired`.

| Wave | Feature | State |
|---|---|---|
| 0 | F0.1 auth | built 2026-12-12 |
| 0 | F0.2 language switch | built 2026-12-12 |
| 0 | F0.3 help | built 2026-12-12 |
| 0 | F0.4 export/PDF | built 2026-12-13 (Excel; no PDF by design) |
| 1 | F1.1 outlets | built 2026-12-12 |
| 1 | F1.2 users | built 2026-12-12 |
| 1 | F1.3 roles | built 2026-12-12 |
| 1 | F1.4 payment methods | built 2026-12-13 |
| 1 | F1.5 business profile | built 2026-12-13 |
| 1 | F1.6 change password | built 2026-12-13 |
| 2 | F2.1 ledger receive payment | built 2026-12-13 |
| 2 | F2.2 customer history | built 2026-12-13 |
| 2 | F2.3 customer close-out | built 2026-12-13 |
| 3 | F3.1 P&L | built 2026-12-13 |
| 3 | F3.2 sales reports | built 2026-12-13 |
| 3 | F3.3 inventory reports | built 2026-12-13 |
| 3 | F3.4 multi-branch | built 2026-12-13 |
| 3 | F3.5 daily report PDF | built 2026-12-20 |
| 4 | F4.1 POS deposit/A4 | built 2026-12-22 (receipt, A4, payment fields and /pos/deposit slip) |
| 4 | F4.2 POS edit sale | built 2026-12-22 |
| 4 | F4.3 POS offline | built 2026-12-22 (queue + devices + till wiring + profile settings) |
| 4 | F4.4 product printing/photos | built 2026-12-17 |
| 5 | F5.1 gift cards | built 2026-12-17 |
| 5 | F5.2 POS extras | built 2026-12-20 |
| 5 | F5.3 notifications | built 2026-12-17 |
| 5 | F5.4 expense orders | built 2026-12-17 |
| 5 | F5.5 restaurant | built 2026-12-17 |
| 5 | F5.6 expenses close-out | built 2026-12-20 |
| 5 | F5.7 sales close-out | built 2026-12-20 |
| 6 | F6.1 storefront | built 2026-12-22 (catalog, sign-in, checkout, order page; store toggle in Business Profile) |
| 6 | F6.2 store admin | built 2026-12-22 (orders, payments, shipping, access requests, store customers + rail group) |
| 7 | F7.1 landlord auth | built 2026-12-22 (console host gate, operator cookie, sign-in/out, overview, health probe) |
| 7 | F7.2 landlord modules | built 2026-12-24: businesses, plans, audit trail, permissions, invoices (settle-once), payment claims, the billing desk (`/landlord/billing`), reminders and `pending_activation` |
| 7 | F7.3 worker | built 2026-12-24 (provisioning, migrations, the billing ladder, the reminder job `app:tenant:dunning` and `/landlord/jobs`) |
| 7 | F7.4 signup | built 2026-12-24 (form on the apex host, inline provisioning, waiting page polling, queue payload migration 009) |
| 7 | F7.5 subscription/billing | built (billing desk + card path, 2026-12-24); spec written 2026-12-24 |
| 8 | F8.1 parity suites | built 2026-12-25 (`tests/Golden`, `tests/Printing` with snapshots, `tests/Isolation`, `tests/e2e/parity-suites.spec.ts`) |
| 8 | F8.2 retire CI3 | tooling built (M0–M3, `app:retire:check`); **the deletion waits on the gate** — 6 of 7 rows open until real customers are adopted and soaked |

---

## 5. Definition of done (one feature)

A feature is **built** only when all of these are true:

- [ ] Every legacy route of that feature exists here at the **same path**.
- [ ] Every write answers the JSON envelope and checks CSRF.
- [ ] Permissions use the legacy keys, enforced server-side.
- [ ] First paint carries page 1 (Twig); `/api` serves paging/filtering.
- [ ] Strings via the translator; `app:i18n:check --strict` clean.
- [ ] 1280 / 390 / 360 px checked; no horizontal page scroll.
- [ ] Golden figures match CI3 on the same rows (money, stock, ledger).
- [ ] Print windows render the same markup and footer.
- [ ] The Playwright spec has no `fixme` left for this feature.
- [ ] `config/parity.moves.yml` has the move; `app:parity:scan --check` passes.
- [ ] Manual page exists in `docs/manual/{en,fr,ar}/screens/`.

---

## 6. What is intentionally not in this list

- **New features.** They wait until wave 8 (the supply network is P8 in `00-PLAN.md`, not a port).
- **Framework tuning.** No new dependency without a decision-log entry.
- **Deleting legacy junk** (`Debit_to_delete.php`, `*_to_delete*`, ` Copy`, `.DS_Store`). It goes
  with F8.2, not earlier, so the rollback stays runnable.
