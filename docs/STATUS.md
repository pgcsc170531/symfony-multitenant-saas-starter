# Salepoint — project status

**Last updated:** 2026-12-25 (evening). **Measured**, not estimated, from the
repo and the running dev stack on that date.
**Scope:** the platform as it runs today — the **Symfony 7.4 / PHP 8.2** app in
`symfony/` serving **one port (8091)**.
The previous version of this file described the CI3 edition; it is kept as
`STATUS-ci3-legacy.md`, and the legacy rules themselves as
`symfony/config/docs/AGENTS-ci3-legacy.md`.

**Read with:** `symfony/AGENTS.md` (how to work in this repo) and
`symfony/config/docs/` (the design record, 00–10).

---

## 0. In one paragraph

Salepoint is now a **four-tier** platform on one registry and one port. A
visitor signs up on the website and gets a business; a business sells on
`<key>.localhost:8091` or on a domain of its own; a platform **console** runs the
vendor's side (businesses, plans, invoices, claims, billing, tickets, health,
audit, domains, provisioning); and a **delivery agency** is a fourth tier that
two shops endorse and that carries their parcels. Around those: billing with a
claim/pay path and a suspension ladder, groups of companies paying **one**
invoice, custom domains with DNS verification, on-demand TLS and the 301 from the
platform address, adoption of existing CI3 databases, and rate-limited public
doors. The CI3 app is still in the tree — as the parity oracle and the rollback —
and is deleted at the end of the migration (F8.2).

---

## 1. Numbers at a glance

| Measure | Value |
|---|---|
| Symfony / PHP | 7.4.25 / 8.2.36 |
| Ports | **8091 only** — apex, `<key>.`, `app.` and agency hosts differ by **hostname** |
| Routes | 460 |
| Controllers | 66 (`src/Controller/*.php`) |
| Twig templates | 163 |
| PHP files under `src/` | 219 |
| Repositories | 53 |
| Console commands | 15 (`app:*`): `tenant:work`, `tenant:migrate`, `tenant:enforce`, `tenant:dunning`, `tenant:adopt`, `tenant:adopt-group`, `tenant:resync`, `tenant:files`, `domains:verify`, `branch:link`, `daily-report:compile`, `i18n:check`, `i18n:import`, `parity:scan`, `retire:check` |
| Registry migrations | 17 (`sql/landlord_migrations/`) |
| Tenant migrations | 54 (`sql/migrations/`) |
| Translation keys | 2352 × 3 packs (`en` / `fr` / `ar`); `app:i18n:check --strict` = 0 missing |
| PHPUnit | 26 files — **173 tests / 716 assertions** |
| Playwright | 53 specs, two projects (`chromium`, `mobile-390`); one spec still holds `fixme` stubs — `retire-ci3.spec.ts` (F8.2, the deletion) |
| In-app manual | 66 pages (`docs/manual/en`: 57 screens + 9 playbooks) |
| Design docs | 11 (`symfony/config/docs/00`–`10`) + 38 backlog scaffolds |

---

## 2. The four surfaces

| Surface | Host | What it is |
|---|---|---|
| **Website** | apex (`localhost:8091`) | marketing homepage, `/features`, `/signup` (shop) and `/agency/signup` (agency). Apex-only: a business host 404s them |
| **Business app** | `<key>.localhost:8091` or a custom domain | POS, stock, ledger, reports, store admin, the Subscription desk |
| **Platform console** | `app.localhost:8091` | the vendor tier: its own operator table, its own cookie (`sp_sess_landlord`), the registry only |
| **Agency portal** | `<key>.localhost:8091` (`kind='agency'`) | the board, its jobs, riders, documents, the monthly statement — plus the rider's phone page at `/r/<token>` |

One business = one database (`sp_<key>`). The registry (`sp_landlord`) holds who
exists, what they pay, what they own and what they asked for.

---

## 3. What is built

