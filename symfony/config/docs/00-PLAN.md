---
title: CodeIgniter 3 → Symfony 7.4 migration — plan
status: APPROVED DIRECTION (2026-12-08). Nothing in CI3 is deleted by this plan.
audience: product owner + engineering
companion docs:
  - docs/symfony/01-CONVENTIONS.md   — the contract every screen must meet
  - docs/symfony/02-DOMAIN-MAP.md    — what exists today, mapped
  - docs/symfony/03-TENANCY-DATA-CUTOVER.md — tenant resolution, schema, cutover
---

# 1. Why this migration, and why now

Two facts forced it:

1. **PHP 7.4 is end-of-life (since Nov 2022).** Salepoint runs on `php:7.4-fpm-bullseye`. A hosted,
   multi-tenant product that takes payments cannot sit on an unpatched interpreter. CodeIgniter 3.1.11 —
   the last CI3 release — has no supported path forward.
2. **The supply network needs an engine, not a request handler.** `docs/online/INTER_TENANT_TRADE.md` §13
   decided: retries with backoff, a dead-letter queue, scheduled reconciliation and supervised
   daemons are the difference between a feature that survives contact with real shops and one that
   silently loses stock. Symfony already has every one of those primitives; CI3 has none.

So the migration is not "modernise for its own sake". It is: **keep the business rules, move them onto a
runtime that will still be supported in 2030, and gain the engine the next feature needs.**

# 2. The one rule that governs everything

> **The shops must not notice.** Same URLs, same screens, same receipts, same numbers, same three
> languages. A cashier who opens `/pos` tomorrow must not be able to tell which framework answered.

That is testable, and §7 makes it a gate. Any refactor that changes a route, a printed figure or a saved
row is a **bug**, not an improvement.

**Corollaries (from AGENTS.md §2, unchanged):** do not rewrite business logic; do not rename controllers,
tables or columns; additive migrations only; every user-facing string through the language packs; every
write posts JSON; multi-branch/branch-column behaviour preserved; tenancy isolation preserved.

# 3. Shape of the target

```
salepoint/                     ← this repo, one git history
├── application/  system/      ← CI3 — FROZEN except for hotfixes, deleted last
├── symfony/                   ← the new app (this migration's product)
│   ├── bin/console
│   ├── config/                routes, services, packages, doctrine
│   ├── public/index.php       front controller (nginx root for :8091)
│   ├── src/
│   │   ├── Controller/        one controller per CI3 controller, same route names
│   │   ├── Domain/            the business rules, extracted as services (money, stock, ledger)
│   │   ├── Repository/        DBAL queries against the SAME tables
│   │   ├── Tenancy/           registry lookup, per-request connection, tenant context
│   │   ├── Security/          session/auth/permissions
│   │   ├── Http/              JSON envelope, exception → JSON, CSRF
│   │   └── Twig/              shell helpers (theme tokens, i18n payload, nav)
│   ├── templates/             SHELLS ONLY — layout + Alpine bootstraps
│   ├── translations/          messages.en.yaml / .fr / .ar (same keys as CI3 packs)
│   └── tests/
├── docker-compose.yml         + one new service: symfony (:8091)
└── docs/symfony/              these documents
```

**Front end stays what it is:** Tailwind + Alpine. What changes is where the data comes from — a JSON
endpoint instead of a server-rendered page. See `01-CONVENTIONS.md` §3.

# 4. The strangler pattern (how we get there without a big bang)

CI3 and Symfony run **side by side on the same database**, behind one hostname, with routes cut over one
at a time:

```
browser → :8090 (CI3)              ── every route not yet migrated
        → :8091 (Symfony)          ── migrated routes, same paths
        → proxy decides per path    (phase P6+, when enough is moved)
```

Rules:

- **One schema, two apps.** No data copy, no dual writes, no sync job. Both read and write the same
  tenant databases and the same registry.
- **A route belongs to exactly one app at a time.** `config/parity.yml` lists ownership; the proxy reads
  the same list. No oscillation.
- **A cut-over route is complete or not built.** "Customers list in Symfony, customer edit in CI3" is
  fine (both are routes); "half of the customer edit page" is not.
- **Rollback is one line**: flip the route back to CI3 in the proxy map. Nothing in the database changed
  shape, so rollback always works.

# 5. Phases, each with a gate

