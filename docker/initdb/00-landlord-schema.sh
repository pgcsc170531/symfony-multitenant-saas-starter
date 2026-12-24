#!/bin/bash
# =============================================================================
# 00 — platform registry schema (landlord tier)
#
# Applies sql/landlord_schema.sql, the single copy of the registry DDL, which
# docker-compose mounts at /salepoint-sql. Runs before 01-landlord.sql (the dev
# seed) because the entrypoint executes init files in name order.
#
# Then applies every `sql/landlord_migrations/landlord_*.sql` in name order.
# They are additive and idempotent (ADD COLUMN IF NOT EXISTS), so a fresh
# volume ends with the same registry an upgraded one has — without anybody
# having to remember which migration the schema file was last synced with.
# =============================================================================
set -e

mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" < /salepoint-sql/landlord_schema.sql

echo "00-landlord-schema: registry schema applied"

for f in $(ls /salepoint-sql/landlord_migrations/landlord_*.sql 2>/dev/null | sort); do
  mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" < "$f"
  echo "00-landlord-schema: applied $(basename "$f")"
done