| Area | State | Detail |
|---|---|---|
| Strangler port of the CI3 screens (POS, sales, stock, ledger, expenses, reports, settings, printing) | **built** — parity map `config/parity.yml`, 367 CI3 methods owned | `00-PLAN.md`, `02-DOMAIN-MAP.md`, `04-BACKLOG.md` |
| Tenancy: host → tenant, one DB each, per-tenant cookies, read-only when suspended | **built** | `03-TENANCY-DATA-CUTOVER.md` |
| Provisioning: `/signup` → queue → worker → a working business, per-step log and retries | **built** | `docs/online/PROVISIONING.md` |
| Billing: plans, invoices, claims, pay, dunning ladder, suspend/resume/read-only | **built** | `05-LANDLORD-BILLING.md`, `docs/online/BILLING.md` |
| Online store: storefront + store admin (`/shop`, `/shopadmin`) | **built** | `04-BACKLOG.md` |
| Groups of companies: `parent_tenant_id`, one group invoice, ladder propagation, the HQ band on the dashboard | **G0–G3 built**; G4 (the real multi-DB customers) is now a run of `app:tenant:adopt-group` per customer (M2), not code | `07-GROUP-COMPANIES.md` |
| Custom domains: add → DNS → verify → certificate → 301 to the main address | **D1–D3 built**; the ACME certificate itself is deployment work | `08-CUSTOM-DOMAINS.md` |
| Legacy adoption: `app:tenant:adopt`, per-tenant uploads (`app:tenant:files`), one-database groups (`app:tenant:adopt-group`), the T-0 re-copy (`app:tenant:resync`) and the retirement gate (`app:retire:check`) | **M0–M3 built**; the cutover runbook is `docs/online/CUTOVER-RUNBOOK.md`; F8.2 (the deletion) waits on the gate | `09-LEGACY-CUSTOMERS.md` |
| Delivery agencies: signup, trust gate (papers + 2 endorsements), board, partner API, rider page + OTP, statement, console health | **A0–A4 built** | `10-DELIVERY-AGENCIES.md` |
| Branch network: token'd GET API per link, reports/documents/status, stock transfers | **built** | `docs/online/BRANCH_NETWORK.md` |
| i18n: EN / FR / AR with RTL, one dictionary, one checker | **built** | `01-CONVENTIONS.md` |
| In-app manual: Markdown per screen, `?` icon, drift guard, PDF handouts | **built**, **being translated**: `fr` and `ar` have the home page and 4 guides (dashboard, customers, receive-payment, login); the rest falls back to English with a visible note | `docs/manual/` |
| Rate limits on the session-less doors (signup, rider code, partner API) | **built** (`rate_hits` + `App\Http\RateLimiter`) | `10-DELIVERY-AGENCIES.md` §7 |
| F8.1 retirement gate: golden figures, print snapshots, isolation sweep | **built** (`tests/Golden`, `tests/Printing`, `tests/Isolation`, `tests/e2e/parity-suites.spec.ts`) | `04-BACKLOG.md` F8.1 |

---

## 4. Rules that are not negotiable

1. **One port, always subdomains** — 8091; the host decides the surface. Never
   add a second port, never link to `:8090` (the frozen CI3 app).
2. **An agency never gets a custom domain** and never reads a shop's database
   (owner decision 2026-12-25); the partner API is the only bridge, scoped to the
   shop that asked.
3. **The shops must not notice.** Same URLs, same screens, same printed figures.
   A changed route, total or receipt is a bug, not an improvement.
4. **Migrations are additive, always** — `sql/migrations` may add and backfill;
   never drop or truncate a business table, never write a business's identity.
5. **Provisioning runs as the provisioning account** (`SP_PROVISION_DB_USER`);
   the runtime account (`SP_DB_USER`) only serves and has no DELETE on the
   registry.
6. **JSON only.** Every endpoint answers the envelope of `01-CONVENTIONS.md` §2
   (`ok / message / data / meta / errors / redirect`).
7. **Every string goes through `Translator`** and exists in all three packs; a
   key a template prints must be in that controller's `STRINGS` const.
8. **Money is one ledger.** A payment cannot be recorded twice and a claim cannot
   be approved twice.

---

## 5. How to check it

Inside the container
(`docker compose -f docker-compose.yml exec -T symfony sh -lc '…'`, from `symfony/`):

```
php bin/console cache:clear -q
php bin/console lint:twig templates               # 163 files, OK
php bin/console lint:container                    # every service injectable
php bin/console app:i18n:check --strict           # fr/ar: 0 missing, 0 not in en
php bin/console app:parity:scan --check           # parity map not stale
php vendor/bin/phpunit tests                      # 173 tests / 716 assertions
./bin/check-marketing-i18n http://127.0.0.1:8091  # public pages vs fr/ar packs
./bin/build-css                                   # after any Tailwind class change
```

`tests/Golden` and `tests/Isolation` read the **demo** and **acme** databases, so
the suite belongs in the container where the stack is up — a machine without it
fails those two, on purpose: a golden suite that skips compares nothing.
`PRINT_SNAPSHOTS=1 php vendor/bin/phpunit tests/Printing` refreshes a print
snapshot after an intended change; read the diff before committing it.

On the host: `php tools/check_help.php` (66 manual pages, 0 broken).

Playwright — both projects; the phone one is not optional:

