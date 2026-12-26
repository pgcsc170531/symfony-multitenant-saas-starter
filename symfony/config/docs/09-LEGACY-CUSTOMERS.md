# 09 — Adopting the existing CI3 customers (and retiring CodeIgniter)

**Status:** M0 (per-tenant uploads + back-fill), M1 (`app:tenant:adopt`), M2
(`app:tenant:adopt-group`) and M3 (the cutover runbook + `app:retire:check`) are
**built** (2026-12-25). Only F8.2 (the deletion itself) is left, and it is gated
on the gate being green.
**Read with:** `06-ECOSYSTEM.md` §7, `07-GROUP-COMPANIES.md` §7, `08-CUSTOM-DOMAINS.md` §7,
`03-TENANCY-DATA-CUTOVER.md`, `docs/online/PROVISIONING.md`.

---

## 1. The gap audit: CI3 vs the Symfony port (2026-12-24)

Run against the frozen CI3 tree (`application/`, `system/`) with the parity
ledger and the route table as the source of truth.

| Surface | CI3 | Symfony | Result |
|---|---|---|---|
| **Routes** (public methods of 32 controllers) | 367 methods | all owned: **193 retired**, **123 screen**, **51 platform** | **0 unowned** — `app:parity:scan --check` reports 367 CI3 methods / 428 Symfony routes |
| **Controllers** | 32 (+9 `landlord/` console controllers) | 41 Symfony controllers serving the same paths (+ console, health, help…) | every CI3 controller has a successor |
| **Models** | 30 | `src/Repository/*` | ported per feature (04-BACKLOG waves 0–7 built) |
| **Tenancy libraries** | 8 classes (`TenantResolver`, `LandlordDb`, `BillingEnforcer`, `BillingInvoice`, `BillingNotifier`, `BillingSettings`, `Dunning`, `PlatformBilling`, `Paystack`) | `TenantSubscriber`+`Registry`, `BillingEnforcer`, `BillingInvoice`, `BillingNotifier`, `BillingSettings`, `Dunning`, `PlatformBilling`, `PaystackGateway` | all present |
| **Print / export** | 13 print views (invoice, A4, deposit, hold, ledger receipt, barcode, label, price list, PO, return, supplier receipt, expense, daily report) | **all 13** have a Twig counterpart (`pos/`, `products/`, `purchase_order/`, `returnorder/`, `suppliers/`, `expenses/`, `dailyreport/`, `debit/`, `customers/`) | parity |
| **Homepage** | `Home.php` + `views/marketing/home.php` | `HomeController` + `marketing/home.html.twig` | golden-equal to :8090: **308/308 text nodes**, **438/438 class attributes**, FR/AR 295/295 |
| **Marketing i18n** | `application/language/{french,arabic}/marketing_home.php` | `resources/marketing/{fr,ar}.php` | ported |
| **i18n packs** | 979 legacy keys | `translations/messages.{en,fr,ar}.yaml` + `signup_*`, `landlord_*` | `app:i18n:check --strict` clean |
| **Migrations** | `sql/migrations/db_upgrade_0NN_*.sql` | same files, applied by `TenantSchema::applyMigrations()` | one history, no rewrite |
| **Worker** | `Worker.php` (provision, enforce, dunning) | `app:tenant:work`, `app:tenant:migrate`, `app:tenant:enforce`, `app:tenant:dunning` | ported |
| **CI3-only, deliberately not ported** | per-branch DB helpers in `Constant_model` (`insertKofargugaData`, …), `config/database.php` branch groups | **replaced** by the tenant model: a branch is its own tenant (`07`) | by design |
| **Left to delete** | `Debit_to_delete.php`, `debit_make_payment - Copy.php`, `print_invoice*_to_delete_.php`, `new 1`, `new2.php`, `.DS_Store` files, root `print_invoice.php` | — | junk / legacy roots |

**Conclusion of the audit: nothing is left unported at the route, screen or
print level.** The migration to *delete* CI3 is a gate, not a porting task (§5),
and the only *functional* gap the audit surfaced is files:

