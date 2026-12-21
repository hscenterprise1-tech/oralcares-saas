# Company Portal: git isolation and pending-migration safety report

22 December 2026. Phase 1 final closure. Decision H of the owner's review.

**Scope and restrictions kept.** Documentation only. No application code was changed. No migration was run on the real development database. Production was not accessed. No Clinic file was changed. No reset, clean, rebase, cherry-pick, amend or other history-rewriting operation was used; every commit below is a new commit on top of the previous one.

## 1. Commits and their contents

Branch `wip/m0-snapshot-2026-10-22`. Parent of this work: `3584198` (existing, untouched).

| Commit | Type | Files | Contents |
|---|---|---|---|
| `e73fdb8` | Company code and tests | 36 (+503, −124) | 32 modified, 2 deleted (the unused `Company/dashboard-data.ts` and `Crm/Leads/components/modalStyles.ts`), 2 new tests. Company package GST wording, quotation and commercial pages, Company calendar views, Company and CRM dashboards, deals list, payments workspace, Marketing Instagram and WhatsApp pages, the company-side clinic WhatsApp page, design-kit action bar and module nav, `CrmMetricsService`, `FinanceWorkspaceService` (quotation status filter), `SalesTargetService`, `DealCommercialService`, `CommercialPageService`, `CompanyDashboardService`, `PackageController`, `QuotationController`, and four changed Company tests plus two new ones |
| `708b95c` | Documents, revision 2 | 15 (+3,153) | The nine architecture documents (first revision), the 22 December rebuild inventory, this report, and four earlier Company handover reports (`complete-visual-qa`, `final-repair`, `items-8-14`, `items-8-14-closure`) |
| `2d4e263` | Documents, revision 3 | 11 (+447, −67) | The nine architecture documents revised for the ten review findings, this report (factual corrections), and the Revision 3 submission document |
| `cb8e00d` | Final immutability alignment and report updates | 7 (+184, −107) | Parent `2d4e263`. Five architecture documents (master blueprint, database architecture, business workflows, module matrix, phase roadmap: the single financial-immutability definition and its alignment), this report (rewritten complete) and the submission document (status statement, final verification, blockers). The other four architecture documents (screen inventory, permission matrix, automation, integration) were unchanged in this commit |
| `a77a2f4` | Report wording correction | 2 (+4, −4) | Parent `cb8e00d`. Corrected the description of the final commit in this report and the submission report. Documentation only |
| Later correction commit | Decision J and review corrections | documents under `docs/` only | Records the owner's decision on invoice ledger posting and the corrections requested after review (commit verification list). Visible with `git log -- docs/audit/`; a report cannot contain the hash of the commit that contains it, and history was not rewritten to add it |

## 2. Company and Clinic isolation: confirmed

1. **Company set.** 36 paths, listed in `e73fdb8`. Selected by path (Company controllers, pages, services and tests) and by reading the diff of every shared file.
2. **Shared files contain no Company hunks.** Every hunk of `routes/web.php` (+144 −15, 32 hunks), `routes/console.php`, `HandleInertiaRequests.php`, `resources/css/app.css`, `vite.config.js`, `tests/Pest.php`, `app/Models/User.php`, `.env.example`, `config/clinic_staff.php` and `config/clinic_whatsapp.php` belongs to the Clinic side. None of them is in any commit made here. The two shared Company services (`CrmMetricsService`, `FinanceWorkspaceService`) contain only Company changes and are in `e73fdb8`.
3. **Test in isolation.** A clean checkout of `3584198` in a separate git worktree received only the Company set. The six changed test files passed (85 tests, 638 assertions), then the whole `tests/Feature/Company` folder passed there: **2,660 tests, 13,504 assertions, 0 failures** (704 seconds), the same as on the mixed tree. The worktree and its copy of `vendor` were removed afterwards, and the main project's `public/build` was checked intact.
4. **Path verification of the commits (repeated 22 December).** `e73fdb8` contains no path outside Company and Marketing files, the two shared Company services and Company tests (the one path matching "clinic" is `Company/Integrations/ClinicWhatsApp.tsx`, the Company-side page). `708b95c`, `2d4e263`, `cb8e00d` and `a77a2f4` contain only paths under `docs/`; `e73fdb8` is the single code checkpoint and committed the existing Company changes unmodified. No commit contains `routes/`, `database/`, `app/Models/User.php`, `config/` or any Clinic path.

## 3. Uncommitted Clinic change status (22 December 2026)

