# Company Portal: git isolation and pending-migration safety report

22 December 2026, Phase 1 review, decision H. No application code was changed. No migration was run on the real development database. Production was not touched.

## 1. Git: what is in the working tree

Branch `wip/m0-snapshot-2026-10-22`, last commit `3584198`. The tree held **687 entries** when inspected (it was 674 in the morning: other sessions are still working in it).

| Class | Entries | How classified |
|---|---|---|
| Clinic (code, tests, views) | about 566 | Path contains clinic, patient, reception, staff, appointment, dental, physio, treatment, clinical, queue, billing and similar; spot-checked |
| Company code and tests | 36 paths | Listed in section 2 |
| Shared files | 10 | Section 3; every hunk read |
| Documentation | about 54 | Clinic audit documents, Company handover documents, this phase's documents |
| Other (launch config, screenshots) | a few | Left alone |

## 2. The Company-only set (isolated)

36 paths: 32 modified, 2 deleted (the unused `dashboard-data.ts` and `modalStyles.ts`, deleted in the earlier Company session and staged), 2 new test files (`PackageGstWordingTest.php`, `MarketingInstagramSettingsParityTest.php`).

Areas: Company package pages and controller (GST wording), quotation and commercial pages, Company calendar views, Company dashboard and CRM dashboard, deals list, payments workspace, Marketing Instagram and WhatsApp pages, clinic WhatsApp (company side) page, design-kit action bar and module nav, `CrmMetricsService`, `FinanceWorkspaceService` (quotation status filter), `SalesTargetService`, `DealCommercialService`, `CommercialPageService`, `CompanyDashboardService`, and four Company tests.

**Proof of isolation.** A clean checkout of `3584198` in a separate git worktree (`C:\Projects\oc_iso`, now removed) received only this set as a patch. The six changed test files passed there (85 tests, 638 assertions). The whole `tests/Feature/Company` folder was then run against the same isolated tree: **2,660 passed, 13,504 assertions, 0 failures (704 seconds)**, the same result as the full mixed tree.

## 3. Shared files: no mixed hunks

| File | Change | Owner |
|---|---|---|
| `routes/web.php` | +144 −15, 32 hunks: Clinic controllers, expense, day-closing, department work, patient coverage, appointment edit routes | Clinic |
| `routes/console.php` | `patient-coverage:expire` schedule | Clinic |
| `app/Http/Middleware/HandleInertiaRequests.php` | dashboard preferences link, branch UPI | Clinic |
| `resources/css/app.css` | `.clinic-apple` dental frame | Clinic |
| `vite.config.js` | adds `upi-qr.ts` input | Clinic |
| `tests/Pest.php` | clinic money helper | Clinic |
| `app/Models/User.php` | `ClinicPermission::impliedBy` | Clinic |
| `.env.example` | clinic WhatsApp OTP variables | Clinic |
| `config/clinic_staff.php`, `config/clinic_whatsapp.php` | Clinic settings | Clinic |
| `app/Services/CrmMetricsService.php`, `FinanceWorkspaceService.php` | Company (included in section 2) | Company |

Result: every hunk in every shared file belongs to the Clinic side, so no hunk splitting is needed and none of those files is part of the Company commit.

## 4. Commit plan (decision D-G1)

1. **Commit A, Company code and tests:** the 36 paths in section 2 only.
2. **Commit B, Company documents:** the nine architecture documents, the rebuild inventory, this report, and the four untracked Company handover reports.
3. **Not committed:** all Clinic work (about 650 entries), `.claude/launch.json`, `screenshots/`, `docs/handover/screenshots/visual-qa/`, and the three untracked Clinic migrations. They remain exactly as they are, for the Clinic sessions to commit.

Result: **Commit A is `e73fdb8`** (36 files, Company only) and **Commit B is `708b95c`** (documents, revision 2). Revision 3 is a further documents-only commit. The temporary worktree and its copy of `vendor` were removed.

## 5. Pending migrations: inspection

Eleven migrations are pending on the development database (`oralcares_saas`). None was run on it.

