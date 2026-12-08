# Reference port map — what we took from PaySync and edus

> **Status:** reference for `ONLINE_MULTITENANT_MIGRATION.md`.
> Date: 2026-12-05 · Purpose: show, traceably, which idea came from which project,
> what we copy verbatim, what we adapt, and what we deliberately refuse.

## The two reference projects

| Project | Path | Stack | What it teaches us |
|---|---|---|---|
| **PaySync** | `/home/ibrahim/projects/paysync` | CodeIgniter **4**, MySQL 8, php:8.2-fpm, nginx | The full landlord/tenant discipline: database-per-tenant, queued provisioning, fleet migrations, isolation tests, read-only suspension, Docker + backups, written decision gates |
| **edus** (grade-system) | `/home/ibrahim/projects/grade-system` | Symfony 7, FrankenPHP, Doctrine, `landlord_db` + `school_{subdomain}` | The simplest possible tenant switch (one request listener that swaps DB params), and the branded split-panel login |
| **Salepoint** (this repo) | `c:\xampp\htdocs\kyahi` | CodeIgniter **3.1.11**, Tailwind + Alpine, MyISAM-heavy MySQL | The product itself: POS, stock, debit ledger, POs, reports, shop, 3 languages, PWA, offline edition |

---

## 1. Master mapping

| # | PaySync / edus source | Mechanism there | Salepoint destination | Fidelity |
|---|---|---|---|---|
| 1 | `paysync/docs/MULTI-TENANCY.md` §14–§19 | Decision gates, staged build, evidence per stage | this plan, §16 | **copied discipline**, not code |
| 2 | `paysync/app/Filters/TenantFilter.php` | resolves host → tenant → configures DB + cache + session + mail + logs | `application/hooks/TenantBoot.php` + `application/libraries/Tenancy/*` | **adapted** (CI3 has no filters; `pre_system` hook instead) |
| 3 | `paysync/app/Libraries/Tenancy/TenantResolver.php` | host lookup, unknown host → neutral 404 | `TenantResolver::resolve($host)` | **adapted**, same behaviour |
| 4 | `paysync/app/Libraries/Tenancy/TenantDatabase.php` | per-request credentials | computed `config/database.php` from constants | **rewritten** (CI3 re-includes the file per connection — simpler) |
| 5 | `paysync/landlord/Database/Migrations/*` | `plans`, `tenants`, `tenant_domains`, `subscriptions`, `invoices`, `provisioning_log`, audit log | `sql/landlord_schema.sql` | **ported schema**, MySQL compatible |
| 6 | `paysync/landlord/Models/*` | tenant + domain + audit models | `application/models/landlord/*` | **adapted** to CI3 query builder |
| 7 | `paysync/app/Controllers/Landlord/Tenants.php` | fleet list, detail, lifecycle actions | `application/controllers/landlord/*` | **adapted**, plus Salepoint-specific health row |
| 8 | `paysync/app/Views/landlord/*` | white table panel, dark shell, client-side search | `application/views/landlord/*` | **restyled** to Salepoint tokens (§3 below) |
| 9 | `paysync/app/Commands/TenantEnqueue.php` + `TenantWork.php` | queue → worker → state machine → `provisioning_log` | `tools/tenant_worker.php` | **ported pattern** (CI3 has no `spark`) |
| 10 | `paysync/app/Commands/TenantMigrate.php` + `LandlordMigrate.php` | two-tier migrations, refuse landlord DB | `tools/tenant_migrate.php` | **ported with the same refusal guard** |
| 11 | `paysync/app/Commands/TenantCheck.php` / `TenantFleetCheck.php` | isolation assertions across tenants | `tools/tenant_check.php` | **ported** |
| 12 | `paysync/docker-compose.yml` (worker, db-backup profile, healthchecks) | long-running worker + per-tenant dump | `docker-compose.yml` + `docker/cron/` | **adapted** (PHP 7.4, MariaDB) |
| 13 | `paysync/docs/UI-SPECIFICATION.md` §1 | one accent, semantic colours only, tabular money | Salepoint landlord + login styling | **adopted as the rule** |
| 14 | `edus/src/EventListener/TenantListener.php` | base-domain check, subdomain extraction, inactive → login | `TenantBoot` base-domain + status behaviour | **adapted** |
| 15 | `edus/templates/security/login.html.twig` | split panel: tenant brand left, form right, mobile collapses to card | `application/views/login.php` | **restyled**, restrained (no gradients/emoji) |
| 16 | `edus` landlord/tenant entity separation | two namespaces, two dashboards | landlord controllers vs existing app | **adapted** to one image/two route groups |

---

## 2. What PaySync gives us, in detail

### 2.1 The tenant boundary

PaySync chose **database-per-tenant on one MySQL server**, with:

- `tenants` (`tenant_key`, `db_name`, `status`), `tenant_domains` (hostnames),
- unknown host → **neutral 404** ("No organisation is hosted here"),
- subdomain primary **+ custom domain** support,
- tenant credentials stored in the landlord DB, encrypted.

Salepoint already behaves like "one database = one business", so this maps 1:1.
We keep the neutral 404 wording idea but with Salepoint's brand.

### 2.2 Provisioning as a state machine, not a request

Their rule: *a half-built tenant must be visible*. We copy:

- `tenants.status` ∈ `requested → provisioning → active → suspended → closed` (plus `failed`),
- `provisioning_queue` job + `provisioning_log` append-only rows,
- worker claims one job, re-runs idempotently, marks hosts live **only after**
  table verification,