| Item | Count or state |
|---|---|
| Working-tree entries when counted | 645 |
| Of which the Company documents of this phase (uncommitted until the final closure commit) | 5 at that moment; none after that commit |
| Clinic and other entries outside the Company documents | about 640: 385 modified, 56 deleted, 199 untracked |
| Clinic changes touched by this programme | **None.** They are not modified, staged or committed by any step here. They keep changing because Clinic sessions are active in the same tree (the count moved from 674 to 687 to 649 to 645 during this work) |
| Index | Each commit staged only its own paths; nothing else was staged |
| Untracked Clinic migration files | **14**, listed in section 5.2 |

## 4. Backup verification evidence

| Check | Result |
|---|---|
| File | `C:\Projects\oralcares-backups\oralcares_saas-2026-12-22-0213-before-phase1-migration-rehearsal.sql` |
| Taken | 22 December 2026, 02:13, from the development database `oralcares_saas` (127.0.0.1:3307), read-only, single transaction, MySQL 8 `mysqldump` |
| Size | 31,035,645 bytes |
| SHA-256 | `a3b91b99351b05545d39b0f607666dc310e9bda343a4ab3d4dfa9f898507eac4` |
| Completeness | Ends with `-- Dump completed on 2026-12-22 2:13:08`; contains 350 `CREATE TABLE` statements, equal to the 350 base tables in `information_schema` |
| Restore proof | Restored into a new disposable database in about 40 seconds: 350 tables present; the application, pointed at that copy by an environment override, reported the copy's database name before anything ran |
| Earlier backups | Latest before this one: 17 December; five older dumps are in the same folder |
| First attempt | The XAMPP `mysqldump` could not authenticate against MySQL 8 (`caching_sha2_password`); the empty file was deleted; the MySQL Workbench client was used instead |
| Not verified | A restore on production-sized data; no production backup was seen |

## 5. The 11 pending migrations

All eleven are pending on the development database. None was applied to it. A disposable copy was used to rehearse them.

### 5.1 Inspection and rehearsal

Times are milliseconds on the copy (restored from the backup above). "Re-apply" means applied again after the rollback; every migration completed, and the final `migrate:status` showed 0 pending.

| # | Migration | Side | In git | Change | Apply | Roll back | Re-apply |
|---|---|---|---|---|---|---|---|
| 1 | `2026_12_12_090000_add_workspace_draft_to_clinical_encounters_table` | Clinic | yes | adds a column | 199 | 275 | done |
| 2 | `2026_12_12_091534_create_clinic_shifts_table` | Clinic | yes | new table; alters `clinic_duty_hours` | 130 | 62 | done |
| 3 | `2026_12_12_202528_add_examination_findings_to_clinical_encounters_table` | Clinic | yes | adds a column | 157 | 276 | done |
| 4 | `2026_12_12_223731_add_approval_and_details_to_treatment_plans` | Clinic | yes | adds columns to `treatment_plans`, `treatment_records` | 889 | 489 | done |
| 5 | `2026_12_13_090000_add_sitting_record_and_treatment_sign_off` | Clinic | yes | adds columns | 643 | 414 | done |
| 6 | `2026_12_13_120000_add_quantity_to_prescription_items_and_record_to_images` | Clinic | yes | adds columns | 169 | 186 | done |
| 7 | `2026_12_13_150853_grant_support_targets_permission_to_support_managers` | **Company** | yes | data: creates permission `manage-support-targets`, grants it to CEO, Super Admin, Operations Manager, Customer Success Manager, Support Manager | 558 | 19 | done |
| 8 | `2026_12_15_125614_add_rejection_to_company_expenses` | **Company** | yes | adds `rejected_by` (foreign key to users, null on delete), `rejected_at`, `rejection_reason`, all nullable | 167 | 110 | done |
| 9 | `2026_12_15_231117_add_employment_details_to_clinic_employees` | Clinic | **no (untracked)** | adds columns; unique `(clinic_id, employee_code)` | about 2,000 | about 1,000 | done |
| 10 | `2026_12_17_140000_add_reversal_to_patient_merges_table` | Clinic | **no (untracked)** | drops unique `patient_merges_source_unique`; adds `reverted_at`, `reverted_by` | 209 | 252 | done (125) |
| 11 | `2026_12_22_090000_add_department_work_clinic_permissions` | Clinic | **no (untracked)** | data: two clinic permissions granted to Clinic Admin | 30 | 10 | done (13) |

