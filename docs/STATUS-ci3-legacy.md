# Salepoint — project status

**Last updated:** 2026-12-08 (night — S1–S10 shipped; debt pass done)
**Scope:** the **ONLINE** edition in this repository (`/home/ibrahim/projects/salepoint`).
The OFFLINE edition (guard, seal, licensing) lives outside this workspace in `kyahi_dev/offline` and is
**not** covered by this document.

Numbers below were measured from the repo and the running dev stack on the date above, not estimated.

---

## 0. In one paragraph

The platform can now **create** a business, not only manage one. A visitor fills one form at
`/signup` and within seconds has their own database, schema, migrations, settings, outlet and
administrator — then signs in at `their-shop.salepoint.ng` and sells. Behind that: a provisioning
worker with per-step logging and retries, a migration runner that records what each database has seen
and refuses destructive migrations, and a billing ladder that moves a shop through grace into
read-only and back again when it pays. The whole back office is installable as a phone app (manifest +
service worker), and 26 core screens were measured at 390 px with **zero** horizontal scroll.

Most recently the shop got its own **billing desk** (S9): it sees what it owes, opens and prints the
invoice, claims a bank transfer with a reference, or pays by card; the operator approves the claim,
chases the money by email and reads the ageing. Every payment path writes one money ledger, so an
invoice cannot be marked paid twice.

What remains is now short and mostly external: enabling SMTP and Paystack with real keys, backup automation, and finishing the last untouched list screens. Nothing in the money path is untested or unguarded any more.

---

## 1. Numbers at a glance

| Measure | Value |
|---|---|
| Controllers | 32 root (+ 9 console screens in `controllers/landlord/`) |
| Views | 112 app views at the root (167 PHP views in total) |
| Views already using Alpine state | 61 at the root (89 in total) |
| Views still loading jQuery | 8 at the root (6 print windows + the 2 gift-card screens) |
| Views still using Bootstrap classes | 4 |
| Views still using navy `bg-gray-900` | 10 files — 8 print/receipt windows, the help contents rail and a modal scrim |
| Views using the accent tokens (`bg-accent`) | **88** at the root |
| Controllers returning the §3.3 JSON shape (`api_response`) | 22 |
| JSON responses in total | 336 `api_response()` calls |
| English language keys | 929 |
| French / Arabic keys | 929 / 929 (**0 missing**) |
| Homepage phrases (EN → FR/AR) | 204 / 204 in each pack — `tools/check_home_i18n.php` |
| Manual pages (English) | 48 (39 screens + 9 playbooks) — 0 screens without a page |
| Tenant migrations | 45 files, tracked per database in `schema_migrations` |
| Automated checks | `php index.php tests all` (**23 assertions**), `tools/tenant_isolation_test.sh` (**0 failed**), `tools/check_help.php` (0 dead routes), CI in `.github/workflows/ci.yml` |
| Installable app | `manifest-app.json` + `sw.js` on login, the whole back office and store admin |
| Dev stack | `docker compose up -d --build` → app **:8090**, console **app.localhost:8090**, phpMyAdmin **:8081** |

---

## 2. What is built

### 2.1 The shop application (the product itself)

Working end to end, unchanged in business logic:

- **POS** — search/scan selling, held bills, cash / transfer / credit, retail vs wholesale price,
  receipt and A4 invoice printing, sale editing audit, offline queue with conflict review.
- **Stock** — per-outlet stock, stock take, low-stock / out-of-stock / expiry alerts, product movement,
  daily stock report, barcode and shelf-label printing.
- **Customer credit** — the new running ledger (`customer_ledger`): `Receive Payment` form, stored
  outstanding per entry, receipt with amount paid **and** balance (`print_ledger_receipt.php`),
  customer statement, repayment list, soft-deleted entries with an audit trail.
- **Purchasing** — purchase orders, receiving, supplier ledger, purchase returns.
- **Money** — expenses and categories, expense orders, profit & loss per outlet and period,
  daily report, multi-branch report.
- **Extras** — gift cards, return orders, optional customer storefront (`Shop` / `Shopadmin`, 92 JSON
  endpoints), restaurant running cost, notifications, roles and users.

### 2.2 Design system

- Tailwind everywhere except 3 files; **one accent**, configurable per business:
  `site_setting.primary_color` → `theme_helper.php` → `theme_tokens.php` → `bg-accent` /
  `text-accent` / `hover:bg-accent-dark`.
- Sidebar rebuilt to the reference pattern: dark rail, accent glow, brand block, 44 px rows,
  user chip, and an **edus-style filter field at the top** that filters 42 links / 11 groups.
- Off-canvas drawer navigation on phones (no horizontal menu strip); shared `includes/alert.php`.
- Login screen, business-profile wizard and colour picker.

### 2.3 Languages

- Mechanism: `LanguageLoader` hook + `language/{english,french,arabic}/message_lang.php`.
- Toggle on login and in the header; Arabic renders `dir="rtl"`.
- **English 924 keys, French 924, Arabic 924** — **0 missing** in either pack (closed 2026-12-08;
  the 91 supplier/returns/permission/offline-POS strings were translated and reviewed).
- `helpers/translate_helper.php` exists as a **migration aid only** (compares packs, can pre-fill via
  a free API for human review). Runtime never calls the API.

### 2.4 The online platform

| Stage | What | State |
|---|---|---|
| S1 | Guard / seal / licence removed from the hosted root | ✅ done |
| S2 | Tenant resolution by host (`TenantBoot`, `TenantResolver`, per-tenant DB/session/cache/logs) | ✅ done |
| S3 | Tier separation + suspended = read-only (`TenantGate`, HTTP 402 + JSON) | ✅ done |
| S4 | Landlord console: tenants, plans, subscriptions, invoices, audit, health probe | ✅ done |
| S5 | **Provisioning worker**: queue → create DB → schema → migrate → seed → verify → grant → domain → live | ✅ done |
| S6 | **Public signup** `/signup` → queue → provisioned inline → "Your shop is ready" | ✅ done |
| S7 | **Migration runner** per business or fleet-wide, `schema_migrations` + destructive-statement guard | ✅ done |
| S8 | **Billing ladder**: paid → grace → suspended (read-only) → resumed on payment | ✅ done |
| S9 | **The shop's side of billing**: plan page, invoice/receipt documents, proof-of-payment claims, reminders, ageing, plan limits, Paystack + webhook | ✅ done |
| S10 | **Hardening pass**: accent sweep, i18n close-out, numbered credit notes, gateway fee line, per-currency MRR, money-path test suite + CI, **CSRF on** | ✅ done |

S5–S8 are documented in **`docs/online/PROVISIONING.md`** (steps, credentials, cron, runbook, the
migration incident, known limits); S9 in **`docs/online/BILLING.md`**.

Supporting pieces that **are** done: `sql/landlord_schema.sql` (single registry DDL + idempotent
upgrade block), `PlatformBilling::sell_period()/settle()` (unpaid period has no dates; settle starts
the term), `TenantHealth` (read-only probe, error numbers only), audit trail with user agent,
provisioning queue **rows** written on registration, grants that keep the tenant DB user out of the
registry, and `tools/tenant_isolation_test.sh` (tier isolation, suspension, JSON refusal — currently
**0 failed**).

### 2.5 Marketing homepage + signup

- `controllers/Home.php` + `views/marketing/home.php`; design notes in `docs/online/HOMEPAGE.md`.
- Served on the apex host only; `Home` 404s on a business host.
- Sections: hero with a markup mock of the till, proof strip, the three shop leaks, 9 capability
  cards, 4-step how-it-works, the **customer-credit deep dive** with a receipt mock, multi-outlet,
  the six shop types, a `<details>` FAQ, WhatsApp/demo CTAs, footer.
- Primary CTA is **Start free trial → `/signup`**; WhatsApp remains the "talk first" path.
- `Signup` (apex only, 404 on a business host) + `signup/received`, which polls until the shop is
  live and then offers *Open my shop*.
- Verified at 1280 / 896 / 390 / 360 px, no horizontal scroll.

### 2.6 Installable app (PWA)

- `manifest-app.json`: `start_url ./dashboard`, 3 icons (incl. maskable) and 3 shortcuts (till,
  dashboard, receive payment). `manifest.json` stays POS-specific (`start_url ./pos`).
- `views/includes/pwa.php` registers `sw.js` app-wide and adds the Apple meta tags; included by the
  app shell, the login screen and store admin.
- Verified in the browser: manifest fetched, one registration with scope `/`,
  `apple-mobile-web-app-capable` present.

### 2.7 The shop's billing desk (S9)

`Subscription` is a normal shop screen (same auth, same rail, same accent) — the shop pays, it does
not administer the platform.

- **`/subscription`** — plan and period, outstanding total, the open invoice, payment history and
  claims (pending / confirmed / declined). Read-only shops see the red banner naming the reason.
- **`/subscription/invoice/{id}`** — one document renderer for both the shop and the operator:
  itemised lines, VAT, subtotal/total, a **verification code** that survives a reprint, and the bank
  block (omitted entirely when settings are empty). Printable, no software branding on the slip body.
- **Claim a bank transfer** (Alpine modal → `claim`): amount, reference, optional proof; the proof is
  path-confined when the operator downloads it.
- **Pay by card** (`pay` → Paystack init → `callback`) — hidden unless `PAYSTACK_SECRET_KEY` is set.
- **`Billing::webhook`** — HMAC-SHA512 verified, idempotent on the gateway reference.
- **Operator side**: `landlord/Claims` (approve → settle, decline with reason), `landlord/Billing`
  (company identity, bank details, currency, VAT, due/grace/trial days, reminder + channel switches,
  ageing buckets, run dunning), `landlord/Invoices::generate` (itemised plan + proration credit),
  `print_invoice` (PDF-ready).
- **Credit notes** (`CN-YYYY-NNNNN`): the only way to reduce what an issued invoice asks for. The
  note is a row, the money is an `invoice_payments` entry (method `credit_note`), the invoice document
  never changes, and a credit that covers the balance starts the term exactly like a transfer.
- **Gateway fee**: recorded on the invoice when Paystack settles it and printed as an informational
  line — the platform's cost, never added to what the shop owes.
- **Settlement is one path**: `PlatformBilling::settle()` → `BillingInvoice::record_payment()` (ledger)
  → invoice `paid` → `activate_paid_invoice()` starts the term → tenant `active`. Only full payment
  activates; partials sit on the ledger.
- Verified live: claim → approve → invoice `paid` with a ledger row, `M2WJ-YXVV` reprinted, reminder
  attempts logged as `skipped` (no SMTP in dev), and a Standard plan refusing a 3rd outlet.

### 2.8 Documentation
- `docs/manual/{en}/` — 48 pages (39 screens + 9 playbooks), one per screen, routed by front matter;
  `tools/check_help.php` reports **0 dead routes, 0 screens without a page**.
- `docs/online/` — `MULTITENANT.md` (stages, reference map §20.7), `PROVISIONING.md` (S5–S8),
  `BILLING.md` (S9), `HOMEPAGE.md`, `BUSINESS_SUITE.md`, `REFERENCE_PORT_MAP.md`.
- `AGENTS.md` — non-negotiable rules, design rules, per-controller task list, Definition of Done.

### 2.9 Tests, CI and request safety

- **`php index.php tests all`** — 23 assertions over the money path: part payments, the paid
  threshold, reference idempotency, credit-note numbering and limits, a credit that settles the
  invoice and starts the term, the "term starts on the invoiced day" anchor rule, and the migration
  guard (a buried `DROP TABLE products` is still caught). It writes against a throwaway
  `zz-test-*` tenant; `tools/purge-test-tenants.sh` removes it (the runtime account has no DELETE
  grant on the registry, by design).