> **Uploads are not tenant-scoped yet.** `LogoStore` writes to
> `public/assets/img/logo/`, and the product/shop images go to
> `public/assets/upload/products/…` — one shared directory per install. In a
> single-customer install (CI3) that is fine; in the hosted edition two tenants
> would share `products/photo.jpg`. **Before adopting the first paying
> customer**, uploads must be per tenant: `public/assets/upload/<tenant_key>/…`
> (and `assets/img/logo/<tenant_key>/`). Tracked as **M0**.

---

## 2. How an existing customer becomes a tenant (`app:tenant:adopt`)

The customer has a CI3 install: one database `kyahi` (or 5–8 of them, §3) and
files on disk. **The Symfony port reads the same tables**, so adoption is not a
data transformation — it is **wiring an existing database to the registry**, on
a copy, with proof.

```
php bin/console app:tenant:adopt \
    --legacy-db=kyahi --key=hilltop --name="Hilltop Stores" \
    --email=owner@hilltop.ng --plan=standard \
    [--parent=<hq-key>] [--domain=hilltop.ng] [--dry-run]
```

Steps (each logged in `provisioning_log`, exactly like `provision`):

| # | Step | What it does |
|---|---|---|
| 1 | `preflight` | source database exists and looks like Salepoint (`site_setting`, `users`, `orders`); `key` free; source not already a `tenants.db_name`; counts read |
| 2 | `copy` | `CREATE DATABASE sp_<key>` and copy **schema + data**: same server → `CREATE TABLE … LIKE` + `INSERT … SELECT` per table (no dump, no shell); cross server → `mysqldump` piped in; charset/collation copied from the source |
| 3 | `register` | `tenants` row: `kind='business'`, `status='provisioning'`, `parent_tenant_id` if `--parent`, `plan_id`, contact details from the source's `site_setting`/owner user |
| 4 | `migrate` | `app:tenant:migrate` on the copy — the only schema work, **additive** (existing rows untouched) |
| 5 | `grant` | runtime account granted on `sp_<key>` — before `files`, which writes to the tenant's own database as that account |
| 6 | `files` | copy the customer's `assets/upload/**` and logo into `…/upload/<key>/` (**M0**) and rewrite the paths in `site_setting.site_logo` / product rows |
| 7 | `verify` | the **adoption report**: per table row counts (old vs new), users, products, customers, sum of sales last 30 days (old vs new), last order date, last stock take; mismatch = refusal, nothing activated |
| 8 | `activate` | `status='active'`; domain `<key>.<base>` attached (primary); `--domain` attached `pending` for `08` §4; the trial is **not** granted (an existing customer is a paying customer — `trial_days = 0` is deliberate here: go straight to the invoice, §4) |
| 9 | audit | `tenant.adopted` with the report hash |

`--dry-run` runs 1 and 7 only (reads, no writes) and prints the same report —
what the operator uses to price the customer and to say "yes, it fits".

**The old install is never touched.** Adoption is read-only on the source; the
customer's CI3 install keeps working until the DNS switch (§4).

---

## 3. The customers who have several databases (groups) — **M2, built**

The CI3 multi-branch installs keep their branches in `config/database.php`
groups (`db_kofarguga`, `db_duara`, `db_jibia`, `db_dutsinma`, …). The
adoption reads that list as the input:

```
the main database (kyahi)        → HQ tenant            (adopt, parent = NULL)
db_kofarguga, db_duara, …         → branch tenants       (adopt, --parent=<hq>, billing_mode='group')
```

After adoption the customer has **one HQ login** that sees every branch through
the group links, **one invoice**, and the multi-branch report they had before.
The per-branch DB helpers in `Constant_model` disappear because each branch is
its own app writing its own database.

`--parent` sets `tenants.parent_tenant_id` and creates the `grade='group'`
`tenant_links` row (same code path as `attach` in `07` §5.2).

### 3.1 One run adopts the whole group (`app:tenant:adopt-group`)