Dependencies: the eleven touch distinct tables, so there is no ordering conflict. Each depends only on tables that already exist. Migrations 9 to 11 depend on code that is not committed (11 uses the `ClinicPermission` enum from the uncommitted tree). Migration 7's effect on roles is reconciled in the permission matrix, section 11: the Company role catalogue and the seeded roles differ only by this permission on exactly those five roles.

Risks found: migration 10's `down()` re-adds a unique key and fails if any merge has been reverted and the source merged again; migration 9's unique key would fail if duplicate employee codes existed (the columns are new, so existing rows are null); migration 7's `down()` deletes the permission from every role that holds it. Not rehearsed: production-sized data.

### 5.2 Untracked Clinic migration files (finding)

14 migration files are untracked. **11 of them are already applied on the development database** (`2026_12_14_162653`, `2026_12_14_232421`, `2026_12_15_132601`, `2026_12_15_132603`, `2026_12_15_132604`, `2026_12_15_135032`, `2026_12_16_090000`, `2026_12_16_120000`, `2026_12_17_090000`, `2026_12_17_130000`, `2026_12_17_130100`) and **3 are pending** (migrations 9, 10 and 11 above). The development schema therefore contains changes whose migration files are not in git: a fresh install from git would lack them. This belongs to the Clinic sessions to commit; it was not touched here.

## 6. Execution restrictions for migrations 7 and 8, and for the Clinic migrations

These are conditions, not actions, and they were confirmed by the owner on 22 December 2026. Nothing below has been done. In addition: the 14 untracked Clinic migration files and the roughly 640 uncommitted Clinic changes are not touched; no bare `php artisan migrate` is run by anyone; Phase 2 code does not start.

**Migrations 7 and 8 (Company).**
1. **Not before decision D-G2 is recorded by the owner.** D-G2 must be resolved before any Phase 2 code starts.
2. **A fresh verified backup immediately before** (completion footer, table count equal to `information_schema`, checksum recorded, as in section 4).
3. **Run one file at a time with `--path`**, never a bare `php artisan migrate`, because a bare run would also execute the nine Clinic migrations, three of which depend on uncommitted code. Preview each first with `--pretend`.
4. **Check the target before running:** print the database name the application is connected to (`oralcares_saas` on 127.0.0.1:3307 is development). Never run against any other database without the owner's written approval.
5. **After migration 7:** 175 permissions; CEO 84, Super Admin 84, Operations Manager 50, Customer Success Manager 13, Support Manager 7; the SLA screen works for those five roles and is refused for Support Executive. **After migration 8:** three new nullable columns on `company_expenses`; expense rejection works.
6. **Reversal:** both have working `down()` methods; reversing 8 discards rejection data and reversing 7 removes the permission from all roles.
7. **Production:** never directly. A rehearsal on a production-shaped copy, a verified production backup and the owner's approval come first; time conversion (D2a) and payment repair (D10) are separate approvals.

**Clinic migrations (1 to 6, 9, 10, 11).**
1. **Company sessions do not run them.** They belong to the Clinic sessions.
2. Migrations 9, 10 and 11 must not be applied on any machine that lacks the Clinic working tree, and the Clinic sessions should commit those three files and the code they need first.
3. Migration 10's `down()` should be reviewed by its owner before it is applied anywhere that matters.
4. The 11 applied-but-untracked Clinic migrations (section 5.2) should be committed by the Clinic sessions.

## 7. Revision notes (22 December 2026)

- **Counts.** The schema has 350 base tables: 149 in the Company-domain catalogue and 201 others (database document section 0).
- **Superseded statement.** The 22 December rebuild inventory says the two removed files were "staged, not committed" and that 34 Company files were uncommitted. Both are superseded by `e73fdb8`; that file was not edited.
- **D-G2 stays open** and is a prerequisite for any Phase 2 code (roadmap section 1, condition b).
- **Decision J (22 December 2026).** The owner decided that invoice issue creates an immutable `commercial_invoices` record, that the ledger posting is made from that issued invoice under a unique source identity, that a repeat request verifies and returns the existing entry, that no `invoice_issued` event table is created, and that `generateInvoice()` becomes create-once in Phase 9. Recorded in the documents; no code changed.
- **Final closure round (`cb8e00d`).** Documentation only: the single definition of financial immutability (master blueprint 7.1.0), its alignment in the database document, workflows, module matrix and roadmap, and the completion of the two review reports.

## 8. Worktree cleanup

The temporary worktree `C:\Projects\oc_iso` and its copy of `vendor` were created only for the isolation test and have been removed (`git worktree remove`, then the directory). `git worktree list` shows only the main checkout.