- **CI** (`.github/workflows/ci.yml`) builds the same compose stack, waits for the schema, lints every
  PHP file, runs the suite, purges the scratch tenants and runs `check_help.php`. No deploys.
- **CSRF is ON** (`csrf_protection = TRUE`, token `csrf_token`, 2-hour cookie, no regeneration so a
  second tab does not invalidate the first). `assets/js/csrf.js` adds the token to every POST form and
  to `fetch`/jQuery writes; `application/hooks/JsonBody.php` mirrors JSON bodies into `$_POST`
  because CI3's check reads `$_POST` only. `billing/webhook` is excluded — Paystack authenticates with
  an HMAC signature.


---

### 2.10 Dashboard and homepage polish

- **Dashboard figures on load** — new switch in *Settings → Business Profile*
  (`site_setting.dashboard_values_hidden`, migration 045). *Yes* keeps the money cards masked until
  someone presses the eye; *No* shows them as the page opens. The eye still works per card either
  way, so the setting is a default, not a lock.
- **Values stay in their card.** Amounts use `text-[clamp(...)]` with `overflow-wrap:anywhere` inside
  `min-w-0 overflow-hidden`, so a long figure shrinks and wraps instead of spilling out of the box.
- **Phone layout is a tab widget, not four stacked cards.** Under `md`, the four daily figures share
  one card: a 44 px tab strip (Sales · Stock-in · Expenses · Cash flow) with the accent underline on
  the selected tab, and that metric's body underneath. The strip is four equal tabs at 360 px in
  English, French and Arabic (verified: no tab clipped, no page scroll).
- **POS customer control.** The till used to show one "+ Add customer" button and bill whichever
  customer the list happened to hold first. It now has a searchable **Customer** field (name or id,
  walk-in reset, 44 px) beside an outlined **Add Customer** button, and the list loads when the screen
  opens instead of only inside Payment/Hold.
- **The POS had no accent tokens.** `pos_tw_header.php` never included `theme_tokens.php`, so every
  `bg-accent` control rendered white-on-nothing while the rest of the app was coloured — that is why
  the button looked flat. The include is there now, and the hard-coded `sky-*` blues on the till
  (price mode, product tiles) follow the business accent.
- **Alpha on a token colour does nothing.** `border-accent/45`, `ring-accent/25`, `bg-accent/10`
  cannot resolve (Tailwind cannot add alpha to `var(--accent)`), so those classes silently produced
  no rule. Replaced with solid tokens (`border-accent`, `bg-accent-soft`).
- **Homepage in three languages.** `?lang=` on the apex page switches English / Français / العربية,
  remembered in the session; Arabic renders `<html dir="rtl">` and the layout uses logical spacing
  (`ps/pe/start/end`). Copy lives in `application/language/{french,arabic}/marketing_home.php` as a
  phrase book keyed on the English text; `tools/check_home_i18n.php` renders the real page and fails
  when a phrase is untranslated or stale, and CI runs it.

### 2.11 Counter rules, walk-in account and failure messages

- **The till opens on the walk-in account and returns to it after every sale.** `Pos::index()` passes
  `site_setting.default_customer_id` to the view as `POS.walkInId`; `loadCustomers()` selects that row
  and labels the field *Walk-in customer* (never the row's own name — some shops nominate their own
  account). After a completed sale the customer resets, so the next buyer is never billed to the
  previous one. Both the id and a `%walk%` name test are used, so a rename or a re-seed cannot lose it.
- **The walk-in is a real account, with a real history.** Anonymous sales record the account name
  (`orders.customer_name`) instead of `''`, so the receipt, the sales list and
  *Customers → History* all read properly. The account sorts first in the customer list, carries a
  **Walk-in account** badge, and cannot be deleted; its statement shows every anonymous sale.
- **Credit needs an account.** Debit is hidden for a walk-in buyer on the till and refused server-side
  in `Pos::insertSale()` (`DEBIT_METHOD_ID`) — a credit sale is a promise, and there is nobody to chase
  on the walk-in row.
- **A discount cannot sell below cost.** The per-line floor existed; the cart total is now checked too
  (`Pos::_discount_below_cost`, and `applyDiscount()` on the till), because keeping list prices and
  discounting the total defeated the line clamp. The refusal states the largest discount allowed.
- **Failure messages say what happened.** `assets/js/kyahi.js` classifies every failure
  (unreachable / timeout / offline / forbidden / session / not found / conflict / server / invalid) and
  `Kyahi.netError()` reports it; the sentences live in `err_*` keys and are injected as `Kyahi.T` by
  `includes/error_lang.php` in all five shells. 84 hand-written "Network error" alerts across 60 views
  were replaced, and `Kyahi.alert('error', '')` can no longer show a blank toast.
- **Brand green is the default accent.** `#0F766E` (the app mark) replaces `#2563EB` as the fallback in
  the theme helper, every head partial, the provisioner and the business-profile picker; migration 047
  moves installs still on the old default. A business that chose its own colour keeps it.

### 2.12 Screen-by-screen sweep (every page, every width, operations exercised)

Every controller's screens were loaded at 1280 / 390 / 360 px and the create/edit/delete paths were
driven by hand. What that found, and what changed:

- **The whole Products section 404'd on Linux.** `class Products` lived in `products.php`, and CI3 looks
  for `Products.php` on a case-sensitive filesystem — so Products, Product Category and Collection Sets
  were unreachable from the menu. The file is renamed (no route, class or method changed).
- **Creating a product could not succeed.** Four separate schema drifts, each a 500 after the barcode
  had already been drawn: `products.required_qty` + `.suppliers` (NOT NULL, no default), `exp_date`
  receiving `''` (a DATE column in strict mode), `wholesale_price` receiving `''`, and every
  `inventory` row missing `new_qty` / `new_qty_date` / `updatetime`. All four are stated explicitly now
  (`_posted_exp_date()`, `_posted_decimal()`, `_inventory_row()`), so a product saves with the stock
  figure the operator typed.
- **`Barcode39` printed four PHP notices on every product save.** `$$bars[$i][4]` is read by PHP 7+ as
  `${$bars[$i]}[4]` — a variable name built from an array — so the notice went into the JSON the screen
  was waiting for. The colour is picked explicitly now.
- **Every `fetch()` posting a `URLSearchParams` body was refused with 403.** `csrf.js` patched JSON,
  FormData and urlencoded strings but not `URLSearchParams` — the shape 33 views use — so adding an
  outlet, a user, a payment method, a supplier, a product category, a stock count or a purchase order
  died with "The action you have requested is not allowed". Patched, plus a versioned include.
- **The service worker could serve a changed asset forever.** `cache.match(req, {ignoreSearch:true})`
  matched the older query-less entry even after a new `?v=` copy had been stored, so a fixed script
  stayed broken on a device that had it cached. Exact match first, then the query-less fallback (which
  keeps precached files available offline); `CACHE` is now `kyahi-pos-v17`.
- **`stock_take/view_report` without an id** printed three PHP notices over the page. It now returns to
  the list with an explanation, and the view is defensive.
- **Return Purchase Order threw two console errors on load** (`po.supplier_name` while `po` is null —
  `x-show` hides a block but Alpine still evaluates it). Reads go through `(po || {})`.
- **The daily sales slip scrolled sideways** at 390/360. The eight-column item table now scrolls inside
  its own box (`overflow-x-auto print:overflow-visible`), so paper still prints whole.
- **Adding a customer 500'd** on the same NOT NULL drift (`customers.current_balance`). Named columns
  now written explicitly.
- **Product code = the barcode on the packet.** The till looks a product up by the code the scanner
  sends, so an invented code never matches the item in the customer's hand. A code is now only
  generated when the shop turns that setting on *and* leaves the field empty (a manufacturer's case) —
  a scanned code is never replaced — the field is required and says so, and `-` `.` `_` are accepted
  because real barcodes carry them.

Re-audited after the fixes: **every screen returns 200 with no PHP notice, no JS error and no
horizontal scroll at 1280 / 390 / 360.** Test suite 23/23, `check_help.php` 0 dead routes.

### 2.13 Second pass — the money and stock flows, end to end

The screens loaded clean, so the next pass drove the actual business transactions. Each one below was
run for real (credit sale → ledger payment → receipt → invoice, stock take → apply → report, PO →
receive → stock, supplier → PO) and the residue was removed from the demo afterwards:

- **A credit sale printed "Unpaid Amount **-1,500.00**"** — the receipt showed `paid − total`, so a
  customer who owed the shop money saw a negative debt (i.e. the shop owing them). Both receipts now
  print the amount still owed as a positive figure, and only when something is owed.
- **A purchase order could not be created**: `purchase_order.sale_value` and `.return_change` are NOT
  NULL with no default, and `purchase_order_items.price` / `.received_qty` / `.cost` likewise, so both
  the create and the "add a line while editing" paths were refused with 1364. All stated now — verified
  by creating a PO with a line, receiving it, and watching stock go up.
- **Receiving a PO for a product an outlet never stocked** inserted an `inventory` row without
  `new_qty` / `new_qty_date` / `updatetime` — the receipt failed. Fixed.
- **Adding a supplier 500'd** when the tax box was left blank (`suppliers.tax` is a DOUBLE and received
  `''`). Normalised on insert and update.
- **Adding a customer, a product, an outlet, a payment method, an expense, a stock count and a ledger
  payment** were all driven through the UI and complete with the right figures (the ledger receipt
  shows amount paid, outstanding after it, method, received-by and timestamp — AGENTS.md §7.1).

Still worth a click-test when convenient (the browser session dropped mid-pass): gift-card create,
return-order create, sales edit/delete, and multi-branch reports.

### 2.14 Symfony migration — P1 (the shell) is standing

The migration target is now a real page, not a `/health` endpoint:

- **`/shell-demo` + `/api/shell`** render the frame every future screen will sit in: the navy rail
  built from the operator's permissions, the sticky 44 px filter field with `data-label` on every
  link, the translated no-match line, the accent from `site_setting.primary_color`, the toast
  surface, and the Help / language / user menus.
- **Verified at 1280, 390 and 360 px, in EN, FR and AR.** No horizontal page scroll at any of them;
  the drawer opens from `start` (left in LTR, right in RTL — checked at 360 px in Arabic).
- **The login is read, never written.** `Ci3SessionBridge` parses the `ci_session` row out of
  `ci_sessions` in CI3's own `key|serialize(value);` format. If a tenant has no such table the bridge
  reports "not signed in" instead of throwing.
- **Language packs imported once**, keys verbatim: 957 unique English keys → `translations/messages.
  {en,fr,ar}.yaml`, `app:i18n:check --strict` green (the "91 missing" in §3's `LangSwitch` row was a
  key-count artefact, not missing translations).
- **Route ownership is now a file**: `app:parity:scan` writes `config/parity.yml` from the code —
  331 CI3 methods + 4 Symfony routes, **zero overlap**. `--check` fails when it is stale.
- **Two scaffold gaps cost time and are now documented** (`docs/symfony/00-PLAN.md` §10.1): without
  `config/bundles.php` TwigBundle never registers, and without `public/router.php` the `php -S` dev
  server answers `/assets/js/*.js` with the app's HTML — which makes every Alpine component fail
  silently, with no error a shopkeeper could report.
- **Error text is honest again.** A 404 on an API path used to surface Symfony's
  `No route found for "GET http://…"`; known 4xx statuses now carry a plain-English line, and
  `api.js` only trusts a message that came from our own envelope.

### 2.15 The runtime Tailwind compiler is gone — every screen is ~5× lighter

Every page in both editions used to load `assets/js/tailwind.js`: a **451 KB** browser JIT that had to
be parsed, executed and then generate CSS for the whole DOM before the page looked right. It is
replaced by a stylesheet compiled once.

