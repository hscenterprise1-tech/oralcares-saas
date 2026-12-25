# Dental Phase 1: final consolidated handover (2026-12-15)

**FINAL STATUS (15 December 2026): DENTAL PHASE 1: OFFICIALLY CLOSED.** See "Official closure" at the end of this page. Where the text below says migrations were not yet run or approvals were pending, it describes the position before the closure and is superseded by the execution evidence and closure sections at the end.

Nothing is staged, committed, pushed or deployed. The five Phase 1 migrations have since been run on the local dev database `oralcares_saas` (see execution evidence). Phase 2 not started. Related pages: closure plan (section H), migration register and execution plan, changed-file inventory, architecture review (revision 5).

## 1. Verdict: READY FOR PHASE 1 CLOSURE, subject to the approval-required actions in section 6

All approved scope is built, the full suite is clean in one run, the role matrix and layouts were browser-verified, migrations and rollback were rehearsed on isolated copies. The only things left are actions that need your approval (running migrations, switching a clinic's fee rules on).

## 2. Complete items

- **Fees:** fee versions and history; doctor-at-branch, doctor, branch, clinic, not set order with explicit zero kept; New / Repeat / Follow-up / Emergency by the server with the case-closure rule; registration once per patient; desk quote with server re-check; itemised check-in and checkout lines (no duplicate consultation line); free follow-up window. Switch OFF by default, Physio never uses it.
- **Branch:** branch prices and "Use clinic price"; branch UPI ID and accepted methods; UPI snapshot on every bill (link, QR, print, reprint); impact count, password step-up, masked audit, explicit move of old unpaid bills; branch name on messages when the clinic has 2+ active branches; branch address and phone on the appointment slip (other documents already had them); branch-only doctor lists on desk, booking and patient page; filter count and "Clear all".
- **Item 17 (departments, special hours, code, email), reviewed against the original scope:** special hours, branch email, manager and a unique branch code (the slug) already exist in the Branches module and have tests (22 in `ClinicBranchManagementTest`). Per-branch departments were never an approved decision, so none was invented: departments remain clinic-wide (a limitation, section 7).
- Item 23 (audit only, Dental 403), V1 to V5, SeedPackageService removal: unchanged and closed.

## 3. Issues found and fixed this round

1. Page prop named `clinic` overwrote the shell's shared prop (blank page): renamed.
2. Password step-up exception was swallowed into a plain 403: now passes through, dialog confirmed in the browser.
3. Fee and UPI authority was clinic-wide only: a branch's fee or UPI now follows `settings.manage` at that branch, a clinic-wide change needs it at every branch.
4. Placed-nowhere doctors showed at every branch of a 2-branch clinic: now only while the clinic has one active branch.
5. No-op UPI/method saves wrote audit rows: skipped.
6. Five older fixtures assumed the legacy behaviour (doctor placed nowhere, UPI save without password, admin with one branch role): fixtures updated, no assertion weakened, nothing skipped.

## 4. Tests: one final run

**Full suite, single run after the last code change: 6147 passed, 9 skipped, 0 failed (40,647 assertions, 1,672 s).** The 9 skips are older and unchanged. Company Portal and Physio tests are inside that run.
Also: new Phase 1 tests 49 (ClinicFees 13, FeeRulesAtDesk 5, BranchPrices 3, BranchPayments 7, BranchIdentity 4, BranchDoctorLists 4, RoleMatrix 13); `FinancialPermissionGapsTest` (19) covers discounts, price override, catalogue and fee permissions for the shared Dental/Physio rules. Pint passes on all touched PHP; `npm run build` passes; `tsc` has 18 errors, all in three unimported legacy files (`ovs/calendar/scheduler.tsx`, `ovs/patterns/odontogram.tsx`, `ovs/patterns/prescription-builder.tsx`), none in Phase 1 files.

## 5. Browser QA evidence (QA copy, `qa.localhost`, real logins)

| Role | Pages answered (54 clinic pages) | Result |
|---|---|---|
| Owner | all allowed pages 200; Imaging 403 and My profile 404 by design | No overflow or blank at 375, 768, 1280 on all 54 |
| All-Branch Admin | 49 open, 5 owner-only 403 | 12 key pages clean at 375 and 1280 |
| Branch-limited admin | same pages; Fees / Branch prices / Payments open read-only; **fee, UPI and switch writes all 403** | |
| Doctor | clinical pages only; billing, reports, all admin and settings 403 | consultations, patients, plans, dashboard clean at 375, 768 |
| Receptionist | desk, queue, appointments, billing list; summary, expenses, reports, admin 403 | reception, queue, intake, day closing, appointments clean at 375, 768 |
| Billing staff | billing, reports, patients; desk, admin, settings 403 | billing, outstanding, reports clean at 375, 768 |

Also: UPI change flow (impact line, password dialog, save, masked audit); Billing "Filters 2" and "Clear all"; bill print renders branch header and the bill's own UPI in the QR. Not done in a browser: desk fee quote with rules ON (tests only), PDF downloads, Physio pages. The QA logo file returns 403 only because the PHP dev server does not serve the storage link (QA artefact).

## 6. Database and migrations

Details and exact commands: `phase-1-migration-register-2026-12-15.md`.
- 13 migrations pending on dev; Phase 1 owns 5 (rooms parent, fee table, bill item columns, fee backfill, UPI snapshot). Two are Company Portal migrations (keep out; the Company session already committed theirs as `3584198`).
- Rehearsed on isolated copies of the QA database: migrate; rollback of all four fee/UPI migrations (8 bills and 8 lines unchanged, tables and columns removed); re-migrate (3 fee rows); the new code ran on a pre-migration copy (bill created, paid, link resolves to the clinic's UPI ID). Backup and restore steps are in the register.
- Fee pages need their tables, so migrate before using Fees, Where patients pay, Branch prices.

**Approval-required actions (stopped here):**
1. Run migrations by path, in the register's order, after a backup.
2. Choose which Dental clinics get the fee-rules switch ON.
3. Commit (by explicit path) when you want it; never `git add -A`.

## 7. Known limitations and risks

- Departments are clinic-wide; special hours and branch code (slug) exist from the Branches module and were not re-built.
- 2+ active branches: a doctor must be placed to appear at a branch.
- Fee rules ON at the desk and PDF downloads were not clicked through in a browser.
- Provider confirmation for WhatsApp templates (V2) is still an assumption: no template text changed.
- The legacy `ovs` files fail `tsc` (unimported, deferred).
- The fee backfill makes a clinic's saved registration fee a disabled row; the owner turns it on.

## 8. Git status and protected files

No staged files. 220+ changed paths in the shared tree include other sessions' work (branch module, clinic login, dental UI, deleted `Rooms.tsx` and `Holidays.tsx` from another session). Company Portal files: none modified by me, none in `git status` (committed by their session). Full list: `phase-1-changed-files-2026-12-15.md`.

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