| Phase | Delivers | Gate (must pass before the next phase) |
|---|---|---|
| **P0 — Skeleton** | `symfony/` app, docker service on :8091, tenant resolution by host, DBAL connection, auth from the existing session, JSON envelope + error handler, health endpoint | `/health` returns tenant key + DB name; a request to a foreign tenant's host resolves to *its* DB; PHP 8.2 runtime confirmed |
| **P1 — Shell** | Layout shell, nav, theme tokens (`primary_color`), language switcher, permission flags, alert/toast, Help link | A blank page renders pixel-equivalent to the CI3 shell at 1280/390/360, in EN/FR/AR (RTL) |
| **P2 — Dashboard + Customers** | `dashboard`, `customers/view`, `addCustomer`, `edit_customer`, `customer_history`, `customers/report` | Same figures and same ledger maths as CI3 on the same rows; isolation test green |
| **P3 — POS + printing** | `pos` (till), `pos/insertSale`, receipts (`print_invoice`, A4, hold, deposit), offline queue endpoints | A cash sale, a credit sale, a hold and a receipt produce byte-comparable slips; `pos-offline.js` unchanged and still syncs |
| **P4 — Products + Inventory** | products, categories, sets, inventory, stock take, barcode/label printing | Barcode/product create parity; stock take applies the same variance |
| **P5 — Purchase + Suppliers** | purchase orders, receive, returns, supplier ledger, payments | Receiving a PO writes the same inventory + ledger rows |
| **P6 — Remaining screens** | sales lists, returns, expenses, reports, P&L, gift cards, settings, shop/shopadmin | Route parity table 100%; proxy switch-on |
| **P7 — Landlord console** | registry screens, plans, invoices, audit, jobs | Operator flows identical; no business data leak |
| **P8 — Supply network + engine** | the S11–S15 work of `INTER_TENANT_TRADE.md`, built *natively* here (Messenger, outbox worker, scheduler) | The five failure injections of §13.6 pass in the Symfony worker |
| **P9 — Retirement** | CI3 routes at zero traffic; `application/`, `system/`, orphaned `vendor/` removed | Two weeks live with no rollback |

A phase is not "done" because it compiles. Each gate is a written checklist in `02-DOMAIN-MAP.md` per
controller, plus the tests in §7.

# 6. What we are NOT doing

- **No ORM-first rewrite.** Entities are allowed for *new* tables only (supply network, transfers). Every
  existing table is reached with DBAL/SQL, because 200+ installs have drifted schemas and an entity that
  expects a column will fatal on the shop that lacks it. See `03` §4.
- **No API version churn.** Endpoint paths stay as they are (`/customers/view` etc.).
- **No framework-flavoured UI.** No Twig loops producing tables; Twig renders the shell, Alpine renders
  data. (§4 of `01`.)
- **No dual-write.** One database, two readers/writers, one owner per route.
- **No feature work during a phase.** New features wait; a migration that mixes features cannot be
  verified.
- **No deleting CI3 early.** It stays runnable until P9.

# 7. How we prove the migration is safe (the gates, in detail)

Every phase must produce evidence, not assurance:

| Test | What it proves | Where |
|---|---|---|
| **Route parity** | Every CI3 GET route has a Symfony owner (or is explicitly retired) | `config/parity.yml` + `bin/console app:parity:check` in CI |
| **Golden figures** | For the same tenant + the same rows, totals match: dashboard cards, sale totals, ledger balances, stock levels, P&L | `tests/Golden/FiguresTest.php` — the same figure from the app and from SQL written in the test (ledger balance, stock on hand, P&L month) |
| **Print snapshots** | Receipt / A4 / hold / deposit / return slips render identically (HTML normalised + PDF hash) | `tests/Printing/PrintedDocumentsTest.php` — every print view, normalised HTML hash; the two app-written PDFs also by byte hash |
| **Isolation** | A request on tenant A cannot read tenant B | `tests/Isolation/TenantIsolationTest.php` + the HTTP half in `tests/e2e/parity-suites.spec.ts` |
| **Failure injection** (P8) | The queue and the branch link fail without losing a sale | `tests/Branch/*`, `tests/e2e/platform-worker.spec.ts`, `tests/e2e/multi-branch.spec.ts` (no `tests/Engine/` — the P8 engine was built as the branch network) |
| **Mobile** | No horizontal scroll at 390 px and 360 px on every migrated screen | nightly Playwright sweep |
| **i18n** | Every key in `messages.en.yaml` exists in `.fr`/`.ar`; no untranslated string in a template | `bin/console app:i18n:check` |

A phase that fails a gate does not proceed. That is the whole safety model — no cleverness, just gates.

# 8. Risks and their answers

| Risk | Answer |
|---|---|
| Silent behaviour drift in sale/stock maths | Golden-figure tests computed from SQL, not from the old code |
| Tenancy leak through a forgotten connection | One connection factory; the only way to get a connection is `TenantContext`; isolation test in CI |
| Two apps writing differently | One owner per route; the other app's route is disabled in its own router at cut-over |
| Session cookie mismatch mid-migration | `03` §6: Symfony reads the existing `ci_sessions` row and validates the same cookie; no user is asked to log in again |
| Print output changes | Print CSS is copied, not rewritten; snapshot hash gate |
| The migration stalls half-way | Every phase leaves a working product; the proxy keeps unmigrated routes on CI3 indefinitely if needed |
| Team capacity | One controller per task (AGENTS.md §9 order), each with its own gate — no phase depends on a big-bang |