- **`bash tools/build-css.sh`** compiles `assets/css/tailwind.src.css` against
  `tailwind.config.js` into **`assets/css/tailwind.build.css` (56 KB)**. Both palettes are in the
  config: `accent` (a business's colour, still a CSS variable, so changing
  `site_setting.primary_color` needs no rebuild) and the marketing `brand`/`ink` colours.
- **17 view files** now link the stylesheet instead of the script: the back-office header, POS header,
  login, shop + shop-admin heads, the landlord console, the marketing pages, and every print window
  (`print_invoice`, `print_invoice_a4`, `po_print`, `print_hold`, the daily-report slips, the
  subscription document, ledger + supplier receipts).
- **`sw.js`** precaches the CSS instead of the JIT and `CACHE` is bumped to **v18**.
- **Measured on the dashboard page:** the assets it pulls went **514 KB → 120 KB** (the page HTML is
  76 KB either way, so a full load is **590 KB → 196 KB**), DOM-ready **116 ms**, and no compile step.
  The POS, its payment modal, the customers table and the print views were re-checked and render
  identically. `assets/js/tailwind.js` is left on disk for one release as the rollback path.
- **How it was verified, not eyeballed:** an audit extracted all 1 013 literal class tokens from every
  view and checked each against the compiled file — the only Tailwind-shaped misses were Bootstrap
  leftovers (`btn`, `col-md-6`, `table-bordered`) and one real bug: `border-white/12` on the homepage
  is not on Tailwind's opacity scale, so it had **never** rendered a border (both the JIT and the build
  ignored it). Fixed to `/10`.
- **One more latent bug found and fixed:** two print views carried a comment explaining that `!important`
  was needed because the JIT injected `.flex` *after* their inline block. With a `<link>` the ordering
  is the other way round, so the note was rewritten rather than left to mislead.

### 2.16 Symfony P2 — the dashboard and the customers screen are live on :8091

The first *real* screens now exist in the Symfony app, and they cost one request each:

- **`/dashboard`** — today's sales, purchases, expenses, cash flow, `sales − returns`, gross margin
  (gated by `dashboard.gross_margin`), supplier payable, who signed in today, the three stock panels,
  top sellers and who owes money. Figures are masked by default, exactly as the legacy screen does.
  The admin notifications modal (AGENTS.md §7.2) opens once per session from
  `/api/dashboard/notifications`.
- **`/customers/view`** — first page server-rendered, with search, paging, add, edit and delete over
  `/api/customers`. The walk-in account is labelled, sorts first, and cannot be edited or deleted.
- **Ported, not paraphrased:** staff see only their own orders (role ≥ 3); returns are sales with a
  negative total, so the net figure is `sales − returns`; margin is `grandtotal − tax − cost` and is not
  even computed for a role without the permission; the customer balance keeps the `customer_balance_carry`
  rule (`vt_status` before a carry, `id > order_id_mark` after); and all three delete guards are verbatim
  (unsettled account, orphaned history, walk-in account) with their own sentences.
- **Two bugs the port exposed:**
  1. **The P1 session bridge never actually worked.** It read `ci_session`, but `TenantBoot` renames the
     cookie per tenant (`sp_sess_demo`), and it also stripped the `;` that PHP's `unserialize()` requires.
     `/shell-demo` only looked fine because it fell back to a preview user. Both fixed; `/_session`
     (dev only) now answers "did the cookie arrive, is there a row, what did it parse into".
  2. **A 403 said "You do not have permission" when the real cause was a stale CSRF token** — which sends
     the operator to their admin for nothing. Refusals are now `App\Http\Refusal` and keep their own
     sentence: *"Your session token expired. Reload the page and try again."*
- **Verified:** add → edit → delete through the UI; a write without the token refused with 403; the
  walk-in delete refused with 409 and its explanation; search filters and a no-match term shows the
  translated line; no horizontal scroll at 390 or 360 (the table scrolls in its card); `Clients` and
  `العملاء` with `dir="rtl"` from the same screen; `app:i18n:check --strict` and `app:parity:scan --check`
  green.

### 2.17 Symfony P3a — the sale itself is ported, and proved equal to CI3

`POST /api/pos/sale` now creates sales. It replaces the sale branch of `Pos::insertSale()`, keeping the
rules in the same order: **price floor → discount floor → credit needs an account → deposit clamped to
credit and to the sale value → write**. The whole write is one transaction, which the legacy code was
not — its own comments admit a failure half-way could leave an order with no items.

**How it was proved, not assumed.** The same basket was sold through both applications on the demo
tenant, then the rows compared:

| | CI3 sale | Symfony sale |
|---|---|---|
| `orders` | 1500.00 sub, 0.00 disc, 1500.00 paid, `vt_status` 1 | identical |
| `order_payments` | method 1, 1500.00, unpaid 0.00 | identical |
| `order_items` | DEMO001, qty 1, cost 1000.00, price 1500.00 | identical |
| `inventory` | 97 → 96 | 96 → 95 (same −1) |

Then a **credit** sale through each: both wrote `paid_amt 0`, `vt_status 0`, and the customer's balance
went 0 → 1500 → 3000 — the two apps agree on the ledger. All four test sales were then removed and the
stock restored, so the demo is exactly as it was.

