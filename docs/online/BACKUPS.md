# Backups

**One command backs up everything the hosted edition owns:**

```
tools/backup.sh                                   # into /var/backups/salepoint
BACKUP_DIR=/mnt/backups tools/backup.sh
KEEP_DAYS=30 tools/backup.sh                      # keep the dated folders longer than 14 days
DRY_RUN=1 tools/backup.sh                         # list what it would dump; write nothing
```

## What it takes

| What | Why |
|---|---|
| `sp_landlord` | the registry: who exists, what they pay, their domains, the audit trail |
| every `sp_<key>` | one database per business — the shop itself (registry + every tenant, discovered from `information_schema`, never a hard-coded list) |
| `public/assets/upload/` | products, expenses, shop payments, purchase orders |
| `public/assets/img/logo/` | each business's own logo (`site_setting.site_logo`) |

Each database is dumped with `mysqldump --single-transaction --routines --events`
(a consistent snapshot that does not lock the till) and gzipped; the files are
one `assets.tar.gz`; `MANIFEST.txt` carries the date, the host, the database
count and a **sha256 of every file**, so a restore can prove the set is whole.

The script talks to the stack the way the app does — `docker compose exec db` —
so it needs no mysql client on the host and no password on the command line: it
reuses `MYSQL_ROOT_PASSWORD` (or `DB_USER`/`DB_PASS`) from the compose stack.
`COMPOSE_FILE` points it at another stack file.

## Cron

One nightly run, and the operator is told when it fails:

```cron
30 1 * * *  cd /srv/salepoint && BACKUP_DIR=/mnt/backups tools/backup.sh >> /var/log/salepoint-backup.log 2>&1 || echo "Salepoint backup FAILED — see /var/log/salepoint-backup.log" | mail -s "Salepoint backup failed" ops@salepoint.ng
```

A dump that fails marks the day's folder `FAILED …` in its manifest and makes the
script exit non-zero — a cron job that only stays quiet on success is a backup
that silently stops one night.

## Restoring

1. **One business** (the common case — a customer deleted something):
   `gunzip -c <stamp>/sp_<key>.sql.gz | mysql -u… -p` restores that tenant's
   own database. Nothing else in the stack is touched; the tenant is served again
   on its own host.
2. **Everything**: `sp_landlord` first (the registry the app resolves hosts
   from), then every `sp_*` database, then untar `assets.tar.gz` back into
   `symfony/public/assets/` — or, on the production stack where the uploads
   are named volumes inside the app container:
   `docker compose --env-file .env.prod -f docker-compose.prod.yml exec -T app tar -xz -C /app/symfony/public/assets < assets.tar.gz`.
3. **A single table or row** out of a dump without restoring:
   `gzip -dc <stamp>/sp_<key>.sql.gz | sed -n '/INSERT INTO `customers`/p'`
   (the dumps are plain SQL; `--databases` means they also carry `CREATE DATABASE`
   and `USE`, so restoring one into a scratch database is safe).

## What is *not* in a backup

- **Sessions** — they live in the database but nobody misses them; every user
  signs in again.
- **The CI3 tree** — during a cutover its database is archived separately
  (`docs/online/CUTOVER-RUNBOOK.md` §5), 90 days, and is never imported by
  anything.
- **Uploaded files of a tenant that was never adopted** — those are still in the
  customer's own CI3 install until `app:tenant:adopt` copies them
  (`--files-dir`).