- a forced-failure flag for testing (`--fail-step seed`).

### 2.3 Fleet operations

Their three commands become our four scripts (`tenant_migrate`, `tenant_check`,
`tenant_backup`, `tenant_worker`). The important copied behaviours:

- **refuse** to migrate the landlord database with tenant migrations,
- print **how many** migrations were applied per namespace, so a silent no-op is
  impossible,
- one dump per tenant, never one giant dump.

### 2.4 The isolation lesson

> "The isolation test suite is not optional… the risk that kills a multi-tenant
> product is a *silent* cross-tenant read."

We adopt this literally (stage S3 acceptance): two tenants, one browser, assert
business name, logo, first customer and last order differ on every key screen.

### 2.5 Suspension

PaySync chose **read-only**, never hide their own records, and block the action
that moves money. For Salepoint: view/report/print stay; sale, expense, payment,
PO write are refused with `402` and a clear message. One hook, not per controller.

### 2.6 What we do **not** copy from PaySync

| Not copied | Why |
|---|---|
| CI4, Composer, `spark`, Shield, Settings library | Salepoint is CI3 with no Composer in the app; adding them is a rewrite |
| PHP 8.2, MySQL 8 | current app runs on PHP 7.4/MyISAM and legacy `0000-00-00` values |
| `TenantFilter` (CI4 filters pipeline) | replaced by `pre_system` hook + computed config |
| Their payroll domain docs | irrelevant to POS |
| Per-request mail sender reconfiguration | Salepoint sends no mail today |

---

## 3. What edus gives us, in detail

### 3.1 The request listener (the "magic switcher")

`edus/src/EventListener/TenantListener.php` does, in order:

1. ignore sub-requests;
2. if host is the base domain / `www` / `localhost` → landlord, stop;
3. strip the base domain to get the subdomain;
4. look the tenant up; **404** if unknown;
5. if inactive → allow `/login`, `/assets`, profiler; redirect everything else to login;
6. close the current connection and rewrite `params['dbname']`.

Salepoint adaptation:

| edus step | Salepoint |
|---|---|
| steps 2–4 | identical logic in `TenantBoot`, plus `tenant_domains` for custom hosts |
| step 5 | `suspended` → read-only (PaySync's better answer), not redirect |
| step 6 | define `SP_TENANT_DB`; CI3's `DB.php` re-reads config on each connection |

edus uses reflection to mutate Doctrine's connection params — an accepted trick in
Symfony, unnecessary and undesirable in CI3. We never reflect; we compute the
config before the first connection.

### 3.2 The branded login

edus splits the login screen: tenant branding on the left (logo, name, three
value props), form on the right, collapsing to a single card on mobile.

We take **the structure** because it sells the tenant's own business, and reject
**the decoration**: no neon gradients, no emoji, no glass. Salepoint rules:

- left panel: tenant logo, `site_setting.site_name`, business-type line, one
  quiet accent (`#0f766e`), no marketing cards;
- right panel: email, password, language switch, "Powered by Salepoint.ng";
- mobile: the panel becomes a compact header card (the edus mobile pattern);
- the platform's own mark never replaces the tenant's name (AGENTS.md §7.6).

### 3.3 What we do **not** copy from edus

| Not copied | Why |
|---|---|
| Symfony, Doctrine, Twig, FrankenPHP | different framework entirely |
| `school_{subdomain}` naming | ours is `sp_{key}` and includes a landlord DB |
| Per-subdomain entity directories | our single schema is the tenant boundary |
| Landing-page/marketing colour treatment | violates the "one accent, colour means status" rule |

---

## 4. The one technical divergence that matters

PaySync can set `database.default.hostname` from environment because CI4 reads
env into config. CI3 cannot. Our answer is the computed `config/database.php`
(see master doc §5) — and it is **better** for this codebase because
`Constant_model` (`db_kofarguga` … `db_tumaki`, 21 methods) and
`Reports::multi_branch_*` call `$this->load->database($group, TRUE)` by name.
With computed groups, **those calls do not change at all**.

That is the whole port: one hook, one config file, one routes line, and 26,900
lines of business code stay as they are.

### 4.1 Two CI3 constraints discovered while building S2

| Constraint | Consequence |
|---|---|
| `$route['default_controller']` cannot contain a `/` | CI3's `_set_default_controller()` looks for `controllers/<empty-directory><Class>.php`, so a sub-folder default silently 404s. The console is a **root** controller (`Landlord`) that dispatches to its own methods and views. |
| The `post_controller_constructor` language hook read `$ci->session` unguarded | Any controller without a session fataled. The hook now returns early when no session exists; every existing controller still loads one, so behaviour is unchanged. |

Neither constraint changes the PaySync design — both are CI3 mechanics, not
architecture.

---

## 5. Traceability checklist (fill as stages land)

| Stage | Ported from | Verified by |
|---|---|---|
| S2 | PaySync TenantResolver/TenantFilter, edus TenantListener | two hosts, two DBs, 404 |
| S3 | PaySync §20 isolation matrix | two-tenant script |
| S4 | PaySync landlord schema + console | lifecycle + audit |
| S5 | PaySync T4 provisioning | end-to-end create + forced failure |
| S6 | PaySync compose (worker, backup, healthcheck) | clean-host compose up |
| S7 | PaySync T7 fleet commands | `--all` report, landlord refusal |
| S8 | PaySync T4 suspension | read allowed, write refused |
| S9 | PaySync T8 adoption | before/after figures |