# 9. Decision log (things already settled, so we do not re-argue them)

| # | Decision | Date | Rationale |
|---|---|---|---|
| D1 | Migrate to **Symfony 7.4 / PHP 8.2+** | 2026-12-08 | PHP 7.4 EOL + engine primitives |
| D2 | **JSON-only** responses; Alpine renders | 2026-12-08 | Owner's instruction; same as the current Alpine+fetch direction |
| D3 | Twig renders **shells only** | 2026-12-08 | Keeps the UI logic in one place (Alpine), avoids two templating dialects doing the same job |
| D4 | DBAL-first; **entities only for new tables** | 2026-12-08 | Drifted legacy schemas |
| D5 | Route URLs **unchanged** | 2026-12-08 | AGENTS.md §2 rule 5; menus, bookmarks and the PWA depend on them |
| D6 | CI3 stays runnable until P9 | 2026-12-08 | Rollback must always be possible |
| D7 | Language **keys** are preserved verbatim | 2026-12-08 | The packs are reviewed content; a key rename is an invisible regression |
| D8 | The supply network is built **Symfony-native** | 2026-12-08 | It is the reason we are migrating; no point building a queue in CI3 now |
| D9 | **Compiled Tailwind CSS**, self-hosted Alpine — no CDN, no runtime JIT | 2026-12-08 | `cdn.tailwindcss.com` is a ~450 KB compiler that runs on every page load. Measured: the shell went from ~480 KB to 89 KB total and DOM-ready 165 ms |
| D10 | **First paint is server-rendered**; JSON refreshes the body | 2026-12-08 | Copied from the Edus source (`tenant/finance/ledger.html.twig`): one round trip, no layout shift, works with JS off. Supersedes the "shell then fetch rows" wording in `01` §3 |
| D11 | **CSRF = double submit**, no session | 2026-12-08 | The Symfony app owns no session until login moves (D6). A token cookie + `X-CSRF-Token` header refuses a cross-site post without needing one |
| D12 | A refusal is **an `App\Http\Refusal`** | 2026-12-08 | The generic "you do not have permission" for a 403 sent operators to their admin when the real cause was a stale token. Written-for-the-operator exceptions now survive the listener |
| D13 | **Login moves before the cut-over, through one CI3-format writer** | 2026-12-12 | CI3 still owns most screens, so the sign-in it must see has to be written in its own format. `LegacySessionWriter` is the ONLY Symfony writer to `ci_sessions`, and only at login/logout; the bridge stays read-only. A fresh session id on login is the one deliberate improvement (CI3 reuses the anonymous id). Proven by `tests/Security/LegacySessionWriterTest.php` (bytes match a real CI3 row) and the cross-app Playwright case |

# 10. Status board (update at the end of every phase)

