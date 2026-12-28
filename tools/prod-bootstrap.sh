#!/usr/bin/env bash
# =============================================================================
# Salepoint — one-time production bootstrap (runs ON the Oracle box).
#
#   bash /srv/salepoint/tools/prod-bootstrap.sh 'ghcr.io/pgcsc170531/saas-platform:<sha>'
#
#   optional environment:
#     SEED_DEMO=1          also create the demo business at demo.<base>
#     OPERATOR_EMAIL=…     the first console owner (prompted when unset)
#     OPERATOR_NAME=…      their display name
#     OPERATOR_PASSWORD=…  their password (prompted when unset)
#
# What the dev stack's docker/initdb does on a laptop — WITHOUT the dev seed
# (sql/landlord_schema.sql ships no accounts; docker/initdb/01-landlord.sql
# carries known dev credentials and must never run in production):
#
#   1. the runtime account (SP_DB_USER) and the provisioning account
#      (SP_PROVISION_DB_USER): users + grants
#   2. the registry schema + landlord migrations, SQL only (prod-deploy.sh with
#      DEPLOY_SQL_ONLY=1): the tables have to exist before step 3
#   3. the runtime account's TABLE-LEVEL grants on sp_landlord — the same
#      script development uses (docker/initdb/05-grants.sh), so they cannot
#      drift apart
#   4. the full deploy — app up (healthy now that the grants exist), tenant
#      migrations, cache — by calling tools/prod-deploy.sh again (one code
#      path, and step 2/3 are no-ops the second time)
#   5. the first console owner (role `owner`)
#   6. with SEED_DEMO=1: the demo business (tenants row, demo.<base> domain
#      row, provisioning) — the homepage links it and the deploy's smoke test
#      reads it
#
# Safe to run again: users are IF NOT EXISTS, the operator upserts, the schema
# and migrations are tracked, the demo tenant is only created once.
# =============================================================================
set -euo pipefail

IMAGE="${1:-${APP_IMAGE:-}}"
cd "$(dirname "${BASH_SOURCE[0]}")/.."

if [ ! -f .env.prod ]; then
    echo "missing .env.prod in $(pwd) — copy .env.prod.example and fill it in" >&2
    exit 1
fi

set -a
# shellcheck disable=SC1091
. ./.env.prod
set +a

if [ -z "${IMAGE}" ]; then
    echo "usage: prod-bootstrap.sh <image>   (e.g. ghcr.io/pgcsc170531/saas-platform:<sha>)" >&2
    exit 1
fi

export APP_IMAGE="$IMAGE"
COMPOSE=(docker compose --env-file .env.prod -f docker-compose.prod.yml)

db() { "${COMPOSE[@]}" exec -T -e MYSQL_PWD="$MYSQL_ROOT_PASSWORD" db mysql -uroot "$@"; }

echo "== bootstrap: pulling $IMAGE"
"${COMPOSE[@]}" pull
"${COMPOSE[@]}" up -d --wait db

# --- 1. database accounts ------------------------------------------------------
echo "== accounts"
db -e "CREATE USER IF NOT EXISTS '${SP_DB_USER}'@'%' IDENTIFIED BY '${SP_DB_PASS}';"
db -e "CREATE USER IF NOT EXISTS '${SP_PROVISION_DB_USER}'@'%' IDENTIFIED BY '${SP_PROVISION_DB_PASS}';"

# The provisioning account creates business databases, loads the base schema,
# runs their migrations and grants the runtime account on each new one.
#
# The pattern is written `sp_%`, NOT the escaped `sp\_%`: MariaDB only lets a
# grantor delegate privileges through a database entry it treats as a wildcard,
# and the escaped form is stored literally — TenantSchema::grantTo() then dies
# with 1044 Access denied for user 'salepoint_provision' to database 'sp_demo'.
# (Measured on the box 2026-12-28: escaped → 1044, unescaped → granted.)
#
# Consequence, and why this password lives only in the app env and is used only
# by console commands / the worker (docs/online/DEPLOYMENT.md §5): `sp_%` also
# matches sp_landlord. The RUNTIME account never gets a wildcard — it keeps the
# table-level grants of docker/initdb/05-grants.sh.
db -e "GRANT ALL PRIVILEGES ON \`sp_%\`.* TO '${SP_PROVISION_DB_USER}'@'%' WITH GRANT OPTION;"
db -e "FLUSH PRIVILEGES;"

