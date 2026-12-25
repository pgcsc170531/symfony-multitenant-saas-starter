# KYA-HI POS — Agent Instructions

> **⚠ This file describes the LEGACY CodeIgniter app** in `application/` + `system/`, which is
> **frozen** until it is deleted (F8.2). The product that runs and ships is the Symfony app in
> `symfony/` — **start at `symfony/AGENTS.md`**, then `docs/STATUS.md` for where everything stands
> and `symfony/config/docs/` for the design record. Work in CI3 only for a hotfix on a customer who
> has not been migrated yet, and port that hotfix to Symfony the same day.

> **Purpose:** This document is the single source of truth for every AI agent working on this project.
> Read it fully before touching any file. Each controller in `application/controllers/` maps to one
> "task" (see §9). Agents must follow the rules below so the whole modernization stays consistent.

---

## 1. Project Snapshot

| Item | Value |
|------|-------|
| Framework | CodeIgniter **3** (custom local copy under `system/`) |
| Language | PHP 5.x/7.x compatible (do **not** introduce PHP 8-only syntax) |
| Database | MySQL / MariaDB (XAMPP) |
| Frontend (current) | Bootstrap 3 + jQuery |
| Frontend (target) | **Tailwind CSS** + **Alpine.js** (no jQuery) |
| Transport (target) | **AJAX + JSON** for every create/update/delete operation |
| Pattern | MVC — `application/controllers`, `application/models`, `application/views` |
| Languages (target) | **English · French · Arabic** (Arabic is RTL) |
| Reference implementation | **PaySync** at `/home/ibrahim/projects/paysync` — see §2 rule 10 |

The software is a **multi-outlet POS / stock / debit (credit) management system** already in production
with 200+ real customers. It was written without AI.

---

## 2. Non-Negotiable Rules (DO NOT BREAK)

1. **Do not rewrite business logic.** Keep every calculation, every SQL query intent, every rule identical.
2. **Do not rename controllers, methods, tables, or columns** unless a feature spec explicitly says so.
3. **Do not change the data model** except where feature specs (§7.1, §7.3, §7.4, §7.5) allow additive columns/tables.
4. **Do not delete files** unless the file name already contains `to_delete`, `to_delete_`, ` Copy`, `new 1`,
   `new2`, or `.DS_Store` (legacy junk files).
5. **Do not change route URLs** — views and menus already link to them.
6. **Preserve i18n.** Every user-facing string goes through `$this->lang->line('key')` and
   `application/language/{english,french,arabic}/message_lang.php` (English is the source/fallback).
7. **Preserve multi-branch DB writes.** Inserts/deletes must keep using the per-branch helpers in
   `Constant_model` where the original code does.
8. **Preserve session auth** (see §5). Every non-login page depends on `includes/header.php` redirecting
   unauthenticated users.
9. **Keep product entry flat.** One product = one name/category/quantity/purchase/wholesale/retail price.
   Do **not** add carton-vs-pieces unit interchange or variants.
10. **Check the PaySync reference before solving a tenancy, provisioning, billing or queue problem.**
    It is at `/home/ibrahim/projects/paysync` (`docs/MULTI-TENANCY.md`,
    `docs/LANDLORD-CONTROL-PLANE.md`, `docs/LANDLORD-PRICING-AND-BILLING.md`,
    `landlord/**`, `app/Commands/Tenant*.php`). Copy how it resolved the same problem rather than
    inventing a new mechanism, and note what was copied in `docs/online/MULTITENANT.md` §20.7.

---

## 2.1 ONE PORT, ALWAYS SUBDOMAINS (owner rule — applies to every test)

The application serves **everything on one port (8091)** and separates its three
surfaces by hostname:

| Host | What it is |
|---|---|
| the apex (`localhost:8091`) | the **Salepoint website** — the homepage and the **signup form** |
| `<shop>.localhost:8091` | a business's app |
| `app.localhost:8091` | the platform console |

Never add a second port, never link to one, and in Playwright always take the
host from `symfony/tests/e2e/helpers.ts` (`APEX_URL`, `TENANT_URL`,
`LANDLORD_URL`) rather than typing a URL or a port. `:8090` is the frozen CI3
product and is never part of the running app.

## 3. Modernization Standards

### 3.1 CSS — Tailwind (replaces Bootstrap)

- Use **Tailwind CSS**, **compiled** — not the browser JIT. `assets/css/tailwind.build.css` is generated
  from `tailwind.config.js` + `assets/css/tailwind.src.css` by `bash tools/build-css.sh` (committed; a
  customer install never needs Node). Every view links it; **no view loads `assets/js/tailwind.js`**
  (that was a 451 KB compiler executed on every page load). Rebuild after changing classes, then bump
  `CACHE` in `sw.js`. Classes produced by string concatenation must be added to `safelist` in
  `tailwind.config.js`, or they will not exist in the file.