Every refusal was exercised for real, with its message: below cost (*"This price is below the purchase
price: Demo Product (cost 1,000.00)."*), a discount that would sell under cost (*"…The most this basket
can take off is 500.00."*), credit on the walk-in account, a total that does not match the items, and an
empty basket. 15 unit tests in `symfony/tests/Domain/SaleTest.php` pin the arithmetic.

**One new guard, deliberately stricter:** the basket must add up (`sub − discount + tax = total`) within
a cent. The real till always satisfies it; if it ever refuses a true sale, the till's own maths is wrong
and we want to know rather than file a total the items disagree with.

**Two porting bugs found and fixed:** `orders.return_change` is a `DOUBLE`, so an omitted change arrived
as `''` and MySQL refused the whole sale (1366) — an API client is not the till; and the sale must state
`current_balance`, `fullname`, `gift_card` and `card_number` explicitly, the same NOT-NULL trap that has
bitten this code before.

**Still to do in P3:** held bills, offline replay, gift cards, collection sets, edit-sale, and the print
windows.

### 2.18 Symfony P3b — there is a till you can actually sell from

`GET /pos` is a working till: head office picks an outlet, a branch operator sells from their own. The
product grid, the cart, the totals, the customer picker and the payment modal are all there, and a sale
rung up on it lands on `/pos/view_invoice?id=` — the **same receipt URL the legacy till prints**, so a
bookmark to a receipt still resolves after the switch.

Driven for real, through the UI, not by curl:

- **cash sale** → receipt, stock 97 → 96, `vt_status` 1
- **credit sale** to a real customer → receipt shows `Paid ₦0.00` and `Balance ₦1,500.00`
- **wholesale mode** re-prices the cart as well as the grid (1,500 → 1,400)
- **discount floor on screen**: typing `600` against a 1,000-cost item clamps to `500.00` and says
  *"Largest discount allowed: 500.00"* — before submit, not after a refusal
- **walk-in debit** is disabled in the method list, with the reason printed under it
- **Payment is on screen** at 1280×900 and 1280×720 with no page scroll (it was 27 px below the fold
  until the cart column was sized to the space left under the top bar, not to `100vh`)

Both test sales were deleted and the stock restored afterwards.

### 2.19 Offline sales are now visible where the owner actually looks

The daily report has carried an honest "figures may be incomplete" flag for a while — but **the
dashboard did not**, so "Today's Sales" could understate the day by whatever the tills were holding and
nothing on the screen said so. That flag is now on the dashboard too, rendered by the **same partial**
the report and its print-out use, so the two can never drift apart.

Two changes to that partial, both about making it actionable instead of alarming:

- **Each device's line now states the exposure**: `Till 1 — Pending: 3 · ₦ 4,500.00 · waiting 3h 12m`.
  "3 sales" did not tell a manager whether the day was short by ₦900 or ₦90,000.
- **One device, one line.** The same till used to be named twice (in the "No report from X since 14:02"
  message *and* in the last-seen list), which is how a banner trains people to stop reading it.

Verified by actually creating the condition: a device row was set to hold three sales worth ₦4,500 with a
two-hour-old queue, the dashboard was loaded (banner appeared with the money and the age), the queue was
then cleared and the banner correctly dropped back to only the genuinely silent devices.

**The queue can now be flushed with the tab closed.** `sw.js` carries a Background Sync handler
(`pos-flush`) that reads the SAME IndexedDB queue (`kyahi_pos` → `queue`) and posts the SAME payload to
the SAME endpoint (`pos/offline_sync`) the page uses — not a second sync engine, the same contract run by
a process that outlives the page. The rules are unchanged: a sale leaves the queue only after the server
says `imported`/`duplicate`, anything else stays and the browser is asked to retry, and a queue belonging
to another installation is left alone. The page asks for a flush whenever a sale is queued, on
reconnect, and on boot.

Two supporting fixes it needed:

- **The page now stores the CSRF token in IndexedDB.** A worker has no DOM, so it cannot read the
  `<meta name="csrf-token">` tag; without the stored token its flush would be refused 403 and the queue
  could never drain while the tab was closed.
- **The engine was pinned at `pos-offline.js?v=8`** in `pos_tw_header.php` — hard-coded, so a shipped
  engine fix would never have reached any till that had already cached the file. It is now
  mtime-versioned like every other asset. This was found *while testing* the flush, and it is exactly
  the kind of bug that hides for months on the one file that must always be current.

**What is proven and what is not.** The replay contract is proven twice: a sale built by the engine and
queued with the stored token replayed into the database with its `offline_ref`, `device_label` and
`offline_created_datetime` intact (orders 28 and 29, since deleted with the stock restored). **The
worker-initiated flush itself is not proven in this environment** — the service worker will not install
here (`register()` never resolves and the registration stays empty), which also means the existing PWA
cannot be regression-tested locally. That is a finding in its own right, not something to paper over.

**The till is not "moved" yet, and `config/parity.moves.yml` now says why.** `pos/index` and
`pos/viewinvoice` are listed as *documented overlaps*: CI3 keeps the URL until the till has holds,
offline replay, gift cards and edit-sale. The parity gate still fails on any NEW overlap, so the
exception is visible instead of quietly weakening the rule.

### 2.20 The dashboard stopped spending its height on card margins

A phone screenshot of `/dashboard` made the problem obvious: eight stacked blocks, and on a 390 px
screen the actual *work* — the stock list, the top items, the customers who owe — began below two full
scrolls of cards. Nothing was wrong with any single card; there were simply too many of them, one per
row.

Both dashboards now use the **same tab-strip pattern the legacy dashboard already had** for the money
cards, applied to the rest of the page:

- **The day's money is one card on a phone.** `Today's Sales · Stock-in · Expenses · Cash flow` become
  a four-tab strip with a single card body; from `md` up they are four cards again. Both layouts are
  built from **one definition** (`$pulse_cards` in CI3, `{% set pulse %}` in Twig), so the phone and the
  desktop can never disagree about a figure, and the labels are the existing `pulse_*` language keys.
- **The three stock lists are one card.** `Out of Stock · Low Stock Warning · Expiring Soon` are tabs
  with count badges in the strip, and **View All** follows the active tab instead of being hard-wired to
  out-of-stock.
- **The strip wraps instead of scrolling.** The first attempt let it scroll sideways and the third tab
  was cut off with a scrollbar drawn inside the card — on a counter tablet that reads as broken. The
  tabs now wrap onto a second line; nothing is hidden and no horizontal scrollbar appears at 390 px.
  Tightening the tab label to `13px` below `sm` is what makes two lines enough.

Verified in the browser on both apps at **390 × 844** and **1280 × 900**: one tab strip on the phone, one
card body, tabs switch, the stock badge counts are right, `View All` follows the tab
(`/dashboard/low_stock`), the money cards reappear as four at 1280, and `document.scrollWidth` never
exceeds the viewport.

### 2.21 Two controls that were doing the same job six times, and a notification that now
knows when to be quiet

**The till's sync pill can be dismissed — for 15 minutes, not forever.** It used to reappear on every
reload for as long as the queue was non-empty, which trains a cashier to stop reading it. It now goes:

```
full sentence  --30 s-->  [3] [x]  --x-->  nothing for 15 min
```

The rules that keep the dismissing honest (the point of the design, not decoration):

- **It never hides itself completely.** The 30-second collapse leaves the count as a chip; only the
  cashier's × does more, and even then the sale is still on the dashboard and the day report. Hiding a
  badge was never a way to hide a sale.
- **The × is stored in `localStorage`, so a reload does not undo it** — the reload is exactly when a
  cashier does it — and it lasts **15 minutes of wall time**, kept by a ticker so it expires on an idle
  till rather than only on the next load.
- **A sync error overrides the dismissal.** A count that is not moving is expected; a queue that fails
  to post is news, and news is not something a stale × may suppress.
- **Going from clean to unsynced re-opens it**, and **the dismissal dies when the queue drains** — there
  is then nothing to stay quiet about.
- The chip and the × are separate buttons with an 8 px gap, so a thumb cannot hit the wrong one; the
  chip itself re-opens the full sentence and restarts the 30 seconds.

Proven in the browser: expanded sentence `Offline — 3 unsynced` → collapsed to `3 ×` after the timer →
× wrote `pos_pill_snoozed_until` 15 minutes ahead and hid both blocks → a fresh component reading that
storage stayed silent while the engine reported 3 pending → a sync error cleared the snooze and showed
the banner → draining the queue cleared the snooze and returned to the `Online` chip → a 1.5-second
snooze expired on the 15-second ticker and the banner came back on its own.

**The dashboard's six eye buttons are now one.** Every money figure had its own "Show value" /
"Hide value" eye: a cashier hiding the screen for a customer had to press three of them, and no two
could disagree afterwards. There is now **one toggle next to the Dashboard title** that masks or reveals
every figure on the page (`shown` in the Alpine component, `aria-pressed` for assistive tech, label still
reading what the press will do). Verified at 1280 and 390: `Show value` → all masks gone and the real
figures shown, `Hide value` → 8 masks back, one 44 px button, no horizontal scroll, and the
*Business Profile → Hide dashboard figures on load* default still decides which way it starts.

Manual pages updated in the same change (`screens/dashboard.md`, `screens/pos.md`) — `tools/check_help.php`
still reports 0 dead routes.

### 2.22 The Symfony till now looks like the till the shops already know

The rule that came out of this: **the screen may not change, only the technology behind it.** The Symfony
till was a good screen but a *different* one — its own header, its own customer modal, its own button
row. A cashier who has rung up the same way for ten years should not have to relearn it because the code
was ported.

`templates/pos/till.html.twig` + `pos/layout.html.twig` now reproduce `pos_tw.php`:

- the **dark top bar** with the five-theme selector (same `pos_theme` localStorage key, so a device keeps
  its theme across the cut-over), Opened Hold, Choose Outlet, Help, Logout;
- the **1:2 cart/catalogue split** from `lg` up, and the legacy phone layout below it (the tile grid is
  hidden on phones exactly as CI3 hides it — products are added by scanning or searching there);
- the **accent product chip** in the cart line (name, category underneath), the ± steppers, the ✕;
- the **grey totals strip** (`Total Items / Total / Dis. Amt./% / Tax (0.00%)`) over `Total Payable`;
- the **red / rose / green** action row: Cancel · Hold · Payment;
- the **inline customer field** with the walk-in name in it and the X, instead of a modal nobody asked for;
- the catalogue card with the outlet bar, the retail/wholesale switch and the tile grid.

Two things the port exposed and fixed:

- **The tile's category was a number.** `products.category` holds a code, and the legacy till looks the
  name up in a `product_cat` map with the **product** code (`$categoryMap[$p->code]`). The repository now
  joins the same way, so the tile reads "General", not "1".
- **The cart could ring up a sale.** With the cart wrapped in a form, a stray Enter could post a sale; CI3
  is explicit that only the Payment button posts. The cart form now swallows Enter and never submits, and
  the guard was checked by pressing Enter in every cart field (no sale was created).

Held bills were finished in the same pass (P3c): `POST /api/pos/hold`, `GET /api/pos/holds`,
`GET /api/pos/hold`, `POST /api/pos/hold/discard`, the `/pos/view_hold?id=` slip at the legacy URL, the
Hold form with its 4-digit reference, the Opened Hold list with Resume / print / discard, and
`suspend_id` travelling with the sale so a resumed bill is closed instead of sold twice.

**Then the two nav controls the cashier uses every hour were ported, not faked:**

- **Today's Sales** (`GET /api/pos/today`) prints the legacy panel's six lines in the legacy order —
  Cash · Nett · VISA · MASTER · Cheque · Total — from `PosRepository::todayTakings()`, which keeps the
  legacy rule exactly: paid tender rows (`status = '1'`) inside today, for this outlet's orders, and the
  total adds every tender row whatever its method. Checked against CI3 on the same data: both said
  `4500 / 0 / 0 / 0 / 0 / 4500`.
- **Add Customer** beside the customer field, with the legacy modal's three fields and the
  single-click lock, posting to the existing `POST /api/customers`; the new customer is selected at once
  because that is why the cashier opened the box. Tested: added "Zzz Test Customer", it appeared in the
  field and the toast said so (the row was then deleted from the demo).

**Still CI3-only on the till** (named, not hidden): the print sales report and the print windows, the
collection sets, and the offline engine. The sales slip is not a styling gap — it reads the compiled
daily report (`Dailyreport_model::get_report()`), so it belongs with the Reports phase rather than being
half-built here.

### 2.23 Collection sets — and the silent check that was eating them

Sets are the last thing a shop could sell on the CodeIgniter till and not on this one. Ported with the
legacy rules intact, because they are what a cashier reads out to a customer:

- `SetRepository::forOutlet()` is `Constant_model::sets_for_outlet()` — same availability maths
  (`sets_available` = smallest `floor(stock / required)` across the members), same three sentences
  ("No items in this set yet.", "Not available any more: …", "Coke needs 2, 1 in stock").
- `collection_sale` gates the whole feature; a set that cannot be built still appears as a **greyed tile
  that explains itself**, because "why can I not sell this?" is a question asked at the counter.
- Tapping a set drops each member in as its **own cart line** with a shared `setRef`, so the amber group
  header ("Combo Pack · 48 Sets / Remove set") removes exactly that set and never a line added by hand.
  The line price is the cashier's price mode (retail or wholesale), as before.

**The bug this exposed is the important part.** `SaleRepository::columnExists()` asked Doctrine's schema
manager whether `order_items.set_code` existed. It answered **no** — without raising — so every sold line
lost its set, while the till showed the group perfectly. A raw DBAL connection to the same database
answered correctly, which is what made it look like the write path was fine. The check now asks
`information_schema` (cached per request), and order `33` recorded `ZZCOMBO#1` as proof. The same
`schemaManager` habit was the reason the set grid rendered empty at first — `SetRepository` now probes
with `SELECT 1 … LIMIT 1`.

Verified end to end: tile `Set ×1 / Combo Pack / 3,000.00 / 48 Sets` → cart line qty 2 with the group
header → `Remove set` empties the cart → a cash sale writes `order_items.set_code = ZZCOMBO#1`. A held
bill keeps its `set_code` in `suspend_items` and gives it back on resume. The two test sales were deleted
and stock restored (96); **one demo set ("Combo Pack", code `ZZCOMBO`) is left in the demo shop** so the
feature can be seen — remove it with `DELETE FROM product_sets WHERE code='ZZCOMBO'` (and its
`product_set_items` rows).

### 2.24 The daily report is compiled by Symfony, and the numbers match CI3 to the cent

The report is not a query — it is a **snapshot** (`daily_reports`), so a late offline sync cannot rewrite
yesterday's paper. `DailyReportRepository::compile()` is `Dailyreport_model::compile()` ported query by
query: all eighteen aggregates, the same date window, returns stored negative, the same payment-method
split (1 cash · 8 transfer · 10 POS · the rest "other"), and outstanding is the ONE balance rule summed
over every customer rather than a second formula. Additive columns (`pos_total`) are written only when the
install has them.

**Proved by compiling the same day twice, once per app:**

| field | CI3 | Symfony |
|---|---|---|
| total_sales | 7500.00 | 7500.00 |
| cash_total | 4500.00 | 4500.00 |
| transfer / other / pos | 0 / 0 / 0 | 0 / 0 / 0 |
| total_expenses / repayments / debits | 0 / 1500 / 1500 | 0 / 1500 / 1500 |
| total_returns / total_tax / outstanding | 0 / 0 / 0 | 0 / 0 / 0 |

`php bin/console app:daily-report:compile --tenant=demo 2026-12-08 --outlet=1` prints what it stored, so a
closing-time cron can compile yesterday without anybody opening a page.

**The summary slip is live at the legacy URL** — `/dailyreport/sales_slip?detail=0&outlet_id=1` — and every
figure on it matches the CI3 slip for the same day, down to "Items Sold" and "Orders". It carries the
required `Salepoint.ng | 08066620283` footer (AGENTS.md §7.6).

**Two things on that paper are still CI3-only, and the slip says so by leaving them out:**

- the **opening / sold / closing** ledger block, which needs `_item_ledger()`'s reverse-stock walk
  (`_stock_at_date_sum()`) — a printed financial block is the last place to guess, so it is not
  half-ported;
- the **A4 "with items"** variant, which prints that ledger in full.
  The till's Print dropdown therefore stays out until both exist — a menu entry that prints the wrong
  paper is worse than a menu missing an entry.

### 2.25 Both slips are complete, and the till's last nav entry is on

The opening/sold/closing block is the one place on this paper where a guess would be invisible: every
figure looks plausible. So it was ported from `_item_ledger()` and `_stock_at_date_sum()` line for line
rather than approximated:

- **The reverse walk.** Stock at the END of a day = today's stock **plus** what was sold after that day,
  **minus** what was received after it, **minus** what was returned after it (`inventory` may hold several
  rows per product, so the figure is always the SUM). Negative clamps to zero.
- **The ledger row.** Only products that MOVED today are listed: opening, add (received + returned), sold,
  closing, days-left (closing ÷ 7-day average), retail values, and a variance flag when
  opening + add − sold does not match the reverse-computed closing.
- **It is snapshotted** in `daily_reports.item_ledger`, so the paper cannot change after it is filed.

The day reconciles on the demo data: **opening 100 + add 0 − sold 4 = closing 96**, which is exactly the
stock on the shelf — the same four units the four `order_items` rows say were sold.

Both variants now render at the legacy URL, from the legacy markup:

| variant | what it prints |
|---|---|
| `?detail=0` | the 80 mm summary slip: totals, payment split, the opening/sold/closing block, brand footer |
| `?detail=1` | the A4 sheet: shop header + "Prepared By", eight stat cards, three ledger cards, the per-product table with its **Total value** row, brand footer |

With both slips real, the till finally carries the **Print Sales Report** dropdown — *Summary only* and
*With items*, opening in a new window so the cart is never lost. That closes the last control the
CodeIgniter till had and this one did not; the till's nav is now identical, control for control.

### 2.26 The report has a screen, not just a URL

Three routes now, all at the legacy paths: `/dailyreport` (the compiled days, newest first, with the
date + outlet form), `/dailyreport/compile` (a **GET**, because that is the URL shops have in their
bookmarks and cron notes — it compiles and lands on the report), and `/dailyreport/view?date=&outlet_id=`
(the day itself). The Table's **View** and **PDF** links both resolve now; PDF goes to the A4 slip.

The screen reads the **snapshot** and nothing else — twelve figure cards (sales, cash, transfer, POS,
others, credit, returns, expenses, stock-in, repayments, tax, outstanding) and nine sections in the
legacy order: payment methods, cashier accountability, items sold, stock received, expense detail,
repayments, returned items, purchase orders raised, top customers. Verified at 1280 and 390: 12 cards,
9 sections, no horizontal scroll.

Two small things the port caught:

- `layout.html.twig` exposes **`content`**, not `body` — a template with the wrong block name renders an
  empty page with no error. (Worth knowing: it is silent.)
- the parity gate failed as designed when the three routes appeared (`config/parity.yml stale`), so the
  ownership map was regenerated rather than left lying.

### 2.27 The report screen uses tabs, and the rail actually says where you are

The report view laid out flat is ~21 figures and 9 tables — eleven phone screens before "Top customers".
It is now four tabs that group a question with its evidence, and **no figure moved into a hidden place**:
Money (8 cards + payment methods + items sold + top customers), Costs (expenses / repayments / outstanding
+ both detail tables), Stock (stock-in + returns + both tables), People (cashier accountability + purchase
orders).

The strip is **the dashboard's own stock-watch strip** — same card, same `bg-accent-soft` chip with an
accent ring, same 44 px target, same wrap. Two screens in one app must not have two ideas of what a tab
looks like.

**The rail selection was broken and is fixed.** Every screen passes the *child* nav key to the shell, and
the report screens were passing the controller name (`dailyreport`) — so nothing was highlighted and the
Reports group stayed closed. They now pass `daily_report`: the group opens on arrival and the link takes
the active background (checked by computed style: `rgba(255,255,255,0.1)` on Daily Report, transparent on
its siblings).

**Responsive sweep, every Symfony screen at 360 / 390 / 414** (`scrollWidth − innerWidth` and any table
clipped outside its own scroll box):

| screen | 360 | 390 | 414 |
|---|---|---|---|
| `/dashboard` | ok | ok | ok |
| `/customers/view` | ok | ok | ok |
| `/pos?outlet=1` | ok | ok | ok |
| `/dailyreport` | ok | ok | ok |
| `/dailyreport/view` | ok | ok | ok |
| slip `detail=0` | ok | ok | ok |
| slip `detail=1` | ok | ok | ok |

Tab behaviour checked at those widths too: four chips, one panel visible at a time, `aria-selected` moving
with the click, strip 44 px and wrapping to two lines on a 390 px phone.

### 2.28 The rail no longer dead-ends, and a 404 looks like the app

The rail is CodeIgniter's rail, so most of its links point at screens Symfony has not ported yet — on
`:8091` every one of them answered **404**, which reads like the app is broken.

`LegacyFallbackController` is the last route (priority −100): a **GET** for a path the legacy app still owns
is handed to it, anything else stays a 404. It is narrow on purpose — GET only (a write must never be
silently moved to another application), and the list of owned paths is read from **`config/parity.yml`**,
the file the parity gate keeps honest, so a typo cannot become a redirect and the list cannot drift.
`SP_LEGACY_URL` switches it off entirely, which is what production will do once there is one host.

Checked: `/reports/daily_stock` on `:8091` → the real CI3 screen; `/nonsense/path` → 404.

**And the 404 is now a page, not a JSON blob.** Every exception used to become the JSON envelope, so a
mistyped URL put `{"ok":false,…}` in a browser tab. The listener now answers a browser with a small styled
page (status, the plain-English sentence, a way back) while `/api/*`, XHR and `Accept: application/json`
still get the envelope. Verified all three.

### 2.29 Daily Stock is a real screen, not a redirect

`/reports/daily_stock` was the last report still bounced to CodeIgniter. It is now
Symfony's own screen: a date, an outlet filter (`All Outlets` sums each outlet's own
reverse stock walk, so a shared product is never counted twice), and one row per product
— name, retail price, **current** quantity, **quantity on the chosen date**, and value at
that date's price. The footer carries the two totals the shop actually asks for: value of
stock on that date, and what today's quantity is worth at retail.

