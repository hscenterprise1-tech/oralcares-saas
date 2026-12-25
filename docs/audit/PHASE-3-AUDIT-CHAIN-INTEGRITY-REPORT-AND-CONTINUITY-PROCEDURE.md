# Phase 3 — Audit chain: read-only integrity report, the verifier correction and the continuity procedure

Status: **DONE, with no data touched.** The verifier now reads the chain correctly across the clock-zone change and says what kind of failure it finds. **No record of the 25 was changed, no hash was recomputed into the database, the development database was only read.** The declaration that makes the development database report "intact" is a setting the owner or an operator applies (section 6); it is not applied here.

Prepared 2026-12-23 for item D of the Phase 3 final consolidated package. It supersedes the options in `PHASE-3-AUDIT-CHAIN-CONTINUITY-PROPOSAL.md` (kept for its evidence): the owner's instruction — *correct the verifier's timezone handling if tests confirm it; never rewrite historical hashes* — selects what that document called options D and A, and nothing else.

## 1. The finding in one paragraph

An entry is hashed with its time as a **UTC instant**, but the table stores the time as **digits** in whatever zone the application used when it wrote them. Rows 1–3 of the development trail were written while the application kept UTC; it was later set to Asia/Kolkata (between 2026-12-04 01:25 UTC and 2026-12-05 11:37 UTC, bracketed by the shipped security log), so the same digits now read as an instant 5 h 30 min earlier and their hashes no longer match. Nothing was edited: every link holds and every HMAC matches under the zone each row was written in. The old verifier read every row in the *current* zone, stopped at the first mismatch and printed "Entries from here on cannot be trusted", which is untrue of rows 4–25.

## 2. What was changed in code

