#!/usr/bin/env bash
# =============================================================================
# Salepoint — deploy one image to the Oracle box (runs ON the box).
#
#   tools/prod-deploy.sh <image>
#
# Called by .github/workflows/deploy.yml after it has synced the stack files
# into /srv/salepoint. What it does, in order:
#
#   1. pull the stack's images; keep the deployed tag in .env.prod's APP_IMAGE
#      line so cron jobs and manual `docker compose` calls see the same image
#   2. bring the database up first, and refuse to continue on a box whose
#      database accounts do not exist yet (tools/prod-bootstrap.sh, once)
#   3. lift sql/ out of the image (the box has no git) and bring the REGISTRY
#      up to date — before the app container starts, because the runtime
#      account's table-level grants name every table and the app cannot serve
#      a request without them. DEPLOY_SQL_ONLY=1 stops after this step, which
#      is what the bootstrap uses: schema, then grants, then a real deploy
#   4. bring the whole stack up and WAIT for its healthchecks
#   5. re-apply the registry DDL (idempotent: every table is CREATE ... IF NOT
#      EXISTS) and apply every landlord migration the registry has not seen
#      yet — tracked in sp_landlord.landlord_migrations, because several of
#      those files are NOT re-runnable (plain ADD COLUMN / ADD KEY)
#   6. apply pending tenant migrations — app:tenant:migrate, tracked per
#      business in its own schema_migrations; additive; refuses destructive
#      files (TenantSchema::PROTECTED_TABLES)
#   7. rebuild the Symfony cache as www-data
#   8. prune dangling images — the boot disk is small (Edu ran out of space
#      2026-11-08)
#
# Never touches: .env.prod (except the APP_IMAGE line), certs/, the volumes.
# =============================================================================
set -euo pipefail

IMAGE="${1:?usage: prod-deploy.sh <image>}"
cd "$(dirname "${BASH_SOURCE[0]}")/.."

if [ ! -f .env.prod ]; then
    echo "missing .env.prod in $(pwd) — see docs/online/DEPLOYMENT.md §6" >&2
    exit 1
fi

set -a
# shellcheck disable=SC1091
. ./.env.prod
set +a

COMPOSE=(docker compose --env-file .env.prod -f docker-compose.prod.yml)
export APP_IMAGE="$IMAGE"

db() { "${COMPOSE[@]}" exec -T -e MYSQL_PWD="$MYSQL_ROOT_PASSWORD" db mysql -uroot "$@"; }

echo "== Salepoint deploy: $IMAGE"

# --- 1. images ---------------------------------------------------------------
"${COMPOSE[@]}" pull

# --- 2. database first; refuse an unbootstrapped box --------------------------
"${COMPOSE[@]}" up -d --wait db

runtime_accounts="$(db -N -B -e \
    "SELECT COUNT(*) FROM mysql.user WHERE User='${SP_DB_USER}'" | tr -d '\r')"

if [ "$runtime_accounts" = "0" ]; then
    echo "" >&2
    echo "The runtime database account '${SP_DB_USER}' does not exist yet." >&2
    echo "Run the one-time bootstrap first, on this box:" >&2
    echo "    bash tools/prod-bootstrap.sh '${IMAGE}'" >&2
    echo "" >&2
    exit 1
fi

# --- 3. the SQL the image carries (before the app starts) --------------------
mkdir -p sql
docker run --rm --user "$(id -u):$(id -g)" --entrypoint sh \
    -v "$PWD/sql:/out" "$IMAGE" -c 'cp -a /app/sql/. /out/'

# landlord_schema.sql carries its own CREATE DATABASE IF NOT EXISTS, so it is read
# without a database name on the command line — naming one fails with 1049 on a
# box that has never had a registry.
db < sql/landlord_schema.sql

db sp_landlord -e "CREATE TABLE IF NOT EXISTS landlord_migrations (
  name VARCHAR(190) NOT NULL,
  applied_at DATETIME NOT NULL,
  PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;"

applied="$(db -N -B sp_landlord -e 'SELECT name FROM landlord_migrations' | tr -d '\r')"

for f in sql/landlord_migrations/landlord_*.sql; do
    name="$(basename "$f")"
    if printf '%s\n' "$applied" | grep -Fqx "$name"; then
        continue
    fi
    echo "-- applying landlord migration $name"
    db sp_landlord < "$f"
    db sp_landlord -e "INSERT INTO landlord_migrations (name, applied_at) VALUES ('$name', NOW())"
done

if [ "${DEPLOY_SQL_ONLY:-0}" = "1" ]; then
    echo "-- DEPLOY_SQL_ONLY: registry schema and migrations are up to date"
    exit 0
fi

# --- 4. the stack ------------------------------------------------------------
"${COMPOSE[@]}" up -d --remove-orphans --wait

# --- 5. tenant migrations -----------------------------------------------------
tenants="$(db -N -B sp_landlord -e 'SELECT COUNT(*) FROM tenants' | tr -d '\r')"

if [ "$tenants" = "0" ]; then
    echo "-- no businesses yet — tenant migrations skipped"
else
    "${COMPOSE[@]}" exec -T -u www-data app php bin/console app:tenant:migrate
fi

# --- 7. cache -----------------------------------------------------------------
"${COMPOSE[@]}" exec -T -u www-data app php bin/console cache:clear

# --- 8. prune + the deployed tag at rest --------------------------------------
# The APP_IMAGE line keeps cron's `docker compose` calls (and the backup
# script) working with the same image the deploy just ran.
if grep -q '^APP_IMAGE=' .env.prod; then
    sed -i "s|^APP_IMAGE=.*|APP_IMAGE=${IMAGE}|" .env.prod
else
    printf '\n# written by tools/prod-deploy.sh — the image last deployed\nAPP_IMAGE=%s\n' "$IMAGE" >> .env.prod
fi

docker image prune -f >/dev/null 2>&1 || true
docker system df 2>/dev/null | head -5 || true

echo "== deployed: $IMAGE"
