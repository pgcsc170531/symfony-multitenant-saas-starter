# Cutover runbook — moving a customer off CI3 onto Salepoint

**Who this is for:** the operator moving an existing CodeIgniter customer onto
the Symfony application, and the person who finally deletes CodeIgniter.

**Read with:** `symfony/config/docs/09-LEGACY-CUSTOMERS.md` (the *why*: the
adoption steps, the group rule, the retirement gate), `08-CUSTOM-DOMAINS.md` (the
domain), `03-TENANCY-DATA-CUTOVER.md` (schema policy).

The two applications read the same tables, so a cutover is not a data
transformation. It is:

1. **copy** the customer's database into `sp_<key>` (`app:tenant:adopt`);
2. the customer **trades on the new app**, on its own address;
3. the **old install** stays read-only as the rollback path, for two weeks;
4. then the archive — and, when every customer is across, **the deletion**.

All commands below are the app's own console, run where the app runs:

```
docker compose exec -T symfony php bin/console <command>
```

---

## 0. The register

Keep this table as the record of who is where. Nothing in the product knows a
customer's CI3 install exists — this file is that knowledge, and
`app:retire:check` asks you for the last column (`--legacy-customers`).

| Customer | Tenant key | HQ database | Branch databases | Plan | Domain | Rehearsal (T-2) | Switch (T-0) | Soak ends (T+14) |
|---|---|---|---|---|---|---|---|---|
| _one row per customer_ | | | | | | | | |

A **group** (a customer whose CI3 install had `db_kofarguga`, `db_duara`, … in
`application/config/database.php`) is **one row**: the head office is the tenant
they sign in to, and each branch is a tenant of its own underneath it.

---

## 1. T-7 — inventory and price

1. **List their databases.** The head office database plus every connection
   group in their `application/config/database.php`:

   ```
   SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'kyahi%';
   ```

2. **Leave the raw file where it is.** The adoption reads it — never include it;
   it builds its values from `getenv()`. Point the command at it with
   `--config=`.

3. **Dry run.** Reads both sides; writes and copies nothing:

   ```
   php bin/console app:tenant:adopt --source-db=kyahi --key=hilltop --dry-run
   php bin/console app:tenant:adopt-group --source-db=kyahi --key=hilltop \
       --config=/srv/legacy/application/config/database.php --dry-run
   ```

   The output is the **adoption report**: tables, users, products, customers,
   orders, the last 30 days' takings. That is the number the customer is shown
   and the plan they are put on.

4. **Check the plan code** (`plans` in the registry). An adopted customer is a
   paying customer: `trial_days` is 0 and the first invoice is the go-live fact
   (`09` §4).

---

## 2. T-2 — rehearsal on the new address

Adopt for real. This is the same command without `--dry-run`, and it *is* the
live copy — the customer will look at it:

```
# one database
php bin/console app:tenant:adopt --source-db=kyahi --key=hilltop \
    --plan=standard --email=owner@hilltop.ng --files-dir=/srv/legacy/assets

# a group: the head office and every branch whose database exists
php bin/console app:tenant:adopt-group --source-db=kyahi --key=hilltop \
    --config=/srv/legacy/application/config/database.php \
    --plan=standard --email=owner@hilltop.ng [--branches=db_duara,db_jibia]
```

What it does, in order (`09` §2): `preflight → copy → register → migrate → grant
→ files → verify → activate`. A copy that does not match its source is
refused before anything is activated.

Then:

1. **The customer signs in** at `https://<key>.<base domain>/` and checks the
   shop: the products, the price on the till, a customer's balance, the day's
   sales. Say what they will find: **nothing they write there is kept** — the
   switch replaces those tables (step 3).
2. **Their own domain** is attached but stays `pending` until the switch:
   `--domain=hilltop.ng` on the command above, then
   `php bin/console app:domains:verify` after the DNS record is in
   (`08-CUSTOM-DOMAINS.md` §4).
3. **The first invoice** is issued from the console for the group/head office
   (`09` §4). The old install keeps trading the whole time.

> A group pays once: the head office tenant is billed and the children follow
> its ladder (`07-GROUP-COMPANIES.md`).

---

## 3. T-0 — the switch (a 15-minute window)

The customer still had CI3 open until now, so the tenant's rows are behind.
Freeze, re-copy, prove, switch:

1. **Freeze the old install.** Make it read-only (or take it off the web) —
   from here on every sale goes on the new app.
2. **Re-copy, one tenant at a time.** A group is the head office *and* each
   branch:

   ```
   php bin/console app:tenant:resync --key=hilltop --dry-run   # what would move
   php bin/console app:tenant:resync --key=hilltop             # replace + verify
   ```

   The re-copy replaces the tenant's tables with the source's, on the columns
   the two share. It does **not** touch:

   | Kept | Why |
   |---|---|
   | `schema_migrations` | the tenant's own migration history |
   | `site_setting.site_logo` | the logo copied into the tenant's own file at adoption |
   | columns a migration added | they keep their default; CI3 never had them |
   | tables only the tenant has | migrations add tables; the source never had them |

   It refuses a tenant that was not adopted, and refuses a source database other
   than the one the tenant was adopted from — re-copying the wrong database
   would pour one shop's rows into another shop's tables.

   **A failed verify means: do not switch.** The command re-runs the adoption's
   own old-vs-new report and exits non-zero when any table or figure differs.

