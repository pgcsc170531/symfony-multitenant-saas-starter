---
title: Symfony migration — tenancy, data, sessions and cutover
status: design; the tenancy section is implemented in P0
---

# 1. How tenancy works today (measured)

- `application/hooks/TenantBoot.php` (`pre_system`) resolves the request host, asks the registry, and
  **defines constants**: `SP_TENANT_KEY`, `SP_TENANT_DB`, `SP_TENANT_STATUS`.
- `application/config/database.php` builds every connection group from those constants, so models keep
  using the group names they always used (`default`, `db_kofarguga`, …).
- The registry lives in its own database (`SP_LANDLORD_DB`, default `sp_landlord`); the runtime MySQL user
  can read it but cannot delete from it.
- Legacy branch groups resolve to **`{tenant_db}_{suffix}`** (e.g. `sp_demo_kofarguga`) — the offline
  edition's per-branch databases, tenant-prefixed in the hosted edition.

# 2. The Symfony equivalent (no constants, one service)

```
TenantSubscriber (kernel.request, priority 100)
    host → Registry::tenantByHost(host)         // one SELECT on sp_landlord
    → TenantContext::set(tenant key, db name, status)
    → if status !== 'active' → TenantGate (read-only banner or 503)
TenantConnection (DBAL)
    → Connection::getConnection(TenantContext::dbName())
    → params (host/user/pass) come from the same env vars CI3 uses
Controller
    → injects TenantContext (never a database name)
```

Rules:

1. **No constant, no global.** The CI3 hooks exist because CI3 has no DI; Symfony does. A controller that
   asks for a database name is a review reject.
2. **One connection per request.** The factory memoises per db-name, so a report that touches two tenants
   (multi-branch, P8) gets two explicit connections rather than a swapped one.
3. **The registry is read-only for the app.** Writes (link approve, plan change, provisioning) go through
   the provisioning account, exactly as CI3's `Worker` does today (`SP_PROVISION_DB_USER`).
4. **Unknown host → the demo tenant** on the bare domain/CLI, same as CI3, so `/health` works in tests.
5. **A suspended tenant still answers** — the gate renders the read-only banner the CI3 shell shows, it
   does not 404.

# 3. Sessions and auth across the cut-over (the part that bites)

CI3 stores sessions in the `ci_sessions` table in the tenant database, in **CI3's own serialisation
format** (`session_id|s:32:"…";user_id|s:1:"1";…`), not PHP's. A Symfony `PdoSessionHandler` cannot read
it.

Two bridges, in this order:

| Stage | Bridge | Consequence |
|---|---|---|
| **During migration (P0–P6)** | `Ci3SessionBridge`: Symfony reads the `ci_sessions` row for the incoming cookie, parses CI3's format into a `SessionUser` (id, email, role, outlet, lang, sessionid), and never writes that table | Nobody is asked to sign in again; both apps see the same login |
| **After cut-over (P7+)** | Symfony owns sessions (`PdoSessionHandler` on a new table) and CI3 routes read a handoff token | One sign-out, once, at the moment we retire CI3 |

The parser is ~40 lines and has a contract test built from real rows copied out of `demo`. Writing to
`ci_sessions` from Symfony is forbidden — two session writers corrupt a login.

# 4. Schema: DBAL first, entities only for new tables

**Decision (D4):** existing tables are reached with DBAL + SQL. Reasons, all observed in this codebase:

- 200+ live installs have **drifted** schemas — during this session alone we hit six "NOT NULL with no
  default" and two wrong-type columns that CI3's loose code tolerated. A Doctrine entity that expects a
  column it cannot find fatals the whole screen; a DBAL query fails one call, and the screen can say so.
- Several tables carry legacy shapes we must keep writing (e.g. `orders.fullname` and
  `orders.current_balance` are NOT NULL with no default and are written with `''` then overwritten).

Rules:

1. `src/Repository/*` returns plain arrays/typed DTOs — never entities for legacy tables.
2. New tables (supply network, transfers, `tenant_links`) **may** be entities: they are ours, they are
   created by our migrations, and they never drift.
3. Every repository method that writes runs inside `TenantConnection::transactional()`.
4. A `SchemaGuard` helper answers `hasColumn($table,$col)` for the handful of places we already guard that
   way (customers.kind, products.wholesale_price, …) — port those guards, do not assume.
5. **Migrations stay additive and continue the existing numbering** (`sql/migrations/db_upgrade_0NN_*.sql`)
   until P4, when the Symfony migration runner takes over *the same files* (no rewrite of history).
