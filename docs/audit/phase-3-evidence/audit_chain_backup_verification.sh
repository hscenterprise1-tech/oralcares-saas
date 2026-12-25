#!/usr/bin/env bash
# Verifies the security audit chain held in every database backup, with the application's own verifier. Read-only on every backup:
# each backup's `security_audit_logs` table (and only that) is loaded into a throwaway database, verified, and dropped.
# Never touches oralcares_saas.
#
#   MYSQL_PWD=... bash audit_chain_backup_verification.sh [backup-dir]
set -uo pipefail
cd "$(dirname "$0")/../../.."
DIR="${1:-/c/Projects/oralcares-backups}"
DB=oralcares_p3_audit_backup_check
MYSQL_BIN="${MYSQL_BIN:-/c/Program Files/MySQL/MySQL Server 8.0/bin}"
my() { "$MYSQL_BIN/mysql.exe" -h127.0.0.1 -P3307 -uroot "$@"; }
trap 'my -e "DROP DATABASE IF EXISTS $DB"' EXIT
my -e "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

printf '%-70s %5s %6s | %-24s | %-18s | %s\n' backup rows head "as stored (no boundary)" "ids<=3 read as UTC" "all read as UTC"
for f in "$DIR"/oralcares_saas-*.sql; do
  name=$(basename "$f" .sql | sed 's/^oralcares_saas-//')
  my -e "DROP TABLE IF EXISTS $DB.security_audit_logs" 2>/dev/null
  # The dump's own session settings (it sets the time zone to +00:00 while loading), then only this table. The client must read
  # the file as utf8mb4 or any non-ASCII text in an entry is damaged on the way in and its hash can no longer match.
  { grep -m40 '^/\*![0-9]* SET' "$f" | grep -iE "TIME_ZONE|CHARACTER_SET_CLIENT|SQL_MODE|FOREIGN_KEY_CHECKS|UNIQUE_CHECKS|SQL_NOTES"; sed -n '/^-- Table structure for table `security_audit_logs`/,/^UNLOCK TABLES;/p' "$f"; } | my --default-character-set=utf8mb4 "$DB"
  rows=$(my -N "$DB" -e "SELECT COUNT(*) FROM security_audit_logs" 2>/dev/null | tr -d '\r')
  [ -z "$rows" ] && { printf '%-70s %5s\n' "$name" "no table"; continue; }
  run() { DB_DATABASE=$DB php artisan security:verify-audit-chain --json "$@" 2>/dev/null | sed 's/\x1b\[[0-9;]*m//g'; }
  j() { node -e "const r=JSON.parse(require('fs').readFileSync(0,'utf8'));console.log(process.argv[1]==='head'?(r.head?r.head.id:'-'):(r.intact?'intact '+r.verified+'/'+r.checked:'FAILS '+r.failed+' ('+Object.entries(r.by_class).filter(e=>e[1]).map(e=>e[1]+' '+e[0]).join(', ')+')'))" "$1"; }
  plain=$(run); three=$(run --utc-until-id=3); all=$(run --utc-until-id=99999999)
  printf '%-70s %5s %6s | %-24s | %-18s | %s\n' "$name" "$rows" "$(echo "$plain" | j head)" "$(echo "$plain" | j result)" "$(echo "$three" | j result)" "$(echo "$all" | j result)"
done
