#!/bin/bash
# =============================================================================
# 00 — platform registry schema (landlord tier)
#
# Applies sql/landlord_schema.sql, the single copy of the registry DDL, which
# docker-compose mounts at /salepoint-sql. Runs before 01-landlord.sql (the dev
# seed) because the entrypoint executes init files in name order.
# =============================================================================
set -e

mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" < /salepoint-sql/landlord_schema.sql

echo "00-landlord-schema: registry schema applied"
