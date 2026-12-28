#!/usr/bin/env bash
#
# Salepoint — back up the registry, every tenant database and the uploaded files.
#
#   tools/backup.sh                      # one dated backup into $BACKUP_DIR
#   BACKUP_DIR=/mnt/backups tools/backup.sh
#   KEEP_DAYS=30 tools/backup.sh         # how long to keep the dated folders (14 by default)
#   DRY_RUN=1 tools/backup.sh            # say what would be dumped, write nothing
#
# What it takes (docs/online/BACKUPS.md):
#
#   sp_landlord           the registry: who exists, what they pay, their domains
#   every sp_<key>        one database per business — the shop itself
#   assets/upload         products, expenses, shop payments, purchase orders
#   assets/img/logo       each business's own logo (site_setting.site_logo)
#
# It talks to the stack the way the app does — through `docker compose exec db`,
# so it needs no mysql client on the host and no credentials on the command
# line: the database password is the one the compose stack already has
# (MYSQL_ROOT_PASSWORD, or SP_DB_USER/SP_DB_PASS).
#
# A dump that fails stops the run with a non-zero exit code and leaves the day's
# folder marked FAILED, so a cron job that mails on failure does not stay quiet.
#
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$REPO_ROOT"

BACKUP_DIR="${BACKUP_DIR:-/var/backups/salepoint}"
KEEP_DAYS="${KEEP_DAYS:-14}"
DRY_RUN="${DRY_RUN:-0}"
COMPOSE_FILE="${COMPOSE_FILE:-$REPO_ROOT/docker-compose.yml}"
DB_SERVICE="${DB_SERVICE:-db}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-${MYSQL_ROOT_PASSWORD:-salepoint_root}}"
ASSETS_DIR="${ASSETS_DIR:-$REPO_ROOT/symfony/public/assets}"
# Production keeps the uploads in named volumes inside the app container (no
# host path). When $ASSETS_DIR has no upload/img dirs, the files are streamed
# out of this service instead (docker-compose.prod.yml calls it `app`).
APP_SERVICE="${APP_SERVICE:-app}"
APP_ASSETS_DIR="${APP_ASSETS_DIR:-/app/symfony/public/assets}"

STAMP="$(date +%Y-%m-%d_%H%M%S)"
TARGET="$BACKUP_DIR/$STAMP"

compose() {
    docker compose -f "$COMPOSE_FILE" "$@"
}

# --- 1. which databases ---------------------------------------------------------
# The registry plus one per business. `sp_landlord` matches sp\_% too, but it is
# named on purpose: a stack that has no registry must not silently back up
# nothing.
databases="$(compose exec -T -e "MYSQL_PWD=$DB_PASS" "$DB_SERVICE" \
    mysql -u"$DB_USER" -N -B -e \
    "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA
      WHERE SCHEMA_NAME = 'sp_landlord' OR SCHEMA_NAME LIKE 'sp\\_%'
      ORDER BY SCHEMA_NAME;" 2>/dev/null | tr -d '\r')"

if [ -z "$databases" ]; then
    echo "No sp_landlord / sp_* database found in the $DB_SERVICE container." >&2
    echo "Is the stack up? (docker compose -f $COMPOSE_FILE ps)" >&2
    exit 1
fi

if [ "$DRY_RUN" = "1" ]; then
    echo "Would write to $TARGET"
    echo "Databases:"
    while IFS= read -r db; do
        [ -n "$db" ] || continue
        echo "  - $db"
    done <<< "$databases"
    [ -d "$ASSETS_DIR/upload" ] && echo "Files: $ASSETS_DIR/upload, $ASSETS_DIR/img/logo"
    echo "Kept for $KEEP_DAYS day(s) in $BACKUP_DIR"
    exit 0
fi

# --- 2. the run ----------------------------------------------------------------
mkdir -p "$TARGET"
failed=""
count=0

# An array, not a `while read` loop: `docker compose exec` attaches stdin and
# would otherwise swallow the rest of the list after the first database.
mapfile -t databases_arr <<< "$databases"

for db in "${databases_arr[@]}"; do
    [ -n "$db" ] || continue
    count=$((count + 1))

    if ! compose exec -T -e "MYSQL_PWD=$DB_PASS" "$DB_SERVICE" \
        mysqldump -u"$DB_USER" --single-transaction --routines --events --databases "$db" < /dev/null 2>/dev/null \
        | gzip -9 > "$TARGET/$db.sql.gz"; then
        echo "FAILED: could not dump $db" >&2
        failed="$failed $db"
    fi
done

# --- 3. the customer's files ---------------------------------------------------
# Two layouts:
#   • dev / bind-mounted: the assets are on the host under $ASSETS_DIR;
#   • production (docker-compose.prod.yml): they are named volumes inside the
#     app container, so `tar` runs there and the stream lands in the backup.
if [ -d "$ASSETS_DIR/upload" ] || [ -d "$ASSETS_DIR/img/logo" ]; then
    items=()
    [ -d "$ASSETS_DIR/upload" ] && items+=(upload)
    [ -d "$ASSETS_DIR/img/logo" ] && items+=(img/logo)

    if ! tar -czf "$TARGET/assets.tar.gz" -C "$ASSETS_DIR" "${items[@]}" 2>/dev/null; then
        echo "FAILED: could not archive $ASSETS_DIR" >&2
        failed="$failed assets"
    fi
elif ! compose exec -T "$APP_SERVICE" tar -cz -C "$APP_ASSETS_DIR" upload img/logo \
        > "$TARGET/assets.tar.gz" 2>/dev/null; then
    echo "FAILED: could not archive assets from the $APP_SERVICE container" >&2
    failed="$failed assets"
fi

# --- 4. the manifest -----------------------------------------------------------
{
    echo "Salepoint backup"
    echo "created $(date -u +%Y-%m-%dT%H:%M:%SZ)"
    echo "host $(hostname)"
    echo "databases $count"
    echo
    (cd "$TARGET" && sha256sum ./*.gz 2>/dev/null || true)
} > "$TARGET/MANIFEST.txt"

if [ -n "$failed" ]; then
    echo "FAILED$failed" >> "$TARGET/MANIFEST.txt"
    echo "Backup incomplete — see $TARGET" >&2
    exit 1
fi

# --- 5. keep the last $KEEP_DAYS days ------------------------------------------
find "$BACKUP_DIR" -maxdepth 1 -type d -name '20*' -mtime +"$KEEP_DAYS" -exec rm -rf {} + 2>/dev/null || true

size="$(du -sh "$TARGET" | cut -f1)"
echo "Backup written: $TARGET ($count database(s), $size), kept for $KEEP_DAYS day(s)"
