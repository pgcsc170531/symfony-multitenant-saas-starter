# SALEPOINT (Symfony) — agent instructions

You are working in the **new** Salepoint application. The CodeIgniter 3 app one directory up
(`../application`, `../system`) is the **legacy** product being replaced; it is frozen except for
hotfixes and is deleted at the end of the migration.

## Read these first, in this order

They are **inside this repo** at `config/docs/` so the rules travel with the code:

| File | What it settles |
|---|---|
| `config/docs/00-PLAN.md` | why we migrate, the strangler strategy, phases P0–P9, the gates, the decision log |
| `config/docs/01-CONVENTIONS.md` | **the contract**: JSON envelope, Alpine shells, Tailwind/theme, i18n, tenancy in code, permissions, money/stock/ledger services, printing, definition of done |
| `config/docs/02-DOMAIN-MAP.md` | the inventory: 32 controllers, 369 routes, 112 views, 65 tables — where each one goes, and what must be ported **identically** |
| `config/docs/03-TENANCY-DATA-CUTOVER.md` | tenant resolution, DBAL-first schema policy, the session bridge, cut-over and rollback |
| `config/docs/04-BACKLOG.md` | **the ordered remaining work**: 38 features in dependency waves, with one scaffold page each under `config/docs/backlog/` |
| `config/docs/06-ECOSYSTEM.md` | **the ecosystem design (read before tenancy, billing, domains, adoption or agencies)**: 4 surfaces, actors, `tenants.kind`, groups, custom domains, legacy adoption, delivery agencies, the money model, build order, decisions E1–E12 |
| `config/docs/07-GROUP-COMPANIES.md` | groups of companies: `parent_tenant_id`, `billing_mode='group'`, attach/detach, one group invoice, suspend/resume propagation (G-Q1…Q6) |
| `config/docs/08-CUSTOM-DOMAINS.md` | bringing a customer's own domain: `tenant_domains` status/verify/TLS columns, Settings → Domains, `app:domains:verify`, on-demand TLS (D-Q1…Q6) |
| `config/docs/09-LEGACY-CUSTOMERS.md` | the CI3 audit verdict (nothing left unported), `app:tenant:adopt`, `app:tenant:adopt-group` (a CI3 `database.php` group → 1 HQ + N branches in one run), the T-0 re-copy (`app:tenant:resync`), the retirement gate (`app:retire:check`), timeline (M-Q1…Q5). **The operator's procedure is `docs/online/CUTOVER-RUNBOOK.md`** |
| `config/docs/10-DELIVERY-AGENCIES.md` | delivery agencies as a fourth tier: agency signup, documents + shop endorsements, the order board, the partner API, riders, billing (A-Q1…A-Q8) |
| `config/docs/AGENTS-ci3-legacy.md` | the legacy app's own rules — read only to understand old behaviour (naming, multi-branch DB writes, i18n, printing) |

## ONE PORT, ALWAYS SUBDOMAINS (owner rule — read before any Playwright work)

The whole application answers on **one port: 8091**, and the three surfaces are
separated by **hostname only**:

| Host | What it is |
|---|---|
| `localhost:8091` (the apex, `SP_BASE_DOMAIN`) | the **Salepoint website** — the marketing homepage and **the signup form**. A visitor signs up here. |
| `<shop>.localhost:8091` | one business's app (POS, stock, ledger, its Subscription desk) |
| `app.localhost:8091` (`SP_LANDLORD_HOSTS`) | the platform console (the vendor tier) |

Rules that follow, and that every new screen and every spec must obey:

- **Never introduce a second port.** Not for a "quick" test, not for a spec, not
  for a redirect, not for a static file. `8090` is the frozen CI3 product being
  replaced — the running Symfony app never links to it (`SP_LEGACY_URL` is empty).
- **In Playwright, take the host from `tests/e2e/helpers.ts`** — `APEX_URL`,
  `TENANT_URL`, `LANDLORD_URL` and the `apexGoto` / `landlordGoto` / `goto`
  helpers. Never hard-code `http://localhost:…` or a port in a spec; if a spec
  builds a shop's URL it appends `new URL(APEX_URL).port`.
- A business host must never serve the signup form, and the apex must never
  serve a shop (both answer 404 — see `SignupController::apexOnly`).
- The in-app manual and every doc say the same thing: the apex is the Salepoint
  website, subdomains are the apps, one port.

## Non-negotiable rules (from the plan; do not re-litigate)

1. **The shops must not notice.** Same URLs, same screens, same printed figures, same numbers.
   A changed route, a changed total or a changed receipt is a **bug**, not an improvement.
2. **Do not rewrite business logic.** Port it literally first; refactor only behind the invariant
   services (`Money`, `CustomerBalance`, `Stock`) and only with a golden test proving equality.
3. **JSON only.** Every endpoint answers the envelope of `01-CONVENTIONS.md` §2 — success, validation,
   permission, 500. No HTML ever reaches a `fetch()`.
4. **Twig renders shells; Alpine renders data.** No server-rendered tables, no inline UI logic in Twig.
5. **DBAL first.** Entities only for tables this migration creates. Legacy tables are reached with SQL,
   because 200+ installs have drifted schemas — a missing column must fail one call, not the whole page.
