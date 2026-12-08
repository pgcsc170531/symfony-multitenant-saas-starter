#!/usr/bin/env bash
# =============================================================================
# Tenant isolation test — Salepoint ONLINE (Docker stack, run from this folder)
#
#   ./tools/tenant_isolation_test.sh
#   ./tools/tenant_isolation_test.sh --suspension
#
# Proves: two hosts -> two databases, unknown host -> neutral 404, console and
# business tiers cannot reach each other, session cookies are per tenant, and a
# suspended tenant is read-only (writes get HTTP 402 + the standard JSON shape).
# =============================================================================
set -u

PORT="${PORT:-8090}"
IP="${IP:-127.0.0.1}"
ROOT_PASS="${ROOT_PASS:-salepoint_root}"
FAILED=0
SUSPENSION=0

for arg in "$@"; do
  case "$arg" in
    --suspension) SUSPENSION=1 ;;
  esac
done

pass() { echo "PASS  $1"; }
fail() { echo "FAIL  $1"; FAILED=$((FAILED + 1)); }
assert() { if [ "$2" -eq 0 ]; then pass "$1"; else fail "$1"; fi; }

page()   { curl -s --resolve "$1:${PORT}:${IP}" "http://$1:${PORT}$2"; }
status() { curl -s -o /dev/null -w '%{http_code}' --resolve "$1:${PORT}:${IP}" "http://$1:${PORT}$2"; }

echo "Tenant isolation test — ${IP}:${PORT}"
echo

# 0. The console door must not be shadowed. CI3 resolves
#    controllers/Landlord.php BEFORE the controllers/landlord/ directory, so a
#    leftover root Landlord controller turns every /landlord/<screen> into a
#    404 (it happened once, 2026-12-05). Assert the door is Console and only
#    Console.
test ! -f application/controllers/Landlord.php; assert 'no root Landlord.php (would shadow the console directory)' $?
test -f application/controllers/Console.php;    assert 'console door (Console.php) is present' $?

# 1. Two hosts, two businesses
acme="$(page acme.localhost /)"
demo="$(page demo.localhost /)"

echo "$acme" | grep -q 'Acme Demo'   ; assert 'acme host shows "Acme Demo"' $?
echo "$demo" | grep -q 'Demo Store'  ; assert 'demo host shows "Demo Store"' $?
! echo "$acme" | grep -q 'Demo Store' ; assert 'acme page leaks no Demo Store' $?
! echo "$demo" | grep -q 'Acme Demo'  ; assert 'demo page leaks no Acme Demo' $?

# 2. Unknown host -> neutral 404
unknown_status="$(status unknown.localhost /)"
unknown_body="$(page unknown.localhost /)"

[ "$unknown_status" = "404" ]; assert 'unknown host returns 404' $?
! echo "$unknown_body" | grep -qE 'Acme Demo|Demo Store'; assert 'unknown host leaks no tenant name' $?

# 3. Tier separation
#    Since S4 the console root redirects to /landlord/dashboard (which sends an
#    anonymous request on to the operator sign-in page), so reachability is
#    asserted on the redirect target plus the login screen.
console_location="$(curl -s -o /dev/null -w '%{redirect_url}' --resolve "app.localhost:${PORT}:${IP}" "http://app.localhost:${PORT}/")"
echo "$console_location" | grep -q '/landlord/dashboard'; assert 'console host root redirects into the console' $?
[ "$(status app.localhost /landlord/login)" = "200" ] ; assert 'console sign-in page is reachable' $?
[ "$(status app.localhost /dashboard)" = "404" ]  ; assert 'console cannot open tenant app' $?
[ "$(status acme.localhost /landlord/login)" = "404" ]  ; assert 'tenant cannot open console' $?

# 4. Bare host unchanged
[ "$(status localhost /)" = "200" ]; assert 'bare localhost still works' $?

# 5. Session cookie per tenant
acme_headers="$(curl -s -D - -o /dev/null --resolve "acme.localhost:${PORT}:${IP}" "http://acme.localhost:${PORT}/")"
demo_headers="$(curl -s -D - -o /dev/null --resolve "demo.localhost:${PORT}:${IP}" "http://demo.localhost:${PORT}/")"

echo "$acme_headers" | grep -q 'sp_sess_acme='; assert 'acme cookie is sp_sess_acme' $?
echo "$demo_headers" | grep -q 'sp_sess_demo='; assert 'demo cookie is sp_sess_demo' $?

# 6. Per-tenant directories (inside the app container's mounted tree)
test -d application/cache/t_acme; assert 'acme cache dir exists' $?
test -d application/logs/t_acme;  assert 'acme log dir exists' $?

# 7. Suspension: read allowed, write refused
if [ "$SUSPENSION" -eq 1 ]; then
  echo
  echo 'Suspension checks (temporarily suspending acme)...'

  docker compose exec -T db mysql -uroot -p"${ROOT_PASS}" \
    -e "UPDATE sp_landlord.tenants SET status='suspended' WHERE tenant_key='acme';" >/dev/null

  cleanup() {
    docker compose exec -T db mysql -uroot -p"${ROOT_PASS}" \
      -e "UPDATE sp_landlord.tenants SET status='active' WHERE tenant_key='acme';" >/dev/null
  }
  trap cleanup EXIT

  [ "$(status acme.localhost /)" = "200" ]; assert 'suspended: login still reachable' $?

  # CSRF is on (stage S10), so a write needs the session cookie and the token
  # rendered into the page. A missing token would answer 403 and hide the thing
  # this check is about (402 from the subscription gate).
  jar="$(mktemp)"
  token="$(curl -s -c "$jar" --resolve "acme.localhost:${PORT}:${IP}" \
            "http://acme.localhost:${PORT}/" \
            | grep -o 'name="csrf-token" content="[^"]*"' \
            | sed 's/.*content="//; s/"$//')"

  body="$(curl -s -b "$jar" -H 'Accept: application/json' -H 'X-Requested-With: XMLHttpRequest' \
          --data "csrf_token=${token}" \
          -X POST --resolve "acme.localhost:${PORT}:${IP}" \
          "http://acme.localhost:${PORT}/customers/insertCustomer")"
  code="$(curl -s -o /dev/null -w '%{http_code}' -b "$jar" -H 'Accept: application/json' -H 'X-Requested-With: XMLHttpRequest' \
          --data "csrf_token=${token}" \
          -X POST --resolve "acme.localhost:${PORT}:${IP}" \
          "http://acme.localhost:${PORT}/customers/insertCustomer")"
  rm -f "$jar"

  [ "$code" = "402" ]; assert 'suspended: write refused with 402' $?
  echo "$body" | grep -q '"success":false'; assert 'suspended: refusal uses the JSON shape' $?
  [ "$(status demo.localhost /)" = "200" ]; assert 'suspended: other tenants unaffected' $?

  trap - EXIT
  cleanup
fi

echo
echo "${FAILED} failed."
[ "$FAILED" -eq 0 ] || exit 1
