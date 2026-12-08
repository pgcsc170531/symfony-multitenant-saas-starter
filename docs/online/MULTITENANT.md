# Online Edition — turning this directory into a Dockerised multi-tenant Salepoint

> **Status:** proposal for agreement. **No application code changes yet.**
> Date: 2026-12-05 · Applies to: `c:\xampp\htdocs\kyahi` (the ONLINE product).
> The offline product in `c:\xampp\kyahi_dev\offline` is **not touched by this plan**.
>
> Companion documents:
> - `ONLINE_REFERENCE_PORT_MAP.md` — what was copied from PaySync and edus, line by line.
> - `ONLINE_BUSINESS_SUITE.md` — investments, balance sheet, true profit (phase 2).
> - `AGENTS.md` (§2 non-negotiables, §10 security) — still in force.

---

## 1. The ask, in one paragraph

Keep the application exactly as it behaves today for one business, but run **one
deployment for many businesses**. Each business gets its own database, its own
subdomain, its own users and its own files. A small **landlord console** creates
and bills those businesses. The whole thing ships as **Docker Compose** so it can
run on a server without XAMPP. The screen, the URLs, the business rules and the
offline edition do not change.

---

## 2. Current state — measured, not assumed

| Fact | Value | Where |
|---|---|---|
| Framework | CodeIgniter **3.1.11**, custom copy | `system/core/CodeIgniter.php:58` |
| Local PHP | **7.4.30** (XAMPP) | `C:\xampp\php\php.exe -v` |
| Controllers | **26 files, ~26,900 lines** | `application/controllers/` |
| Views | 118 files, already **Tailwind + Alpine** | `application/views/` |
| Legacy layout | `includes/header.php` is a shim → `tailwind_header.php` | `application/views/includes/` |
| Schema | 61 objects (51 tables + 10 views); **27 MyISAM**, 9 InnoDB | `docker/initdb/02-demo.sql` (generated from the live schema) |
| Transactional risk | `orders`, `order_items`, `order_payments` are **MyISAM** | same dump |
| Passwords | 32-char **MD5**, no salt | `users.password` |
| Multi-outlet today | **row-level** (`outlet_id`) in one DB — the `db_*` groups are legacy and only `Reports` still uses them | `Pos.php`, `Reports.php:2083` |
| Sessions | database driver, table `ci_sessions`, cookie `ci_session` | `config/config.php:371` |
| Cookie scope | `cookie_domain = ''` (host-only) — **must stay empty** | `config/config.php:398` |
| Session lifetime | `100000000000` seconds (effectively never) | `config/config.php:374` |
| `cookie_secure` / `httponly` | both **false** | `config/config.php:399-400` |
| `encryption_key` | **empty** | `config/config.php:318` |
| `csrf_protection` | **false** | `config/config.php:444` |
| Guard | `index.php:2-25`, `guard/`, `hooks/GuardBoot.php`, `hooks/SealGate.php`, `activate.php`, `setup/`, `tools/guard_*` | see §11 |
| Uploads | `assets/upload/{products,expenses,shop_payments}`, logos → `assets/img/` | 27 `assets/upload` references |
| E-commerce | `Shop.php` + `Shopadmin.php` (per business storefront) | `application/controllers/` |
| Languages | english 962 keys, french 850, arabic 850, spanish 308 | `application/language/` |
| PWA | `sw.js`, `manifest.json` (per-origin cache) | app root |
| Docker | **none today** | app root |

The important consequence: the app already assumes **one database = one business**
(`site_setting` has one row, `users` and `outlets` belong to that business). That
assumption is the multi-tenant boundary we need — nothing else has to move.

---

## 3. Target architecture

```mermaid
flowchart LR
    U[Browser] -->|*.salepoint.ng| P[Caddy / nginx]
    U -->|salepoint.ng, app.salepoint.ng| P
    P --> F[php-fpm app container]
    F --> T1[(sp_demo)]
    F --> T2[(sp_acme)]
    F --> T3[(sp_beta)]
    F --> L[(sp_landlord)]
    W[worker container] --> L
    W -->|create db / migrate / seed| T2
    C[backup cron] --> T1
    C --> T2
```

| Tier | Host | Database | Code |
|---|---|---|---|
| **Landlord** (platform owner) | `app.salepoint.ng` (apex may redirect) | `sp_landlord` | same image, landlord controllers only |
| **Tenant** (one business) | `acme.salepoint.ng` or a custom domain | `sp_acme` | same image, existing app |
| Unknown host | any | — | neutral 404, no information |

One image, two route groups (PaySync decision T11). No per-tenant containers.

---

## 4. Why database-per-tenant

| Option | Verdict | Reason |
|---|---|---|
| **Database per tenant** (recommended) | ✅ | Zero changes to 26,900 lines of queries. 200+ existing customer databases can be adopted as-is. Backup, restore and off-boarding are one `mysqldump`. |
| Row-level (`tenant_id` in 46 tables) | ❌ | Every one of ~200 queries would need a `WHERE tenant_id`; a single miss is a silent cross-tenant leak. That is a rewrite of the business logic AGENTS.md forbids. |
| Container per tenant (edus style) | ❌ | That is the offline product again: no fleet console, no shared billing, heavy on the server. |

**Rule:** the tenant boundary is the MySQL **database name**, never a column.

---

## 5. How a tenant is resolved in CI3 — and why this works without touching models

Verified order in `system/core/CodeIgniter.php`: the **`pre_system` hook runs
before `Config` is loaded**. That single fact is what makes this design clean:

1. `application/hooks/TenantBoot.php` (new, `pre_system`) reads the host.
2. It queries the **landlord** database with a raw `mysqli` connection (CI has no
   DB at that point) and defines constants.
