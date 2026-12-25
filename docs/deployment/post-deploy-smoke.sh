#!/usr/bin/env bash
#
# Post-deployment smoke test for the OralCares Company Portal.
#
#   BASE_URL=https://portal.example.in SMOKE_EMAIL=you@example.in SMOKE_PASSWORD='...' ./post-deploy-smoke.sh
#
# Reads only. It signs in as one existing Company user, opens the main pages and checks the answers, then signs out. It
# creates, changes and deletes nothing, so it is safe on production. Use an account without two-factor, or a dedicated
# smoke account; a user who must pass a two-factor challenge stops the run at the sign-in step and says so.
#
# A status of 200 is never enough on its own: a page also has to look like the application (an Inertia page, or JSON for
# the API) and must not carry a PHP error. Only check names and HTTP statuses are printed, never page content.
#
# Exit status: 0 when every check passed, 1 when any failed.
set -u

BASE_URL="${BASE_URL:?set BASE_URL, for example https://portal.example.in}"
BASE_URL="${BASE_URL%/}"
SMOKE_EMAIL="${SMOKE_EMAIL:-}"
SMOKE_PASSWORD="${SMOKE_PASSWORD:-}"
INSECURE="${SMOKE_INSECURE_TLS:-}"   # 1 only for a rehearsal against a self-signed certificate
ALLOW_HTTP="${SMOKE_ALLOW_HTTP:-}"   # 1 only for a rehearsal on a developer machine; never on a real deployment

WORK="$(mktemp -d)"
JAR="${WORK}/jar"
BODY_FILE="${WORK}/body"
HEAD_FILE="${WORK}/head"
trap 'rm -rf "$WORK"' EXIT

failures=0
curl_args=(--silent --show-error --max-time 30 --cookie "$JAR" --cookie-jar "$JAR")
[ -n "$INSECURE" ] && curl_args+=(--insecure)

CODE=""
pass() { printf '  PASS  %s\n' "$1"; }
fail() { printf '  FAIL  %s\n' "$1"; failures=$((failures + 1)); }

# fetch <method> <path> [extra curl args...]  → sets CODE, writes BODY_FILE and HEAD_FILE
fetch() {
  local method="$1" path="$2"; shift 2
  CODE="$(curl "${curl_args[@]}" --output "$BODY_FILE" --dump-header "$HEAD_FILE" --write-out '%{http_code}' --request "$method" "$@" "${BASE_URL}${path}" 2>/dev/null || echo 000)"
}

has_php_error() { grep -qiE 'Fatal error|Parse error|Warning</b>|Stack trace|Whoops|vendor/laravel|APP_KEY|DB_PASSWORD' "$BODY_FILE"; }
is_inertia() { grep -q 'data-page=' "$BODY_FILE"; }

# check <label> <accepted statuses, pipe separated> <kind: page|json|any>
check() {
  local label="$1" wanted="$2" kind="$3"
  if [[ "|${wanted}|" != *"|${CODE}|"* ]]; then fail "${label}: wanted ${wanted}, got ${CODE}"; return; fi
  if has_php_error; then fail "${label} (${CODE}): the answer carries an error or internal detail"; return; fi
  if [ "$CODE" = "200" ]; then
    case "$kind" in
      page) is_inertia || { fail "${label} (200): does not look like an application page"; return; } ;;
      json) grep -q '^[[:space:]]*[{[]' "$BODY_FILE" || { fail "${label} (200): not JSON"; return; } ;;
    esac
  fi
  pass "${label} (${CODE})"
}

echo "Smoke test: ${BASE_URL}"

echo "Platform"
fetch GET /up;                  check "liveness  /up" 200 any
fetch GET /health/ready --header 'Accept: application/json'
check "readiness /health/ready" 200 json
for part in database cache queue storage; do
  if grep -q "\"$part\"" "$BODY_FILE"; then pass "readiness reports $part"; else fail "readiness does not report $part"; fi
done
if grep -q '"status":"ok"' "$BODY_FILE" || grep -q '"status": "ok"' "$BODY_FILE"; then pass "readiness status is ok"; else fail "readiness status is not ok"; fi

