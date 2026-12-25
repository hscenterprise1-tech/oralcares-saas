# Phase 3 — Operational alerts lifecycle: schema inspection and migration proposal

Status: **PROPOSAL ONLY. Nothing here has been run.** No migration file exists for it (the SQL below is text in this document, deliberately not in `database/migrations/`, so no `migrate` can pick it up). No seeder, no development-database change. It needs the owner's approval of the schema, then a separate approval to run it on any database.

Prepared 2026-12-23 for decision 2 of the Phase 3 acceptance review: "inspect existing schema first; prefer a dedicated operational alerts lifecycle if existing tables cannot support severity, deduplication, ownership, acknowledgement, resolution and history."

## 1. What the page does today

Alerts are derived live from the page's own figures (a late bill, a failed provisioning run, a failed backup, …), each with a stable reference such as `payments.late_bills` or `provisioning.run:123`. Nothing about an alert is stored except what people do to it: acknowledge, assign, resolve, reopen. Each action is written as one event, `command_center.alert.{acknowledged|assigned|resolved|reopened}`, to `security_audit_logs`, and the state of an alert is the latest of its events.

## 2. Inspection of the existing schema

Read from the development database's `information_schema` (read-only) and the migrations.

| Existing table | What it is | Severity | Dedup | Ownership | Ack | Resolution + note | History | Verdict |
|---|---|---|---|---|---|---|---|---|
| `security_audit_logs` (25 rows on dev) | Append-only, hash-chained security trail. Indexes: actor+time, clinic+time, event+time, subject | in JSON only | none | in JSON only | event | event | events | Works for a handful of alerts; see 3 |
| `tasks` | Work items: title, status, priority, due, `assigned_user_id`, `taskable` morph, soft deletes | `priority` (a task word) | none | yes | no | `completed_at`, no note | none | Would put alerts into people's Tasks list; no dedup key, no history, soft-delete semantics wrong for evidence |
| `notifications` | Clinic patient-message delivery (clinic, branch, recipient, template, retries) | — | — | — | — | — | — | Not alerts; PHI-adjacent. Excluded |
| `ent_notifications` | A personal inbox (`read_at`, `archived_at`, `actions` JSON) | `priority` | none | recipient only | `read_at` | no | no | Right for "this was assigned to you" (already used through `WorkplaceNotifier`); not a lifecycle |
| `patient_alerts` | Clinical alerts on patients | — | — | — | — | — | — | Clinical data. Excluded by design — this page must never read it |
| `activities` | Audit of model changes | — | — | — | — | — | — | Not an alert store |

No existing table has a place for severity, a unique identity per live alert, an owner column that can be indexed, an acknowledgement, a resolution with its note, and a bounded history. **Conclusion: the existing tables cannot support the lifecycle; a dedicated one is justified.**

## 3. What is wrong with continuing to use the audit trail

Measured or read from the code, not assumed.

1. **Unbounded read.** `AlertsService` loads every `command_center.alert.%` event of the last 90 days with `->get()` on every page read, and groups them in PHP. Cost grows with how much people use alerts, not with what is on screen.
2. **A silent 90-day horizon.** An alert resolved more than 90 days ago is forgotten and returns as new. A standing condition with no start time returns after 7 days by design (section 5 of the report).
3. **No uniqueness.** Two events for the same reference race; nothing makes "one live alert per reference" true.
4. **Shared write lock.** Every audit write takes `SELECT … FOR UPDATE` on the newest row to extend the hash chain, so alert chatter serialises with sign-in events and every other security event.
5. **Entangled with a chain that currently does not verify on the development database** (decision 3). Alert history would be as unverifiable as the rest of that trail until that is resolved.
6. **No indexed owner or severity**, so "my alerts" and "critical first" cannot be answered without reading the JSON of every event.

The audit trail is still the right place for *who did what* as evidence. It is the wrong place for *the current state of each alert*.

## 4. Proposed schema (two tables, additive)