```
cd symfony && E2E_EMAIL=admin@salepoint.local E2E_PASSWORD=admin123 \
  E2E_LANDLORD_EMAIL=admin@salepoint.local E2E_LANDLORD_PASSWORD=admin123 \
  E2E_LANDLORD_SUPPORT_EMAIL=support@salepoint.local \
  E2E_LANDLORD_SUPPORT_PASSWORD=support123 \
  npx playwright test tests/e2e/<spec>.spec.ts \
  --project=chromium --project=mobile-390 --workers=1 --reporter=list
```

A spec whose credentials are missing **skips** rather than fails (the two console
operator addresses above are what `landlord-permissions.spec.ts` needs). Read the
report: *4 skipped* is not *4 passed*.

A screen is not done until **390 px** is checked: no sideways scroll, tables
scroll inside their own card, modals usable, the rail reachable as a drawer.

---

## 6. What is still open

| # | Item | Size |
|---|---|---|
| 1 | **F8.2** — delete CI3 (`application/`, `system/`, `:8090`) when `app:retire:check` is green: every customer adopted and soaked two weeks (`09` §5). The tooling is built (M0–M3, F8.1) | medium, gated |
| 2 | **G4** — the tooling is built (M2); what is left is running `app:tenant:adopt-group` per real customer, which needs access to their databases | ops |
| 3 | **F8.2** — delete CI3 (`application/`, `system/`, `:8090`) after the last customers are adopted and soaked two weeks (F8.1, the gate, is built) | medium, gated |
| 4 | **Deployment** — Caddy with the on-demand TLS ask (`docker/caddy/Caddyfile.example`), `SP_TLS_PROBE=1`, real SMTP / Paystack keys. **Backups are built**: `tools/backup.sh` + `docs/online/BACKUPS.md` (registry, every tenant, the uploads, a sha256 manifest) | ops, not code |
| 5 | **Manual in FR/AR** — 66 pages exist in English; `fr`/`ar` now have the home page and 4 guides (dashboard, customers, receive-payment, login). The other 61 fall back to English per page with a visible note, so nothing is broken — the rest is a batch of translation, two packs at a time | large, batchable |
| 6 | **Handout PDFs** — `tools/make-handout.ps1` / `print-pdf.ps1` need PowerShell + Edge, which this Linux box does not have | Windows host |

---

## 7. Where the truth lives

| Question | File |
|---|---|
| How to work here / hard rules | `symfony/AGENTS.md` |
| Why we migrated, phases, decisions | `symfony/config/docs/00-PLAN.md` |
| The contract (envelope, shells, Alpine, i18n, tenancy, permissions) | `symfony/config/docs/01-CONVENTIONS.md` |
| The CI3 inventory and where each piece went | `symfony/config/docs/02-DOMAIN-MAP.md` |
| Tenant resolution, schema policy, session bridge, cut-over | `symfony/config/docs/03-TENANCY-DATA-CUTOVER.md` |
| Ordered remaining features (38) | `symfony/config/docs/04-BACKLOG.md` + `backlog/` |
| Money model and the billing desk | `symfony/config/docs/05-LANDLORD-BILLING.md` |
| The ecosystem: tiers, actors, groups, agencies, domains | `symfony/config/docs/06-ECOSYSTEM.md` |
| Groups of companies (G0–G4) | `symfony/config/docs/07-GROUP-COMPANIES.md` |
| Custom domains (D1–D3, TLS, the 301) | `symfony/config/docs/08-CUSTOM-DOMAINS.md` |
| Legacy adoption (M0–M3) and the retirement gate | `symfony/config/docs/09-LEGACY-CUSTOMERS.md` + `docs/online/CUTOVER-RUNBOOK.md` |
| Backups and restoring | `docs/online/BACKUPS.md` + `tools/backup.sh` |
| Delivery agencies (A0–A4) | `symfony/config/docs/10-DELIVERY-AGENCIES.md` |
| Hosting, provisioning, billing, branch network (older set) | `docs/online/*.md` |
| What the customer reads (the `?` icon) | `docs/manual/{en,fr,ar}/` |
| The legacy CI3 rules (old behaviour only) | `symfony/config/docs/AGENTS-ci3-legacy.md` |

---

## 8. The legacy tree is still here on purpose

`application/`, `system/` and the CI3 entry point stay in the repo until
**F8.2**. They are the **parity oracle** (`app:parity:scan` reads the CI3
controllers) and the **rollback** while the last customers are adopted. The
running app serves no request from them, and nothing new is built there: a CI3
change is a hotfix for a customer still on it, and it is ported the same day.