`DailyReportRepository::stockOnDate()` is the whole of it: the same reverse walk the item
ledger uses, run from today back to the requested date, so this screen and the ledger can
never disagree.

Checked on `:8091` against `:8090` for 08 Dec 2026 / all outlets: `Demo Product 1,500.00
96.00 96.00 144,000.00`, footer `₦ 144,000.00` twice — identical. 360/390/414/768/1280:
no horizontal scroll, the five column headers wrap on phones.

**A bug this exposed, worth remembering.** The screen threw a 500 with
`Key "outlet" … does not exist` — the controller had asked `Payload::shell()` for the
list-report labels, so a word the template used was never translated. Every screen now
declares the exact label list it needs (`STOCK_STRINGS`), which makes a missing key fail
in development instead of printing `outlet` on a shop's screen.

### 2.30 Products are Symfony's (P4, first half)

The product record is what the till, the stock reports and the purchase orders all
hang off, so it is the right thing to port straight after the reports. Six screens
moved, all on their original URLs:

| URL | What it is |
|---|---|
| `/products/list_products` | the list: search, expiry filter, paging, inline editor |
| `/products/addproduct` | add (stays open after saving, so the next item can be scanned) |
| `/products/editproduct?id=` | full edit, stock per outlet, delete |
| `/products/product_category` | category list |
| `/products/addproductcategory` | add category |
| `/products/editproductcategory?id=` | edit / delete category |

Ten JSON endpoints behind them (`/api/products`, `/api/products/lookup`,
`/api/products/{id}`, `/api/product-categories…`). Print windows
(`printBarcode`, `print_price_list`) stay in CodeIgniter for now and the fallback
hands them over — which is how a real bug surfaced: `/products/printBarcode` 404'd
because the parity map records `products/printbarcode` in lower case and ownership
was compared case-sensitively. `LegacyRoutes::owns()` now compares case-insensitively;
a working print link must never 404 because of our spelling.

**The rules that were carried over, not reinvented.** Code is the barcode on the
packet (auto-coding only fills an empty box); a blank expiry is NULL and a blank
optional price is 0, or strict-mode MySQL refuses the whole save; quantity is the
SUM of every `inventory` row and an adjustment lands on the OLDEST row; deleting a
product clears its stock rows first and leaves order/purchase/return history alone;
the code of a product being deleted is read from the row, never from the request.

**Verified against the database, not just the screen:** create wrote
`ZZTESTUI / 150.00 / percentage 50` plus a complete stock row (`new_qty`,
`new_qty_date`, `updatetime` — the NOT NULL trap that used to abort inserts);
`+10` in the edit form took stock 4 → 14; delete removed the product **and** its
`inventory` rows; duplicate code → 409, illegal characters → 422, blank name → 422,
a write without the CSRF header → 403. Category add/edit/delete round-tripped. Both
test products and the test category were removed afterwards; the demo data is back
to one product in one category.

360/390/414/768/1280: no horizontal scroll on any of the six screens, and the edit
modal is 375 px wide at a 360 px viewport with the page still not scrolling
sideways.

**Known gap, recorded on purpose:** the product **image** box is not ported. The
legacy screen resizes the photo with GD into `xsmall/` and `small/` copies inside
`assets/upload/products`, and this PHP build has no GD and does not serve that
folder. Rather than silently break thumbnails, the Symfony edit screen shows the
existing thumbnail read-only and the modal links to the legacy full-edit screen
(`Edit Product ↗`) where the upload still lives. This closes when the media service
lands (GD in the image + a route for the shared uploads), not before.

### 2.31 Collection sets have an office screen again

`/products/sets` was the one Product-menu entry with no Symfony owner: the till
could sell a set, but nobody could define one. It is ported — the health strip
(ready / needs attention / switched off), the table with the expandable member
breakdown (required, in stock, sets supported, shortfall), and the editor that
searches products, merges a repeated pick into a bigger quantity, and shows the
set's price and how many can be built *before* saving.

Availability is `SetRepository::forOutlet()` — the same call the till tiles make, so
the office and the counter cannot disagree. `SetRepository` grew its write side
(`find`, `detail`, `codeTaken`, `nextCode`, `save` in one transaction, `toggle`,
`remove`), and two gaps surfaced while porting:

- `tablesExist()` was declared `bool` and returned `[]` on the failure path;
- `forOutlet()` selected `ps.status` and the category name but never handed them on,
  so a caller asking for `$set['status']` got an undefined-key warning — that was
  the 500 on this screen's first load.

Verified: fixing the leftover demo set loaded it (1 member, qty 2, 48 buildable);
re-picking the same product merged to qty 3 → total ₦4,500 / 32 buildable; saving
renamed and switched it off → the row read "Switched off by the shop." and the
health strip moved it into the switched-off column; switching it back on and
deleting it left "No sets yet." — and closed the demo's last loose end
(`product_sets.code = 'ZZCOMBO'` is gone). API checks: auto code
`SET-P4TESTBUNDLE`, a set code that collides with a **product** code → 409, no
members → 422, unknown member → 422, lookup after delete → 404. 360/390/414: no
horizontal scroll; the editor is 321 px wide at 360 px.

### 2.32 Inventory: the stock bench is Symfony's