```
php bin/console app:tenant:adopt-group \
    --source-db=kyahi --key=hilltop \
    --config=/path/to/application/config/database.php \
    [--branches=db_duara,db_jibia] [--dry-run]
```

| Piece | What it does |
|---|---|
| `LegacyGroupDatabases` (pure) | reads the CI3 file **as text** — never includes it, because a `database.php` builds its values from `getenv()` and from whoever is asking. `groups()` finds `$db['db_x']['database'] = …` lines *and* the `foreach (array('db_uba', …) as …)` loops; `default` is never a branch and neither is a group without the `db_` prefix (that is the main database under another name) |
| branch database | `<HQ database>_<suffix>`, exactly what CI3 pointed the group at (`kyahi_duara`) |
| branch key | `<HQ key>-<suffix>` (`hilltop-duara`) — `duara` alone would collide with the next customer who also has that branch — trimmed to the 30 characters a key may have (`10` §1) |
| `branches()` | keeps only the groups whose database **exists on the server**; a group named in the config but never created (`db_uba` in a shop that never opened it) is skipped, and so is any database the operator did not name in `--branches` |
| order | HQ first, then branches with `parent = <HQ key>`; the HQ failing stops the run before any branch is written |

The command only *drives* — every row is adopted by `app:tenant:adopt`'s own code
(`TenantAdopter`), so the report, the audit entry, the migration history and the
per-tenant uploads are the same for a branch as for a head office.

`--dry-run` changes nothing. In a dry run the head office does not exist yet, so
the branch is read as a plain adoption and the plan line says what it would be
attached to — a dry run must not fail because the thing it is proposing is not
there yet.

**Proof (2026-12-25):** a fabricated customer with `zzg_hq` + `zzg_hq_duara`
(a copy of `sp_demo` and `sp_hilltop`) and a CI3-shaped config naming `db_duara`,
`db_uba` (no database) and a `foreach` `db_tumaki` (no database) was adopted in
one run: `zz-test-group` (HQ, `parent NULL`, `billing_mode self`) +
`zz-test-group-duara` (branch, `parent 201`, `billing_mode group`), one active
`grade='group'` link, both `sp_zz_test_group*` databases created, and each host
served its own business (`Demo Store` / `Hilltop Stores`). Fixture and tenant
rows were purged afterwards; parser rules are covered by
`tests/Tenancy/LegacyGroupDatabasesTest.php`.

---

## 4. Cutover, customer by customer

**The runbook is `docs/online/CUTOVER-RUNBOOK.md`** — every command, the
15-minute window, the rollback, the archive and the gate, written for the person
doing it.

```
T-7   dry-run adoption; adoption report sent to the customer
T-2   copy + verify (steps 2,4,7) — the customer checks their own data on <key>.<base>
T-0   freeze the CI3 install (read-only for 15 min) → app:tenant:resync re-copies
      the tables that moved → verify again → attach the custom domain → DNS switch (08 §7)
T+0   the shop signs in at its domain; the CI3 install stays as a read-only archive
T+14  soak over → archive the CI3 database (dump + keep 90 days) → retire the install
```

`app:tenant:resync` is the **T-0 re-copy**: it replaces the tenant's tables with
the source's one last time, on the columns the two share, and re-runs the
adoption's old-vs-new report. It keeps what the tenant owns (`schema_migrations`,
its own `site_setting.site_logo`) and refuses a source other than the one the
tenant was adopted from (`ResyncPlan`, `TenantAdopter::resync`). A verify that
does not match means: do not switch the DNS.

Rollback is the DNS record: point it back at the CI3 host while the copy is
still there (§5 keeps both for two weeks).

Billing from day one: the adoption creates the tenant with no trial and the
operator issues the first invoice for the group/HQ (`07` §6) — the January 15
group customers start on a paid (or invoiced) period, not a trial.

---

## 5. Retiring CodeIgniter (the gate)

Run only after the last customer is adopted and soaked. The rows below are what
`app:retire:check` measures (`RetirementGate`): it prints each one as `ok` or
`OPEN` and exits non-zero until all seven are green. It deletes nothing — the
deletion is F8.2, made by hand with the gate's answer in the commit message.