| Phase | State | Notes |
|---|---|---|
| P0 | **done 2026-12-08** | skeleton on :8091 (PHP 8.2.36 / Symfony 7.4.25), tenant resolution by host, JSON envelope + exception listener, `/health` green on demo + hilltop, unknown host → 404 envelope |
| P1 | **done 2026-12-08** | shell at `/shell-demo` + `/api/shell`: rail built from permissions, `data-label` filter (translated no-match line), theme tokens from `site_setting.primary_color`, EN/FR/AR with `dir=rtl`, toast surface, Help + language + user menus. Verified 1280 / 390 / 360 px, no horizontal scroll, drawer opens from `start` in both directions. CI3 login read through the read-only `ci_sessions` bridge. `config/parity.yml` generated (331 CI3 methods + 4 Symfony routes, zero overlap). |
| P2 | **done 2026-12-08** | `/dashboard` + `/api/dashboard` + `/api/dashboard/notifications`, and `/customers/view` + `/api/customers` (list/search/page/add/edit/delete). Ported exactly: cashier scoping, `sales − returns`, margin gated by `dashboard.gross_margin`, the carry rule, and all three delete guards. Verified at 1280/390/360, in EN/FR/AR (RTL), with add → edit → delete driven through the UI. |
| P3 | **in progress** — P3a + P3b done 2026-12-08 | `POST /api/pos/sale` replaces the sale branch of `Pos::insertSale()`: price floor, discount floor, credit-needs-an-account, deposit clamped to credit and to the sale value, and the whole write in one transaction. **Proved equal** to CI3 by selling the same basket through both apps and comparing `orders` / `order_payments` / `order_items` / `inventory` row by row, for a cash sale and a credit sale. 15 unit tests pin the money rules. P3b: `GET /pos` (outlet chooser for head office), `GET /api/pos/products`, `GET /api/pos/customers`, and `GET /pos/view_invoice?id=` — the SAME receipt URL as CI3. Cash and credit sale both rung up end to end through the UI; wholesale price mode re-prices the cart; the discount floor clamps on screen with its own sentence; the walk-in cannot choose Debit; Payment stays on screen at 1280x900 and 1280x720 with no page scroll. Remaining: held bills, offline replay, gift cards, collection sets, edit-sale, and the print windows |
| P4–P9 | **done** (2026-12-13 → 2026-12-26) | The phase names here still describe the gates; the per-feature state lives in `04-BACKLOG.md` (37 of 38 built) and the ecosystem slices in `06-ECOSYSTEM.md`. P4 products/inventory and P5 purchase/suppliers landed with waves 3–4; P6 (the remaining screens, reports, storefront, store admin) with waves 5–6; P7 (the console, billing desk, worker, signup, subscription) with F7.1–F7.5; P8 (supply network, branch API, queue worker) as B0–B4 (`docs/online/BRANCH_NETWORK.md`). **P9 landed 2026-12-26**: F8.1's gate suites are in the tree (`tests/Golden`, `tests/Printing`, `tests/Isolation`, `tests/e2e/parity-suites.spec.ts`) and F8.2 deleted the CI3 application — `application/`, `system/`, its vendor and assets, and the second-port stack. `git tag ci3-last-tree` is the rollback; `app:retire:check` still reads the customer record (adoptions, the two-week soak, the archive of their old databases). A dated, measured snapshot is `docs/STATUS.md`. |

## 10.1 P1 notes worth keeping

- **Assets are built, not fetched from a CDN.** `bin/build-css` compiles `assets/app.css` +
  `assets/theme.css` into `public/assets/css/app.css` (~17 KB) from `tailwind.config.js`, whose
  `accent` palette reads the CSS variables the layout sets on `<html>` — so one stylesheet serves every
  tenant's `primary_color` with no rebuild. Alpine is self-hosted (`public/assets/js/alpine.min.js`,
  copied from `assets/js/alpine.min.js`). Re-run the build after any template or class change.
  Measured on `/shell-demo`: **89 KB total, DOM-ready 165 ms** (was ~480 KB with the Tailwind JIT +
  two third-party hosts).
- **Translation packs.** `bin/console app:i18n:import` converts the three legacy packs into
  `translations/messages.{en,fr,ar}.yaml`, keys verbatim. The real count is **957 unique keys**
  (the "979" in `02-DOMAIN-MAP.md` counted duplicate `$lang[...]` lines). `app:i18n:check --strict`
  fails when a key the code asks for exists in no pack.
- **Parity.** `bin/console app:parity:scan` writes `config/parity.yml`; `--check` fails when the file
  is stale (use it in CI). Ownership is measured from the code, never hand-maintained.
- **Two files Symfony needs that the scaffold lacked:** `config/bundles.php` (without it only
  FrameworkBundle registers, so `twig.yaml` throws) and `public/router.php` (the `php -S` router must
  return `false` for real files, otherwise `/assets/js/*.js` is answered with the app's HTML and every
  Alpine component silently fails).
- **Error text.** `ExceptionToJsonListener` maps known 4xx to plain-English lines, because Symfony's
  own "No route found for GET http://…" is not something a cashier can act on. `api.js` additionally
  only trusts `message` from *our* envelope, never from a debug/problem+json body.
- **Migration tooling reads the legacy tree through a read-only mount** (`./:/legacy:ro`,
  `SP_LEGACY_ROOT`). Nothing serves a request from it.
- **Card rows become tab strips on a phone.** The legacy dashboard already had the pattern for its
  money cards; Symfony now uses it too, and both use it for the three stock lists. One definition feeds
  the phone strip and the desktop grid (`$pulse_cards` / `{% set pulse %}`), so a figure cannot differ
  between the two layouts. Let the strip **wrap**, never scroll: a horizontal scrollbar drawn inside a
  card reads as broken on a counter tablet.

# 11. First day's checklist (what "begin the migration" means concretely)

1. `symfony/` scaffolded, `docker compose up -d` brings it up on `:8091`.
2. `GET /health` on `demo.localhost:8091` → `{tenant: "demo", db: "sp_demo", php: "8.2.x"}`.
3. `GET /health` on `hilltop.localhost:8091` → `sp_hilltop` (proves host → registry → connection).
4. One Alpine shell page (`/shell-demo`) rendering a JSON payload produced by a controller, styled with
   the tenant's `primary_color`.
5. `bin/console app:parity:scan` listing every CI3 method with an owner column.
