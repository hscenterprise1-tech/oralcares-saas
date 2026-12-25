#!/usr/bin/env bash
#
# OralCares release — run on the app server, inside the NEW release folder, with the production `.env` already in place.
#
#   APPROVED_MIGRATIONS=<exact number of pending migrations you have reviewed> ./docs/deployment/release.sh
#   DRY_RUN=1 ./docs/deployment/release.sh        # prints every step, runs nothing that changes anything
#
# The order is the safety: checks first, a verified backup second, then the maintenance window, the migrations, the
# caches, the worker restart, and only then the site comes back. Any failing step stops the release with the site still
# in maintenance, so a half-applied release is never served; see "Rollback" in COMPANY-PORTAL-PRODUCTION-DEPLOYMENT.md.
set -euo pipefail

DRY_RUN="${DRY_RUN:-}"
APPROVED_MIGRATIONS="${APPROVED_MIGRATIONS:-}"
PHP="${PHP:-php}"

step() { printf '\n==> %s\n' "$1"; }
run()  { if [ -n "$DRY_RUN" ]; then printf '   [dry-run] %s\n' "$*"; else "$@"; fi; }
die()  { printf '\nRELEASE STOPPED: %s\n' "$1" >&2; exit 1; }

step "1. Preflight"
[ -f artisan ] || die "run this from the release folder (artisan not found)"
[ -f .env ] || die ".env is missing: copy docs/deployment/env.production.example and fill it from the secret manager"
if grep -q 'REPLACE_ME' .env; then die ".env still contains REPLACE_ME: fill every value first"; fi
grep -Eq '^APP_ENV=production' .env || die "APP_ENV is not production"
grep -Eq '^APP_DEBUG=false' .env || die "APP_DEBUG is not false"
"$PHP" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' || die "PHP 8.2 or newer is required"
[ -f public/build/manifest.json ] || die "public/build/manifest.json is missing: the front end is built in CI and shipped with the release"
[ -d vendor ] || run composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
echo "   ok"

step "2. Production check (stops the release on any failing required check)"
run "$PHP" artisan security:production-check --target=production

step "3. Backup, then prove it can be restored"
run "$PHP" artisan backup:run
run "$PHP" artisan backup:verify

step "4. Migrations the release would run"
if [ -n "$DRY_RUN" ]; then
  echo "   [dry-run] $PHP artisan migrate:status --pending"
  pending="$APPROVED_MIGRATIONS"
else
  "$PHP" artisan migrate:status --pending || true
  pending="$("$PHP" artisan migrate:status --pending --no-ansi 2>/dev/null | grep -cE '^\s+[0-9]{4}_[0-9]{2}_[0-9]{2}_' || true)"
fi
echo "   pending migrations: ${pending:-0}"
if [ "${pending:-0}" != "0" ] && [ "$APPROVED_MIGRATIONS" != "$pending" ]; then
  die "${pending} migration(s) are pending and APPROVED_MIGRATIONS is '${APPROVED_MIGRATIONS}'. Review the list above (and 'php artisan migrate --pretend'), then run again with APPROVED_MIGRATIONS=${pending}"
fi

step "5. Maintenance window"
run "$PHP" artisan down --retry=60 --refresh=15

step "6. Migrate"
if [ "${pending:-0}" != "0" ]; then run "$PHP" artisan migrate --force --no-interaction; else echo "   nothing to migrate"; fi

step "7. Caches"
run "$PHP" artisan company:apply-defaults
run "$PHP" artisan optimize:clear
run "$PHP" artisan config:cache
run "$PHP" artisan route:cache
run "$PHP" artisan view:cache
run "$PHP" artisan event:cache
[ -L public/storage ] || run "$PHP" artisan storage:link

step "8. Workers pick up the new code"
run "$PHP" artisan queue:restart

step "9. Back online"
run "$PHP" artisan up

step "10. Smoke test (set BASE_URL; add SMOKE_EMAIL and SMOKE_PASSWORD for the signed-in half)"
if [ -n "${BASE_URL:-}" ]; then
  run bash docs/deployment/post-deploy-smoke.sh
else
  echo "   BASE_URL is not set: run docs/deployment/post-deploy-smoke.sh yourself before announcing the release"
fi

if [ -n "$DRY_RUN" ]; then printf '\nRELEASE FINISHED (dry run: nothing was changed)\n'; else printf '\nRELEASE FINISHED\n'; fi