| # | Gate | Where |
|---|---|---|
| 1 | **F8.1** golden figures (money, stock, ledger), printed-document hashes, tenant isolation sweep — **built 2026-12-25** (green; re-run them in the last week before the deletion) | `tests/Golden/`, `tests/Printing/`, `tests/Isolation/`, `tests/e2e/parity-suites.spec.ts` |
| 2 | Every live customer adopted and **14 days** in production on the Symfony app | this doc §4 |
| 3 | ~~`app:parity:scan --check` clean~~ — retired with the tree in F8.2 | done |
| 4 | The CI3 databases archived (dump on disk, 90 days) and **not** imported by anything | ops |
| 5 | **done 2026-12-26** — delete: `application/`, `system/`, root `index.php`, `print_invoice.php`, `sw.js`/`manifest*.json` of the CI3 build, the `:8090` web/app services, the junk list in §1 | one commit, reviewed |
| 6 | **done 2026-12-26** — `.env` / `services.yaml` / compose: `SP_LEGACY_*` and the second port removed (`SP_PLATFORM_ROOT` replaces the read-only repo mount) | config |

Until step 5 the CI3 tree stays as the rollback path. After it, the repo holds
one application: `symfony/` (plus `docs/`, `sql/`, `tools/`).

---

## 6. Risks

| Risk | Mitigation |
|---|---|
| A customer's schema drifted (older migrations not applied) | `migrate` runs the additive history; the report step refuses if a required column is missing after migrating |
| Cross-server copy is slow / interrupted | copy into a staging DB name, verify, then rename; adoption is idempotent (`--resume`) |
| Files stay shared between tenants | **M0** — per-tenant upload paths before the first adoption |
| Two shops still share an old "main" database | the branch adoption refuses a source already claimed by another tenant (`tenants.db_name` unique) |
| Customer's domain is still served by their old host during soak | `08` §7: attach as `pending`, verify, switch DNS last |
| Billing a customer who was on a manual CI3 licence | adoption takes `--plan`; the invoice is the go-live fact, reviewed by the operator |

---

## 7. Phases

| Phase | Delivers | Acceptance |
|---|---|---|
| **M0** | per-tenant upload directories (`/assets/upload/<key>/…`, logo), path helper, back-fill for existing tenants | a logo uploaded by tenant A is not reachable from tenant B's host |
| **M1** | `app:tenant:adopt` (+`--dry-run`, `--parent`, `--domain`), adoption report, `--resume` | dry-run on a copy of the demo database prints a matching report; adopt then serve on the new host |
| **M2** | multi-DB groups: read the CI3 `database.php` groups and adopt HQ + N branches in one run — **built 2026-12-25** (`app:tenant:adopt-group`, `LegacyGroupDatabases`, §3.1) | a 4-branch customer becomes 1 HQ + 4 branches, one invoice (proven on a 2-database fixture, §3.1) |
| **M3** | cutover runbook + the retirement gate of §5 — **built 2026-12-25** (`docs/online/CUTOVER-RUNBOOK.md`, `app:retire:check` + `RetirementGate`, `app:tenant:resync` for the T-0 re-copy) | the last customer switched, CI3 deleted |

---

## 8. Open questions

| # | Question | Recommendation |
|---|---|---|
| M-Q1 | Do we copy into a new `sp_<key>` database, or point the tenant at the customer's existing database name? | always copy; the old name stays for the archive and rollback |
| M-Q2 | Do we keep the customer's original database name as an alias? | no — one name per tenant, the registry owns it |
| M-Q3 | Merge duplicate customers/branches if two CI3 installs belong to one owner? | no merge in v1 — adopt them as they are, group them |
| M-Q4 | What about a customer with an old app version (schema far behind)? | adopt refuses; the porting run first migrates their schema to current on the copy |
| M-Q5 | Are old CI3 sessions/users kept? | users yes (same md5 scheme); sessions no (they sign in once) |