| # | Migration | Side | In git | Change | Reversible | Notes and dependencies |
|---|---|---|---|---|---|---|
| 1 | `2026_12_12_090000_add_workspace_draft_to_clinical_encounters_table` | Clinic | yes | adds column | yes | needs `clinical_encounters` (exists) |
| 2 | `2026_12_12_091534_create_clinic_shifts_table` | Clinic | yes | new table, alters `clinic_duty_hours` | yes | unique `(clinic_id, name)` |
| 3 | `2026_12_12_202528_add_examination_findings_to_clinical_encounters_table` | Clinic | yes | adds column | yes | after #1 only by date; independent |
| 4 | `2026_12_12_223731_add_approval_and_details_to_treatment_plans` | Clinic | yes | adds columns to `treatment_plans`, `treatment_records` | yes | |
| 5 | `2026_12_13_090000_add_sitting_record_and_treatment_sign_off` | Clinic | yes | adds columns | yes | |
| 6 | `2026_12_13_120000_add_quantity_to_prescription_items_and_record_to_images` | Clinic | yes | adds columns | yes | |
| 7 | `2026_12_13_150853_grant_support_targets_permission_to_support_managers` | **Company** | yes | data: creates permission `manage-support-targets`, grants it to five roles | yes (deletes the permission) | Permission is absent today (not among the 174). Down removes it from everyone who holds it. **Reconciled in Revision 3** (permission matrix section 11): the Company role catalogue names it for exactly these five roles and nothing else differs between the catalogue and the seeded roles; the SLA route, gate and tests all expect it; until it runs, only the Master Admin can set SLA targets on the development database |
| 8 | `2026_12_15_125614_add_rejection_to_company_expenses` | **Company** | yes | adds `rejected_by` (foreign key to users, null on delete), `rejected_at`, `rejection_reason`, all nullable | yes | Code for expense rejection is already committed and needs these columns |
| 9 | `2026_12_15_231117_add_employment_details_to_clinic_employees` | Clinic | **no (untracked)** | adds columns, unique `(clinic_id, employee_code)` | yes | Unique key could fail if duplicate codes ever exist; column is new so existing rows are null |
| 10 | `2026_12_17_140000_add_reversal_to_patient_merges_table` | Clinic | **no (untracked)** | drops unique `patient_merges_source_unique`, adds `reverted_at`, `reverted_by` | yes, but `down()` re-adds the unique key and will fail if any merge has been reverted and the source merged again | The most delicate of the eleven |
| 11 | `2026_12_22_090000_add_department_work_clinic_permissions` | Clinic | **no (untracked)** | data: two clinic permissions granted to Clinic Admin | `down()` intentionally leaves them | Uses `ClinicPermission` enum from the uncommitted tree |

**Dependencies.** The eleven touch distinct tables, so there is no ordering conflict between them. Items 9 to 11 depend on code that is not committed; they should not be applied on any machine that lacks the Clinic working tree. Items 7 and 8 are the only Company ones.

## 6. Backups and rehearsal

| Item | Result |
|---|---|
| Fresh backup | `C:\Projects\oralcares-backups\oralcares_saas-2026-12-22-0213-before-phase1-migration-rehearsal.sql`, 31,035,645 bytes, taken with MySQL 8 `mysqldump` (single transaction, read-only) |
| Verification | File ends with "Dump completed on 2026-12-22 2:13:08"; contains 350 `CREATE TABLE` statements, equal to the 350 base tables in the live schema |
| Earlier backups | Latest before this was 17 December; five older dumps remain in the same folder |
| Rehearsal | A disposable database `oralcares_rehearsal` was created, the dump restored into it (350 tables, about 40 seconds), the application pointed at it by environment override and confirmed to target it |
| Apply | All 11 applied cleanly (longest 2 seconds) |
| Roll back | `migrate:rollback --step=11` rolled all 11 back cleanly |
| Re-apply | All 11 applied again; no pending migrations remained |
| Cleanup | `oralcares_rehearsal` dropped. The real database was never written to |
| Not rehearsed | Behaviour with production data volumes; the fix for rollback of migration 10 with reverted merges present |

**Recommendation (decision D-G2).** Apply 7 and 8 to the development database first (the Company ones), after the checkpoint commit, with a fresh backup taken immediately before. Apply 1 to 6 and 9 to 11 only when the Clinic sessions confirm their code is committed. Migration 10 should have its `down()` reviewed by the Clinic owner before it is applied anywhere that matters. No production database was touched, and none should be touched without the D2a and D10 decisions and a rehearsal on a production-shaped copy.

## 7. Revision 3 factual notes (22 December 2026)

- **Counts.** The tree holds 649 entries at this moment. Of these, 9 are the architecture documents revised in Revision 3 (not yet committed); the rest, about 640, are Clinic work and untouched. The Company code set is committed in `e73fdb8`; nothing Company-code remains uncommitted.
- **Superseded statement.** The 22 December rebuild inventory (`company-portal-rebuild-inventory-2026-12-22.md`) says the two removed files were "staged, not committed" and that 34 Company files had uncommitted changes. Both are superseded by commit `e73fdb8`. That inventory file was not edited.
- **Table count.** The schema has 350 base tables: 149 in the Company-domain catalogue and 201 others (database document section 0). This report's "350 `CREATE TABLE` statements" matches.
- **D-G2 stays open** and is a prerequisite for any Phase 2 code (roadmap section 1, condition b). Nothing in this report changes that: no migration has been applied to the development database.
- No code, database, migration, commit or Clinic file was changed to make Revision 3.

## 8. Worktree cleanup

The temporary worktree `C:\Projects\oc_iso` and its copy of `vendor` were created only for the isolation test and have been removed (`git worktree remove`, then the directory). `public/build` of the main project was checked afterwards and is intact.