# --- 2. the registry schema FIRST — the grants below name every table ------ 
# DEPLOY_SQL_ONLY=1 lifts sql/ out of the image and applies landlord_schema.sql
# plus the landlord migrations without starting the app: the runtime account's
# table grants (step 3) fail with 1146 on any table that does not exist yet,
# and the app itself cannot answer a request until those grants are in place.
echo "== registry schema and migrations (SQL only)"
DEPLOY_SQL_ONLY=1 bash tools/prod-deploy.sh "$IMAGE"

# --- 3. the runtime account's table-level grants on the registry -------------- 
echo "== registry grants (docker/initdb/05-grants.sh)"
"${COMPOSE[@]}" exec -T -e MYSQL_USER="$SP_DB_USER" db bash -s < docker/initdb/05-grants.sh

# --- 4. the full deploy (app up, tenant migrations, cache) --------------------
echo "== deploy"
bash tools/prod-deploy.sh "$IMAGE"

# --- 5. the first console owner -------------------------------------------------
operators="$(db -N -B sp_landlord -e 'SELECT COUNT(*) FROM landlord_users' | tr -d '\r')"

if [ "$operators" != "0" ]; then
    echo "== console operator: $operators account(s) exist — nothing to do"
else
    email="${OPERATOR_EMAIL:-}"
    name="${OPERATOR_NAME:-Owner}"
    password="${OPERATOR_PASSWORD:-}"

    if [ -z "$email" ]; then
        read -r -p "Console owner e-mail: " email
    fi
    if [ -z "$password" ]; then
        read -r -s -p "Console owner password: " password
        echo
    fi

    # The hash is produced by the same PHP the app runs on.
    hash="$("${COMPOSE[@]}" exec -T app php -r 'echo password_hash($argv[1], PASSWORD_BCRYPT), PHP_EOL;' -- "$password" | tr -d '\r')"

    escaped_name="$(printf '%s' "$name" | sed "s/'/''/g")"
    escaped_email="$(printf '%s' "$email" | tr 'A-Z' 'a-z' | sed "s/'/''/g")"

    db sp_landlord -e "INSERT INTO landlord_users (fullname, email, password_hash, role, status, created_datetime)
        VALUES ('${escaped_name}', '${escaped_email}', '${hash}', 'owner', 1, NOW())
        ON DUPLICATE KEY UPDATE fullname = VALUES(fullname), password_hash = VALUES(password_hash),
                                role = 'owner', status = 1;"

    echo "== console owner created: ${escaped_email} — https://app.${SP_BASE_DOMAIN}/landlord/login"
fi

# --- 6. the demo business (optional) ---------------------------------------------
if [ "${SEED_DEMO:-0}" = "1" ]; then
    existing="$(db -N -B sp_landlord -e "SELECT id FROM tenants WHERE tenant_key='demo'" | tr -d '\r')"

    if [ -z "$existing" ]; then
        echo "== seeding the demo business (demo.${SP_BASE_DOMAIN})"
        db sp_landlord -e "INSERT INTO tenants (tenant_key, name, db_name, status, contact_name, contact_email, created_datetime)
            VALUES ('demo', 'Demo Store', 'sp_demo', 'requested', 'Demo Owner', 'demo@${SP_BASE_DOMAIN}', NOW());"

        id="$(db -N -B sp_landlord -e "SELECT id FROM tenants WHERE tenant_key='demo'" | tr -d '\r')"

        db sp_landlord -e "INSERT IGNORE INTO tenant_domains (tenant_id, host, is_primary, created_datetime)
            VALUES (${id}, 'demo.${SP_BASE_DOMAIN}', 1, NOW());"

        "${COMPOSE[@]}" exec -T -u www-data app php bin/console app:tenant:work --tenant="${id}"
    else
        echo "== demo tenant already exists (id ${existing}) — nothing to do"
    fi
fi

echo ""
echo "== bootstrap done."
echo "   next: install the cron entries (tools/prod-cron.txt), then re-run the"
echo "   deploy workflow to pass the smoke checks."