- Keep the **same page structure and look-and-feel** — sidebar + topbar + content area. Users should
  NOT feel the software changed.
- **Minimal color.** Neutral grays, white cards, one subtle accent only. No loud colors.
- **One accent (PaySync tokens).** The accent is **configurable per business**: `site_setting.primary_color`
  (default `#2563EB`, chosen in Settings → Business Profile). Views use the Tailwind tokens
  `bg-accent` / `text-accent` / `hover:bg-accent-dark` / `bg-accent-soft`; the shades are derived in
  `application/helpers/theme_helper.php` and injected by `views/includes/theme_tokens.php`. Never hard-code
  a blue. Navy (`gray-900`/the rail gradient) is the **sidebar surface only** — never a button.
  Status colour is semantic and never decorative: `emerald` = good/settled, `amber` = waiting/owed,
  `red` = bad/overdue. No fourth status colour.
- Utility classes only in views. **No new `.css` files** for layout; keep existing `assets/css/*`
  untouched — the single exception is the **generated** `assets/css/tailwind.build.css`, which is build
  output and must never be edited by hand.
- **Mobile is part of "done", not a later pass.** Every view added or rewritten is checked at **390 px wide**
  (and 360 px for safety): the page must not scroll sideways; wide tables scroll inside their own
  `overflow-x-auto` card; modals are full-width with padding; navigation becomes an off-canvas drawer
  opened from a header button (never a horizontal menu strip that the user has to scroll).
- **Every rail has a filter field at the top** (edus pattern): sticky, 44px, filters nav links as you type,
  auto-opens the groups that contain a hit, hides groups with none, and shows a translated no-match line.
  New nav items must carry `data-label` so the filter can see them.
- Print styles: keep every `print_*.php` view working (they are opened in a new window and printed).

### 3.2 JS — Alpine.js (replaces jQuery)

- **Remove jQuery** from rewritten views. Use **Alpine.js** (`x-data`, `x-on`, `x-model`, `x-show`, `x-for`).
- Keep jQuery **only** inside views that have not yet been migrated (never mix Alpine and jQuery in the
  same migrated form).
- Date pickers: replace jQuery-UI `datepicker` with native `<input type="date">` or an Alpine-compatible
  date field. The date format mapping already exists in every controller — reuse it.
- FancyBox / Highcharts: leave these page scripts until the view is migrated; do not break them.

### 3.3 AJAX + JSON (replaces redirect+flash for CRUD)

- Every **create / update / delete / payment** action must submit via `fetch()` (or Alpine) and receive JSON.
- Standard JSON response shape — **every endpoint must use it**:

```json
{
  "success": true | false,
  "message": "Human readable message",
  "data": { },
  "redirect": "optional URL or null"
}
```

- Controllers keep the **same method name** (e.g. `insertCustomer`) but, when requested with an
  AJAX header, `echo json_encode($response)` and `return;` instead of `redirect()`.
- Add a tiny shared helper so responses are consistent (recommend `application/helpers/api_helper.php`
  with `api_response($success, $message, $data, $redirect)`).
- Views must handle `success` vs `failure` inline with Alpine, **no full page reload**.
- Flash-message pattern (`$this->session->set_flashdata('alert_msg', ...)`) remains only for
  non-AJAX flows (login, print windows) until those are migrated.

### 3.4 Shared Partial — Do not duplicate layout

The layout is centralized. **Always** reuse these instead of adding new `<html>` shells:

| Partial | Used by |
|---------|---------|
| `application/views/includes/header.php` | every authenticated page |
| `application/views/includes/footer.php` | every authenticated page |
| `application/views/includes/pos_header.php` | POS screen only |
| `application/views/login.php` | standalone login screen |

---

## 4. Directory Map

**Two roots. Only the first one ever ships.**

