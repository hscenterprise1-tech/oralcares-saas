# Phase 1 migration register and execution plan (2026-12-15)

**FINAL STATUS: DENTAL PHASE 1: OFFICIALLY CLOSED (15 December 2026).** The five Phase 1 migrations were run on the local dev database `oralcares_saas` after owner approval; see "Execution evidence" and "Official closure" at the end. The next sentence is the position before that run.

**No migration in this list had been run on the dev or any real database when this plan was written.** All early rehearsals were on isolated SQLite copies of the QA database. This page is the exact plan to ask for approval against.

## 1. Pending on the dev database (read from the `migrations` table, 12-15)

| # | Migration | Owner of the change | Phase 1 | Rehearsed |
|---|---|---|---|---|
| 1 | `2026_12_12_090000_add_workspace_draft_to_clinical_encounters_table` | Doctor workspace | no | test DB only |
| 2 | `2026_12_12_091534_create_clinic_shifts_table` | Staff shifts | no | test DB only |
| 3 | `2026_12_12_202528_add_examination_findings_to_clinical_encounters_table` | Doctor workspace | no | test DB only |
| 4 | `2026_12_12_223731_add_approval_and_details_to_treatment_plans` | Treatment plans | no | test DB only |
| 5 | `2026_12_13_090000_add_sitting_record_and_treatment_sign_off` | Treatment | no | test DB only |
| 6 | `2026_12_13_120000_add_quantity_to_prescription_items_and_record_to_images` | Prescriptions | no | test DB only |
| 7 | `2026_12_13_150853_grant_support_targets_permission_to_support_managers` | **Company Portal: keep out** | no | not touched |
| 8 | `2026_12_14_162653_add_parent_id_to_clinic_rooms_table` | Branch rooms (chair in room) | yes | QA copy |
| 9 | `2026_12_15_125614_add_rejection_to_company_expenses` | **Company Portal: keep out** | no | not touched |
| 10 | `2026_12_15_132601_create_clinic_fee_versions_table` | Phase 1 Fees | yes | QA copy + rollback |
| 11 | `2026_12_15_132603_add_fee_columns_to_patient_billing_items` | Phase 1 Fees | yes | QA copy + rollback |
| 12 | `2026_12_15_132604_backfill_clinic_fee_versions` | Phase 1 Fees | yes | QA copy, twice, + rollback |
| 13 | `2026_12_15_135032_add_upi_snapshot_and_branch_payment_settings` | Phase 1 UPI snapshot | yes | QA copy + rollback |

Already run on dev: `2026_12_14_232421_add_price_override_permission_and_remove_reception_discount`.

All are additive (new table, nullable columns, new permission rows). The backfill and the snapshot fill only **insert** or fill empty columns; no existing bill, bill line or doctor fee is edited. Timestamp order is the dependency order; Phase 1 items 10 to 13 do not depend on items 1 to 7.

## 2. Exact execution plan (when you approve)

Do **not** run a bare `php artisan migrate`: it would also run the two Company migrations (7 and 9). Run by path, in this order, one at a time:

1. Stop writes (maintenance mode) or do it out of hours.
2. Back up (section 3). Confirm the backup file opens and has the same bill count.
3. `php artisan migrate --path=database/migrations/<file>.php --force` for items 8, 10, 11, 12, 13 in that order. (Items 1 to 6 are the other sessions' clinical work: run them, in order, only if you approve them too; the app does not need them for Phase 1.)
4. Verify (section 4).
5. Leave maintenance mode.

## 3. Backup and restore

- SQLite dev: copy the database file (`database/database.sqlite`, or the path in `DB_DATABASE`) to a dated file while the app is stopped. Restore = stop the app, copy it back.
- MySQL/other: `mysqldump --single-transaction <db> > phase1-pre-<date>.sql`; restore with the same file.
- Keep the backup until Phase 1 has run a week without a money discrepancy.

## 4. Verification after migrating

- `fee_rows` equals the count of doctors with a stored fee times 3, plus one disabled row per clinic with a registration fee (example on the QA copy: 1 doctor at 700 gave 3 rows).
- Doctors with a stored fee of exactly 0 have explicit enabled zero rows; doctors with no fee have none.
- Bill count and bill-line count unchanged; sum of `final_amount` unchanged.
- Unpaid bills with money outstanding have `upi_snapshot` equal to the clinic's UPI ID at that moment (empty for clinics with none).
- Fee rules switch is OFF for every clinic (`billing_config.fee_rules_enabled` absent or false); a Dental clinic is switched on only by its owner.
- Fees, Branch prices and Where patients pay pages open for the owner; a doctor gets 403.

## 5. Rollback

Each migration has a `down()`. Rehearsed on a copy of the QA database: rolling back 13, 12, 11, 10 (by path, in reverse) removed every new table and column, left 8 bills and 8 bill lines untouched, and re-migrating restored 3 fee rows. Rolling back the backfill deletes only rows it created. After a rollback the code still works: bill columns are written only when they exist, and the fee rules switch is off.
If a bad fee is found after go-live, do not roll back: close the version and add a new one (fees are versioned, history stays).

## 6. Application before and after

Pre-migration copy (none of the four applied): a bill is created, paid, and its payment link resolves to the clinic's UPI ID; accepted methods resolve. The Fees, Where patients pay and Branch prices pages need their tables, so migrate before using them. Post-migration: full suite plus the browser checks in the handover.

---

## Execution evidence — 2026-12-15 (local development database)

**Approved by the owner in chat:** only the five Phase 1 migrations, on the local development database. Not production.

| Item | Value |
|---|---|
| Database | `oralcares_saas` on 127.0.0.1:3307, MySQL Community Server 8.0.46, `APP_ENV=local` |
| Backup | `C:\Users\R.C Gandhi03\oralcares-backups\oralcares_saas-pre-phase1-20261215.sql` (31,004,902 bytes, 348 tables) |
| Backup SHA-256 (re-checked before running) | `55cb8a70ec19531efe6c847acb951607d52751d0fec32438ac43bbaed072fd98` |
| Application writes | No active queries on the database before running (one idle connection); each migration ran by its own path |

**Rehearsal (same engine, isolated database `oralcares_phase1_rehearsal`, restored from the backup, with synthetic bills/fees/UPI added to the copy only):** migrate, backfill, rollback of all five, re-migrate and a repeat of the backfill all behaved as designed. Bills (5), lines (8) and totals (final ₹3,900 / paid ₹1,100 / outstanding ₹2,300) were identical before, after rollback and after re-migrate. A doctor fee of ₹500 gave three enabled rows, an explicit ₹0 gave three enabled zero rows, an empty fee gave none, and the registration fee gave a disabled row. Only unpaid bills of a clinic with a UPI ID got a snapshot. A second backfill run added no rows.

**Real run, in order, each verified before the next:**

| # | Migration | Result |
|---|---|---|
| 1 | `2026_12_14_162653_add_parent_id_to_clinic_rooms_table` | DONE; `clinic_rooms.parent_id` exists |
| 2 | `2026_12_15_132601_create_clinic_fee_versions_table` | DONE; table exists |
| 3 | `2026_12_15_132603_add_fee_columns_to_patient_billing_items` | DONE; `fee_version_id`, `fee_key`, `fee_case_id` exist |
| 4 | `2026_12_15_132604_backfill_clinic_fee_versions` | DONE; 0 fee rows (database has no clinics or doctor profiles) |
| 5 | `2026_12_15_135032_add_upi_snapshot_and_branch_payment_settings` | DONE; `branches.upi_id`, `branches.payment_methods`, `patient_billings.upi_snapshot` exist |

**After:** `migrate:status` shows exactly these five (plus the already-run 12_14_232421) as Ran. The eight others stay Pending: six clinical (12_12_090000, 12_12_091534, 12_12_202528, 12_12_223731, 12_13_090000, 12_13_120000) and two Company Portal (12_13_150853, 12_15_125614). Migrations 435 → 440, tables 348 → 349. Clinics 0, bills 0, bill lines 0, users 1, payments 2: all unchanged. Fee-rules switch ON for 0 clinics (none exist). Application boots. Billing, branch-identity and branch-doctor test files: 243 passed, 0 failed (these use their own test database).

**Not possible on this database:** it holds no clinic and no Owner, so Fees, Branch prices and Where patients pay could not be opened as Owner here, and the bill/UPI/fee backfill had no data to act on. Those pages were walked as Owner on the QA copy earlier, and the data logic was rehearsed on MySQL as above.

**Not done, by instruction:** no commit, push or deploy; the eight other migrations were not run.

---

## Official closure (15 December 2026)

# DENTAL PHASE 1: OFFICIALLY CLOSED

The owner approved the official closure of Dental Phase 1 on 15 December 2026. Phase 1 is closed and is not reopened for unrelated Phase 2 work.

### Verified facts

- All approved Phase 1 implementation packages (1 to 6) are complete.
- Five approved migrations ran successfully on `oralcares_saas` (127.0.0.1:3307, MySQL 8.0.46, local development), each by its own path and verified before the next: rooms parent, fee versions table, bill-line fee columns, fee backfill, UPI snapshot and branch payment settings.
- MySQL 8.0.46 migration verification is complete: restore of the backup into an isolated database on the same engine, migrate, backfill, rollback, re-migrate and a repeated backfill, with bill, line and financial totals identical throughout.
- 243 focused post-migration tests passed (Billing, branch identity, branch doctor lists), 0 failed.
- Final full regression before the migration, in one run after the last code change: **6147 passed, 9 skipped, 0 failed** (40,647 assertions). It was not combined with any other run.
- Backup verified: `C:\Users\R.C Gandhi03\oralcares-backups\oralcares_saas-pre-phase1-20261215.sql`, 31,004,902 bytes, SHA-256 `55cb8a70ec19531efe6c847acb951607d52751d0fec32438ac43bbaed072fd98` (re-checked before the run and again before the rehearsal database was dropped). The file is untouched.
- The temporary rehearsal database `oralcares_phase1_rehearsal` was dropped on the owner's instruction. No other database was changed.
- Eight unrelated migrations remain Pending and untouched: six clinical (12_12_090000, 12_12_091534, 12_12_202528, 12_12_223731, 12_13_090000, 12_13_120000) and two Company Portal (12_13_150853, 12_15_125614).
- The fee-rules switch remains OFF. No clinic fee activation has been authorized.
- Company Portal remains protected: none of its files or migrations were modified by Phase 1.
- Physio commercial pricing and clinical workflows are unchanged; Physio never uses the Dental fee rules.
- No commit, push or deployment was performed. Nothing is staged.

### Remaining limitations (stated honestly)

1. The actual dev database holds no clinic (and no Owner), so no Owner browser check was possible against it. Owner pages were verified on the QA copy and the data logic on the MySQL rehearsal.
2. Browser verification of the desk fee quote with the fee rules switched ON is still outstanding (covered by tests only).
3. PDF downloads and Physio pages were not browser-verified.
4. TypeScript reports 18 errors, all in three legacy, unimported OVS files (`ovs/calendar/scheduler.tsx`, `ovs/patterns/odontogram.tsx`, `ovs/patterns/prescription-builder.tsx`). They are outside Phase 1 scope; none are in Phase 1 files.
5. The WhatsApp provider assumption remains documented: no template text was changed, and provider confirmation is still an assumption.
6. Departments stay clinic-wide, and in a clinic with two or more active branches a doctor must be placed at a branch to appear there (documented earlier in this page set).

### Still needing a separate owner decision

Which Dental clinics get the fee-rules switch ON; any production migration; commit, push and deployment.
