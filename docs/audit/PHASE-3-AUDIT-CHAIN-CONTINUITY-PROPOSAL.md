# Phase 3 — Audit-chain break on the development database: investigation and continuity proposal

> **Update 2026-12-23 (final package, item D):** the owner chose to correct the verifier's time-zone handling and never to rewrite a hash. That is built and tested; see `PHASE-3-AUDIT-CHAIN-INTEGRITY-REPORT-AND-CONTINUITY-PROCEDURE.md` for the corrected verifier, the integrity report of the development database, the verification of **every** backup, and the continuity procedure. This document is kept for its investigation (sections 1–5); its options A–D are now settled as D then A, with no data change.

Status: **INVESTIGATION COMPLETE, PROPOSAL ONLY.** Nothing was repaired, rewritten, deleted or regenerated. Every query used against `oralcares_saas` was a `SELECT`; the scripts are in `docs/audit/phase-3-evidence/` so the reviewer can run them again. No migration, no seeder, nothing staged or committed.

Prepared 2026-12-23 for decision 3 of the Phase 3 acceptance review.

## 1. The break, exactly

`php artisan security:verify-audit-chain` on the development database reports: *Chain broken at security_audit_logs.id = 1 (auth.login)*.

| Fact | Value |
|---|---|
| Rows in `security_audit_logs` | **25** (ids 1–25, no gaps), all with an `entry_hash`; none unchained |
| First / last row | id 1, `auth.login`, 2026-12-02 14:13:13 · id 25, `auth.login`, 2026-12-22 01:35:06 |
| Head of the chain (id 25) `entry_hash` | `a36954dc681196bf978f29125d6782a9ba64b4a90a3483557f992143329b1b04` |
| Chain links (`prev_hash` = previous row's `entry_hash`) | **24 of 24 intact** |
| Rows whose HMAC verifies under the current key | **25 of 25**, each under the time reading below |
| Application time zone now | `Asia/Kolkata` (`config/app.php` default, no `APP_TIMEZONE` in `.env`) |
| MySQL server time zone | `SYSTEM` = IST (`now()` is 5 h 30 min ahead of `utc_timestamp()`) |

### Cause

The hash covers the entry's time as a **UTC instant**, formed by reading the stored digits in the application's time zone. Rows 1–3 were written while the application ran on **UTC**, so their stored digits *are* UTC. The application was later set to India time; from then on the verifier reads the same digits as India time, which is 5 h 30 min earlier as an instant, and the HMAC no longer matches. Rows 4–25 were written on India time and verify.

| Row | Stored `occurred_at` | Verifies if the digits are read as… |
|---|---|---|
| 1, 2, 3 | 2026-12-02 14:13:13 · 14:56:23 · 2026-12-04 01:25:11 | **UTC** (yes) — India time (no) |
| 4 … 25 | 2026-12-06 01:21:54 … 2026-12-22 01:35:06 | India time (yes) — UTC (no) |

The verifier stops at the first failure and prints "Entries from here on cannot be trusted", which is **wrong for rows 4–25**: they verify individually and are linked to row 3. Only the first three rows fail the verifier's single-zone reading.

## 2. Affected records

**Three rows: ids 1, 2 and 3** (three `auth.login` events for user 1). No other row fails, and none shows any sign of editing: every link holds and every HMAC matches the content under one consistent reading.

## 3. Independent corroboration

- **The log-channel copy.** `SecurityAudit` ships each entry, with its `entry_hash`, to `storage/logs/security-*.log` as it is written. **All 25 database hashes are present in those files**, and the shipped `occurred_at` carries the zone: `+00:00` for rows 1–3, `+05:30` for row 4 onward (for example row 3 `2026-12-04T01:25:11+00:00`, row 4 `2026-12-06T01:21:54+05:30`). That is a record, made at the time and outside the database, of when the application changed zone.
- **Backups.** Every SQL backup in `C:\Projects\oralcares-backups` that contains the table, from `…2026-12-06-before-payment-walk.sql` (4 rows) through `…2026-12-22-224159-before-dental-9-migrations.sql` (25 rows) — nine dumps — holds rows **identical to the development database**: same ids, events, hashes and times (after allowing for `mysqldump` writing `TIMESTAMP` columns in UTC, which is 5 h 30 min behind the server's stored digits). So the rows have not changed since the earliest backup that has them, and the table only grew by appending. The `…2026-12-02-before-wipe.sql` dump holds the *previous* database (4,634 rows, ids to 4,774), which the owner's 2 December reset deliberately emptied; it is a different history and is not comparable.

## 4. Last verified checkpoint

There is **no record anywhere in the repository, the reports or the logs of this database's chain having passed the verifier**; the break is present from the first row, so it has never passed in the zone the application now uses. What can be stated:

- The earliest independent anchor is the 6 Dec 2026 09:21 backup: rows 1–4, identical to today.
- The latest is the head above (id 25), 25 of 25 present in the shipped log.
- The test suite proves the verifier works on a fresh chain (`AuditTrailIntegrityTest`), and `StoredTimeConversionTest` ("keeps the audit trail verifiable") proves this exact situation — a chain written on UTC, read on India time, fails until the time conversion runs, and passes after.

## 5. What this finding adds to the time cut-over decision (D2)

`docs/handover/company-portal-time-cutover-decision-report.md` brackets the development cut-over between row 3 and row 4 (2026-12-04 01:25 UTC to 2026-12-05 19:51 UTC) and says the converter must wait for deployment evidence. The shipped log narrows it:

- **Last line stamped `+00:00`: 2026-12-04 01:25:11 UTC. First line stamped `+05:30`: 2026-12-05 17:07:23 IST = 11:37:23 UTC.** The log changes zone exactly once. So on this machine the first India-time write is **no later than 2026-12-05 11:37:23 UTC**.
- That is **52 minutes before** commit `aae5397` (12:29:48 UTC), which the report used as the earliest possible. The most likely explanation is that the config change was in the working tree before it was committed; that is an inference, not something the data proves.
- The converter's dry run used `2026-12-05 12:29:00 UTC` as a trial value. That is **later than the first India-time write**, so with it, rows written in India time between 11:37 and 12:29 UTC would be treated as UTC and shifted forward by 5 h 30 min a second time. No audit row falls in that window (row 3 is at 2026-12-04 01:25 UTC and row 4 at 2026-12-05 19:51 UTC), but other tables might. The cut-over value, whatever is chosen, should be at or before the first India-time write of *every* table, and the security log gives an upper bound of 2026-12-05 11:37:23 UTC for this machine.

This does not decide D2; it is evidence for it.

## 6. What must not be done (restrictions honoured)

- Do not re-hash, re-chain or regenerate any row. The existing hashes are valid; recomputing them would erase the only evidence that nothing was altered.
- Do not edit or delete rows 1–3. Do not "fix" `occurred_at` by hand.
- Do not run `data:convert-times-to-ist --apply` as a way of making the verifier pass. It would move rows 1–3's `occurred_at` forward by 5 h 30 min with a query-builder `UPDATE` (`DB::table($table)->update(...)`), which bypasses the model's append-only guard. It is the designed final step of D2 and does make the chain verify (the test shows it), but it changes stored values, so it needs the owner's separate approval, a verified backup and the D2 cut-over decision.

## 7. Options

| | Option | Touches data? | Effect | Needs |
|---|---|---|---|---|
| **A** | **Verifier learns the zone change.** Add a documented, recorded boundary to `security:verify-audit-chain` — "entries with id ≤ N were written on UTC" (here N = 3) — taken from configuration, so the three rows are read as UTC and the rest as India time. | **No** | The chain verifies end to end (25/25) with no row changed. For any database that never ran on UTC the boundary is unset and nothing changes. | Owner approval of the boundary and of a small code change + tests. No migration. |
| **B** | **Run the designed converter (D2).** `data:convert-times-to-ist` with the verified cut-over, a verified backup and `--apply`. | **Yes**: rows 1–3's `occurred_at` (and every other table's moved columns) | Verifier passes without code change; consistent with the rest of the data. | D2 cut-over decision; backup; its own explicit approval; downtime step per the D2 procedure. |
| **C** | **Anchor and annotate only.** Record the head hash (section 1) and the finding in the evidence; leave the break in place as a documented dev artefact. | No | Verifier keeps failing on this database. Fine for a development database that will not go to production; not fine as a standing alert. | Nothing. |
| **D** | **Make the verifier report the truth regardless.** Continue past a failure, say whether each failure is a broken link or a hash mismatch, give the first and last good row and the count, and stop saying "from here on cannot be trusted". | No | A reviewer reading the output sees "3 rows fail, 22 verify, links intact" instead of one alarming line. | Owner approval of the small code change + tests. Compatible with A, B or C. |

## 8. Recommendation

**D now, then A, with C recorded; B stays with D2.**

1. **D** is the honest-reporting fix and changes no data. It would have turned this finding from "the whole trail is untrustworthy" into "three rows read in the wrong zone" the first time anyone ran the command.
2. **A** makes the development database verify without touching a stored value, and costs nothing on a clean production database (no boundary configured). It is reversible by removing one setting.
3. **C**: the head hash and the shipped-log copy in section 1 and 3 are the anchor for review in the meantime.
4. **B** is the production procedure for a database that lived through both zones and is already planned; it should be chosen on the evidence in section 5, not used here as a convenience.

A scheduled `security:verify-audit-chain` that writes its result (first/last good id, counts, head hash) to the security log channel each night would give the "last verified checkpoint" this investigation could not find. That is a proposal, not part of D or A.

## 9. Proposed code change for D and A (not yet written)

- `VerifyAuditChain`: keep walking after a failure; for each failure record `id`, `event` and kind (`link` = `prev_hash` differs from the previous entry; `hash` = HMAC differs; both are reported); at the end print the number verified, the number failed, the first and last verified id, and the head hash; exit non-zero if any failed. Keep the "unchained older rows" count.
- Option A: `config('security.audit.utc_until_id')` (env `SECURITY_AUDIT_UTC_UNTIL_ID`, default null). Rows with `id` ≤ it are hashed with their stored digits read as UTC. The setting is recorded in the report and in `.env.example` with a warning that it is for a known, documented zone change only. A test covers: a chain written on UTC then read on India time fails without it and passes with it; a row edited after the boundary still fails; a boundary set too high fails the rows after it.
- `tests/Feature/Clinic/Security/AuditTrailIntegrityTest.php` and `StoredTimeConversionTest` stay as they are and must still pass.

## 10. Decision requested

1. Approve D (and A) as a code-only change with tests, or choose another option.
2. Say whether the D2 cut-over decision should now use the log evidence in section 5.
3. Confirm that no data repair is to be attempted on `oralcares_saas`.

## Appendix — how to reproduce (all read-only)

- `docs/audit/phase-3-evidence/audit_chain_readonly_analysis.php` — recomputes every row's HMAC with the application's own `SecurityAudit::hashFor()` under both readings and checks the links. Run: `php artisan tinker --execute "require '<path>';"`.
- `docs/audit/phase-3-evidence/audit_chain_backup_comparison.cjs` — compares the table in every SQL backup with the database. Input: a tab-separated export of `id, event, occurred_at, prev_hash, entry_hash`.
- `docs/audit/phase-3-evidence/audit_chain_log_cutover_bracket.cjs` — finds the one UTC → India-time change in the shipped security logs.