Three screens moved, on their own URLs: `/inventory/view` (stock level with the
outlet filter and the owner's four/five headline cards), `/inventory/view_detail`
(per-outlet quantity + the adjustment form) and `/inventory/searchInventory` (the
rail's "Search Product"). The stock **write** moved too: `POST /api/inventory/adjust`
replaces `inventory/updateInventoryQty`.

The arithmetic is the part that had to be right, and it is measured twice — once by
the screen, once by SQL:

| | card | DB |
|---|---|---|
| Total Stock Qty | 96 | 96 |
| Total Stock Value | 96,000.00 | 96,000 |
| Retail Value | 144,000.00 | 144,000 |
| Wholesale Value | 134,400.00 | 134,400 |
| Total Margin | 48,000.00 | 144,000 − 96,000 |

Three rules were carried over unchanged: a quantity is the **sum** of every
`inventory` row for that product/outlet (the table is not unique on that pair); a row
whose outlet no longer exists is **not** stock anyone can sell, so it does not count;
and the adjustment boxes are **additions**, never an absolute count.

**One legacy bug is fixed, not copied.** `updateInventoryQty()` inserted
`(product_code, outlet_id, qty)` only, and `inventory.new_qty`, `.new_qty_date` and
`.updatetime` are NOT NULL without defaults — so on a product with no row for that
outlet MySQL refused the insert (error 1364) and the stock never appeared. The
Symfony path reuses `ProductsRepository::addStock()`, which writes a complete row, and
also always adjusts the **oldest** row instead of whichever one `->row()` happened to
return.

Verified live: `+4` took DEMO001 96 → 100 and `−4` put it back to 96 (DB checked
after each step); zero/blank quantities → 422 "Enter a quantity for at least one
outlet."; an unknown product code → 404; the live search keeps the outlet filter
selected on the page (a search that silently widened to every outlet would quote the
wrong quantity). 360/390/414: no horizontal scroll on any of the three screens.

**Deliberate, documented change:** the legacy "Search Product" screen honoured `code`
(prefix) and `name` (contains) filters but showed no fields for them, and the rail
link carries neither — so all it could ever do was list every product. The two inputs
are now on the page. With no filters typed, the table is exactly what the legacy
screen showed.

`/inventory/exportinventory` (the PHPExcel dump) moved to Symfony as part of F3.3 —
the same workbook is now `GET /api/inventory/export`, reachable from the Export button
on the stock-level screen. A CI3 fallback is no longer involved.

### 2.33 Stock take: count, apply, report — all Symfony's

The full cycle moved (`/stock_take`, `/stock_take/start_new`,
`/stock_take/count_interface`, `/stock_take/view_report`, plus
`POST /api/stock-take/count` and `POST /api/stock-take/apply`).

Walked end to end against the demo data: DEMO001 held **96**, counted as **90** →
row flipped to "Stock Taken" with variance **−6** in place (no reload, because the
counter keeps scanning); "Finish & Apply" took live stock to **90**, closed the count
and put it in the list as Completed; the report then read expected **96**, counted
**90**, variance **−6**, unit cost **1,000**, value **−6,000**, net **−6,000**. Stock
was returned to 96 and the test count removed afterwards — the demo has one product,
96 on hand, no stock-take history.

Two rules kept, one bug fixed:

- a count row stores the **live system quantity at the moment of counting**, so a sale
  made afterwards cannot rewrite what the counter saw;
- applying **adds the variance** instead of overwriting the shelf, so sales made while
  counting survive; it lands on the oldest inventory row (an unqualified update used
  to apply the same correction to every duplicate row);
- the legacy `apply` inserted `(product_code, outlet_id, qty)` for an outlet with no
  row — refused by MySQL (1364) and the correction silently vanished. It now goes
  through `ProductsRepository::addStock()`, which writes a complete row.

**Two things changed on purpose, both recorded above:** the outlet travels in the URL
(`?outlet=`) instead of a session value — a count can no longer be written to outlet
0, which no stock screen could see — and an owner whose own outlet is 0 now sees every
count in the list, where the legacy query filtered on `outlet_id = 0` and showed them
nothing.

360/390/414: no horizontal scroll on the list, the counting screen or the report.

### 2.34 Purchase orders: create → edit → receive → pay (P5, first slice)

The buying cycle is Symfony's: `/purchase_order/po_view` (list),
`/purchase_order/create_purchase_order`, `/purchase_order/editpo`,
`/purchase_order/viewpo` and `/purchase_order/receivepo`, with five JSON endpoints
(`/api/purchase-orders`, `/{id}`, `/{id}/receive`, `/{id}/settle`, `/products`).
Return purchase orders, the two PO reports and the print window are the next slice.

**Walked end to end on demo data.** Created `690006106` for Demo Supplier (Main
Shop, 1 × DEMO001) → list showed *Checked by Audit* and **0.00**, because a price is
only known at the door. Receive defaulted cost 1000 / price 1500 / wholesale 1400
from the product master, showed tax 5% = 50, total 950, **payable 1,000.00**, wrote
the receipt, posted the supplier **debit** `PO-25` for 1,000, and asked "Is this
order paid?". Choosing Cash + "Paid in full" posted the matching **credit**. Checked
in SQL: header `status 3 / grandTotal 1000 / subTotal 950 / tax 50 / supplier_tax 5 /
sale_value 1500`, the line `received 1 / cost 1000 / price 1500`, stock 96 → 97, and
the ledger pair 1,000 debit + 1,000 credit with `balance_after 0`. Then the test was
reversed: stock back to 96, order, lines and ledger rows deleted.

Guards, each exercised: duplicate number → 409, missing supplier → 422, no lines →
422, editing a received order → 409, settling twice → 409, deleting a received order
→ refused (the legacy endpoint would have deleted it, stranding its stock and its
payable).

**Three legacy bugs deliberately not copied:**

- `deletePO()` had no guard at all — it would delete a *received* order, leaving the
  stock on the shelf and the payable in the ledger. Now refused with a sentence that
  says why.
- `updatePO()` took `status` straight from the request, so a client could mark an
  order received without any goods arriving. Status now only moves between the two
  open states; receiving is the only way to 3.
- `insertNewPO()` threw away the date the operator picked (`$po_date =
  date('Y-m-d')`). The posted date is kept, defaulting to today.

One convenience, no flow change: the receive screen pre-fills cost and selling price
from the product master instead of 0.00 (the legacy screen demanded both be typed for
every line).

**Demo seed:** the tenant had **no suppliers at all**, so purchase orders could not be
exercised. One was added — `Demo Supplier`, tax 5% — and is kept: a demo shop needs a
supplier before it can buy anything.

360/390/414 on the list, the create form and the receive desk: no horizontal scroll.

### 2.35 Suppliers: the register the buying side depends on

`/setting/suppliers`, `/setting/addsupplier` and `/setting/editsupplier` are
Symfony's, with `POST /api/suppliers` and `POST|DELETE /api/suppliers/{id}`.

The screen is the one the shop reads before ordering: what it owes in total, how many
suppliers it has and how many are active, which account is the largest, and when it
last paid anyone — then a row per supplier with its balance and one of four honest
states: **we owe**, **settled**, **paid ahead**, or **no account yet**. That last one
matters: a supplier with no ledger rows is not "0.00 owed", it is a supplier nothing
has ever been bought from, and the two read very differently to a shopkeeper.

Every figure is the ledger's, unchanged: balance = debits (goods received) − credits
(payments made). Verified on demo data — two suppliers listed, both "no account yet",
total payable ₦0.00 "Settled", last payment ₦75,000.00 from the existing history.

**One legacy hole closed.** `deleteSupplier()` removed the row and asked nothing, which
would orphan every purchase order and every ledger entry pointing at that id. Delete is
now refused with a reason while the supplier has orders or a non-zero balance, and the
button is not even offered on the edit screen when it would be refused. Exercised:
create → update (tax 5 → 10) → create a purchase order against them → delete → **409
"has 1 purchase order(s)"** → delete the order → delete the supplier → 200 → 404.
Bad email → 422, missing telephone → 422.

Also verified: add → list shows the new row; edit pre-fills every field including tax
and status; 360/390/414 on all three screens, no horizontal scroll.

The supplier **ledger** (`/setting/supplier_ledger`, payment posting, printed receipt)
is still CodeIgniter and is handed over by the fallback — that is the next slice, with
return purchase orders.

### 2.36 Purchase order reports: what was bought and what it is worth

`/purchase_order/report` and `/purchase_order/product_report` are Symfony's, with
`GET /api/purchase-orders/report` and `GET /api/purchase-orders/product-report`.

**PO report** — one row per purchase order created inside the range: number, supplier,
created date, PO purchase value, PO sales value, status, and a link to the order. The
foot of the table totals the **whole range**, not the rendered page, and the report's
own line underneath gives the gross margin (sales value − purchase value). Both dates
must be supplied; a missing or malformed date is refused with **422 "Choose a start
date and an end date."** rather than silently reporting on everything.

**Purchase product report** — what actually arrived, per product: name, code, supplier,
received quantity, unit cost, total cost, sales price, total sales value, last received.
Supplier and product-name/code filters are applied **on the server**, so the three
summary cards (received quantity, total cost, total sales value) always agree with the
rows below them. Only lines with `received_qty > 0` and a `received_datetime` inside
the range count — an order that was placed and never delivered is not a purchase.

**One legacy data hole closed.** `purchase_order.sale_value` was written as `0.00` when
an order was created and only ever recomputed when a line was later *deleted* — the
receive step never touched it. The legacy PO report therefore printed a sales value of
zero (and a negative gross margin) for every order that was received normally. Receiving
now writes `sale_value = Σ(received_qty × price)` when the order completes, which is the
column's intended meaning, so both the report and any screen reading the column are
correct from now on. Historical orders keep whatever they already hold.

Verified on a real cycle: create PO (DEMO001 ×2 → ×1) → receive at cost 1,000 / price
1,500 → PO report row `2,000.00 / 0.00` (the pre-fix order) and `1,000.00 / 1,500.00`
(the post-fix one), range totals `3,000.00 / 1,500.00`, margin computed from them;
product report one row, qty 3.00, unit cost 1,000.00, total cost 3,000.00, sales price
1,500.00, total value 4,500.00, supplier `Demo Supplier`, last received timestamp, and
the same three figures in the cards. Then the test rows were deleted and stock returned
to 96. 360/390/414 on both screens: no page scroll sideways, tables scroll inside their
own card.

Still CodeIgniter and handed over by the fallback: the supplier ledger and its payment
receipt, return purchase orders, and the PO print window.

### 2.37 Supplier ledger: the statement, the payment, the slip

`/setting/supplier_ledger` and `/setting/print_supplier_receipt` are Symfony's, with
`POST /api/supplier-payments`.

A purchase order says *what arrived*; the ledger says *what is still owed for it*.
Receiving posts the debit, this screen settles it — in full or in part — and prints the
receipt. Direction is the only rule the screen teaches: **debit** = goods in, unpaid
(we owe more); **credit** = money out (we owe less). Outstanding =
`SUM(debits) − SUM(credits)`, and the balance printed beside each row is the figure
**frozen on that row** when it was written (`supplier_ledger.balance_after`), so an old
statement never changes because something happened later.

The page is one statement table plus the settle form beside it: amount (with a "pay
full balance" shortcut that fills in exactly what is owed, never a negative), payment
method, payment date (today by default, a **future date refused** — that is a typo, not
a payment), and a note. Saving posts a **credit**, freezes the new balance, numbers the
receipt `SPY<6 digits>` and shows the slip inline with a print link; the statement
reloads behind it so the balance matches.

The printed slip is the same 80 mm family as the sale receipt: shop name and logo,
supplier and telephone, reference, the business date, amount, method, the frozen
outstanding balance, note, prepared-by, and the single `Salepoint.ng | 08066620283`
footer line — no software branding on the slip body (AGENTS §7.6).

Verified end to end: receive a purchase order (₦1,000 debit, balance 1,000) → pay ₦400
by Transfer with a note → statement shows `+1,000.00 → 1,000.00` then
`−400.00 → 600.00`, cards read debit 1,000 / credit 400 / outstanding 600, the foot
sums agree, the receipt prints `SPY000067 … Transfer … ₦600.00 … Part payment test …
Prepared By Demo Admin`. Refusals: amount 0 → 422 "Please enter a valid amount.",
negative → 422, no supplier → 422 "Please select a supplier.", future date → 422
"Please enter a valid payment date." Test rows were deleted afterwards and stock
returned to 96. 360/390/414: no page scroll sideways, the statement scrolls inside its
card, the form stays one column.

Still CodeIgniter and handed over by the fallback: return purchase orders and the PO
print window.

### 2.38 Return purchase orders: goods going back to the supplier

`/purchase_order/return_po_view`, `/purchase_order/return_purchase_order` and
`/purchase_order/return_viewpo` are Symfony's, with `GET /api/purchase-orders/lookup`
(find an order by number) and `POST /api/purchase-orders/returns`.

The list is the register of everything already returned: number, supplier, date, value,
status, view. The entry screen asks for **one thing first** — the purchase order number
— then shows that order's lines with what was received and the cost, and lets the
operator type the quantity coming back and correct the cost if the invoice was wrong.
The return total updates as they type. The detail screen is the record of one return.

The return number is derived, never invented: `R-<original>` and then `-2`, `-3` … on a
collision, so the link back to the order is readable on paper.

**Two legacy holes closed, one legacy rule kept:**

- The legacy insert never stored the return's value — `subTotal`, `tax` and `grandTotal`
  were written as `0.00` — so the list's "Return PO Amount" read 0.00 on every row even
  though the create screen had shown a total. The value is now `Σ(qty × cost)`, with no
  tax (goods going back are not taxed again). The detail screen shows the line values as
  well.
- The legacy code subtracted the quantity with no floor, so returning more than the
  shelf held pushed stock **negative**. It is now refused: more than was received on the
  order → 409 "You cannot return more of DEMO001 than was received on this order.";
  more than the outlet holds → 409 naming how many there are. Stock is also taken off
  oldest-first, draining each row, instead of letting one row go negative.
- **Kept on purpose:** a return states what the goods actually cost, and that cost is
  written back onto the original order line *and* onto the product's purchase price —
  that is how this shop corrects a cost it got wrong. Only when a cost is supplied, and
  never touching the order's own totals.

Verified end to end: order `ZZRET1` (DEMO001 ×2, received at cost 1,000) → return 1 at
cost 900 with a note → return list shows `R-ZZRET1 … 09-12-2026 … 900.00 … Success`,
total 900.00; detail shows 1 × 900.00 = 900.00; `return_purchases` has
`subTotal/grandTotal 900.00`, `tax 0.00`, `status 2`; the order line and the product both
carry cost 900.00; stock fell 98 → 97. Guard exercised first with 3 units → 409. Unknown
order number → 404, missing number → 422, POST with no order → 404. Test rows were then
deleted and the price and stock restored (purchase price 1,000, stock 96).
360/390/414 on all three screens: no page scroll sideways.

**One button deliberately not ported:** the legacy return screen carried a per-line
"Delete" that removed that line from the *original* purchase order — destroying its
cost, its received quantity and its payable from what looks like a return screen, with
only a `confirm()`. Returns never needed it; deleting a line belongs on the order itself,
where Symfony already guards it. Everything else on the screen is unchanged.

Still CodeIgniter and handed over by the fallback: the PO print window.

### 2.39 The printed purchase order: the A4 sheet the supplier signs

`/purchase_order/exportPurchaseOrder?id=` is Symfony's — the button on the order screen
opens it in its own window and it prints on load, exactly as the legacy `po_print.php`
did.

The sheet is the order, not a summary of it: shop name and the order's status badge, the
supplier block (name, address, email, telephone, fax), the ship-to block taken from the
outlet, the note when there is one, the lines with ordered quantity, received quantity,
each cost and each price, then the money block — discount, total, tax at the supplier's
own percentage, total payable, sales value and gross margin — and the three signature
lines, with `Received By` filled from the user who actually received the goods.

Every figure is the order's own stored one, so a reprinted order from last year still
shows last year's prices. Verified on a received order (3 × 1,000 cost, 1,500 price,
₦50 discount, 5% tax): total 2,802.50, tax 147.50, payable 2,950.00, sales value
4,500.00, gross margin 1,550.00 — each matching the database. Test order removed
afterwards; stock back to 96.

**P5 is complete.** The last CI3 holdout, `inventory/exportinventory` (the PHPExcel
stock export), moved with F3.3 to `GET /api/inventory/export`; the expiring-stock
screen (`/inventory/exp_date`) moved with it.

### 2.40 Today's sales: the screen the shop reads all day

`/sales/list_sales` and `/sales/list_sales_json` are Symfony's — same URLs, and the
screen draws itself from one JSON answer, so switching outlet or searching never
reloads the page. **P6 has started.**

The page is the outlet cards (one for the whole shop showing every outlet's total plus
the per-outlet cards that took money today), the day's figures, and today's orders with
date, sale id, type, outlet, customer, items, sub total, tax, grand total, gross margin
and the print / edit / delete actions. A cashier only ever sees their own tills (role ≥
3), and the gross margin column and cards are rendered only for roles granted
`sales.gross_margin` — the same per-role gate as before.

**The distinction the screen exists to make** — and the one the legacy screen got wrong
before it was fixed there — is that *sales of today* and *money received today* are two
different questions. A balance settled today on last month's invoice is money in today
and no sale today. So:

- **Sales of today** = rows of `orders` dated today: total, discount, debit, returns,
  margin.
- **Money received today** = rows of `order_payments` *recorded* today, by method, plus
  the `customer_ledger` credits from Receive Payment (which never touch
  `order_payments`), minus refunds paid out — because a return is refunded across the
  counter and leaves the drawer.

Debit is the residual of today's sales: `total − what was paid against those same sales`
(method 6 is credit, never money received; deposit used is a balance being consumed, not
new money). Margin keeps the Profit & Loss definition — `grandtotal − tax − cost`, sales
only, since a return order has no `order_items`.

Verified against the database with a real cash sale and a real credit sale: sale 2 ×
1,500 (cost 1,000 each) → row `3,000.00`, margin `1,000.00 (33.3%)`, outlet card
`₦3,000.00 / 1 order`; a second sale 1,500 with 500 paid → `total_amount 4,500`,
`paid_on_todays_sales 3,500`, **`debit 1,000`**, `collected 3,000`, margin 1,500 (33.3%).
Search, outlet filter (including an outlet id that does not exist → empty, not an error)
and reset all answered correctly. Both test sales were then deleted, with their items and
payments, and stock restored to 96. 360/390/414: no page scroll sideways, the table
scrolls inside its own card.

Still CodeIgniter through the fallback: deleting a sale, editing a completed sale,
`sales/opened_bill`, and the Excel export — each reachable by its own URL.

**Deleting a sale moved too** (`GET /sales/deleteSale?id=` + `DELETE /api/sales/{id}`).
Super admin only, as before: a sale gives its quantities back to the shelf, a return
takes back only what it had put back (`item_condition = 1`), and the sale's items and
payment rows go with it. **One difference that matters:** the legacy code deleted the
`orders` row first and then walked the items, so a failure halfway left a deleted sale
with its stock still deducted. The whole thing is one transaction now — the sale and its
stock either both go or neither does. The screen calls the JSON endpoint with the CSRF
header; the old GET URL still answers for any link or bookmark that already points at it.
Exercised: sale of 2 units (stock 96 → 94) → delete → stock 96, rows gone, `200 "Sale
deleted."`; deleting the same id again → `404`; a DELETE without the CSRF header → `403`
and the sale untouched.

**Opened bills** (`/sales/opened_bill`) are Symfony's too: the carts the till put aside,
with the total waiting on them, and a link straight back to the till with that cart
(`/pos?suspend_id=`) or to its hold slip. Read-only on purpose — resuming or discarding a
bill belongs on the till, where the cart is. Verified with two live holds: the row shows
date, customer, reference, item count and the three amounts, the card totals them
(₦7,500.00 for 3,000 + 4,500), and the screen is empty-but-clean when nothing is waiting.

### 2.41 Customer returns: pick what came back, then refund it

`/returnorder`, `/returnorder/create_return`, `/returnorder/get_invoice_json`,
`/returnorder/confirmation` and `/returnorder/printReturn` are Symfony's, with
`POST /api/return-orders`.

A return starts from the **sale receipt**: the cashier types the receipt id, the receipt
appears with its customer, outlet and total, and its lines become *searchable*. Only the
lines the cashier picks are submitted — a customer bringing one item back must never
become a refund of the whole invoice, which is exactly what the legacy screen was
rewritten to guarantee. Each picked line carries a return quantity and a condition
(**Good** goes back on the shelf, **Not Good** is recorded and dropped), plus a remark.

A return is an `orders` row with `status = 2` and **negative** money, with one
`return_items` row per unit, so every screen that already reads `orders` (Today's Sales'
"returns" card, the P&L, the return report) keeps working untouched.

**Three legacy defects fixed:**

- the refund was whatever the browser posted as `refund_amt`/`refund_grand`. It is now
  computed on the server from the receipt's own prices — the client only displays a
  running total;
- the outlet fell back to **id 2** when the operator had no outlet in their session, so a
  return taken in one shop could move stock into another branch. The sale's own outlet is
  used when the session has none;
- the return's `subtotal`/`grandtotal` were written by the confirmation page **on GET**.
  They are set once, inside the transaction that creates the return.

The server also enforces what the old form only checked in the browser: a line may not
exceed what that receipt sold (409 "You cannot return more than the receipt sold."), and
a product that is not on the receipt is refused outright (409). Unknown receipt → 404,
nothing picked → 422.

Verified end to end: sale of 2 × 1,500 (stock 96 → 94) → return 1 unit, **Good**, "One
came back" → confirmation shows `DEMO001 · 1 · ₦1,500.00 · Good · Grand Total
₦1,500.00`; the database holds `orders` id 39 with `subtotal −1500`, `grandTotal −1500`,
`status 2`, `refund_status 1`, remark kept, and `return_items` with price 1,500 (the
**sold** price, not today's retail price as the legacy code wrote), qty 1, condition 1;
stock 94 → 95. The 80 mm slip prints shop, address, telephone, date, customer, the lines
with condition, total items, grand total and the remark, with the brand line in the
footer only. Test rows removed afterwards; stock back to 96. 360/390/414 on all three
screens: no page scroll sideways.

**Known limit, kept as it was:** returns are not linked to the sale they came from by a
column, so the same receipt can still be returned more than once. The per-form ceiling is
what the data allows without a schema change; adding the link would need an additive
migration and a decision about historical rows.

The return **report** (`/returnorder/return_report`) and its Excel export are still
CodeIgniter.

### 2.42 Return order report: what came back, and what could not be resold

`/returnorder/return_report` and `/returnorder/return_report_json` are Symfony's — the
**Return Order group is now complete** except its Excel export.

Filters are outlet (head office only gets "All"), refund method and a date range; a range
is required, and a missing or malformed one is refused with **422 "Please select a date
range!"** rather than silently reporting on everything. A branch operator is pinned to
their own outlet whatever the URL says.

The rows are the returns in the range, with the money **as stored — negative** — exactly
as the legacy report printed it, plus the refund-method words (Full / Partial refund). The
four summary cards total the range's sub total, tax and grand total, and then the figure a
shopkeeper actually needs: **Defective** — goods that came back but could not go on the
shelf, with a count and a value.

Verified with a real defective return: sale of 2 × 1,500 → return 1 unit marked **Not
Good** → report row `41 · Main Shop · Cash · Full Refund · −1,500.00 · ₦0.00 ·
−1,500.00`, cards summing to the same, and **Defective ₦1,500.00 / 1 item** — and stock
did **not** move, because unsellable goods never go back on the shelf. Test rows removed
afterwards; stock back to 96. 360/390/414: no page scroll sideways.

Still CodeIgniter: the return report's Excel export (`returnorder/exportReturnReport`).

### 2.43 Expenses: what the shop spent, and on what

`/expenses/view`, `/expenses/addNewExpenses`, `/expenses/editExpenses`,
`/expenses/expense_category`, `/expenses/expense_category_add`,
`/expenses/expense_category_edit` and `/expenses/view_json` are Symfony's, with
`POST /api/expenses`, `POST|PUT|DELETE /api/expenses/{id}` and
`POST|PUT /api/expense-categories[/{id}]`.

The screen answers the three questions a shopkeeper actually asks — what did I spend
**today**, **this month**, and **in total** — and then breaks it down by category with a
card per category that carries money. A card is a filter: clicking it narrows the table
and the figures to that category, clicking it again clears it.

**The cards and the rows share ONE filter.** The legacy screen rebuilt the same WHERE
clause by hand three times (rows, cards, three sums), so a new filter could — and did —
drift between them. Here the conditions are written once and rendered against either
`expenses` or a joined `expenses e`, so a summary figure, a card and a row can never
disagree. A cashier (role > 1) is pinned to their own outlet, unchanged.

Deleting sets the row aside (`status = 0`) rather than erasing it — the dashboard's
expense card is built from these rows, and an audit trail is worth more than a hard
delete. An expense with no number typed gets the legacy `EXP-0001` format from
`MAX(id) + 1`.

Categories carry a **kind** (overhead vs running cost — the running-cost ones belong on
the daily sheet, and the screen says so), a status, and now also **how many expenses each
one carries**, so nobody disables a category that real spending points at. A duplicate
name is refused (409), a blank one 422.

Verified end to end: create (category Chicken, ₦2,500, "Generator diesel for the week")
→ number `EXP-0001`, all three figures ₦2,500.00, card `Chicken ₦2,500.00`, row shows
number/category/outlet/date/amount; edit → form pre-filled, saved back; category card
clicked → table filtered to that category; delete → row gone and the three figures back
to ₦0.00; `expenses` row left at `status = 0` (soft delete). Category create → appears in
the list; duplicate → `409 "That category already exists."`; blank → `422`; an expense
with no category → `422 "Please select Expenses Category!"`. Test rows were deleted
afterwards (40 categories, 0 expenses) and 360/390/414 checked on all four screens: no
page scroll sideways.

Still CodeIgniter: the expense **order** flow (`Expenseorder`), `expenses/expense_report`,
`searchExpenses`, the printed expense slip and the Excel exports.

**The refund report is Symfony's too** (`/expenseorder/expense_report`). Despite the
name it lists **refunds** — `orders` with `status = 2` — one row per return with date,
id, the cashier's remark, the amount and a print link, plus the range total. It is
ported as it behaves, name and columns intact, so nobody "fixes" it into an expense
report and loses the history the shop was reading. Outlet and a date range are filters;
a branch operator is pinned to their own outlet. Verified with a live return: row
`09-12-2026 09:26 AM · 43 · Customer changed mind · −1,500.00`, total −1,500.00.

---

## 3. Per-controller coverage (`AGENTS.md` §9)

Legend: ✅ migrated · 🟡 mostly (AJAX done, some screens plain) · 🟠 partial · ⛔ legacy / not started.
"Alpine" counts views with interactive state; a view can be Tailwind + `fetch` without it.

| # | Controller | JSON endpoints | Views w/ Alpine | Navy buttons | Status |
|---|---|---|---|---|---|
| 1 | `Auth` | 4 | 1 / 1 | 0 | ✅ |
| 2 | `Dashboard` | 3 | 2 / 2 | 0 | ✅ |
| 3 | `Customers` | 14 | 5 / 8 | 7 | 🟡 |
| 4 | `Debit` (ledger) | 19 | 3 / 8 | 7 | 🟡 |
| 5 | `Sales` | 4 | 2 / 3 | 2 | 🟡 |
| 6 | `Pos` | 22 | 4 / 12 | 8 | 🟡 |
| 7 | `Products` | 23 | 5 / 12 | 8 | 🟡 |
| 8 | `Inventory` | 2 | 3 / 5 | 3 | 🟠 |
| 9 | `Stock_take` | 1 | 1 / 3 | 2 | 🟠 |
| 10 | `Purchase_order` | 15 | 7 / 12 | 9 | 🟡 |
| 11 | `Returnorder` | 6 | 3 / 5 | 3 | 🟡 |
| 12 | `Expenses` | 26 | 7 / 8 | 7 | 🟡 |
| 13 | `Expenseorder` | 0 | 1 / 5 | 3 | 🟠 |
| 14 | `Gift_card` | 0 | 1 / 3 | 0 | ⛔ Bootstrap + jQuery |
| 15 | `Pnl` | 2 | 3 / 3 | 2 | ✅ |
| 16 | `Reports` | 6 | 7 / 7 | 6 | 🟡 |
| 17 | `Setting` | 79 | 16 / 18 | 17 | 🟡 |
| 18 | `LangSwitch` | 0 | — | — | 🟡 (packs verified equal: 957 keys each) |
| 19 | `Debit_to_delete` | — | — | — | ⛔ delete |
| + | `Shop` (storefront) | 52 | 3 / 4 | 3 | 🟡 |
| + | `Shopadmin` | 40 | 5 / 6 | 5 | 🟡 |
| + | `Restaurant` | 6 | 1 / 2 | 2 | 🟠 |
| + | `Dailyreport` | 0 | 1 / 4 | 4 | 🟠 |
| + | `Notification` | 5 | 0 / 1 | 0 | 🟠 |
| + | `Help` | 0 | 0 / 1 | 1 | ✅ (static page, no state needed) |
| + | `Home` (marketing) | 0 | 1 / 1 | 0 | ✅ |
| + | `Signup` (signup + received) | 2 | 2 / 3 | 0 | ✅ |
| + | `Worker` + `landlord/Jobs` (S5/S7/S8) | 6 | 1 / 2 | 0 | ✅ |
| + | `Subscription` (shop billing desk, S9) | 3 (claim / pay / callback) | 1 / 1 | 0 | ✅ |
| + | `Billing` (gateway webhook, apex only) | 0 (JSON event) | 0 / 0 | 0 | ✅ |
| + | `landlord/Claims` + `landlord/Billing` (S9) | 3 | 1 / 2 | 0 | ✅ |

**Reading the table:** the *data layer* is largely finished (AJAX + JSON in 22 controllers); the
remaining work is mostly **presentation** — list screens that still use plain forms and the navy
primary button instead of the accent.

---

## 4. What is not built yet

### 4.1 Closed since the previous status

- ~~Provisioning worker~~ → S5 shipped; two stale tenants and three signups provisioned end to end.
- ~~Tenant migration runner~~ → S7 shipped; 44 migrations recorded on demo/acme/hilltop/lakeview/
  bright-mart/green-valley.
- ~~Billing enforcement~~ → S8 shipped; grace, suspension (402 on writes) and automatic resume verified.
- ~~Public signup~~ → S6 shipped; `/signup` → live in one request.
- ~~PWA only on the POS~~ → manifest + service worker now on the whole back office and login.
- ~~Billing had no customer side~~ → S9: `/subscription`, printable invoice/receipt, proof-of-payment claims, reminders, ageing, plan limits, Paystack checkout + webhook.

### 4.2 Product and design debt

5. **Gift-card module** — the last Bootstrap + jQuery screen pair, and it has no JSON endpoint.
   Either migrate it (§9 task 14) or park it behind a feature flag.
6. **A few list screens** still answer with a page load: the debit date-range search, the bills list
   and the report pages. The customer and product lists filter as you type; sales and P&L were
   already AJAX. The debit form is a report query (date range) and is the one that most deserves an
   endpoint next.
7. **Email delivery** — the notifier, templates and schedules exist (`worker dunning`, claim answers),
   but development has no SMTP, so notices are logged as `skipped` rather than sent. Production needs
   `SMTP_*` and `PAYSTACK_*` in the environment; the Billing screen shows the key mode.
8. **Paystack is coded, not enabled.** Init/verify/webhook and the fee line are in place; the card
   button stays hidden until real keys and a test payment exist.

### 4.3 Quality and operations

9. **No backup / restore automation** for tenant databases; no documented recovery drill. This is the
   largest remaining operational gap.
10. **Legacy junk** still in the tree: `Debit_to_delete.php`, `views/school.html`,
    `views/c887ba0457efb00e5199a14a30411c8f.png`, plus the `_to_delete` /
    `debit_make_payment - Copy` files listed in `AGENTS.md` §9.
11. **`application/config/database.php`** carries dev credentials and is per-install; the release
    path must keep excluding it, and the production value must come from environment.
12. **Provisioning polish** — no job lease timeout (a crashed worker leaves a row `processing`), and
    the suspended-shop page does not name the unpaid invoice.
13. **Pre-existing bug, not fixed:** `Setting::insertOutlet` returns 500 when `receipt_footer` is
    omitted, because the column is `NOT NULL` with no default.

## 5. Risks worth naming

| Risk | Impact | Current mitigation |
|---|---|---|
| A migration touches live data | A shop loses its identity or records | Additive-by-rule migrations, recorded per database, and the runner refuses `DROP`/`TRUNCATE` on protected tables |
| Provisioning half-succeeds | A "live" shop with no database | Every step logged with duration; verification step; status + reason on the tenant; retries with backoff |
| Billing never enforces itself | Free service | Daily ladder + console *Apply billing*; verified suspend → 402 → resume |
| A refactor breaks the ledger | A shop is billed twice or not at all | `php index.php tests all` covers payments, credits and term anchoring; CI runs it on every push |
| CSRF | — | **On** since S10, with the gateway webhook excluded by signed HMAC |

---

## 6. Decisions (previously open — now taken)

| Question | Decision |
|---|---|
| Platform stages before design debt? | **S1–S9 first**, as agreed — all shipped. Design debt is now the front of the queue. |
| Gift cards | Hide behind the business-type flag until a shop asks; then migrate or drop. |
| Translations | Pre-fill the 91 keys with `translate_helper.php`, review, then freeze. |
| Signup | Built now (S6) rather than WhatsApp-only, because the worker made it safe. |
| Settlement | Manual claim + approval is the default; the Paystack path exists but stays off until keys and a real test payment are available. |
| Credit notes | A paid invoice is corrected by a numbered credit note, never by editing the ledger. Shipped in S10. |
| Tests | Add a focused PHP suite for sale math + ledger rebuild when those paths are next touched. |
| Offline parity | Online moves first; the UI sweep is back-ported per file when the offline edition is next released. |

---

## 7. Suggested next, in order

| Step | Work | Size |
|---|---|---|
| 1 | **Backups**: nightly `mysqldump` per tenant DB + registry, restore drill written down | M |
| 2 | **Enable email + Paystack** with production keys, then one real card payment end to end | S |
| 3 | **Gift cards**: migrate the last Bootstrap + jQuery screen, or hide it behind the business type | M |
| 4 | **Remaining list screens**: debit date-range search, bills list and reports to JSON endpoints | M |
| 5 | **Provisioning polish**: job lease timeout, and name the unpaid invoice on the suspended page | S |
| 6 | **Legacy cleanup** (`_to_delete`, `- Copy`, stray images) in one reviewed commit | S |

## 8. How to see it right now

```bash
docker compose up -d --build
```

| What | Where | Login |
|---|---|---|
| Marketing homepage | http://localhost:8090/ | — |
| **Start a shop (signup)** | http://localhost:8090/signup | — |
| Demo shop | http://demo.localhost:8090/ | `admin@salepoint.local` / `admin123` |
| A shop created by the worker | http://hilltop.localhost:8090/ | `hilltop@example.invalid` / `hilltop123` |
| A shop created by signup | http://green-valley.localhost:8090/ | `ngozi@greenvalley.test` / `green123` |
| **A shop's billing desk (S9)** | http://bright-mart.localhost:8090/subscription | `musa@brightmart.test` / `bright123` |
| Platform console | http://app.localhost:8090/landlord/login | `admin@salepoint.local` / `admin123` |
| Provisioning screen | http://app.localhost:8090/landlord/jobs | — |
| **Claims queue (S9)** | http://app.localhost:8090/landlord/claims | `admin@salepoint.local` / `admin123` |
| **Ageing + billing settings (S9)** | http://app.localhost:8090/landlord/billing | same operator login |
| Database UI | http://localhost:8081 | `salepoint` / `salepoint` |

```bash
./tools/tenant_isolation_test.sh --suspension        # expect: 0 failed
php tools/check_help.php                             # expect: 0 dead routes, 0 missing screens
docker compose exec app php index.php tests all      # expect: 23 passed, 0 failed
./tools/purge-test-tenants.sh                        # removes the zz-test-* tenants
docker compose exec app php index.php worker status  # fleet + queue
docker compose exec app php index.php worker enforce dry
docker compose exec app php index.php worker dunning dry   # renewals, trials, invoice chases
```

The console's **Provisioning** screen is now the single place where the online layer stops being a
promise: queue, steps, retries, migrations and the billing ladder all answer there, and the same code
runs from cron. The **Claims** and **Billing** screens are the money end of it: a shop claims, an
operator approves, one ledger records the payment, and the term restarts only when the invoice is
covered.
