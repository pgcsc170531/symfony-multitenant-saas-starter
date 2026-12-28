#!/bin/bash
# =============================================================================
# 05 — privileges for the application user.
#
# The tenant databases are created by root (01 and 04), so the app user must be
# granted access explicitly. In v1 every tenant shares one MySQL account; this
# grant is the choke point where per-tenant users will replace it later.
# =============================================================================
set -e

SQL=(mysql -uroot -p"${MYSQL_ROOT_PASSWORD}")

# -----------------------------------------------------------------------------
# Stage S4 changed the registry grants from database-level to table-level so
# that landlord_audit can be INSERT+SELECT only. A database-level grant cannot
# be partially revoked, so an install created by an earlier stage must drop it
# first. On a fresh volume there is nothing to drop (MariaDB has no
# "REVOKE IF EXISTS"), hence the explicit check.
# -----------------------------------------------------------------------------
DB_GRANTS=$("${SQL[@]}" -N -B -e \
  "SELECT COUNT(*) FROM mysql.db WHERE Db = 'sp_landlord' AND User = '${MYSQL_USER}';")

if [ "${DB_GRANTS}" != "0" ]; then
  "${SQL[@]}" -e "REVOKE ALL PRIVILEGES ON \`sp_landlord\`.* FROM '${MYSQL_USER}'@'%';"
fi

"${SQL[@]}" -e "
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`tenants\`          TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`tenant_domains\`   TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`platform_hosts\`   TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`landlord_users\`   TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`plans\`            TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`subscriptions\`    TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`invoices\`         TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`provisioning_log\` TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`provisioning_queue\` TO '${MYSQL_USER}'@'%';
  -- Stage S9: the shop's billing desk writes claims and notices, and the
  -- console reads them. Invoices already carry the settlement columns.
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`invoice_lines\`      TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`invoice_payments\`   TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`billing_claims\`     TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`billing_notices\`    TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`credit_notes\`       TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`landlord_settings\`  TO '${MYSQL_USER}'@'%';
  -- F7.2 health: every 5xx the application raises is one row here. DELETE is
  -- for the console's deliberate "clear this row", which is audited; a check
  -- of its own only updates the last-checked columns.
  GRANT SELECT, INSERT, UPDATE, DELETE ON \`sp_landlord\`.\`app_errors\`      TO '${MYSQL_USER}'@'%';
  -- F7.2 support desk: a thread between a business and the platform.
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`support_tickets\`  TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`support_messages\` TO '${MYSQL_USER}'@'%';
  -- Branch/supply links: the app creates and reads them (docs/online/BRANCH_NETWORK.md).
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`tenant_links\`       TO '${MYSQL_USER}'@'%';
  -- 10 delivery agencies: the board, the documents and the shop endorsements.
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`delivery_requests\`   TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`agency_documents\`    TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT, UPDATE ON \`sp_landlord\`.\`agency_endorsements\` TO '${MYSQL_USER}'@'%';
  -- 10 §7 A4 — the throttle's counter (signup, rider code, partner API). It is
  -- the one registry table the app prunes, hence DELETE.
  GRANT SELECT, INSERT, UPDATE, DELETE ON \`sp_landlord\`.\`rate_hits\`   TO '${MYSQL_USER}'@'%';
  GRANT SELECT, INSERT         ON \`sp_landlord\`.\`landlord_audit\`   TO '${MYSQL_USER}'@'%';
  -- Underscores are wildcards in MySQL grant names: escape them, or
  -- sp_acme would also grant spXacme. sp_demo is granted (escaped) by the
  -- image entrypoint from MYSQL_DATABASE; do not re-grant it here.
  GRANT ALL PRIVILEGES ON \`sp\_acme\`.* TO '${MYSQL_USER}'@'%';
  FLUSH PRIVILEGES;
"

echo "05-grants: application user ready"
