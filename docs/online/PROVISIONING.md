# Provisioning, migrations and billing — stages S5–S8

> The online edition could already **manage** a business (console, plans, invoices, health). This
> document covers the part that makes a business **exist**: creating its database, keeping every
> database's schema current, opening a self-service door, and making the subscription actually
> matter.

| Stage | What it does | Where |
|---|---|---|
| **S5** | Turn a queued registration into a live shop | `libraries/Tenancy/TenantProvisioner.php`, `controllers/Worker.php`, `controllers/landlord/Jobs.php` |
| **S6** | Public signup → queue → live | `controllers/Signup.php`, `views/marketing/signup*.php` |
| **S7** | Apply `sql/migrations/*.sql` to one or every business | `libraries/Tenancy/TenantSchema.php` |
| **S8** | Subscription ladder: paid → grace → read-only → resumed | `libraries/Tenancy/BillingEnforcer.php` |

---

## 1. The shape of provisioning

One business = one database. Provisioning is the only operation that can **half**-succeed, so it is
built like PaySync's `tenant:create`:

```
create_database → load_schema → migrate → seed_identity → verify → grant → domain → activate
```

- Every step writes `provisioning_log`: `started`, then `succeeded` or `failed`, with `duration_ms`
  and a human-readable detail. A half-finished shop is **visible**, never silent.
- A failure sets `tenants.status` and `tenants.status_reason`, stores `last_error` on the queue row,
  and retries with backoff (3 attempts, 10 minutes apart) before the job is marked `failed`.
- The **last** step is verification, not "no exception was thrown": the required tables must exist,
  there must be exactly one `site_setting` row, at least one outlet, and an administrator account.
- Provisioning **refuses to run on a live business** — re-seeding would replace the owner's
  credentials and outlet. A queued job for an already-live shop is closed instead.

### What a new shop gets

| Seed | Value |
|---|---|
| `site_setting` | business name, owner, phone, `business_type` (from signup), language, currency `NGN`, timezone `Africa/Lagos`, `primary_color` `#2563EB`, `setup_completed = 1` |
| `outlets` | one: `<Business> Main Shop` |
| `users` | one: the owner's name/email, **role 1** (super admin), password = the one chosen at signup (MD5, the app's legacy scheme) |
| `category` | one: `General` |
| products / customers / orders | **empty** — a real shop starts clean |
| reference data | currency symbols, payment methods, roles and permissions, timezones, purchase-order statuses (from the base dump + migrations) |

The base schema is **not** a second copy: provisioning imports `docker/initdb/02-demo.sql`, the same
file the Docker stack uses, then applies the migration history. One source, no drift.

---

## 2. Queues, retries and the two doors

`provisioning_queue` is the durable record. `status` moves `queued → processing → completed | failed`,
with `attempts`, `available_at` (backoff) and `last_error`; `payload` carries the little the queue
cannot derive from the tenant row (password hash, business type, language) and is **cleared** once
the business is live.

Both doors use the same claim rule (`TenantProvisioner::claim_next()`), and claiming is atomic
(`UPDATE … WHERE status = 'queued'`), so two workers cannot run the same job:

```bash
# Server (cron)
* * * * * cd /var/www/html && php index.php worker run 5 >> application/logs/worker.log 2>&1
0 6 * * * cd /var/www/html && php index.php worker enforce live >> application/logs/worker.log 2>&1
```

```bash
# What the operator uses from a terminal
php index.php worker run 5          # claim + provision up to 5 ready jobs
php index.php worker migrate        # apply migrations to every business
php index.php worker migrate acme   # …or one business
php index.php worker enforce dry    # show what the ladder would do
php index.php worker enforce live   # apply it
php index.php worker status         # fleet + queue summary
```

Everything above also exists in the console at **Provisioning** (`landlord/jobs`): queue table with
per-row *Provision* / *Retry*, **Run now**, **Migrate all**, **Check schemas**, **Billing dry run**,
**Apply billing**, plus the step log and a billing-watch panel. The console answers with the standard
JSON shape and writes an audit row.

---

## 3. Credentials and grants

The runtime account (`SP_DB_USER`) may only touch the databases it serves — it cannot create a
database, import a dump, or grant privileges. Provisioning therefore uses a second account:

| Variable | Development default | Production |
|---|---|---|
| `SP_PROVISION_DB_USER` | `root` | a dedicated user with `CREATE`, `INSERT`, `GRANT OPTION` on the tenant database pattern only |
| `SP_PROVISION_DB_PASS` | `MYSQL_ROOT_PASSWORD` | its own secret |

After the schema is loaded, the provisioner runs
`GRANT ALL PRIVILEGES ON \`sp_<key>\`.* TO '<runtime user>'@'%'`, which is what makes the new
business reachable. The runtime account still cannot read `sp_landlord` (table-level grants only, see
`docker/initdb/05-grants.sh`).

> **Never** widen the runtime account to `sp\_%` or `sp_landlord.*`: `sp_landlord` matches that
> pattern, and a tenant request would gain the registry.

---

## 4. Migrations (S7)

`TenantSchema::applyMigrations($db, 'sql/migrations')`:

1. ensures a `schema_migrations` table **inside that business's database**;
2. applies every `db_upgrade_*.sql` not yet recorded, in filename order;
3. runs each statement on **one** session (migration 044 uses `SET @var / PREPARE / EXECUTE`);
4. counts duplicate-object errors (`1050`, `1060`, `1061`, `1062`, `1068`, `1091`, `1826`) as
   *already applied* — a database loaded from a newer dump will always meet some;
5. stops on anything else and **records nothing** for that file.

### Rules a migration must follow

- **Additive only.** Add columns/tables; never rewrite or remove a business's data.
- **Never `DROP` or `TRUNCATE` a core table.** The runner refuses those outright
  (`TenantSchema::PROTECTED_TABLES`): `site_setting`, `users`, `outlets`, `roles`, `products`,
  `inventory`, `customers`, `customer_ledger`, `orders`, `order_payments`, `payment_method`,
  `suppliers`, `expenses`, `currency`, `timezones`. Temporary tables a migration creates for its own
  work are fine.
- **Never hard-code a business's identity** (name, phone, bank details) — that is what the incident
  below was.

### Incident — `db_upgrade_010` (2026-12-08)

Running the migration history against the dev tenants replaced `site_setting` with a row pasted from
the developer's own machine (`DROP TABLE site_setting` + `INSERT` of *AHLAN GLOBAL* with their phone
and bank account). The migration was written to bootstrap an old install, but nothing stopped it from
destroying a live one. Fixes:

1. the destructive block was **removed** from `db_upgrade_010_currency_symbol.sql` (the file only
   adds currency symbols now; the columns it carried come from 001 and 015–019);
2. the runner now **refuses** any `DROP`/`TRUNCATE` of a protected table, naming the file and
   recording nothing;
3. the dev fixtures were restored.

This is the reason migration hygiene is enforced in code rather than in a comment.

---

## 5. Billing ladder (S8)

Run daily (`worker enforce live`) or from the console. It is idempotent: a business that is already
in the right state produces no action and no audit row.

| Situation | Result |
|---|---|
| Paid period covers today | `active` |
| Period ended, inside `grace_days` (default 7) | `past_due`; `status_reason` explains it; the shop **keeps selling** |
| Grace expired | tenant `suspended` + subscription `suspended`; `TenantGate` answers `402` to writes, still `200` to reads/prints |
| A later payment covers today | tenant `active`, reason cleared, subscription `active` |
| Unpaid agreement (no dates) | grace runs from the day it was opened (`PlatformBilling` never dates an unpaid term) |
| No subscription | `tenants.trial_ends` (set to +14 days at provisioning) |

A suspended shop is **read-only, never hidden**: it can sign in, read, report and print. That is the
difference between a billing problem and a data loss.

---

## 6. Signup (S6)

`/signup` on the marketing host only (`Signup::__construct()` 404s on a business host, exactly like
`Home`). It asks for six things and nothing else: business name, shop address (suggested from the
name, editable), owner name, phone, email, business type, password.

1. Validate; reject reserved addresses (`app`, `www`, `demo`, `shop`, …) and duplicate email/key.
2. Insert the tenant (`requested`) and enqueue with the password hash in the payload — the queue is
   the durable record, written **before** anything else happens.
3. Provision **inline**, so the common case is "Your shop is ready" on the next screen; if that
   fails, the visitor gets a calm page that polls `signup/status` until the worker finishes.
4. `signup/received?key=…` shows the shop address, a copy button, next steps and an
   *Open my shop* button once live.

The homepage's primary CTA is now **Start free trial** → `/signup`; the WhatsApp link remains for
people who prefer to talk first.

---

## 7. Runbook

**Onboard a customer from the console**
1. Businesses → *Register* (or let them use `/signup`).
2. Provisioning → *Provision* (optionally set the owner password) or *Run now*.
3. Copy the shop address and the one-time password if one was generated.

**A job failed**
1. Provisioning → read the *Last error* and the step log (the failing step and its message).
2. Fix the cause (usually the database server or a missing grant).
3. *Retry*, then *Run now*. Retries keep `attempts`; three failures mark it `failed`.

**Ship a migration**
1. Add `sql/migrations/db_upgrade_0NN_*.sql` (additive only).
2. `docker compose exec app php index.php worker migrate acme` (one business first).
3. Console → *Check schemas* to confirm 0 pending everywhere, then *Migrate all*.

**A shop stopped paying**
1. Invoices → raise/settle as usual (`PlatformBilling::settle()` starts the paid period).
2. If already suspended, the next `enforce live` resumes it automatically — no manual click.

**First boot of a new install**
```bash
docker compose up -d --build
docker compose exec app php index.php worker migrate   # record the demo tenants' existing schema
docker compose exec app php index.php worker status
```

---

## 8. Known limits

- **No automatic email** on provisioning or expiry. The console and the signup page say what
  happened; notifications are a later stage (PaySync mails from its notifier).
- **One worker at a time is not enforced**: claiming is atomic, so parallel workers are safe, but a
  long job holds `processing` until it finishes (no lease timeout yet).
- **The 402 page is generic**: a suspended customer is told the account is read-only, not which
  invoice is unpaid. The console shows the exact reason.
- **Billing has no gateway**; settlement is still the operator marking an invoice paid.