```sql
-- One row per occurrence of an alert: it opens, may be acknowledged, and is resolved.
CREATE TABLE company_operational_alerts (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ref              VARCHAR(120)    NOT NULL,                 -- the derivation's stable reference, e.g. payments.late_bills
    category         VARCHAR(40)     NOT NULL,                 -- payments, provisioning, system, …
    severity         ENUM('critical','warning','info') NOT NULL,
    title            VARCHAR(190)    NOT NULL,
    detail           VARCHAR(500)    NULL,                     -- the figures quoted at the time, no personal or clinical data
    source_block     VARCHAR(30)     NOT NULL,                 -- the block whose permission gates seeing it (CommandCenterAccess::BLOCKS)
    subject_type     VARCHAR(64)     NULL,                     -- e.g. ClinicProvisioningRun
    subject_id       BIGINT UNSIGNED NULL,
    status           ENUM('open','acknowledged','resolved') NOT NULL DEFAULT 'open',
    cause_since_at   DATETIME        NULL,                     -- when the cause began; replaces the 7-day rule for conditions with a start
    first_seen_at    DATETIME        NOT NULL,
    last_seen_at     DATETIME        NOT NULL,                 -- bumped each time the reconciler still finds the cause
    acknowledged_by  BIGINT UNSIGNED NULL,
    acknowledged_at  DATETIME        NULL,
    owner_user_id    BIGINT UNSIGNED NULL,
    assigned_by      BIGINT UNSIGNED NULL,
    assigned_at      DATETIME        NULL,
    resolved_by      BIGINT UNSIGNED NULL,
    resolved_at      DATETIME        NULL,
    resolution_note  VARCHAR(1000)   NULL,
    hold_until       DATETIME        NULL,                     -- a resolution holds until then for standing conditions; NULL = while the same cause
    reopen_count     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at       TIMESTAMP       NULL,
    updated_at       TIMESTAMP       NULL,
    -- Deduplication enforced by the database: at most one live occurrence per reference.
    live_ref         VARCHAR(120) GENERATED ALWAYS AS (IF(status = 'resolved', NULL, ref)) STORED,
    UNIQUE KEY company_alerts_one_live_per_ref (live_ref),
    KEY company_alerts_queue   (status, severity, last_seen_at),
    KEY company_alerts_owner   (owner_user_id, status),
    KEY company_alerts_ref     (ref, resolved_at),
    KEY company_alerts_subject (subject_type, subject_id),
    CONSTRAINT company_alerts_owner_fk FOREIGN KEY (owner_user_id) REFERENCES users (id) ON DELETE SET NULL
);

-- Append-only history: nothing is updated or deleted (the model refuses, as for the audit log).
CREATE TABLE company_operational_alert_events (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    alert_id         BIGINT UNSIGNED NOT NULL,
    action           ENUM('detected','acknowledged','assigned','resolved','reopened','auto_cleared') NOT NULL,
    actor_user_id    BIGINT UNSIGNED NULL,                     -- NULL = the system
    assignee_user_id BIGINT UNSIGNED NULL,
    note             VARCHAR(1000)   NULL,
    occurred_at      DATETIME        NOT NULL,
    KEY company_alert_events_alert (alert_id, id),
    KEY company_alert_events_time  (occurred_at),
    CONSTRAINT company_alert_events_alert_fk FOREIGN KEY (alert_id) REFERENCES company_operational_alerts (id) ON DELETE RESTRICT
);
```

Notes on the design:

- `live_ref` is a stored generated column. MySQL has no partial unique index; a unique index over a column that is NULL once resolved gives exactly "one live alert per reference" and allows any number of resolved ones.
- No clinical or personal data: titles and details are the figures the page already shows (counts, amounts, a clinic *name* only where the page already shows it to people who may see it).
- A stored generated column needs MySQL 5.7 or later; development runs 8.0.46.

## 5. What changes in the code (after approval)

1. `AlertsService` keeps deriving alerts exactly as now, then **reconciles**: upserts each derived alert by `ref` (bumping `last_seen_at`), and closes a live alert whose cause is gone with an `auto_cleared` event. The reconcile runs inside the scheduled `command-center:warm` pass and on each action, so a page read does not write.
2. The page reads `status IN ('open','acknowledged')` ordered by severity, capped and paged (count shown), plus the last 20 resolved in 30 days; history of one alert is fetched when that alert is opened, not for all.
3. `acknowledge / assign / resolve / reopen` update the row and append an event in one transaction, **and** still write the existing `command_center.alert.*` audit event with the alert reference only, so the security trail keeps recording who acted.
4. A config switch `command_center.alerts_store` (`audit` | `table`, default `audit`) lets the code ship before the schema and be switched back without a schema rollback.
5. Retention: events kept 400 days by a scheduled prune of *resolved* alerts older than that (the audit-trail pointer remains).

## 6. Scale

The number of live alerts is bounded by the number of derivation rules (about twenty standing ones) plus per-subject ones (a failed provisioning run each). A mass failure at 100,000 clinics could make that thousands, so the list is paged and the severity/status index serves it; the reconcile touches only derived alerts. I have not load-tested this table because it does not exist; the claim to test after it is built is "queue read under 50 ms at 10,000 live alerts", on the same profile as the page.

## 7. Migration safety plan

1. Owner approves this schema (or amends it).
2. I write **one** migration file (additive; `down()` drops the two tables) and the code behind the switch, with tests; nothing runs.
3. Verified backup of the target database, checksum recorded (the existing `oralcares-backups` procedure).
4. Rehearsal on a restored copy: apply, check, roll back, apply again. Row counts and the other tables' schema compared before and after.
5. Separate approval to run it on `oralcares_saas`, applied alone with `php artisan migrate --path=… --force`, never a bare `migrate` (the Dental/Clinic session may have migrations of its own pending on the same database, and this approval covers none of them). **No seeder.**
6. Rollback: set `alerts_store` back to `audit`; or run the migration's `down()`; or restore the backup.
7. No data backfill is needed: the development database holds 0 `command_center.alert.*` events.

## 8. Decision requested

1. Approve the two tables as written, or say what to change.
2. Approve building the migration file and code behind the `alerts_store` switch (no execution).
3. Execution on any database stays a separate approval.

Until then Phase 3 keeps the current behaviour, whose limits are listed in section 3 and in the implementation report.