3. **"Nothing was kept from the rehearsal."** Anything the customer typed into
   the new app between T-2 and T-0 is gone after the re-copy. That is why the
   rehearsal is for looking, and the switch is the one day of writing.

4. **Attach the domain and switch the DNS** (`08-CUSTOM-DOMAINS.md` §7): the
   domain was attached `pending` at T-2; point the A/CNAME record at this host,
   run `app:domains:verify`, and the address serves the tenant. `<key>.<base>`
   keeps working either way.

5. **Tell the customer to sign in at their domain.** Their old CI3 password
   works — users are copied as they are (`09` §8, M-Q5). Sessions are not: they
   sign in once.

---

## 4. T+0 … T+14 — the soak

- The **old install stays exactly where it is**, read-only. Do not delete it,
  do not point anything at it: it is the rollback path.
- **Rollback** is one DNS record: point the domain back at the old host while
  the copy is still there. Suspend the tenant in the console so it stops billing
  and stops being served. The adoption is repeatable — fix the cause and resync.
- Write the switch date in the register (§0). The gate measures the soak from
  the last adoption recorded in the registry.

---

## 5. T+14 — the archive

1. **Dump the customer's CI3 databases** (head office and every branch) into the
   archive directory and keep them **90 days**:

   ```
   mkdir -p /var/backups/salepoint/ci3
   mysqldump --single-transaction --routines kyahi | gzip > /var/backups/salepoint/ci3/hilltop-kyahi-$(date +%F).sql.gz
   ```

2. **Nothing imports them.** They are a record, not a source.
3. **Check the report once more** on the live tenant (the dashboard figures
   against what the customer saw on their last CI3 day).

---

## 6. Retiring CodeIgniter for good

**Done — 2026-12-26 (F8.2).** `application/`, `system/`, the root `vendor/` and
`assets/`, `index.php`, `print_invoice.php`, the CI3 service worker and manifests,
the second-port services and the `SP_LEGACY_*` variables are gone, together with
the parity map, the legacy fallback and the CI3-only tooling. `git tag
ci3-last-tree` is the commit just before the deletion: that is the rollback.

What the gate still reads is the **record** — which customers came over, the soak
after the last cutover, and where their old databases are archived:

```
php bin/console app:retire:check \
    --legacy-customers=0 \
    --archive=/var/backups/salepoint/ci3
```

| gate | what it proves | where it comes from |
|---|---|---|
| `suites` | the F8.1 gate suites are still in the tree — golden figures, printed documents, isolation sweep, the parity spec | `symfony/tests/` |
| `customers` | no customer is left on CI3 — **you** declare it; the registry says how many came over | `--legacy-customers=` + `landlord_audit` (`tenant.adopted`) |
| `soak` | two weeks since the last adoption | `landlord_audit`, the newest `tenant.adopted` |
| `parity` | no route is owned by CI3 any more | the parity map is deleted with the tree |
| `archive` | the CI3 dumps exist and are kept | `--archive=` (must hold files) |
| `tree` | `application/`, `system/`, the CI3 entry points are gone | the repository root |
| `wiring` | the Symfony stack no longer refers to the old app | `docker-compose.yml`, `config/services.yaml`, `.env` |

Exit code 0 = every row green. **Nothing in `app:retire:check` deletes
anything**: before the deletion it answered "may this go?", now it answers "is the
record complete?". The rows it still shows open (`customers`, `soak`, `archive`)
are facts about the customers, not about the code.

After a deletion, run the suite once:

```
php vendor/bin/phpunit tests        # golden figures, printing hashes, isolation
php bin/console lint:twig templates
php bin/console lint:container
php bin/console app:i18n:check --strict
```

---

## 7. If something goes wrong

| Symptom | Do this |
|---|---|
| the preflight refuses the source | it is not a Salepoint database (missing `site_setting`, `users`, `products`, `orders`, `customers`) or the key is taken — fix, then re-run |
| the copy will not verify | nothing was activated; the tenant is left `failed`; fix the source, re-run the adoption (`--resume` behaviour: an existing copy is kept, an existing tenant row is resumed) |
| the ticket the customer's till printed is wrong after the switch | rollback (§4) is the DNS record; the old install is intact and read-only |
| a group adopted one branch and not another | `app:tenant:adopt-group` stops and names the branch; re-run it — an adopted head office and its first branches are resumed, not duplicated |
| the gate still shows rows open after the deletion | they are the record, not the code: `customers` wants `--legacy-customers=`, `soak` wants the two weeks since the last adoption, `archive` wants the dump directory |