echo "Public pages and transport"
fetch GET /company/login;       check "company sign-in page" 200 page
fetch GET /clinic/login;        check "clinic sign-in page" 200 page
case "$BASE_URL" in
  https://*)
    code="$(curl --silent --max-time 15 --output /dev/null --write-out '%{http_code}' ${INSECURE:+--insecure} "http://${BASE_URL#https://}/company/login" || echo 000)"
    if [[ "|301|302|307|308|" == *"|${code}|"* ]]; then pass "http redirects to https (${code})"; else fail "http does not redirect to https (${code})"; fi
    fetch GET /company/login
    if grep -qi '^strict-transport-security' "$HEAD_FILE"; then pass "HSTS header present"; else fail "HSTS header missing (set it at the web server)"; fi
    ;;
  *)
    if [ -n "$ALLOW_HTTP" ]; then echo "  SKIP  https and HSTS checks (SMOKE_ALLOW_HTTP is set: a rehearsal, not a deployment)"; else fail "BASE_URL is not https: run the smoke test against the https address"; fi
    ;;
esac
fetch GET /company/login
cookie_line="$(tr -d '\r' < "$HEAD_FILE" | grep -i '^set-cookie' | grep -i 'session' | head -1)"
if printf '%s' "$cookie_line" | grep -qi 'secure' && printf '%s' "$cookie_line" | grep -qi 'httponly'; then pass "session cookie is Secure and HttpOnly"; else fail "session cookie is missing Secure or HttpOnly"; fi

echo "Anonymous access is refused"
fetch GET /company/finance --header 'Accept: text/html';              check "finance page without sign-in" "301|302|401|403" any
fetch GET /company/people/employees --header 'Accept: text/html';     check "people page without sign-in" "301|302|401|403" any
fetch GET /api/notifications --header 'Accept: application/json';     check "notifications API without sign-in" "401|403|302" any
fetch GET /_ignition/health-check;                                    check "debug route is not exposed" "404" any
fetch GET /company/this-page-does-not-exist --header 'Accept: text/html'; check "an unknown page answers 404 and leaks nothing" "404" any

if [ -z "$SMOKE_EMAIL" ] || [ -z "$SMOKE_PASSWORD" ]; then
  echo "Signed-in checks skipped: set SMOKE_EMAIL and SMOKE_PASSWORD to run them."
else
  echo "Signed in"
  fetch GET /company/login
  xsrf_of() { grep -i 'XSRF-TOKEN' "$JAR" | tail -1 | awk '{print $NF}'; }
  decode() { printf '%b' "${1//%/\\x}"; }
  fetch POST /company/login --header "X-XSRF-TOKEN: $(decode "$(xsrf_of)")" --header 'Accept: application/json' \
    --header 'Content-Type: application/json' --data "$(printf '{"email":"%s","password":"%s"}' "$SMOKE_EMAIL" "$SMOKE_PASSWORD")"

  if [[ "|200|204|302|303|" != *"|${CODE}|"* ]]; then
    fail "sign in (${CODE})"
  elif grep -qi 'two-factor' "$BODY_FILE" "$HEAD_FILE"; then
    fail "sign in asks for a two-factor code: use an account without it for the smoke test"
  elif tr -d '\r' < "$HEAD_FILE" | grep -qiE '^location:.*/company/login/?$'; then
    fail "sign in was refused (sent back to the sign-in page): check SMOKE_EMAIL and SMOKE_PASSWORD"
  else
    pass "sign in (${CODE})"
    # A page the account may open is 200; one it may not is 403 (the permission held, not a fault).
    for page in /company /company/command-center /company/crm/deals /company/crm/trials /company/crm/quotations \
                /company/customer-success/accounts /company/finance /company/finance/invoices /company/people/employees \
                /company/support /company/marketing/contacts /company/reports /company/audit; do
      fetch GET "$page" --header 'Accept: text/html'
      # /company sends each person on to their own home.
      if [ "$page" = "/company" ]; then check "open ${page}" "200|302|403" page; else check "open ${page}" "200|403" page; fi
    done
    fetch GET /api/notifications --header 'Accept: application/json'; check "notifications API signed in" 200 json
    fetch POST /company/logout --header "X-XSRF-TOKEN: $(decode "$(xsrf_of)")" --header 'Accept: application/json'
    check "sign out" "200|204|302|303" any
    fetch GET /company/finance --header 'Accept: text/html'; check "signed out again: finance" "301|302|401|403" any
  fi
fi

echo
if [ "$failures" -eq 0 ]; then echo "SMOKE TEST PASSED"; exit 0; fi
echo "SMOKE TEST FAILED: ${failures} check(s)"; exit 1
