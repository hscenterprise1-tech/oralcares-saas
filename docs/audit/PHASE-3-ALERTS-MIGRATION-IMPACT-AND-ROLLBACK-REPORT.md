# Phase 3 — Operational alerts lifecycle: prepared migration, impact and rollback report

Status: **PREPARED, NOT EXECUTED.** The migration file exists and has been rehearsed on a throwaway MySQL database. It has **not** been run on `oralcares_saas` or any database that matters, it is **not** in `database/migrations/`, and no seeder is involved. Running it needs its own approval (section 8).

Prepared 2026-12-23. Design approved by the owner in the Phase 3 final consolidated package (item C): "implement the approved two-table architecture at the design level; prepare exact migration files and a complete impact/rollback report; do not execute migrations until separate approval". The design and the reasons for it are in `PHASE-3-ALERTS-LIFECYCLE-MIGRATION-PROPOSAL.md` (unchanged); this document adds the exact file, the proof it behaves, what it touches and how to undo it.

## 1. What exists now

| Item | Where | State |
|---|---|---|
| **The migration** (two tables, `down()` drops both) | `docs/audit/phase-3-pending-migrations/2026_12_24_100000_create_company_operational_alert_tables.php` | Written, rehearsed, **held outside `database/migrations/` on purpose**: a bare `php artisan migrate` by anyone (the Dental session also migrates this database) cannot pick it up |
| Schema tests (SQLite, run with the whole suite) | `tests/Feature/Company/CommandCenter/OperationalAlertsMigrationTest.php` — 7 tests, 24 assertions | Pass. They load that exact file into the test database |
| MySQL rehearsal script and its recorded output | `docs/audit/phase-3-evidence/alerts_migration_rehearsal.sh`, `…/results/alerts_migration_rehearsal_output.txt` | Ran on a restore of the development dump into `oralcares_p3_mig_rehearsal` (dropped afterwards) |
| Application code that reads or writes the tables | — | **Not written.** Design only, section 6. The page keeps its present behaviour (alert state in `security_audit_logs`) until the tables exist and the switch is thrown |

## 2. The schema, as it is in the file