3. `application/config/database.php` computes every group name from those
   constants.
4. `system/database/DB.php` **re-includes `config/database.php` on every
   `$this->load->database($group)`**, so `Constant_model`'s 21 hardcoded branch
   calls and `Reports.php` keep working untouched.

Sketch (final code to be written in stage S2):

```php
// application/hooks/TenantBoot.php  (pre_system — no CI instance available)
function salepoint_tenant_boot()
{
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    $base = getenv('SP_BASE_DOMAIN') ?: 'salepoint.local';
    $landlordHosts = array_filter(explode(',', getenv('SP_LANDLORD_HOSTS') ?: "app.$base,$base"));

    if (in_array($host, $landlordHosts, true)) {
        define('SP_IS_LANDLORD', true);
        define('SP_TENANT_KEY', '');
        define('SP_TENANT_DB', '');
        return;
    }

    $tenant = sp_landlord_lookup_host($host);     // mysqli, prepared, 60s APCu cache
    if (!$tenant || $tenant['status'] === 'closed') {
        sp_neutral_404();                          // no hint which host was expected
    }

    define('SP_IS_LANDLORD', false);
    define('SP_TENANT_KEY', $tenant['tenant_key']);
    define('SP_TENANT_DB', $tenant['db_name']);
    define('SP_TENANT_STATUS', $tenant['status']); // active | suspended | provisioning
}
```

```php
// application/config/database.php  (SaaS copy — not the per-client XAMPP file)
$host  = getenv('SP_DB_HOST') ?: 'localhost';
$user  = getenv('SP_DB_USER') ?: 'root';
$pass  = getenv('SP_DB_PASS') ?: '';
$main  = (defined('SP_TENANT_DB') && SP_TENANT_DB !== '') ? SP_TENANT_DB : (getenv('SP_DEMO_DB') ?: 'kyahi');

$groups = array(
    'default'      => '',
    'db_kofarguga' => '_kofarguga',
    'db_duara'     => '_duara',
    'db_jibia'     => '_jibia',
    'db_dutsinma'  => '_dutsinma',
    'db_uba'       => '_uba',
    'db_dandume'   => '_dandume',
    'db_tumaki'    => '_tumaki',
);

foreach ($groups as $group => $suffix) {
    $db[$group] = array(
        'dsn' => '', 'hostname' => $host, 'username' => $user, 'password' => $pass,
        'database' => $main . $suffix, 'dbdriver' => 'mysqli', 'dbprefix' => '',
        'pconnect' => false, 'db_debug' => false, 'cache_on' => false,
        'char_set' => 'utf8', 'dbcollat' => 'utf8_general_ci',
    );
}

$db['landlord'] = array(
    'dsn' => '', 'hostname' => $host, 'username' => getenv('SP_LANDLORD_DB_USER') ?: $user,
    'password' => getenv('SP_LANDLORD_DB_PASS') ?: $pass,
    'database' => getenv('SP_LANDLORD_DB') ?: 'sp_landlord',
    'dbdriver' => 'mysqli', 'dbprefix' => '', 'pconnect' => false, 'db_debug' => false,
);

$active_group = 'default';
```

**Why the `_kofarguga` suffixes are safe:** those seven helpers have **no
callers** in the current code (verified), and `Reports::_connect_branch()` already
probes with `mysqli_connect()` and reports the branch as *unavailable* when the
database does not exist. So a tenant with one outlet simply sees "unavailable"
for the legacy multi-branch report — it cannot crash the page. In stage S7 we
decide whether to hide that report for SaaS tenants (see D7).

`application/config/config.php` then becomes tenant-aware:

```php
$key = defined('SP_TENANT_KEY') ? (SP_TENANT_KEY ?: '_landlord') : '_dev';
$config['sess_cookie_name'] = 'sp_sess' . ($key === '_dev' ? '' : '_' . $key);
$config['sess_expiration']  = 43200;            // 12 h idle
$config['cookie_secure']    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
$config['cookie_httponly']  = true;             // cookie_domain STAYS ''
$config['cache_path']       = APPPATH . 'cache/' . $key . '/';
$config['log_path']         = APPPATH . 'logs/' . $key . '/';
$config['encryption_key']   = getenv('SP_ENCRYPTION_KEY') ?: '';
```

And `application/config/routes.php`:

```php
$route['default_controller'] = (defined('SP_IS_LANDLORD') && SP_IS_LANDLORD)
    ? 'landlord/dashboard' : 'auth';
```

---

## 6. Isolation matrix — what must not leak

| Resource | Mechanism | Status today |
|---|---|---|
| Business data | one database per tenant | to build (S2) |
| Sessions | `ci_sessions` lives **inside** the tenant DB; cookie name suffixed | works once DB is per tenant |
| Cookies | `cookie_domain = ''` (host-only). **Never set `.salepoint.ng`** | correct already |
| Cache | `cache_path` per tenant key | to build (S3) |
| Logs | `log_path` per tenant key | to build (S3) |
| Uploads | `assets/upload/{tenant_key}/…`; logos `assets/img/logo/{tenant_key}/` | to build (S3) — 27 call sites |
| PWA / service worker | cache is per origin already | correct |
| Mail | none today; when added, sender and log per tenant | n/a |
| Queue / worker | jobs carry `tenant_key`, worker switches DB per job | ✅ `TenantProvisioner::claim_next()` + `worker run` (S5) |
| Backups | one dump per tenant, named by key | to build (S9) |

