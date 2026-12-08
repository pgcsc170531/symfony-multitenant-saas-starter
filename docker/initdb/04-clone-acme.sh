#!/bin/bash
# =============================================================================
# 05 — second tenant, cloned from the sanitised demo database.
#
# Proves the database-per-tenant switch inside Docker without shipping a second
# copy of the schema. Provisioning (stage S5) will replace this with a queued
# worker; until then this is how the dev stack gets two businesses.
# =============================================================================
set -e

ROOT_PASS="${MYSQL_ROOT_PASSWORD}"
SQL=(mysql -uroot -p"${ROOT_PASS}")

"${SQL[@]}" -e "CREATE DATABASE IF NOT EXISTS \`sp_acme\` CHARACTER SET utf8 COLLATE utf8_general_ci;"

mysqldump -uroot -p"${ROOT_PASS}" --routines --triggers --single-transaction sp_demo | "${SQL[@]}" sp_acme

"${SQL[@]}" -e "UPDATE \`sp_acme\`.site_setting SET site_name='Acme Demo' WHERE id=1;"

echo "05-clone-acme: sp_acme ready"