| File | Change |
|---|---|
| `app/Services/Security/AuditChainVerifier.php` (new) | The check, as a service. Separates **link** (an entry's `prev_hash` is the hash the entry before it carries) from **content** (its own fields and `prev_hash` hash to its `entry_hash`). **Does not stop at the first failure**: the next entry is linked against the hash the failing row *carries*, so one edited row is one named failure and everything intact around it still verifies. Classes: `link` (entry removed/added/moved), `hash` (edited), `timezone` (fails as stored but verifies when its stored time is read as UTC). Accepts a declared boundary `utcUntilId`; offers a *suggested* boundary only when every failure is of the time-zone kind and they are the first entries of the chain. Reads only |
| `app/Console/Commands/VerifyAuditChain.php` | Uses the service. `--json` prints the full integrity report (counts, failures by id and class, first/last id, **head id and hash**, boundary, application zone). `--utc-until-id=N` (or config) declares the boundary. Exit code 0/1 as before; the first line of a failure is the old wording |
| `config/security.php` | `security.audit.utc_until_id` (env `SECURITY_AUDIT_UTC_UNTIL_ID`, default **null**), with the explanation. 13 lines added, no other change |
| `tests/Feature/Platform/AuditChainVerifierTest.php` (new) | 12 tests, below |

`SecurityAudit::hashFor()` — the canonical form that is hashed — is **unchanged**, so every hash ever written still verifies exactly as written.

**The boundary is a declared fact, not a leniency.** An entry still has to verify under exactly one reading. A boundary set too early fails the entry just past it as a `timezone` failure; set too late it fails the first India-time entry as a `hash` failure (tests below). Rewriting nothing, it cannot make a tampered entry pass: a tampered row fails its content check under either reading.

## 3. Tests that confirm it (12 in the new file; 36 more existing ones around it pass)

Trail across a zone change: fails as `timezone` for ids 1–3, verifies 4–5, suggests boundary 3 · passes with boundary 3 and counts the 3 read as UTC · **a boundary of 2 fails entry 3, a boundary of 4 fails entry 4** · one-zone trail passes with nothing read as UTC · an entry edited in place is named and the entries around it verify · an entry removed is a `link` failure at the entry after the gap · an entry inserted with a made-up hash is found · several failures are all listed, in order · **no insert, update, delete or DDL is issued while it verifies, and every stored hash and time is byte-identical afterwards** · `--json` content and exit codes · the plain-language output names the kind of failure and the setting to declare · unchained (pre-chain) entries are counted and skipped. The existing `AuditTrailIntegrityTest` (edit and delete are detected, exit code 1), `StoredTimeConversionTest` and the Command Center alert tests (which assert a passing chain after alert actions) pass unchanged.

## 4. Read-only integrity report: the development database

Run on `oralcares_saas`, `SELECT`s only (`php artisan security:verify-audit-chain`, the saved output is `phase-3-evidence/results/audit_chain_verifier_dev_database.txt` and `audit_chain_integrity_report_dev_utc_until_3.json`).

| Reading | Result |
|---|---|
| As stored, no boundary | **3 of 25 entries fail** — ids 1, 2, 3, all class `timezone` ("does not verify as stored, but does when its time is read as UTC"); **22 verify**; the suggestion printed is `SECURITY_AUDIT_UTC_UNTIL_ID=3` |
| Boundary 3 declared (`--utc-until-id=3`) | **Intact: 25 of 25 verified**, 3 of them read as UTC up to id 3; 0 link, 0 hash, 0 timezone failures |
| Chain facts | ids 1–25 with no gap; first 1, last 25; **head id 25, `entry_hash` `a36954dc681196bf978f29125d6782a9ba64b4a90a3483557f992143329b1b04`**; 0 unchained; application zone `Asia/Kolkata` |
| Database before and after | 25 audit rows, same head hash, 456 migrations, 1 user: identical |

**Last verified checkpoint**, now stated positively: the head above is the checkpoint — 25 of 25 entries verify under the declared boundary as of 2026-12-23 23:11 IST — and it is corroborated outside the database by the shipped security log (all 25 hashes present; rows 1–3 stamped `+00:00`, 4–25 `+05:30`).

## 5. Every backup copy, verified with the application's own verifier

For each backup under `C:\Projects\oralcares-backups`, only its `security_audit_logs` table was loaded (with the dump's own session settings and as utf8mb4) into a throwaway database, verified three ways, and dropped. Output: `phase-3-evidence/results/audit_chain_backup_verification_output.txt`; script: `audit_chain_backup_verification.sh`.

| Backup | Rows | Head id | As stored | Ids ≤ 3 read as UTC | All read as UTC |
|---|---|---|---|---|---|
| 2026-12-02 before wipe (the **previous** database, a different history) | 4,635 (4,634 chained) | 4,774 | fails 4,634 (timezone) | fails 4,632 (timezone) | **intact 4,634 / 4,634** |
| 2026-12-06 before payment walk | 4 | 4 | fails 3 (timezone) | **intact 4 / 4** | fails 1 (hash) |
| 2026-12-15 before price override | 11 | 11 | fails 3 | **intact 11 / 11** | fails 8 |
| 2026-12-16 before coverage imaging | 21 | 21 | fails 3 | **intact 21 / 21** | fails 18 |
| 2026-12-17 10:12 before day-closing run | 21 | 21 | fails 3 | **intact 21 / 21** | fails 18 |
| 2026-12-17 before day closing | 21 | 21 | fails 3 | **intact 21 / 21** | fails 18 |
| 2026-12-17 before money permissions | 21 | 21 | fails 3 | **intact 21 / 21** | fails 18 |
| 2026-12-22 02:13 before phase-1 migration rehearsal | 25 | 25 | fails 3 | **intact 25 / 25** | fails 22 |
| 2026-12-22 03:36 before DG2 migrations 7–8 | 25 | 25 | fails 3 | **intact 25 / 25** | fails 22 |
| 2026-12-22 22:41 before Dental 9 migrations | 25 | 25 | fails 3 | **intact 25 / 25** | fails 22 |

What this proves: (1) **every backup from 6 December on holds the same chain, which is intact with the one boundary (ids ≤ 3)** — the same declaration verifies the table at every point of its history, so the boundary is a property of the data, not of today's database; (2) the pre-wipe database was **written entirely under UTC and verifies 4,634 of 4,634 when read as UTC**, with no link broken — the wipe on 2 December discarded an intact history and the new chain began on a fresh table, which is also why "no last verified checkpoint" was true of the *new* chain until now; (3) the third column shows a wrong boundary failing, as it must.

*A mistake worth recording:* my first run of this check showed 11 spurious `hash` failures in the pre-wipe history, all on entries containing “curly quotes” or “·”. The cause was my restore script, which fed the dump to `mysql` without `--default-character-set=utf8mb4`, mangling non-ASCII text before it was hashed. Fixed in the script; the corrected run is the table above. Any restore used to verify a chain must be read as utf8mb4.

## 6. What is left to a person, and why it was not done here

- **Declare the boundary on the development database:** set `SECURITY_AUDIT_UTC_UNTIL_ID=3` in its `.env` (or pass `--utc-until-id=3`). Not done here: `.env` is the owner's environment, the declaration changes what the verifier reports, and the ruling was "no mutation without separate approval"; the evidence for it is sections 4–5. Do the same wherever a database holds this trail — and **do not declare it on a database whose trail was always written in one zone**.
- **Exclusive alternatives.** The time-conversion command (`data:convert-times-to-ist`, decision D2) moves every pre-cut-over stored time, `security_audit_logs.occurred_at` included, by 5 h 30 min. If it is ever run on this database, rows 1–3 then verify natively and **the boundary must be removed** (left in place it would misread them and fail them as `hash`). Boundary **or** conversion, never both. The security log narrows the cut-over to no later than 2026-12-05 11:37:23 UTC (`PHASE-3-AUDIT-CHAIN-CONTINUITY-PROPOSAL.md`, section 5), which is evidence for D2, not a decision about it.

## 7. Future continuity procedure

1. **Treat the application's clock zone as part of the audit design.** Do not change `app.timezone` on a database that holds a chain. If it must change: before the deploy, run `security:verify-audit-chain --json` and file the report; note the **last id written under the old zone**; set `SECURITY_AUDIT_UTC_UNTIL_ID` (for a move *from* UTC) in the same deploy as the zone change; run the verifier again straight after and file that report. A move between two non-UTC zones, or a second change, is not covered by one boundary — stop and ask for a design change (store the hashed time with each row) rather than improvising.
2. **Verify on a schedule and keep the head off the server.** Run `security:verify-audit-chain --json` daily from the scheduler or CI, keep the output with the rest of the off-box logs, and compare the **head id and hash** with the last one: the head must only ever move forward, and an earlier head must still be in the later chain. The shipped security log already carries every hash and its zone; keep it on a different machine from the database.
3. **Verify every restore before using it** (restore as utf8mb4; for a backup, load the table into a scratch database first, as section 5 does). A restored trail that fails with `hash` or `link` is a finding, not noise.
4. **Read a failure by class.** `timezone` on the first entries of the chain: a zone change; declare it as above after checking the off-box log. `hash`: that entry's content changed after it was written; keep the database and the off-box log as they are and investigate. `link`: an entry was removed, added or reordered immediately before the named id.
5. **Never repair the chain.** No script may update `occurred_at`, `prev_hash` or `entry_hash`, or recompute hashes into the table. Re-hashing destroys the very evidence the chain exists to keep. A damaged chain is closed by a signed, dated note and by starting a *new* checkpoint (record the head, keep the old one), not by editing.
6. **Do not rotate `SECURITY_AUDIT_CHAIN_KEY` or `APP_KEY` casually.** The chain key falls back to `APP_KEY`; changing either makes every earlier entry fail as `hash`. Set a dedicated chain key before go-live so an `APP_KEY` rotation cannot break the trail, and treat a chain-key rotation like a zone change (a recorded boundary), which the verifier does not yet model.
7. **Not built, and the better long-term fix:** write the exact string that is hashed (the UTC instant) into the row, so the check no longer depends on a zone at all. It is a schema change and a writer change; it needs its own proposal and approval, and it would not alter any existing hash.

## 8. What was not done

No row, hash, time, migration or seeder was written or run on any database that matters. The throwaway databases used for the backup check were dropped. The boundary is not declared on any `.env`. `security:production-check` was not changed.