**The isolation test is not optional** (PaySync's strongest lesson): two tenants,
same browser, one script that requests the same page on both hosts and asserts the
returned business name, customer list and logo differ. It must run in CI before a
second real tenant exists.

Suspension is **read-only**, never data-hiding (PaySync T4): the tenant can still
log in, read, report and print; POST/PUT/DELETE return JSON
`{"success":false,"message":"Subscription expired"}` with HTTP 402. Implemented by
one `post_controller_constructor` hook, not per controller.

---

## 7. Landlord console — scope

Separate login, separate users (`landlord_users` in `sp_landlord`), separate
session cookie.

| Screen | Does |
|---|---|
| Tenants | list, search, create, suspend/resume, close, open detail |
| Tenant detail | plan, period end, domains, provisioning log, health (row counts, last sale) |
| Plans | name, price, limits, feature flags |
| Invoices | generate, record bank transfer, mark paid, renew |
| Audit | append-only: who did what, when, from which IP |

Rules taken from PaySync and kept:
- **No impersonation.** Support gets read-only diagnostics; attribution is the product.
- A manual renewal creates an audit row and requires a reference.
- Changing a plan snapshots the old price; history is never rewritten.
- Database names may be shown to operators; **credentials never** in HTML or logs.

Routes live under `landlord/…` and are only reachable when
`SP_IS_LANDLORD` is true; tenant controllers refuse when it is true. Both checks
live in one base controller and one hook.

---

## 8. Provisioning

```
landlord form ──► tenants row (requested) ──► provisioning_queue (queued)
                                                   │
                        worker container ──────────┘
                        1 create_database  sp_{key}
                        2 import base schema (46 objects, no demo data)
                        3 seed: site_setting, currency, payment_method, roles,
                           first admin, Main outlet, business_profile incomplete
                        4 verify required tables + admin row
                        5 register {key}.{base_domain}
                        6 status = active
                        every step → provisioning_log (started|succeeded|failed)
```

- **Idempotent**: re-running a failed job resumes, never duplicates.
- **Visible failure**: the tenant detail page shows the failed step and the error.
- Worker is a container running `php tools/tenant_worker.php` in a loop
  (`while true; do php …; sleep 10; done`), exactly PaySync's `tenant:work` pattern.
- The first admin is created with a one-time password the operator hands over;
  `business_profile.setup_completed = 0` makes the existing wizard run on first login.

---

## 9. Tenant migrations and fleet operations

The migration history lives **inside this app** in `sql/migrations/*.sql` (copied
from the dev folder on 2026-12-05, so tenant provisioning does not depend on it).

| Command | Does |
|---|---|
| `php tools/tenant_migrate.php --tenant=acme` | applies unapplied files, records them in `tenant_migrations` |
| `php tools/tenant_migrate.php --all` | loops all active tenants, reports per tenant |
| `php tools/tenant_migrate.php --status` | shows applied batches |
| `php tools/tenant_check.php --all` | table presence, session table, admin exists, disk usage |
| `php tools/tenant_backup.php --all` | one `mysqldump` per tenant into `backups/{date}/` |

Guard copied from PaySync: the runner **refuses to run** if the target database is
`sp_landlord`, and prints a per-namespace count so "nothing to do" and "nothing
found" are different lines of output.

Base schema: export from a clean current install **after** the last upgrade, keep
`sql/base_schema.sql` under version control, and regenerate it whenever a
migration is added.

---

## 10. Subscriptions and billing

- **Invoice-first**: bank transfer is how Nigerian SMEs and ministries pay. Card
  (Paystack) is a later option, not the first.
- Plan, price and limits are **snapshotted** on the subscription.
- Grace period (default 7 days) → reminders → **suspended (read-only)** → closed
  (data retained, purged only by an audited command after a written policy period).
- Billing lives entirely in `sp_landlord`. A tenant never sees another tenant's invoice.

---

## 11. Removing the guard from the online edition (S1)

The offline copy in `kyahi_dev/offline` keeps the guard. The online copy must have
**none**. Exact changes:

| # | File / folder | Action |
|---|---|---|
| 1 | `index.php` lines 2–25 (guard + seal block) | remove the block; leave a stock CI3 `index.php` |
| 2 | `guard/` (Guard.php, Seal.php, Seal.php deps, config, keys, seal_check) | move out |
| 3 | `application/hooks/GuardBoot.php` | move out |
| 4 | `application/hooks/SealGate.php` | move out |
| 5 | `application/config/hooks.php` — the `pre_system` guard hook and the SealGate hook | remove both entries |
| 6 | `activate.php` | move out |
| 7 | `setup/` (licence wizard) | move out — replaced by provisioning |
| 8 | `tools/harden_install.*`, `verify_hardening.*`, `guard_activate.*`, `guard_disable.*`, `guard_client.php`, `seal_verify.php` | move out |
| 9 | `application/controllers/Update.php` | retire: it installs signed client packages into `C:\ProgramData\Salepoint` — meaningless in a hosted app. Remove from menus; keep the file only if a route still links to it, otherwise move out |
| 10 | `AGENTS.md` §10 items 5–6, §4 tools list | rewrite for the online edition |
| 11 | `sw.js` | **bump `CACHE`** (asset set changes) |

**Reversible by design:** stage S1 *moves* these into
`kyahi_dev/quarantine/online_guard_removed_2026-12-05/` with the same tree, so
nothing is destroyed and the change can be reviewed file by file.

Acceptance for S1:
- `grep -rn "Guard::\|Seal::\|guard/" index.php application` returns **nothing**.
- `http://localhost/kyahi/` returns 200 with no licence file present.
- Login → dashboard → POS → print still work.
- `kyahi_dev/offline` is byte-identical to before.

**Kept in the online edition:** `tools/make-icons.ps1`, `make-handout.ps1`,
`print-pdf.ps1`, `check_help.php`, `export_manual.php`, `docs/manual/**`,
`APP_BRAND`, `manifest.json`, `sw.js`.

---

## 12. Docker topology

New files (stage S6):

```
Dockerfile
docker-compose.yml
docker-compose.override.yml      # dev: bind mount, Xdebug off, errors on
.env.example                     # every SP_* variable, no secrets
docker/nginx/default.conf        # root /var/www/html, deny application/ and system/
docker/php/php.ini               # upload limits, timezone, opcache
docker/cron/Dockerfile           # optional: backup + reminders
tools/tenant_worker.php
tools/tenant_migrate.php
tools/tenant_check.php
tools/tenant_backup.php
sql/base_schema.sql
```

| Service | Image | Role |
|---|---|---|
| `web` | `nginx:alpine` | static assets + fastcgi to `app`; wildcard `server_name` |
| `app` | built from `Dockerfile` | php-fpm; the whole CI3 app |
| `worker` | same image | `php tools/tenant_worker.php` loop |
| `cron` | same image | nightly per-tenant dump, subscription reminders |
| `db` | `mariadb:10.11` | all tenant + landlord databases (see D3) |

Versions (see D2/D3):
- **PHP 7.4-fpm** to match the runtime the app is proven on. Moving to 8.1 requires
  updating CI to 3.1.13 and is a separate, tested stage — not part of tenancy.
- **MariaDB 10.11**, because the schema relies on MyISAM and legacy behaviour
  (`0000-00-00` defaults); MySQL 8 strict mode will reject rows the app still writes.
  Whichever is chosen, set `sql_mode` explicitly in compose.

Volume mounts (writable, per-install, **never** baked into the image):

```
application/cache      application/logs
assets/upload          assets/img/logo
```

Environment (names only; values live in the server's `.env`):

```
SP_ENV=production
SP_BASE_DOMAIN=salepoint.ng
SP_LANDLORD_HOSTS=salepoint.ng,app.salepoint.ng
SP_DB_HOST=db  SP_DB_USER=…  SP_DB_PASS=…
SP_LANDLORD_DB=sp_landlord  SP_LANDLORD_DB_USER=…  SP_LANDLORD_DB_PASS=…
SP_ENCRYPTION_KEY=…            # openssl rand -base64 32
```

TLS: a **wildcard** certificate for `*.salepoint.ng` (DNS-01), because HTTP-01
cannot issue wildcards. Either nginx + certbot (PaySync style) or Caddy in front
(see D4).

Backups: the `cron` service reads active tenants from `sp_landlord` and dumps each
database separately — never one giant dump, so a single tenant can be restored.

---

## 13. Adopting an existing installation (the 200+ customers)

1. Freeze writes for a short window (maintenance page).
2. `mysqldump` the client's `kyahi` database.
3. Create `sp_{key}`, import the dump **unchanged**.
4. Insert the tenant + domain rows in `sp_landlord`.
5. First login: the existing business profile wizard completes; nothing else changes.
6. Verify: product count, customer count, last order id, today's sales total,
   and one printed receipt — before and after must match exactly.

No table rename, no column rewrite, no data transformation. That is the pay-off
of database-per-tenant.

---

## 14. Security deltas for a hosted product

| Item | Today | Online target |
|---|---|---|
| CSRF | off | **on**, in one dedicated stage (token in `api_helper` + all forms) |
| Passwords | MD5 | verify MD5, then re-hash with `password_hash()` on next successful login (invisible) |
| `encryption_key` | empty | 32-byte secret from env |
| `db_debug` | `true` on branch groups | `false` everywhere |
| `cookie_secure` / `httponly` | false / false | true / true |
| Session lifetime | ~3170 years | 12 h idle |
| Uploads | public static files | images public; **payment proofs** (`shop_payments`) behind an authenticated controller |
| Login | no throttle | per-IP + per-email throttle, logged |
| Audit | partial | `login_logs` (exists) + landlord audit log |
| Secrets | in `database.php` | env only; `database.php` reads `getenv()` |

---

## 15. What this plan explicitly does NOT change

- No business rule, calculation or SQL intent.
- No controller, method, table, column or URL rename.
- No print view, barcode/label flow or manual page change.
- No change to the offline edition.
- No framework upgrade (CI3 stays CI3; PHP stays 7.4 for now).

---

## 16. Stages — each gated on your approval

| Stage | Deliverable | Acceptance evidence |
|---|---|---|
| **S0** | This document + the two companions agreed; D1–D12 answered | your sign-off |
| **S1** | Guard removed from the online edition (reversible quarantine) | ✅ **Built 2026-12-05** — app boots 200 with no licence; grep clean; offline unchanged |
| **S2** | `TenantBoot` + computed `database.php` + routes | ✅ **Built 2026-12-05** — `acme.localhost` → `sp_acme` ("Acme Stores"), `beta.localhost` → `sp_beta` ("Beta Traders"), `app.localhost` → console, unknown host → neutral 404; session rows land only in the tenant DB. See §18 |
| **S3** | Isolation: session cookie name, cache, logs, uploads, suspension hook | ✅ **Core built 2026-12-05** — `sp_sess_acme` / `sp_sess_beta` cookies, per-tenant cache+log dirs, tier route gate (console ↔ tenant 404), suspended tenant read-only (402 JSON). Upload path scoping moves to S3b. See §19 |
| **S4** | Landlord console (tenants, plans, invoices, audit) | ✅ **Built 2026-12-05**, reconciled with the PaySync reference the same day — separate operator login (`sp_sess_landlord`), tenant register / detail / suspend / resume / close, plans, renewal with price snapshot, document-style invoices settled by bank transfer (reference required), provisioning queue, read-only health probe; the audit table is INSERT+SELECT only at the grant. See §20 |
| **S5** | Provisioning queue + worker | ✅ **Built 2026-12-08** — `TenantProvisioner` runs create_database → load_schema → migrate → seed_identity → verify → grant → domain → activate, each step logged with duration; queue claim is atomic, failures retry (3 attempts, 10 min backoff) and end `failed` with `last_error`; a half-provisioned shop is visible, never silent. `php index.php worker run` + console **Provisioning**. See `PROVISIONING.md` |
| **S6** | Public signup | ✅ **Built 2026-12-08** — `/signup` on the apex host only (404 on a business host): tenant row + queue payload (password hash) written first, then provisioned inline so the visitor is live in one request; `signup/received` polls `signup/status` until the worker finishes. Reserved addresses (`app`, `www`, `demo`, …) refused. **Note:** the original S6 (Compose/TLS/backups) shipped as the dev stack in December; TLS + backups remain open |
| **S6b** | Docker Compose, TLS, backups | ✅ **Dev stack built 2026-12-05** — `Dockerfile`, `docker-compose.yml`, `docker/initdb/**`; runs at `localhost:8090`, tenants at `*.localhost:8090`, phpMyAdmin at `:8081`. **TLS + backup automation still to add** |
| **S7** | Tenant migrations + fleet commands | ✅ **Built 2026-12-08** — `TenantSchema::applyMigrations` records each file in that database's `schema_migrations`, tolerates duplicate-object errors only, and refuses `DROP`/`TRUNCATE` of protected tables (the `db_upgrade_010` incident). `worker migrate [key]` + console *Migrate all* / *Check schemas* |
| **S8** | Billing enforcement, grace, read-only suspension | ✅ **Built 2026-12-08** — `BillingEnforcer` ladder: paid → `past_due` inside `grace_days` → tenant `suspended` (402 on writes, 200 on reads) → automatic resume when a period covers today; trial fallback via `tenants.trial_ends`; console *Billing dry run* / *Apply billing*; no audit spam (a business already in the right state is left alone) |
| **S9** | Adopt the first real customer | before/after figures identical |
| **S10** | Business suite (separate doc) | agreed separately |

Each stage is one reviewable change. Nothing is batched.

---

## 17. Decisions I need from you

| # | Decision | Options | Recommendation |
|---|---|---|---|
| **D1** | Tenant address | subdomain / path / custom domain only | subdomain **+** custom domain (businesses will want their own) |
| **D2** | PHP version | 7.4 (proven) / 8.1 (needs CI 3.1.13) | 7.4 now; 8.1 as its own later stage |
| **D3** | Database server | MariaDB 10.11 / MySQL 8 | MariaDB — the schema relies on legacy permissive behaviour |
| **D4** | TLS front | nginx + certbot / Caddy | Caddy if you want zero-maintenance wildcard TLS; nginx if you want the PaySync layout |
| **D5** | Suspension | block / **read-only** / warn | read-only + grace period |
| **D6** | Billing | card / **invoice + transfer** / both | invoice first, Paystack later |
| **D7** | Legacy `multi_branch_report` | keep hidden / show with one branch / rework | hide for SaaS, keep the route for adopted multi-outlet tenants |
| **D8** | Upload URLs | prefix path `assets/upload/{key}/` / authenticated streamer | prefix for images, streamer for payment proofs |
| **D9** | Password upgrade | leave MD5 / upgrade on login | upgrade on login |
| **D10** | CSRF | now / after tenancy | after tenancy, in one dedicated stage |
| **D11** | MyISAM + `double` money | convert / leave | convert **new** tenants to InnoDB + `DECIMAL(15,2)`; offer conversion to adopted ones separately |
| **D12** | Storefront host | `acme.salepoint.ng/shop` / `shop.acme.salepoint.ng` | keep the path for v1; domain later |

---

## Appendix A — files this plan adds

```
application/hooks/TenantBoot.php
application/hooks/TenantGate.php          (suspension + landlord/tenant route guard)
application/libraries/Tenancy/TenantResolver.php
application/libraries/Tenancy/LandlordDb.php
application/libraries/Tenancy/TenantContext.php
application/libraries/Tenancy/TenantHealth.php        (S4, read-only probe)
application/core/Landlord_Controller.php              (S4, console base class)
application/controllers/Console.php                   (S4, the console door)
application/controllers/landlord/Auth.php
application/controllers/landlord/Dashboard.php
application/controllers/landlord/Tenants.php
application/controllers/landlord/Plans.php
application/controllers/landlord/Invoices.php
application/controllers/landlord/Audit.php
application/models/landlord/Landlord_user_model.php
application/models/landlord/Tenant_model.php
application/models/landlord/Plan_model.php
application/models/landlord/Subscription_model.php
application/models/landlord/Invoice_model.php
application/models/landlord/Audit_model.php
application/views/landlord/{login,dashboard}.php
application/views/landlord/layout/{header,footer}.php
application/views/landlord/{tenants,plans,invoices,audit}/*.php
sql/landlord_schema.sql                   (single source of the registry DDL)
sql/base_schema.sql
tools/tenant_worker.php
tools/tenant_migrate.php
tools/tenant_check.php
tools/tenant_backup.php
Dockerfile, docker-compose.yml, docker/, .env.example
```

Existing files edited: `index.php`, `application/config/{config,database,routes,hooks,constants}.php`,
`application/views/login.php` (tenant branding), `application/views/includes/tailwind_header.php`
(plan/billing chip), `AGENTS.md`.

---

## 18. S2 — built and verified (2026-12-05)

| Piece | Where |
|---|---|
| Tenant bootstrap (pre_system) | `application/hooks/TenantBoot.php` |
| Registry connection (raw mysqli, pre-CI) | `application/libraries/Tenancy/LandlordDb.php` |
| Host → tenant (custom domain first, then one-label subdomain) | `application/libraries/Tenancy/TenantResolver.php` |
| Demo / landlord / tenant decision + neutral 404/503 | `application/libraries/Tenancy/TenantContext.php` |
| Computed connection groups | `application/config/database.php` |
| Host-dependent default controller | `application/config/routes.php` |
| Console placeholder | `application/controllers/Landlord.php`, `application/views/landlord/dashboard.php` |
| Registry schema + dev seed | `docker/initdb/01-landlord.sql`, `04-clone-acme.sh`, `05-grants.sh` |

**Measured evidence**

1. `http://localhost/kyahi/` → 200 (demo mode, database `dbkyahi` — no change for a
   single-install developer).
2. `http://acme.localhost/kyahi/shop/login` → `<title>Acme Stores — Salepoint</title>`;
   `beta.localhost` → `Beta Traders`. Two hosts, two databases, no code branch inside
   the app.
3. `http://unknown.localhost/kyahi/` → **404**, 938-byte neutral page, no hint which
   tenant keys exist.
4. `http://app.localhost/kyahi/` → platform console placeholder, 200.
5. `http://acme.localhost/kyahi/landlord` → 404 (the console refuses a business host).
6. Session isolation: three requests before/after showed
   `sp_acme 120→121`, `sp_beta 120→120`, `dbkyahi 125→125` — a tenant request writes its
   `ci_sessions` row into that tenant's database only.
7. `php -l` clean on all nine files; `kyahi_dev/offline` untouched.

**Two CI3 facts this stage had to respect**

- `default_controller` **cannot** point into a `controllers/` sub-folder — CI3's
  `_set_default_controller()` checks `controllers/<directory><Class>.php` with an empty
  directory. The console is therefore a root `Landlord` controller; S4 adds its methods.
- The `post_controller_constructor` language hook assumed a session and fataled on any
  controller that does not load one. It now returns early instead (no behaviour change
  for existing controllers, which all load a session).

---

## 19. S3 — isolation, and the Docker dev stack (2026-12-05)

### 19.1 Isolation built

| Isolation | Mechanism | Evidence |
|---|---|---|
| Session cookie | `sp_sess_{key}` set at `pre_system` (config.php is evaluated too early) | `Set-Cookie: sp_sess_acme`, `sp_sess_beta`; demo keeps `ci_session` |
| Session rows | `ci_sessions` lives in the tenant database | `sp_acme 120→121`, others unchanged |
| Cache | `application/cache/t_{key}/` | directory created per tenant |
| Logs | `application/logs/t_{key}/` | directory created per tenant |
| Session lifetime | 12 h idle (was effectively infinite) | cookie `Max-Age=43200` |
| Cookie flags | `HttpOnly`, `Secure` when HTTPS | headers |
| Tier separation | `TenantGate` hook: console host cannot open business controllers and vice versa | `app/dashboard` → 404, `acme/landlord` → 404 |
| Suspension | read-only: GET allowed, writes refused with HTTP 402 and the §3.3 JSON shape | POST on suspended beta → `{"success":false,…}` 402 |

Why the cookie/paths are applied in the hook, not in `config.php`: CI's `Hooks`
constructor loads Config **before** `pre_system`, so constants do not exist when
`config.php` runs. `TenantBoot` therefore calls `$CFG->set_item()` on the already
loaded instance. Database groups do not need this — `DB.php` re-includes
`database.php` lazily.

**Deferred: upload path scoping (S3b).** Product/expense logos and payment proofs
still share `assets/upload/products/…` across tenants, and filenames derive from
product codes, which can collide between businesses. This needs a helper used by
~27 call sites (controllers + views + `image_lib` resize paths) and its own upload
test, so it is a separate change rather than a silent rename here.

### 19.2 Docker dev stack (this directory)

| File | Purpose |
|---|---|
| `Dockerfile` | `php:7.4-fpm` + mysqli, gd, zip, mbstring, opcache; `clear_env=no` so `getenv('SP_*')` works |
| `docker-compose.yml` | `web` (nginx), `app` (php-fpm), `db` (MariaDB 10.11), `phpmyadmin` |
| `docker/nginx/default.conf` | document root = app root; denies `application/`, `system/`, `docker/`, `sql/`, `tools/` |
| `docker/php/php.ini` | timezone, upload limits, opcache |
| `docker/initdb/01-landlord.sql` | `sp_landlord` + tenants `demo`/`acme` |
| `docker/initdb/02-demo.sql` | sanitised schema + reference data for `sp_demo` (no client data) |
| `docker/initdb/03-sanitise.sql` | demo settings, one admin, one shop, one product |
| `docker/initdb/04-clone-acme.sh` | clones `sp_demo` → `sp_acme` to prove the switch |
| `docker/initdb/05-grants.sh` | app user privileges on both tenants + registry |

Run:

```
docker compose up -d --build
# http://localhost:8090        demo (sp_demo)
# http://acme.localhost:8090   second business (sp_acme)
# http://app.localhost:8090    console placeholder
# http://localhost:8081        phpMyAdmin
```

Port 8090 is used because 8080 is already taken by an older local project; change
`APP_PORT` in `.env` if needed.

Demo login: `admin@salepoint.local` / `admin123` (development only; the seed is
regenerated whenever the schema changes).

Reset the databases: `docker compose down -v && docker compose up -d --build`.

### 19.3 Where the project lives

The ONLINE project's working home is the **WSL filesystem**:

```
/home/ibrahim/projects/salepoint        <- edit here, run Docker here
```

`c:\xampp\htdocs\kyahi` remains only as the XAMPP-era snapshot. Two copies of a
live application drift within a day, so all further work happens in WSL; the
Windows folder should not be edited.

Docker Desktop's WSL integration keeps the published ports on Windows' localhost,
so `http://localhost:8090` and `http://acme.localhost:8090` work from the browser
exactly as before.

Checks:

```
cd /home/ibrahim/projects/salepoint
./tools/tenant_isolation_test.sh --suspension
```

Open in VS Code: **File → Open Folder →** `\\wsl$\Ubuntu\home\ibrahim\projects\salepoint`
(or `code --folder-uri vscode-remote://wsl+Ubuntu/home/ibrahim/projects/salepoint`).

---

## 20. S4 — the landlord console (2026-12-05)

### 20.1 Screens

| Route | Does |
|---|---|
| `/landlord/login` · `/landlord/logout` | operator sign-in against `landlord_users`; every attempt is audited |
| `/landlord/dashboard` | active businesses, monthly run rate, outstanding, collected this month, expiring periods, recent activity |
| `/landlord/tenants` | search by name/key/database/host, filter by status, register a business |
| `/landlord/tenant/{id}` | plan and period, subscription history, read-only health probe, contact details, hostnames, invoices, audit trail |
| `/landlord/plans` | plan catalogue (price, limits, features, active/hidden) |
| `/landlord/invoices` | every invoice, filters, pay and void |
| `/landlord/audit` | append-only trail with filters and paging |

Mutations answer the §3.3 JSON shape and are audited:
`tenants/create`, `tenants/update`, `tenants/suspend`, `tenants/resume`,
`tenants/close`, `tenants/add_domain`, `plans/save`, `invoices/generate`,
`invoices/renew`, `invoices/mark_paid`, `invoices/void`.

Dev sign-in: **http://app.localhost:8090** → `admin@salepoint.local` / `admin123`
(seeded by `docker/initdb/01-landlord.sql`; development only).

### 20.2 Data

`sql/landlord_schema.sql` is the **single source** of the registry DDL — Docker
mounts it as `00-landlord-schema.sql`, so a fresh volume and an existing install
apply the same statements (all idempotent).

| Table | Holds |
|---|---|
| `tenants` | the business + contact columns added in S4 (`contact_name/email/phone`, `notes`) |
| `tenant_domains`, `platform_hosts` | host routing (S2) |
| `landlord_users` | console operators, `password_hash()` — never a tenant user |
| `plans` | catalogue: prices, limits, features, currency, active flag |
| `subscriptions` | one row per **sold period**, with the plan name and price snapshot; `status` is the **commercial** state (`trialing/active/past_due/suspended/closed`), separate from `tenants.status`; an unpaid period has **no dates** |
| `invoices` | `INV-YYYY-NNNNN`, `subtotal + vat = total` stored (a document, not a view), the period the payment buys, `issued → paid` (reference required) or `void`; never deleted |
| `landlord_audit` | append-only operator trail (actor, action, target, detail, IP, user agent) |
| `provisioning_queue` | one claimable job per attempt: `queued → processing → completed/failed`, with `attempts` and `last_error` |
| `provisioning_log` | step timeline written by the S5 worker: `started → succeeded/failed`, with actor, message and duration |

Registry grants are **per table** (`docker/initdb/05-grants.sh`):
`landlord_audit` is granted `SELECT, INSERT` only, so a bug or a careless
operator cannot rewrite history. Verified: `UPDATE`/`DELETE` on that table are
refused with `ERROR 1142`.

### 20.3 Decisions worth knowing

1. **The console door is called `Console`, not `Landlord`.** CI3 resolves
   `controllers/Landlord.php` *before* it considers a `controllers/landlord/`
   directory, so a root `Landlord` controller silently shadows every screen
   (`/landlord/tenants` became `Landlord::tenants` → 404). Renaming the entry
   controller fixed it; `TenantGate` accepts `console` **and** the `landlord/`
   directory, and refuses both on a business host.
2. **Landlord sessions live on disk.** `TenantBoot` gives the console
   `sp_sess_landlord`, `cache/t_landlord/` and `logs/t_landlord/`, and switches it
   to the `files` session driver with `cache/t_landlord/sessions/`. The database
   driver would have written console session rows into a *business* database.
3. **Money is never a float in new tables** — `DECIMAL(15,2)` everywhere (rule P5),
   formatted in the views with `SP_PLATFORM_CURRENCY` (`application/config/constants.php`).
4. **Renewal prices are snapshots.** Selling a period inserts a `subscriptions`
   row with the plan's price at that moment and then its invoice; editing a plan
   never changes what an existing period cost.
5. **An unpaid period has no dates.** The new agreement opens `past_due` with
   `period_start/end = NULL`; its invoice states the term the payment will buy,
   and settling the invoice copies that onto the subscription, starting at the
   later of the payment day and the day after the previous term ends. A term
   dated from an unpaid invoice would sell the customer less than they bought
   (resolution copied from PaySync's `OrganisationBilling::assignPlan()` and
   `Settlement::extendPeriod()`).
6. **An invoice is a document.** `subtotal`, `vat`, `total` and the period it
   pays are stored at issue time (all `DECIMAL(15,2)`); a later VAT rate must not
   rewrite an invoice that was already sent. `issued | paid | void` is the only
   stored state — "overdue" is derived from `due_date` in the view.
7. **Settlement happens in one place.** `PlatformBilling::settle()` marks the
   invoice paid AND starts the paid term, so a future gateway callback (S8) cannot
   collect the money and forget the term.
8. **Registration really queues.** Registering a business writes a
   `provisioning_queue` row before answering, so the console sentence "queued for
   provisioning" is true; the S5 worker claims that row.
9. **No impersonation, no delete.** A tenant is suspended/closed, an invoice is
   voided, an operator is audited. The console never opens a business app screen.
10. **English only, deliberately.** The console is used by Salepoint's operators,
    not by subscribers; the three-language rule applies to the business app.
11. **The health probe is read-only and short-lived.** `TenantHealth` opens its own
    `mysqli` connection to `sp_{key}`, reads four numbers and closes it. Failures
    are reported by MySQL **error number with no credentials**; a missing database
    is a normal pre-S5 state, not an error page.

### 20.4 Measured evidence (Docker dev stack)

```
POST /landlord/login          → {"success":true,…}  Set-Cookie: sp_sess_landlord
GET  /landlord/dashboard      → 200 (cards: active, MRR, outstanding, collected)
POST /landlord/tenants/create → tenant row status=requested AND provisioning_queue job #1 (audited)
POST /landlord/tenants/suspend / resume
                              → acme GET / = 200, POST /dashboard = 402, after resume = 200
POST /landlord/invoices/renew → agreement past_due, period_start/end NULL;
                                invoice issued for 2027-01-04 → 2027-02-02 (the term it buys)
POST /landlord/invoices/mark_paid without reference → refused
                              with reference → invoice paid, agreement active,
                              2027-01-04 → 2027-02-02 (stacks after the paid term)
GET  /landlord/tenant/2       → health: 1 product / 0 customers / 0 orders; paid-through line
POST /landlord/tenants/add_domain → duplicate host refused, new host stored
console host → /dashboard     → 404      business host → /landlord/tenants → 404
UPDATE/DELETE sp_landlord.landlord_audit as the app user → ERROR 1142 (denied)
console session rows in sp_demo.ci_sessions             → 0 (files in cache/t_landlord/sessions)
./tools/tenant_isolation_test.sh --suspension           → 19 checks, 0 failed
docker compose down -v && up -d --build (cold boot)      → schema, seed and grants applied cleanly
```

### 20.5 Deliberately not in S4

- **Provisioning itself** — registering a business writes the registry row
  (`requested`) **and a `provisioning_queue` job**, but creating `sp_{key}`,
  importing the base schema and seeding the first admin is **S5**. The detail
  page already renders the queue state and the step timeline so a half-finished
  job can never be invisible.
- **Billing enforcement** — marking an invoice paid starts the paid term and
  activates a waiting business, but it does not undo an explicit suspension;
  expiry, grace and reminders are **S8**.
- **Per-tenant MySQL users** — v1 still shares one server account (decision D3).
- **TLS/custom-domain setup** — a hostname can be attached here; DNS and
  certificates are deployment work.

### 20.6 Resetting the dev registry

```
docker compose down -v && docker compose up -d --build
```

First boot then runs `00-landlord-schema.sql` (from `sql/landlord_schema.sql`),
`01-landlord.sql` (dev seed) and `05-grants.sh` (per-table registry grants).

### 20.7 Reference implementation — PaySync

**Standing rule: when this project hits a tenancy, provisioning, billing or
queue problem, read how PaySync solved it before inventing an answer.** Its
source is at `/home/ibrahim/projects/paysync` (Windows-era copies may exist under
`C:\xampp\paysync`). The relevant material:

| PaySync path | What it answers |
|---|---|
| `docs/MULTI-TENANCY.md` | isolation matrix, CI4 traps, the per-tenant connection rule |
| `docs/LANDLORD-CONTROL-PLANE.md` | console rules: no impersonation, audit content, renewal semantics |
| `docs/LANDLORD-PRICING-AND-BILLING.md` | invoice-first billing, claims vs records |
| `landlord/Billing/OrganisationBilling.php` | assign plan → unpaid agreement + invoice |
| `landlord/Billing/Settlement.php` | the ONE settle path (invoice + period + activation) |
| `app/Commands/TenantCreate.php` | step-logged, retryable provisioning (`--fail-step`) |
| `app/Commands/TenantWork.php`, `TenantEnqueue.php` | claim/queue worker shape |
| `app/Commands/Concerns/TenantConsole.php` | verify a database switch by asking the connection, not the config |
| `landlord/Database/Migrations/*` | registry schema conventions (money, snapshots, statuses) |

Copied into S4 on 2026-12-05: the unpaid-period rule, stored invoice totals +
period, commercial subscription states, `PlatformBilling` as the single settle
path, the provisioning queue + step log columns, and the audit `user_agent`.
Not copied (deliberately): CI4-specific mechanics, per-tenant DB credentials,
self-service sign-up and gateway payments — those belong to later stages.

**Checked again on 2026-12-08** for the inter-tenant trade proposal
(`docs/online/INTER_TENANT_TRADE.md` — a superior tenant selling to the tenants
it supplies, stock transfers between two tenants of one owner, and re-pointing a
sale to a different customer). PaySync has **no** equivalent: it is a payroll
product, and its multi-tenancy material answers isolation, provisioning and
billing, not goods moving between two tenants of the same owner. So that design
is new ground. What *is* borrowed is the shape of a background job:
`app/Commands/TenantWork.php` / `TenantEnqueue.php` (claim a row → do the work →
append a step to a log → retry with a recorded reason) becomes the
`supply_outbox` + `php index.php worker supply` pair. The isolation rules in §6
are unchanged by it: a request still resolves exactly one tenant, and only the
worker — running as the provisioning account — ever opens a second tenant's
database.