6. **Tenancy only through `App\Tenancy`.** Never name a database, never open a second tenant's DB in a
   request. The worker is the only privileged component.
7. **i18n keys are preserved verbatim** from the legacy `message_lang.php` packs (979 keys). Never rename a
   key; never ship an English string in a template.
8. **Responsive is part of done**: 390 px and 360 px, no horizontal page scroll, wide tables scroll inside
   their card, nav reachable.
9. **Additive migrations only**, continuing `../sql/migrations/db_upgrade_0NN_*.sql` numbering.
10. **One owner per route** — `config/parity.yml`. A route is `ci3` or `symfony`, never both.

## Where things live

| Concern | Path |
|---|---|
| Controllers (one per legacy controller, **same route paths**) | `src/Controller/` |
| Business rules (money, ledger, stock) — with tests | `src/Domain/` |
| DBAL queries per table/area | `src/Repository/` |
| Tenant resolution, connection, gate | `src/Tenancy/` |
| JSON envelope, exception → JSON, CSRF | `src/Http/` |
| Shells (layout, nav, i18n payload, theme tokens) | `templates/` |
| Alpine components (one per screen) | `assets/js/pages/` |
| Migrated docs | `config/docs/` |
| Translation packs (generated, keys verbatim) | `translations/messages.{en,fr,ar}.yaml` |
| Route ownership (generated) | `config/parity.yml` |
| Routes that have MOVED here | `config/parity.moves.yml` |

## Adding a screen (the P2 pattern)

1. `src/Repository/` — DBAL queries, ported from the CI3 model **verbatim** (the carry rule, the
   cashier scoping, the delete guards). Business arithmetic goes in `src/Domain/`.
2. `src/Controller/` — `GET /path` renders the shell **with the first page of rows already in it**;
   `/api/...` serves paging, search and writes.
3. Writes: `$this->csrf->assert($request)` first, then `Json::ok(...)` / `Json::fail(...)`.
   A refusal the operator must read is `new Refusal('…', Json::CONFLICT)`, never a bare 403.
4. `templates/` — one page template + a `_rows.html.twig` include; `public/assets/js/pages/<screen>.js`
   for the Alpine component (`Alpine.data('xPage', …)` inside `alpine:init`).
5. Add the move to `config/parity.moves.yml`, run `./bin/build-css`, `app:i18n:check --strict`,
   `app:parity:scan`, then check 1280 / 390 / 360 in EN, FR and AR (`?lang=arabic` on any screen).

## How to run it

```bash
docker compose up -d symfony          # http://demo.localhost:8091
curl -s http://demo.localhost:8091/health | jq .
curl -s http://demo.localhost:8091/api/shell | jq .
```

`/health` must answer `{ok:true, data:{tenant, db, status, php}}` — if it does not, tenancy is broken and
nothing else is worth debugging yet. `/shell-demo` must render the rail; if it renders unstyled or the
rail is empty, open the browser console: an Alpine "X is not defined" almost always means the asset was
served with the wrong content type by `public/router.php`.

## Migration tooling

```bash
./bin/build-css                           # compile Tailwind -> public/assets/css/app.css
php bin/console app:i18n:import           # legacy packs -> translations/*.yaml (keys verbatim)
php bin/console app:i18n:check --strict   # fails when the code asks for a key no pack defines
php bin/console app:parity:scan           # writes config/parity.yml from the code
php bin/console app:parity:scan --check   # fails when config/parity.yml is stale (use in CI)
php bin/scaffold-backlog.php              # creates missing backlog skeletons (never overwrites)
npm run test:e2e                          # Playwright specs under tests/e2e (fixme until built)
```

**The backlog is executable documentation.** `config/docs/04-BACKLOG.md` is the build order;
every feature has a scaffold page, a controller/repository stub with its target routes, the
templates, the Alpine page and a Playwright spec whose cases are `test.fixme`. A stub registers
**no route**, so scaffolding never changes parity. Remove `fixme` in the commit that makes the
case pass.

**Styling is compiled, never loaded from a CDN.** No `<script src="…tailwindcss…">`, no third-party
host on the critical path. Add classes normally, then run `./bin/build-css` and commit
`public/assets/css/app.css` — a deploy must not need Node. Classes produced by string concatenation
must be added to `safelist` in `tailwind.config.js`, or they will not exist.

**The first paint carries the rows** (`01-CONVENTIONS.md` §3, decision D10): render page 1 with Twig,
and use `/api/...` only for paging and filtering afterwards.

The CI3 tree is mounted read-only at `/legacy` (`SP_LEGACY_ROOT`) for these commands only. Nothing
serves a request from it.

## Definition of done for one controller

Use the checklist in `config/docs/01-CONVENTIONS.md` §12. In short: routes exist and answer JSON,
shell + Alpine built, golden figures match legacy, i18n clean, 390/360 checked, permissions enforced
server-side, `config/parity.yml` flipped, manual page written.

## What you must never do here

- Copy a legacy `.php` view into `templates/` and render its logic in Twig.
- Add a new framework dependency without recording why in `00-PLAN.md` §9 (decision log).
- "Improve" a calculation while porting it.
- Delete anything under `../application/` or `../system/`.
- Write to `ci_sessions` (two session writers corrupt logins — see `03` §3).