```
c:\xampp\htdocs\kyahi\            <- APP ROOT of the ONLINE edition (hosted, subscription)
├── index.php                    # CI entry point (no guard - see §10, items 5-6)
├── print_invoice.php            # legacy root endpoint, still referenced (5 places)
├── Dockerfile                   # ONLINE app image (php:7.4-fpm + gd/zip/mysqli)
├── docker-compose.yml           # dev stack: web + app + db + phpmyadmin
├── docker/                      # nginx conf, php.ini, initdb first-boot SQL
├── sql/migrations/              # tenant migration history (db_upgrade_*.sql)
├── sql/landlord_schema.sql      # ONLINE registry DDL (S4) - single source, mounted at first boot
├── sw.js, manifest.json         # PWA (bump CACHE in sw.js when assets/ change)
├── favicon.ico, apple-touch-icon.png
├── .htaccess                    # CI front controller rewrites
├── AGENTS.md, .vscode/          # dev only - the release builder excludes them
├── docs/
│   ├── STATUS.md                # project status, coverage matrix, open decisions - read first
│   ├── online/                  # ONLINE engineering docs (MULTITENANT, PORT_MAP, BUSINESS_SUITE, HOMEPAGE, PROVISIONING, BILLING)
│   ├── manual/{en,fr,ar}/       # SHIPS: the in-app Help reads FCPATH/docs/manual
│   └── handout/                 # generated PDFs, dev only
├── application/
│   ├── config/                  # database.php is PER CLIENT - never ship
│   ├── controllers/             # 25 controllers = 25 agent tasks (§9)
│   │   ├── Console.php          # ONLINE console door (S4) - docs/online/MULTITENANT.md §20
│   │   ├── Home.php             # public marketing homepage on the apex host - docs/online/HOMEPAGE.md
│   │   ├── Signup.php           # public self-service signup (S6) - apex host only
│   │   ├── Subscription.php     # the shop's billing desk (S9): plan, invoices, claim, pay
│   │   ├── Billing.php          # gateway webhook on the apex host (S9)
│   │   ├── Worker.php           # CLI-only worker: provision / migrate / enforce / dunning
│   │   └── landlord/            # ONLINE console screens (S4+): Auth, Dashboard, Tenants, Plans, Invoices, Audit, Jobs
│   ├── core/Landlord_Controller.php  # console base: registry DB + operator session (S4)
│   ├── models/landlord/         # registry models (S4): Tenant, Plan, Subscription, Invoice, Audit, Landlord_user
│   ├── models/  views/  helpers/  hooks/  libraries/  third_party/
│   ├── libraries/Tenancy/       # TenantResolver, LandlordDb, TenantContext, TenantHealth,
│                                #   TenantSchema (S7), TenantProvisioner (S5), BillingEnforcer (S8),
│                                #   BillingInvoice + BillingSettings + BillingNotifier + Dunning + PlanLimits + Paystack (S9)
│   └── language/{english,french,arabic}/message_lang.php
├── assets/                      # css, js, img, upload, ckeditor, barcode...
│   └── upload/{products,expenses,po,shop_payments}/   # CLIENT DATA - preserve on reinstall
├── system/                      # CodeIgniter 3
└── tools/                       # support tools that ship with the hosted edition:
                                 #   make-icons, make-handout, print-pdf, check_help, export_manual
                                 #
                                 # The ONLINE root has NO guard/, setup/, activate.php or licence
                                 # tooling. They were moved to
                                 # kyahi_dev\quarantine\online_guard_removed_2026-12-05\ (stage S1).

c:\xampp\kyahi_dev\             <- DEV ONLY: outside the web root, never copied to a client
├── offline/                     # FROZEN source of the OFFLINE edition - this is what ships
│                                #   (guard/, setup/, tools/ included; licences are its gate)
├── keys/private_key.pem         # VENDOR signing key (licences + seal). Never inside the app root
├── licences/                    # licences issued with vendor\license_tool.php
├── sql/                         # db_upgrade_*.sql, kyahidb dump, audit/simulation SQL
├── docs/                        # *_PROPOSAL.md, reports, notes
├── logs/                        # error_log, test_alpine.html
├── vendor/                      # license_tool.php (signs with ../keys, reads ../offline/guard)
├── tools/                       # make_release, make_patch, seal_build, seal_repair, e2e, tests
├── server/                      # .well-known (SSL validation leftovers)
└── release/                     # built shippable packages (USB source of truth)
```

Rules:

