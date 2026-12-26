#!/usr/bin/env bash
# Remove the throwaway businesses that `php index.php tests` creates.
#
# The runtime database account has no DELETE grant on the registry on purpose
# (a paid invoice must not be erasable from a shop screen), so the test suite
# cannot clean up after itself. This script runs as the root account against the
# database container and only ever touches tenants whose key starts with
# `zz-test-`.
#
#   ./tools/purge-test-tenants.sh              # dev stack
#   SKIP_CONFIRM=1 ./tools/purge-test-tenants.sh
set -euo pipefail

cd "$(dirname "$0")/.."

DB_ROOT_PASS="${SP_DB_ROOT_PASS:-salepoint_root}"

ids=$(docker compose exec -T db mysql -uroot -p"$DB_ROOT_PASS" -N -B \
  -e "SELECT id FROM sp_landlord.tenants WHERE tenant_key LIKE 'zz-test-%';" 2>/dev/null | tr -d '\r')

# The signup spec posts several businesses in a row and the suite runs more than
# once in a session, so the session-less doors' rate limiter (`rate_hits`) starts
# answering "Too many attempts in a short time" instead of the answer the next
# spec is checking. It is a minute's worth of state on a dev box and it goes with
# the test tenants.
docker compose exec -T db mysql -uroot -p"$DB_ROOT_PASS" \
  -e "DELETE FROM sp_landlord.rate_hits;" >/dev/null 2>&1 || true

if [ -z "$ids" ]; then
  echo "No zz-test-* tenants to purge."
  exit 0
fi

echo "Purging test tenants: $ids"

sql() {
  docker compose exec -T db mysql -uroot -p"$DB_ROOT_PASS" -D sp_landlord -e "$1" 2>&1 | grep -v "Using a password" || true
}

# Child rows first, then the tenant. Each statement is separate so one missing
# table cannot abort the rest.
sql "DELETE p FROM sp_landlord.invoice_payments p JOIN sp_landlord.invoices i ON i.id = p.invoice_id JOIN sp_landlord.tenants t ON t.id = i.tenant_id WHERE t.tenant_key LIKE 'zz-test-%';"
sql "DELETE l FROM sp_landlord.invoice_lines l JOIN sp_landlord.invoices i ON i.id = l.invoice_id JOIN sp_landlord.tenants t ON t.id = i.tenant_id WHERE t.tenant_key LIKE 'zz-test-%';"
sql "DELETE c FROM sp_landlord.credit_notes c JOIN sp_landlord.tenants t ON t.id = c.tenant_id WHERE t.tenant_key LIKE 'zz-test-%';"
sql "DELETE n FROM sp_landlord.billing_notices n JOIN sp_landlord.tenants t ON t.id = n.tenant_id WHERE t.tenant_key LIKE 'zz-test-%';"
sql "DELETE c FROM sp_landlord.billing_claims c JOIN sp_landlord.tenants t ON t.id = c.tenant_id WHERE t.tenant_key LIKE 'zz-test-%';"
sql "DELETE i FROM sp_landlord.invoices i JOIN sp_landlord.tenants t ON t.id = i.tenant_id WHERE t.tenant_key LIKE 'zz-test-%';"
sql "DELETE s FROM sp_landlord.subscriptions s JOIN sp_landlord.tenants t ON t.id = s.tenant_id WHERE t.tenant_key LIKE 'zz-test-%';"
sql "DELETE d FROM sp_landlord.tenant_domains d JOIN sp_landlord.tenants t ON t.id = d.tenant_id WHERE t.tenant_key LIKE 'zz-test-%';"
sql "DELETE q FROM sp_landlord.provisioning_queue q JOIN sp_landlord.tenants t ON t.id = q.tenant_id WHERE t.tenant_key LIKE 'zz-test-%';"
sql "DELETE g FROM sp_landlord.provisioning_log g JOIN sp_landlord.tenants t ON t.id = g.tenant_id WHERE t.tenant_key LIKE 'zz-test-%';"
sql "DELETE FROM sp_landlord.tenants WHERE tenant_key LIKE 'zz-test-%';"

# The console spec (F7.2) also creates throwaway plans, keyed zz_test_*; they
# only ever carry test businesses, so removing the rows above leaves them
# empty and safe to drop.
sql "DELETE FROM sp_landlord.plans WHERE code LIKE 'zz\\_test\\_%';"

# Provisioning a test business (F7.3) also creates its database. The registry
# rows are gone by now; without this every provisioning spec run would leave a
# sp_zz_test_* schema behind.
databases=$(docker compose exec -T db mysql -uroot -p"$DB_ROOT_PASS" -N -B \
  -e "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'sp\\_zz\\_test\\_%';" 2>/dev/null | tr -d '\r')

for database in $databases; do
  sql "DROP DATABASE \`$database\`;"
done

left=$(docker compose exec -T db mysql -uroot -p"$DB_ROOT_PASS" -N -B \
  -e "SELECT COUNT(*) FROM sp_landlord.tenants WHERE tenant_key LIKE 'zz-test-%';" 2>/dev/null | tr -d '\r')

echo "Done. Remaining zz-test-* tenants: ${left:-unknown}"