6. A new lint (`bin/console app:schema:lint`) lists columns that are `NOT NULL` without a default and
   cross-checks every `insert` in `src/Repository` — the class of bug that cost us three failed sales this
   week becomes a build failure.

# 5. Data safety rules during the migration

- **No schema change** may be made by the Symfony app that CI3 cannot tolerate. Both apps run against the
  same tables, so a column added for Symfony must be nullable/defaulted and ignored by CI3.
- **No dual writes.** One owner per route (`config/parity.yml`).
- **No bulk data migrations** in this project. If a value must change, it changes through the app or a
   numbered `db_upgrade_*` script that both apps survive.
- Backups before every cut-over window (`mysqldump` per tenant + registry); the runbook in §6 says where.

# 6. Cut-over runbook (one route group at a time)

1. **Before the window**: `bin/console app:parity:check` green for the group; golden + print + isolation
   tests green; a backup taken.
2. Flip `config/parity.yml` for the group to `symfony`; reload the proxy map.
3. Smoke test on the demo tenant: the screen loads, one create/edit/delete works, the printed document
   matches the snapshot.
4. Watch the log for 15 minutes (`NotFound`, `500`, `PermissionDenied` unrelated to the test).
5. If anything is wrong: flip back to `ci3`. **No database rollback is needed** — both apps read the same
   data and the Symfony route wrote nothing CI3 cannot read (this is why the write contracts are ported
   literally first and refactored later).
6. Record the cut-over in `00-PLAN.md` §10 with the date and the evidence links.

Hotfix policy during migration: a bug in an **unmigrated** route is fixed in CI3 (the shops are on it); a
bug in a **migrated** route is fixed in Symfony only. Never both — that is how the two codebases start to
disagree.

# 7. Multi-branch writes

AGENTS.md §6 requires the per-branch helpers to be preserved. In the hosted edition those groups resolve
to `{tenant_db}_{suffix}`; on a normal hosted tenant that database does not exist, and the controllers that
use them (legacy multi-branch reports and POS) are effectively single-branch. The port must therefore:

- keep the helper names and the resolution rule (`{tenant_db}_{suffix}`), so an offline-style install
  behaves the same;
- never "collapse to default" silently — if the branch DB is missing, log it and behave exactly as CI3
  does today for that controller (verify per controller at port time; this is on the checklist).

**Interim by F3.4 (2026-12-13).** The multi-branch report currently opens one explicit connection per
selected branch through `Registry::connectionFor('{tenant_db}_{suffix}')`, probes it with `SELECT 1`, and
puts an unreachable branch in an `unavailable` list that the screen names. It never falls back to the
tenant database, because a branch shown with the tenant's numbers would be worse than one shown as
unavailable. The stock-at-date walk it needs lives once, in `App\Repository\StockWalk`, and takes the
connection to read from.

**Production replaces that connection with a GET API.** `docs/online/BRANCH_NETWORK.md` specifies a
branch tenant exposing `GET /api/branch/v1/report` and `GET /api/branch/v1/documents`, authenticated by a
per-link token held in the registry. **B0/B1 are built (2026-12-13):** `BranchDirectory` reads the active
group links, `ApiBranchSource` pulls the report, the branch side answers through `BranchApiController`,
and `SP_BRANCH_SOURCE=auto` switches to the API as soon as a link exists (`db` remains the dev fallback).
The F3.4 shape, the screen and `StockWalk` stay.

# 8. The landlord console

- Separate firewall, separate operator table (`landlord_users`), its own session cookie and its own host
  (`SP_LANDLORD_HOSTS`, default `app.localhost`).
- It must never open a tenant database for business data (isolation matrix, `MULTITENANT.md` §6). The
  supply-network links panel (S11) reads registry rows only: keys, names, statuses.
- Billing writes stay behind `PlatformBilling` (the single settle path); the port must not introduce a
  second way to mark an invoice paid.

# 9. Verification checklist per cut-over (same as `00-PLAN.md` §7, condensed)

- [ ] `app:parity:check` — no route owned twice, none orphaned
- [ ] Golden figures for the group on the fixture tenant
- [ ] Print snapshot (if the group prints)
- [ ] Isolation test (`tools/tenant_isolation_test.sh` equivalent in Symfony)
- [ ] 390 px / 360 px, EN/FR/AR
- [ ] Permission refusal still server-side (not just hidden in Alpine)
- [ ] Rollback flipped and re-flipped once, on the demo tenant, on purpose