1. Anything that only a developer needs lives in `c:\xampp\kyahi_dev\`, never inside the app root.
   Keeping it outside the web root means a plain "copy the kyahi folder" cannot leak it.
2. `docs/manual/**` is **runtime content** (Help icon) - it stays inside the app and ships.
3. `application/config/database.php` is a **per-install** file - never copy it between machines.
   In the OFFLINE edition the same rule covers `guard/license.json`, `guard/hardware_id*`,
   `index.php` (the guard hook) and `setup/setup.lock`.
4. `assets/upload/**` and whatever `site_setting.site_logo` points to are **client data**:
   they must be preserved across any reinstall (see `kyahi_dev\docs\UPDATE_AND_PATCH_PROPOSAL.md`).
5. **Two editions, two homes.** `kyahi_dev\offline` is the OFFLINE product (guard, seal, licensing);
   `htdocs\kyahi` is the ONLINE product and carries **no guard at all** (subscription only).
   Guard/licence/seal work therefore belongs in `kyahi_dev\offline` - never make it depend on
   anything under `htdocs\kyahi`. The vendor private key already lives in `kyahi_dev\keys\`.
   Stage S1 (2026-12-05) removed the guard from this root; see
   `kyahi_dev\docs\ONLINE_MULTITENANT_MIGRATION.md` §11.
6. **The online edition is tenant-aware (stage S2).** `application/hooks/TenantBoot.php`
   (`pre_system`) resolves the request host to one business and defines `SP_TENANT_KEY`,
   `SP_TENANT_DB` and `SP_TENANT_STATUS`; `application/config/database.php` builds every
   connection group from those constants, so the models keep using the same group names.
   Never hardcode a database name in a model or controller, and never read `SP_TENANT_DB`
   outside `application/libraries/Tenancy/`. On the bare domain / CLI the request is "demo"
   and uses the single-install database exactly as before.
7. **The ONLINE edition is self-contained here.** Its engineering docs are in
   `docs/online/`, its deployment in `Dockerfile` + `docker-compose.yml` + `docker/`, and
   its tenant migrations in `sql/migrations/`. Do not put online artefacts in
   `kyahi_dev` - that folder is for the offline edition and dev-only tooling.
   Run: `docker compose up -d --build` (app on `http://localhost:8090`).

---

## 5. Auth & Session Contract

- Session is CodeIgniter `session` library.
- After login, `Auth::login()` stores:
  - `sessionid`, `user_id`, `user_email`, `user_role`, `user_outlet`
- `user_role` semantics (used across views):
  - `1` = super admin (full access incl. settings)
  - `< 2` = admin-level
  - `< 3` = manager-level (extra menus)
  - `< 6` = regular staff
- `site_lang` = active language (`english`, `french`, `arabic`) — set by `LangSwitch::switchLanguage()`.
- `includes/header.php` reads `user_id`; if empty it `redirect(base_url())`.
- **Every new controller method** must follow this constructor pattern (copy from an existing controller):

```php
public function __construct() {
    parent::__construct();
    $this->load->library('session');
    $this->load->model('X_model');
    $this->load->model('Constant_model');
    $this->load->library('form_validation');
    $this->load->helper('form');
    $this->load->helper('url');
    $this->load->library('pagination'); // only when paging

    $settingResult = $this->db->get_where('site_setting');
    $settingData = $settingResult->row();
    date_default_timezone_set($settingData->timezone);
}
```

---

## 6. Multi-Branch Database Contract

`config/database.php` defines groups:

| Group | Database |
|-------|----------|
| `default` | `kyahi` (main/head office) |
| `db_kofarguga` | `salefoen_headoffice_drink_db` |
| `db_duara` | `salefoen_drinks_goruba` |
| `db_jibia` | `salefoen_drinks_malunfashidb` |
| `db_dutsinma` | `salefoen_drinks_jibiadb` |
| (referenced in model, not yet in config) | `db_uba`, `db_dandume`, `db_tumaki` |

- `Constant_model` has per-branch helpers: `insertKofargugaData`, `insertDauraData`,
  `insertJibiaData`, `insertDutsinaData`, `insertUbaData`, `insertDandumeData`, `insertTumakiData`,
  and matching `delete*` + `*ReturnLastId` variants.
- **When a controller writes a sale/inventory to an outlet**, replicate exactly which branch helper the
  original used. Never collapse them into `default`.

---

## 7. Feature Specifications (the parts that DO change)

### 7.1 Customer Ledger — replace invoice-based repayments

**Current behavior (to be replaced):** repayment is tied to a specific invoice.
`Debit::make_payment?id=X` → `debit_make_payment.php` → `Debit::submitDebitPayment()` writes
`order_payments` and updates `orders.paid_amt`.

**Target behavior (simple running ledger):**

1. When a customer **buys on credit** → a **debit** entry is recorded against the customer
   (this already happens via `orders` with `vt_status = 0` / `paid_amt`).
2. When a customer **pays** → a **credit** entry is recorded against the customer.
3. A **single form** ("Receive Payment"):
   - select a customer (searchable dropdown),
   - enter **amount paid**,
   - optional payment method,
   - submit via **AJAX**.
4. After saving, a **receipt is generated** showing:
   - customer name,
   - amount paid **now**,
   - **total outstanding balance** after this payment,
   - date/time, received by, payment method.
5. Additive implementation plan (do not break old data):
   - Prefer a new table `customer_ledger` (or reuse `order_payments` only if safe — decide and note it):
     `id, customer_id, entry_type (debit|credit), amount, payment_method_id, reference_id, note,
     created_user_id, created_datetime`.
   - Outstanding = `SUM(debits) - SUM(credits)` per customer, computed from existing `orders` data
     (unpaid orders) plus the new ledger credits, so historical data remains correct.
   - Keep the old `debit/view`, `debit/repayment_today`, `customers/payment_history` working or point
     them at the new ledger — **decide per task and keep URLs stable**.

### 7.2 Admin login notifications

- When an **admin** (`user_role` 1 or 2) logs in, show a **popup/modal** with business notifications:
  - low-stock products,
  - pending purchase orders,
  - today's sales total,
  - unpaid/outstanding customer balances summary,
  - recent activity.
- Implement as an Alpine modal on `dashboard.php`, data fetched via a new AJAX endpoint
  (e.g. `Dashboard::notifications()` returning the §3.3 JSON shape).
- Non-admins should not see it.

### 7.3 Multilingual — English · French · Arabic

- Runtime languages: **english** (source), **french**, **arabic**. Arabic is **RTL**.
- Mechanism stays CodeIgniter's language files: `application/language/{english,french,arabic}/message_lang.php`.
  The `LanguageLoader` hook already loads the right `message` file from `site_lang` — reuse it, do not replace it.
- `LangSwitch` already exists (`LangSwitch::switchLanguage($language)`); extend it to accept `french` and
  `arabic`, keep the URL `langSwitch/switchLanguage/<lang>`.
- Add a **language toggle** (dropdown) in `header.php` and on `login.php`; it links to
  `LangSwitch::switchLanguage/{english|french|arabic}` and stores the choice in session.
- Arabic RTL: when `site_lang == 'arabic'`, output `<html dir="rtl">` and use Tailwind logical/RTL-aware
  utilities so the sidebar flips correctly. Keep numerals/amounts as-is.
- **Translation tooling (adaptive).** Add a dev-only helper `application/helpers/translate_helper.php` that:
  1. compares `english/message_lang.php` against `french/` and `arabic/` and lists missing keys,
  2. optionally pre-fills missing keys via a free translation API (e.g. **MyMemory** or **LibreTranslate**)
     and writes them into the pack **for a human to review**.
- **Runtime never calls the API.** Requests always read the offline dictionary (no latency/network dependency).
  The API is only a migration aid while building the packs.

### 7.4 Business Profile & First-launch Setup

- Add `site_setting` columns (additive only): `business_type`, `default_language`, `setup_completed`
  (reuse existing `site_name`, `site_logo`, `currency`, `tax`, etc. for the rest of the profile).
- **`primary_color`** (`CHAR(7)`, default `#2563EB`) is the business's accent — see §3.1. It is edited in the
  same Business Profile form; the sidebar rail's glow and every primary control follow it.
- **First run:** after the first successful login, if `setup_completed != 1`, redirect to a setup wizard
  (`Setting::business_profile()` → new view `business_profile.php`). It collects business info, selects the
  **business type**, default language, and price model, then sets `setup_completed = 1`.
- **Business type = feature toggles only** (show/hide menus, fields, and price inputs). It is **not** a
  re-architecture and does not add new controllers.
- Business types (Phase 1 — all six, each a **feature toggle only**, no re-architecture):
  - `general_merchant` (default) — every current feature, unchanged.
  - `pharmacy` — expiry/batch tracking, low-stock alerts, purchase returns emphasised.
  - `wholesale_distributor` — dual pricing (wholesale primary), customer ledger/credit emphasised.
  - `restaurant_food` — POS-first ordering (table/kitchen module deferred to a later upgrade).
  - `fashion_boutique` — keeps flat product entry (size/colour variants deferred to a later upgrade).
  - `building_materials` — keeps flat product entry (unit-of-measure conversion deferred to a later upgrade).
- Add a `Constant_model` helper (e.g. `get_business_type()`) and use it in views/`header.php` to
  conditionally render. Do not duplicate this logic per view.

### 7.5 Dual Pricing — Purchase / Wholesale / Retail

- `products` already has `purchase_price` and `retail_price`; add `wholesale_price` (additive column).
- The **price model** is chosen at first launch and editable in `system_setting.php`:
  which price fields are enabled (purchase / wholesale / retail). Retail remains the default selling price.
- Product form shows/hides price fields per business type + price model.
- POS sale picks the selling price from the selected price mode (retail or wholesale); do **not** change
  the existing sale math beyond which price column feeds the sale.

### 7.6 Brand & icons — the software's mark vs the client's logo

Two different identities live in this product. Never mix them up:

| Whose | Where it shows | Source of truth |
|-------|----------------|-----------------|
| **Salepoint** (the software) | browser tab, installed-app label, app/home-screen icon, and the "Powered by Salepoint.ng" footer line on printed documents | `APP_BRAND` in `application/config/constants.php`, `manifest.json`, `tools/make-icons.ps1` |
| The client's business name | login heading, sidebar, POS header, business profile | `site_setting.site_name` (never replaced by `APP_BRAND`) |
| The client's logo | receipts, invoices, label/print views | `site_setting.site_logo` (default `assets/img/logo/logo.jpg`), uploaded in the business profile |
| **Salepoint** the product (marketing) | the public homepage on the apex host only | `views/marketing/home.php` + `controllers/Home.php` — uses the brand teal, never a tenant's `primary_color`, and 404s on a business host |

- The app mark is a **capital S** in the accent `#0f766e`. Every app icon is **generated, never hand-edited**:
  `powershell -ExecutionPolicy Bypass -File tools\make-icons.ps1` (PowerShell + .NET, because this box's PHP
  has no GD). It writes `favicon.ico` + `apple-touch-icon.png` to the app root and the PWA icons
  (`favicon.svg`, `favicon.png`, `icon-192.png`, `icon-512.png`, `icon-maskable-512.png`) into
  `assets/img/logo/`.
- **Never overwrite `assets/img/logo/logo.jpg`**, or any file named by `site_setting.site_logo` — that is
  the client's own property and it is printed on their receipts.
- **Tab titles:** app surfaces (dashboard, POS, login, store admin) show `APP_BRAND`. The customer-facing
  storefront keeps the shop's name first (`<store> — Salepoint`) so the client's search listing survives.
- **After redrawing icons, bump `CACHE` in `sw.js`** — the paths do not change, so an offline device would
  otherwise keep serving the old artwork out of its service-worker cache.
- **Printed documents** (payment receipt, A4 invoice, order bill, deposit slip, return slip, ledger
  receipt, offline receipt) carry **no software branding on the slip body** — the receipt belongs to the
  subscriber, not to the product owner. The software's identity appears only in the footer's
  single "`APP_BRAND`.ng | 08066620283" line, next to the generated `assets/img/logo/favicon.svg` mark.
  The footer is repeated in each print view and mirrored for the offline receipt in `pos-offline.js`
  (which reads the brand from `bootstrap_payload()['brand']`).
- Icons are declared in five head partials: `includes/tailwind_header.php`, `includes/pos_tw_header.php`,
  `login.php`, `shop/partials/head.php`, `shopadmin/partials/head.php`. Print/receipt windows are
  deliberately excluded — nobody prints a tab icon.

---

## 8. Conventions Every Agent Must Follow

### Views

1. Start every authenticated view with `require_once 'includes/header.php';`.
2. Wrap content in the standard main container (Tailwind equivalent of the current
   `col-sm-9 col-sm-offset-3 col-lg-10 col-lg-offset-2 main`).
3. End with `require_once 'includes/footer.php';` **before** closing tags.
4. Use the `$data['lang_*']` variables already set by the controller — never hardcode English text.
5. Alert/flash markup currently exists inline in many views; when migrating, use the **single
   shared Alpine alert partial** (create `includes/alert.php` once) instead of copy-paste.

### Controllers

1. `strip_tags($this->input->post('field'))` for all inputs (matching existing style).
2. Timestamp convention: `date('Y-m-d H:i:s', time())`.
3. `created_user_id` / `updated_user_id` from `$this->session->userdata('user_id')`.
4. Date-format mapping block (the long `if ($setting_dateformat == ...)` chain) is repeated in many
   controllers — **do not delete it** when migrating; it feeds the JS date format.
5. Language block: controllers set `$data['lang_x'] = $this->lang->line('x');` for every string the view
   shows. Keep that contract when adding new strings.

### Models

1. One model per controller + `Constant_model` for generic reads/writes.
2. New ledger methods go in `Debit_model` (or `Customers_model` for customer-side queries).
3. Keep `save_queries = false` after queries (performance convention already used).

### Migration order (recommended, one task at a time)

1. Create `includes/alert.php` partial + `api_helper.php`.
2. Add the language toggle in `header.php` + `french/`/`arabic/` packs + RTL support (see §7.3).
3. Migrate `login.php` (standalone, low risk).
4. Migrate `dashboard.php` + add notifications endpoint.
5. Add the first-launch business profile wizard + business-type toggles (see §7.4).
6. Migrate `Customers` (view + AJAX add/edit/delete + ledger form).
7. Migrate `Debit` (ledger payment form + receipt).
8. Then remaining controllers in the §9 order.

---

## 9. Per-Controller Task Breakdown

Each controller is a **task**. Agents must complete one controller (all its views + AJAX endpoints)
before moving to the next, and must not change a controller's URL scheme.

| # | Controller | Views | Main change when migrating |
|---|------------|-------|----------------------------|
| 1 | `Auth` | `login.php` | Tailwind login; AJAX login; keep session contract |
| 2 | `Dashboard` | `dashboard.php` | Tailwind cards; add `notifications()` AJAX endpoint + Alpine modal |
| 3 | `Customers` | `customers.php`, `add_customer.php`, `edit_customer.php`, `search_customers.php`, `customer_history.php`, `customers_balance.php`, `payment_history.php` | AJAX add/edit/delete; **ledger "Receive Payment" form** |
| 4 | `Debit` | `debit.php`, `debit_search.php`, `debit_history.php`, `debit_payments.php`, `debit_make_payment*.php`, `repayment_list.php`, `payment_search.php` | **Replace invoice payment with ledger payment + receipt** |
| 5 | `Sales` | `list_sales.php`, `list_bills.php`, `retail_sales.php`, `sold_product_report.php` | AJAX list/filter; Tailwind tables |
| 6 | `Pos` / `Pos1` | `pos.php`, `pos1.php`, `choose_outlet_pos.php`, `print_hold.php`, `print_invoice*.php`, `print_deposit.php` | Tailwind POS layout via `pos_header.php`; keep print views |
| 7 | `Products` | `products.php`, `add_product.php`, `edit_product.php`, `category.php`, `add_product_category.php`, `edit_product_category.php`, `print_barcode.php`, `print_label.php` | AJAX CRUD; barcode/label untouched |
| 8 | `Inventory` | `inventory.php`, `inventory_detail.php`, `inventory_level.php`, `search_inventory.php`, `daily_stock_report.php`, `product_movement.php`, `out_stock.php` | AJAX search; Tailwind tables |
| 9 | `Stock_take` | `stock_index.php`, `count.php` | AJAX stock count |
| 10 | `Purchase_order` | `purchase_order.php`, `create_purchase_order.php`, `edit_purchase_order.php`, `receive_purchase_order.php`, `view_purchase_order.php`, `create_purchase_order_return.php`, `return_purchase_order.php`, `view_return_purchase_order.php`, `print_purchase_order.php` | AJAX CRUD; print untouched |
| 11 | `Returnorder` | `create_return.php`, `return_confirmation.php`, `print_return.php` | AJAX create/confirm |
| 12 | `Expenses` | `expenses.php`, `add_expenses.php`, `edit_expenses.php`, `expense_category*.php`, `create_expense.php`, `expense_confirmation.php`, `expense_report.php`, `search_expenses.php`, `print_expense.php` | AJAX CRUD |
| 13 | `Expenseorder` | (expense order views) | AJAX CRUD |
| 14 | `Gift_card` | `gift_card.php`, `add_gift_card.php` | AJAX CRUD |
| 15 | `Pnl` | `pnl.php`, `pnl_report.php` | Tailwind charts/layout |
| 16 | `Reports` | `report.php`, `sales_report.php`, `multi_branch_report.php`, `return_report.php`, `purchase_report.php`, `exp_date.php`, `last_update.php` | Tailwind report pages; keep Excel export |
| 17 | `Setting` | `outlets.php`, `add_outlet.php`, `edit_outlet.php`, `users.php`, `add_user.php`, `edit_user.php`, `suppliers.php`, `add_supplier.php`, `edit_supplier.php`, `system_setting.php`, `business_profile.php`, `payment_methods.php`, `add_payment_method.php`, `edit_payment_method.php`, `change_password.php` | AJAX CRUD + **business profile wizard** |
| 18 | `LangSwitch` | (no dedicated view) | extend to `french`/`arabic`; keep URL |
| 19 | `Debit_to_delete` | (legacy) | **do not migrate**; mark for deletion |
| 20 | (any controller not listed above) | — | follow same rules |

**"Do not migrate" files** (legacy junk to leave alone until cleanup approval):
`Debit_to_delete.php`, `debit_make_payment - Copy.php`, `debit_make_payment_to_delete.php`,
`print_invoice_a4_to_delete_.php`, `print_invoice_to_delete.php`, `new 1`, `new2.php`, `.DS_Store`.

**The platform console is not one of these 25 tasks.** It is the vendor tier
(`Console.php` + `controllers/landlord/**` + `models/landlord/**`), it has its own
operator table and session cookie, and it never renders a business screen. Work on
it belongs with `docs/online/MULTITENANT.md` (stages S4+), not with the per-controller
migration list above.

---

## 10. Security Notes (address while migrating, without redesigning)

1. `csrf_protection` is **ON** (since stage S10, 2026-12-08). Any new screen that writes must let
   `assets/js/csrf.js` do its job: include the standard head partial (it renders `<meta
   name="csrf-token">`), and post either through `Kyahi.postJSON`, `fetch`, a POST form, or jQuery —
   all four are covered. A raw `XMLHttpRequest` or a form posted from a page without that partial will
   be refused with 403. `application/hooks/JsonBody.php` mirrors JSON bodies into `$_POST` because
   CI3's check reads `$_POST` only; `billing/webhook` is excluded (Paystack signs the body).
2. Passwords are stored with a legacy scheme — leave as-is; do not weaken or silently change it.
3. Always use CodeIgniter Query Builder or prepared statements; never concatenate raw user input into SQL
   (existing code often does — fix only the method you are migrating).
4. Keep `db_debug = false` in production; do not change `config/database.php` credentials.
5. **Guard, seal and hardening belong to the OFFLINE edition only** (`kyahi_dev\offline`), where
   `Guard::enforce()` verifies unconditionally and `guard/config.php` carries no bypass switch.
   The ONLINE root has no guard, no seal, no `setup/`, no `activate.php` and no licence tooling -
   they were quarantined in stage S1. Do not reintroduce them here: the hosted product is protected
   by the code never leaving the server, not by a local licence check.
6. **The hosted root must never contain a licence check or a vendor private key.** The signing key
   lives in `kyahi_dev\keys\` and the offline guard in `kyahi_dev\offline\guard\`. A leftover
   `guard/private_key.pem` inside the app root is a security defect - one was found there and
   quarantined on 2026-12-05.
7. **Migrations are additive, always.** `sql/migrations/db_upgrade_*.sql` may add columns/tables and
   backfill; they must never drop or truncate a business table (`TenantSchema::PROTECTED_TABLES`) and
   never write a business's identity (name, logo, phone, bank details). `TenantSchema` refuses such
   statements outright - see the `db_upgrade_010` incident in `docs/online/PROVISIONING.md` §4.
8. **Provisioning runs as the provisioning account, never the runtime account.**
   `SP_PROVISION_DB_USER` creates databases and grants; `SP_DB_USER` only serves them. Never widen
   the runtime grant to `sp\_%` - `sp_landlord` matches that pattern.

---

## 11. Definition of Done (per task)

- [ ] No business logic changed (diff reviewable).
- [ ] View uses Tailwind (no Bootstrap classes left in that view).
- [ ] View uses Alpine.js (no jQuery in that view).
- [ ] All CRUD in that controller submits via AJAX and consumes the §3.3 JSON shape.
- [ ] Flash messages replaced by the shared Alpine alert partial.
- [ ] All strings via `$this->lang->line()` and added to `english/` + `french/` + `arabic/` language packs.
- [ ] URLs unchanged; menu still highlights the correct section.
- [ ] Print/export flows still open correctly.
- [ ] **Responsive check done at 390 px**: no horizontal page scroll, tables scroll inside their card,
      modals usable, navigation reachable (see §3.1).
- [ ] Tested: add, edit, delete, list, and the specific feature of that controller.
- [ ] **In-app manual updated** if the screen's fields, buttons or rules changed (see §12).

---

## 12. In-App Manual (the `?` icon)

A **Help** icon sits in the top bar of every authenticated screen (back office and
POS). It opens the manual page written for the screen the user is on. Content is
plain Markdown in `docs/manual/{en,fr,ar}/` — versioned with the code, reviewed
like code, no database table, no editor UI.

| Piece | File |
|---|---|
| Manual controller (`help`, `help/{slug}`, `help?q=`) | `application/controllers/Help.php` |
| Markdown renderer (front matter + a small subset) | `application/libraries/Markdown_lite.php` |
| Route → page resolver, permission filter, nav | `application/helpers/help_helper.php` |
| Manual chrome (contents, search, print, back) | `application/views/help.php` |
| Content | `docs/manual/en/index.md`, `screens/`, `playbooks/` |
| Shareable PDF of any page | `tools/make-handout.ps1` → `docs/handout/` (uses `tools/export_manual.php` + `tools/print-pdf.ps1`) |
| Drift guard | `tools/check_help.php` |

**Rules**

1. One file per screen: `docs/manual/en/screens/<slug>.md`. Copy `_template.md`.
2. Front matter decides routing and access — never a second list:
   `title`, `route` (`controller` or `controller/method`, comma-separated),
   `permission` (omit = any signed-in user), `roles` (optional), `summary`.
3. Change a screen → change its page in the same commit. A manual that lies is
   worse than no manual.
4. New user-visible strings in the manual chrome go through `$this->lang->line()`
   like everything else; the manual *content* itself lives in the Markdown files.
5. Run `C:\xampp\php\php.exe tools\check_help.php` before finishing — it fails only
   when a page points at a route that no longer exists, and lists screens with no
   page yet.
6. Cross-link pages as `[text](help/other-slug)`.
7. Never document a feature that is not shipped, and never put screenshots of the
   client's real data in the manual.8. To give a page to a client as a **PDF**:
   `powershell -ExecutionPolicy Bypass -File tools\make-handout.ps1 -Slug <slug> -Lang en`
   writes `docs\handout\Salepoint-<Title>-EN.pdf`. It renders the same Markdown
   with the same library, so there is **one source** — never hand-edit the PDF,
   and never start a second copy of the content somewhere shareable.
9. The PDF is printed by `tools\print-pdf.ps1` over the browser's DevTools
   protocol, because `--print-to-pdf` on the command line cannot number pages
   and CSS cannot count pages in Chrome. Every page carries
   `APP_BRAND` (left) and `Page n of m` (right) in its margin — so paper
   margins are set by the printer, and `export_manual.php` must not set
   `@page { margin: … }` as well.