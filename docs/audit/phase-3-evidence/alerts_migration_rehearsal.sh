#!/usr/bin/env bash
# Rehearses the PENDING operational-alerts migration on a throwaway MySQL database restored from a dump of development.
# Never touches oralcares_saas. Refuses to run against any database whose name is not the throwaway one.
#
#   MYSQL_PWD=... DUMP=/path/to/dev_dump.sql bash alerts_migration_rehearsal.sh
set -euo pipefail
cd "$(dirname "$0")/../../.."
DB=oralcares_p3_mig_rehearsal
MYSQL_BIN="${MYSQL_BIN:-/c/Program Files/MySQL/MySQL Server 8.0/bin}"
my() { "$MYSQL_BIN/mysql.exe" -h127.0.0.1 -P3307 -uroot "$@"; }
PENDING=docs/audit/phase-3-pending-migrations
artisan() { DB_DATABASE=$DB php artisan "$@"; }
snapshot() { # table list with row counts and a checksum of every existing column definition, excluding the two new tables
  my -N "$DB" -e "SELECT table_name, table_rows FROM information_schema.tables WHERE table_schema='$DB' AND table_name NOT LIKE 'company_operational_alert%' ORDER BY table_name" | tr -d '\r' | md5sum | cut -c1-12
  my -N "$DB" -e "SELECT table_name, column_name, column_type, is_nullable, column_default FROM information_schema.columns WHERE table_schema='$DB' AND table_name NOT LIKE 'company_operational_alert%' ORDER BY table_name, ordinal_position" | tr -d '\r' | md5sum | cut -c1-12
  my -N "$DB" -e "SELECT COUNT(*) FROM migrations" | tr -d '\r'
}

echo "== restore the dump into a fresh $DB"
my -e "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
my "$DB" < "${DUMP:?set DUMP to the mysqldump file}"
BEFORE=$(snapshot | tr '\n' ' '); echo "before (table-list hash, column hash, migrations rows): $BEFORE"

echo "== pending migrations Laravel sees for the new file only"
artisan migrate:status --path=$PENDING | tail -3

echo "== apply (only this file)"
artisan migrate --path=$PENDING --force
my "$DB" -e "SHOW CREATE TABLE company_operational_alerts\G" | tr -d '\r' | grep -E "live_ref|UNIQUE|KEY|CONSTRAINT|ENGINE"
my "$DB" -e "SHOW CREATE TABLE company_operational_alert_events\G" | tr -d '\r' | grep -E "KEY|CONSTRAINT|ENGINE"
AFTER_UP=$(snapshot | tr '\n' ' '); echo "after up, existing tables (hash, hash, rows): $AFTER_UP"

echo "== constraints on MySQL"
try() { if my "$DB" -e "$1" 2>/tmp/err.$$; then echo "ACCEPTED: $2"; else echo "REFUSED:  $2  ($(tr -d '\r' </tmp/err.$$ | head -1 | cut -c1-110))"; fi; }
INS="INSERT INTO company_operational_alerts (ref,category,severity,title,source_block,status,first_seen_at,last_seen_at) VALUES"
try "$INS ('payments.late_bills','payments','warning','Bills are late','receivables','open',NOW(),NOW())" "first live alert for a reference"
try "$INS ('payments.late_bills','payments','warning','Bills are late','receivables','open',NOW(),NOW())" "second live alert, same reference (must be refused)"
try "$INS ('payments.late_bills','payments','warning','Bills are late','receivables','acknowledged',NOW(),NOW())" "acknowledged twin, same reference (must be refused)"
try "$INS ('payments.late_bills','payments','warning','Bills are late','receivables','resolved',NOW(),NOW())" "resolved row, same reference (allowed)"
try "$INS ('payments.late_bills','payments','warning','Bills are late','receivables','resolved',NOW(),NOW())" "second resolved row, same reference (allowed)"
try "UPDATE company_operational_alerts SET status='open' WHERE status='resolved' AND ref='payments.late_bills' LIMIT 1" "reopen a resolved row while one is live (must be refused)"
try "$INS ('x.y','payments','catastrophic','t','receivables','open',NOW(),NOW())" "severity outside the vocabulary (must be refused)"
try "INSERT INTO company_operational_alert_events (alert_id,action,occurred_at) VALUES (999999,'detected',NOW())" "history for an alert that does not exist (must be refused)"
try "INSERT INTO company_operational_alert_events (alert_id,action,occurred_at) SELECT id,'detected',NOW() FROM company_operational_alerts LIMIT 1" "history for a real alert (allowed)"
try "DELETE FROM company_operational_alerts WHERE status='open'" "delete an alert that has history (must be refused)"
my -N "$DB" -e "SELECT status, live_ref IS NULL AS live_ref_is_null, COUNT(*) FROM company_operational_alerts GROUP BY status, live_ref IS NULL" | tr -d '\r'

echo "== roll back (only this file) and compare with the state before"
artisan migrate:rollback --path=$PENDING --force
AFTER_DOWN=$(snapshot | tr '\n' ' '); echo "after down (hash, hash, rows): $AFTER_DOWN"
my -N "$DB" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB' AND table_name LIKE 'company_operational_alert%'" | tr -d '\r' | sed 's/^/new tables left: /'
[ "$BEFORE" = "$AFTER_DOWN" ] && echo "RESULT: schema and row counts identical before and after rollback" || echo "RESULT: DIFFERENCE after rollback"

echo "== apply again"
artisan migrate --path=$PENDING --force
my -N "$DB" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB' AND table_name LIKE 'company_operational_alert%'" | tr -d '\r' | sed 's/^/new tables after re-apply: /'

echo "== drop the throwaway database"
my -e "DROP DATABASE $DB"
