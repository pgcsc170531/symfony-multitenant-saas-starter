#!/usr/bin/env bash
# Dev-only: create (or re-key) a platform-console operator with a given role.
#
# The console has no operator-management screen on purpose — the CI3 console
# never had one, and the vendor's own account is seeded by `sql/landlord_schema.sql`.
# Roles are therefore set here, in development, so the permission screens can be
# exercised (`tests/e2e/landlord-permissions.spec.ts` logs in as `support`).
#
#   ./tools/seed-console-operator.sh support@salepoint.local support support123 "Support Desk"
#   ./tools/seed-console-operator.sh --delete support@salepoint.local
#
# Roles are the `landlord_users.role` enum: owner | operator | billing | support.
# What each may do lives in `landlord_role_permissions` (seeded by
# `sql/landlord_migrations/landlord_003_console_permissions.sql`) and in
# `App\Security\ConsolePermissionCatalogue`.
set -euo pipefail

cd "$(dirname "$0")/.."

DB_ROOT_PASS="${SP_DB_ROOT_PASS:-salepoint_root}"

mysql_root() {
  docker compose exec -T db mysql -uroot -p"$DB_ROOT_PASS" -N -B -e "$1" 2>/dev/null | tr -d '\r'
}

if [ "${1:-}" = "--delete" ]; then
  email="${2:?usage: $0 --delete <email>}"
  mysql_root "DELETE FROM sp_landlord.landlord_users WHERE email = '${email}';"
  echo "Deleted operator ${email}."
  exit 0
fi

email="${1:?usage: $0 <email> <role> <password> [fullname]}"
role="${2:?role is required}"
password="${3:?password is required}"
fullname="${4:-Console ${role}}"

case "$role" in
  owner|operator|billing|support) ;;
  *) echo "Unknown role '${role}'. Use owner, operator, billing or support." >&2; exit 1 ;;
esac

# The hash is produced by the same PHP the app runs on, so the algorithm the
# console verifies is the algorithm that wrote it.
hash=$(docker compose exec -T symfony php -r 'echo password_hash($argv[1], PASSWORD_BCRYPT);' -- "$password")
escaped_name=${fullname//\'/\'\'}
escaped_email=${email,,}

mysql_root "INSERT INTO sp_landlord.landlord_users (fullname, email, password_hash, role, status, created_datetime)
            VALUES ('${escaped_name}', '${escaped_email}', '${hash}', '${role}', 1, NOW())
            ON DUPLICATE KEY UPDATE fullname = VALUES(fullname), password_hash = VALUES(password_hash),
                                    role = VALUES(role), status = 1;"

echo "Operator ${escaped_email} (${role}) is ready."