`company_operational_alerts` — one row per occurrence of an alert: `ref` (the derivation's stable reference, e.g. `payments.late_bills`), `category`, `severity` (`critical|warning|info`), `title`, `detail`, `source_block` (the block whose permission gates seeing it), `subject_type/subject_id`, `status` (`open|acknowledged|resolved`), `cause_since_at`, `first_seen_at`, `last_seen_at`, `acknowledged_by/at`, `owner_user_id` (foreign key to `users`, `ON DELETE SET NULL`), `assigned_by/at`, `resolved_by/at`, `resolution_note`, `hold_until`, `reopen_count`, timestamps, and **`live_ref`**, a stored generated column (`CASE WHEN status = 'resolved' THEN NULL ELSE ref END`) under a **unique index** — the database itself allows at most one live alert per reference and any number of resolved ones. Indexes: queue (`status, severity, last_seen_at`), owner (`owner_user_id, status`), reference history (`ref, resolved_at`), subject.

`company_operational_alert_events` — append-only history: `alert_id` (foreign key, **`ON DELETE RESTRICT`**), `action` (`detected|acknowledged|assigned|resolved|reopened|auto_cleared`), `actor_user_id` (null = the system), `assignee_user_id`, `note`, `occurred_at`. Indexes: `(alert_id, id)`, `occurred_at`.

No personal or clinical data is stored: titles and details are the figures the page already shows.

## 3. Impact

| Question | Answer |
|---|---|
| Existing tables or rows changed | **None.** Two `CREATE TABLE`s. The rehearsal compared every existing table's column definitions and row counts before and after, and after rollback: identical (hashes in 5.1) |
| Locks | `CREATE TABLE` takes no lock on existing tables. The one foreign key (`owner_user_id` → `users`) needs a metadata lock on `users` for the instant the constraint is created; the migration took 215 ms in the rehearsal on a copy of the development data |
| Data written | None. No backfill: the development database holds 0 `command_center.alert.*` audit events, and the old events stay where they are |
| Size | Two empty tables; InnoDB allocates one 16 KB page per index, so a few hundred KB in all (not measured separately). At scale the live set is bounded by the number of derivation rules (about twenty standing alerts) plus per-subject ones (one per failed provisioning run) |
| Behaviour of the application after it is run | **None**, until code that uses the tables is deployed and `command_center.alerts_store` is set to `table` (section 6). The tables sit empty |
| Other sessions | Nothing they own is touched. They must still never run a bare `migrate` on this database on this migration's behalf |
| Reversibility | Complete while the tables are empty (section 7); after use, `down()` destroys alert history, so the last two rollback steps are for before go-live only |
| Compatibility | MySQL 8.0.46 (development) and 5.7+ for the stored generated column; SQLite (the test database) also accepts it |

## 4. Proof it behaves

### 4.1 MySQL 8.0.46, a restore of the development dump (`alerts_migration_rehearsal_output.txt`)

- Laravel listed exactly one pending migration for the pending folder, and applied only it (215 ms).
- `SHOW CREATE TABLE` confirms: `live_ref … GENERATED ALWAYS AS ((case when (status = 'resolved') then NULL else ref end)) STORED`, `UNIQUE KEY company_alerts_one_live_per_ref (live_ref)`, the foreign keys `ON DELETE SET NULL` and `ON DELETE RESTRICT`, `ENGINE=InnoDB utf8mb4`.
- The database's own answers to ten statements:

| Statement | Answer |
|---|---|
| first live alert for a reference | accepted |
| second live alert, same reference | **refused** (1062 duplicate entry) |
| acknowledged twin, same reference | **refused** (1062) |
| resolved row, same reference | accepted |
| a second resolved row, same reference | accepted |
| reopen a resolved row while another is live | **refused** (1062) |
| severity outside the vocabulary | **refused** (1265) |
| history for an alert that does not exist | **refused** (1452 foreign key) |
| history for a real alert | accepted |
| delete an alert that has history | **refused** (1451 foreign key) |

### 4.2 SQLite (the test database), 7 tests

Both tables and every column exist; the second live alert is refused and a new live one is allowed beside any number of resolved ones; reopening an old occurrence while a live one exists is refused and becomes possible once the live one is resolved; history for a missing alert and deletion of an alert with history are refused; a value outside the vocabulary is refused; removing an owner leaves the alert with `owner_user_id` null; `down()` drops exactly the two tables and nothing else, and the file can be applied again.

### 4.3 Rollback rehearsed

`migrate:rollback --path=…` on the rehearsal database removed both tables (36 ms). Before the migration, after it (existing tables only) and after the rollback, the table-list hash, the column-definition hash and the row counts were:

| | table-list hash | column hash | `migrations` rows |
|---|---|---|---|
| before | `b4bab2323d43` | `984d5cee4e5f` | 456 |
| after up (existing tables) | `b4bab2323d43` | `984d5cee4e5f` | 457 (the new migration's row) |
| after down | `b4bab2323d43` | `984d5cee4e5f` | 456 |

Re-applying afterwards worked (268 ms). "RESULT: schema and row counts identical before and after rollback."

## 5. What the migration does not do

It adds no permission, no seeder row, no scheduled task, no config and no route; it does not read or move any existing alert event; it does not make any page read the tables. Those are code, written and tested only after the schema is approved and then run, as one step each (section 6 and 8).

## 6. Design of what comes after (no code written for it)

**State machine** (one row per occurrence):

| From | Action | To | Writes |
|---|---|---|---|
| — | reconciler finds a cause | `open` | row (new `live_ref`), event `detected` |
| `open` | acknowledge | `acknowledged` | `acknowledged_by/at`, event |
| `open`/`acknowledged` | assign | same status | `owner_user_id`, `assigned_by/at`, event with assignee + note |
| `open`/`acknowledged` | resolve (note required) | `resolved` | `resolved_by/at`, `resolution_note`, `hold_until` for standing conditions; `live_ref` becomes NULL; event |
| `resolved` | the same cause is still true after `hold_until` | new `open` row, `reopen_count` carried | event `reopened` or `detected` |
| `resolved` | reopen by a person | `open` | refused by the database if another live row exists for the reference |
| live | the reconciler no longer finds the cause | `resolved` | event `auto_cleared`, actor null |

**Reconcile** (runs inside `command-center:warm` and after each action, never in a page read): derive the alerts exactly as today; for each, `INSERT … ON DUPLICATE KEY UPDATE last_seen_at` against the unique `live_ref` (the database does the deduplication); close live alerts whose reference was not derived this pass; bump `last_seen_at`. A concurrent second reconciler loses the unique-key race harmlessly.

**Store contract** (one interface, two implementations — the audit-trail one that exists, and a table one):

```php
interface AlertStore {
    public function reconcile(array $derived, CarbonImmutable $now): void;
    public function live(User $viewer, int $limit, int $offset): array;          // open + acknowledged, critical first, gated by source_block
    public function recentlyResolved(User $viewer, int $days = 30, int $limit = 20): array;
    public function history(int $alertId): array;                                  // read when an alert is opened, not for all
    public function act(User $actor, string $ref, string $action, ?int $assignee, ?string $note): void; // one transaction: row + event
}
```

`act()` also keeps writing the existing `command_center.alert.*` audit event (reference only), so who-did-what stays in the tamper-evident trail. A config switch `command_center.alerts_store = audit|table` (default `audit`) lets the code ship before the schema and be switched back without a schema rollback. Events older than 400 days are pruned with their resolved alerts by a scheduled job. Authorization is unchanged: the route gate, the per-block permission (`source_block`), and the rule that an action applies only to an alert the viewer can currently see.

**Tests to write with it:** one-live-per-reference under two concurrent reconcilers; a resolved alert holds until `hold_until`; auto-clear; ownership notification; a viewer without the block's permission never receives the row; pagination at 10,000 live alerts (the claim to measure: queue read under 50 ms).

## 7. Rollback, in order of preference

1. **Before the code switch:** nothing to roll back; the tables are unused.
2. **After the switch:** set `command_center.alerts_store` back to `audit`. The page returns to reading the audit trail; the tables stay but are ignored. No schema change.
3. **Remove the tables (still empty or no longer wanted):** `php artisan migrate:rollback --path=database/migrations/2026_12_24_100000_create_company_operational_alert_tables.php --force`. Destroys any alert history in them.
4. **Restore the database** from the verified pre-migration backup (last resort; loses everything written since).

## 8. What to approve, and how it would be run

Approving this document approves nothing to run. When you want it run, the request should name the target database and I will, in this order: (1) take a verified backup of that database and record its checksum; (2) repeat the rehearsal against a restore of *that* backup; (3) copy the file into `database/migrations/` and run only `php artisan migrate --path=database/migrations/2026_12_24_100000_create_company_operational_alert_tables.php --force` — never a bare `migrate`, because other sessions may have migrations pending on the same database that this approval does not cover; (4) check the two tables and the unchanged hashes of the rest; (5) report. **No seeder, no backfill.** Building the code in section 6 is a further, separate approval.

## 9. Not done, stated plainly

The tables do not exist on any database that matters. No code reads or writes them. The 10,000-live-alert read time is a claim to test after they are built; it has not been measured because the table has never held data.
