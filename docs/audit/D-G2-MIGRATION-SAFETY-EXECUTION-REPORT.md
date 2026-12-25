# D-G2 migration safety execution report

22 December 2026. Company Portal migrations 7 and 8, executed under the owner's authorization after a verified backup and a disposable-database rehearsal.

## 1. Executive verdict

**PASS.** All ten completion criteria are met: the backup is verified and was restored; both migrations passed rehearsal (apply, rollback, re-apply); both were applied alone, with their explicit paths, to the intended development database; database verification passes; the Company regression tests pass; Clinic work is untouched; nothing touched production; this report is written.

**D-G2 closure is recommended.** The limitations in section 14 are real but none is a mandatory condition: the most important is that the browser checks ran on the migrated disposable copy, because the real development database holds no usable login and no expenses.

| Item | Result |
|---|---|
| Migration 7 (`2026_12_13_150853_grant_support_targets_permission_to_support_managers`) | Applied alone to `oralcares_saas`, batch 218, 283 ms |
| Migration 8 (`2026_12_15_125614_add_rejection_to_company_expenses`) | Applied alone to `oralcares_saas`, batch 219, 188 ms |
| Backup | Verified, SHA-256 recorded, restored into a disposable database, schema and row counts equal for all 350 tables |
| Full Company suite | 2,660 passed, 13,504 assertions, 0 failed, exit 0 (after the migrations) |
| Clinic isolation | 177 Clinic-prefixed tables unchanged in schema and rows; no Clinic file touched; the 14 untracked Clinic migration files untouched |
| Production | Not accessed |
| Pending migrations left | 9, all Clinic |

## 2. Initial Git and environment snapshot

| Item | Value (taken before any change) |
|---|---|
| Branch | `wip/m0-snapshot-2026-10-22` |
| HEAD | `c329b7c4370cd37f0d5791138fb1a3d9e67e76ce` (docs: record decision J) |
| Working tree | 640 entries: 56 deleted, 385 modified, 199 untracked; staged: 0; stashes: 0 |
| Untracked migration files | 14 (all Clinic; 11 already applied on the development database, 3 pending) |
| Environment | `APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://localhost:8000` |
| Database | `oralcares_saas`, MySQL 8.0.46 at `127.0.0.1:3307`, user `root`, 350 base tables; `DB_DATABASE` was not overridden in the shell |
| Cache, session, queue, mail | `database`, `database`, `database`, `log` |
| Migration history before | 445 rows, highest batch 217; migrations 7 and 8 absent (pending); 11 pending in total |
| `company_expenses` before | 0 rows; no `rejected_*` columns; foreign keys to `users` (3) and `company_vendors` |
| Permissions before | 174; `manage-support-targets` absent; CEO 83, Super Admin 83, Operations Manager 49, Customer Success Manager 12, Support Manager 6, Support Executive 5; `spatie_role_has_permissions` 539 rows; `spatie_model_has_roles` 0 rows |
| Snapshot files | schema fingerprint and row counts of all 350 tables, taken twice (before the backup and immediately before execution) |

## 3. Exact migration filenames and paths

| # | Path | In git |
|---|---|---|
| 7 | `database/migrations/2026_12_13_150853_grant_support_targets_permission_to_support_managers.php` | yes (commit `5fa4a2e`) |
| 8 | `database/migrations/2026_12_15_125614_add_rejection_to_company_expenses.php` | yes (commit `3584198`) |

Both files are unchanged since commit; `php -l` reports no syntax errors for either.

## 4. Dependency and ownership findings

Ownership was checked from the file contents, not from the numbers.

- **Migration 7** uses Spatie `Permission::findOrCreate('manage-support-targets', 'web')` and gives it to the roles named in `ROLES`: CEO, Super Admin, Operations Manager, Customer Success Manager, Support Manager. All five are Company roles in the Company role catalogue. It touches only `spatie_permissions`, `spatie_role_has_permissions` and the Spatie cache keys in the `cache` table. Its `down()` deletes the permission. **Company-owned.**
- **Migration 8** adds `rejected_by` (nullable, foreign key to `users`, on delete set null), `rejected_at` and `rejection_reason varchar(500)` to `company_expenses`. `company_expenses` is a Company table (expense workflow). Its `down()` drops the foreign key and the three columns. **Company-owned.**
- **Dependencies:** neither depends on any other pending migration. They need only tables and columns that already exist (`company_expenses` with `paid_at`, `users`, `spatie_*`). They do not depend on each other. Neither touches a Clinic table or uses Clinic code.
- Neither had been applied; both were absent from `migrations`.

## 5. Backup details

| Item | Value |
|---|---|
| File | `C:\Projects\oralcares-backups\oralcares_saas-2026-12-22-033647-before-dg2-migrations-7-8.sql` |
| Taken | 22 December 2026, 03:36:47 to 03:36:51 (+05:30) from `oralcares_saas`, 127.0.0.1:3307, MySQL 8.0.46, `mysqldump` with `--single-transaction --routines --no-tablespaces`, read-only |
| Header | `-- Host: 127.0.0.1    Database: oralcares_saas`, `-- Server version 8.0.46` |
| Size | 31,035,645 bytes |
| SHA-256 | `ad70a79171b9cad7999e12e74bef7bbbdad4d787ce07197e3081ca62c2b180ab` |
| Structural validity | Ends with `-- Dump completed on 2026-12-22  3:36:51`; 350 `CREATE TABLE` statements, equal to the 350 base tables in `information_schema` |
| Re-verification | The checksum was recomputed immediately before the development execution and matched |
| Earlier backups | Unchanged, in the same folder (latest earlier: `...-2026-12-22-0213-before-phase1-migration-rehearsal.sql`) |

## 6. Restore verification evidence

- Created a new disposable database `oralcares_dg2_rehearsal` (utf8mb4, `utf8mb4_unicode_ci`) and restored the backup into it: 03:37:01 to 03:37:47 (46 seconds), no errors.
- The application, pointed at the copy by an environment override, reported `DB::getDatabaseName() = oralcares_dg2_rehearsal` before every rehearsal command (each command was guarded by a script that stops if the name differs).
- **Table inventory:** 350 base tables in the copy; the list of names equals the development list.
- **Row counts:** exact `count(*)` of every table equal on the development database and the copy (0 differences).
- **Schema:** a semantic comparison of all 350 tables through `information_schema` (columns, types, nullability, defaults, collations, indexes, foreign keys and rules) shows **0 differences**. A text comparison of `SHOW CREATE TABLE` flagged 43 tables; the only difference is cosmetic: the restored text carries an explicit `CHARACTER SET utf8mb4` on columns (a client character-set annotation from the restore), with the same collation, so the semantic comparison is the authoritative one.
- Conclusion: the backup is readable, complete, and can be used for recovery. The original database was only read during this step.

## 7. Disposable database rehearsal (on `oralcares_dg2_rehearsal` only)

Every command used an explicit `--path` and the confirmed target.

| Step | Result |
|---|---|
| `migrate --path=<m7> --pretend` | Showed: delete and read of the Spatie cache keys, select of `spatie_permissions`, `insert into spatie_permissions (guard_name, name, ...) values ('web', 'manage-support-targets', ...)`, select of the five roles. (In pretend mode the role query returns nothing, so the five grants are not displayed; see limitations.) |
| `migrate --path=<m7>` | DONE, 305 ms, exit 0. Permissions 174 to 175; `spatie_role_has_permissions` 539 to 544; migration row at batch 218 |
| Verification after 7 | Holders: CEO 84, Super Admin 84, Operations Manager 50, Customer Success Manager 13, Support Manager 7; Support Executive 5 (no grant) |
| `migrate --path=<m8> --pretend` | `alter table company_expenses add rejected_by bigint unsigned null after paid_at`; `add constraint company_expenses_rejected_by_foreign foreign key (rejected_by) references users (id) on delete set null`; `add rejected_at timestamp null`; `add rejection_reason varchar(500) null` |
| `migrate --path=<m8>` | DONE, 257 ms, exit 0. Columns `rejected_by bigint unsigned null`, `rejected_at timestamp null`, `rejection_reason varchar(500) null`; foreign key on delete set null; migration row at batch 219 |
| Schema effect on the copy | Compared with the restored copy: **only `company_expenses` changed in schema**. Row-count changes: `migrations` +2, `spatie_permissions` +1, `spatie_role_has_permissions` +5, `cache` −1 (the Spatie key cleared). Nothing else |
| Functional test in a rolled-back transaction | Rejection without a reason refused ("Say why the expense is being rejected."); rejection with a reason stored status `rejected`, actor, time, reason, with approved and paid times null; a query on the new columns returned the row; `manage-support-targets` allowed for Support Manager, Customer Success Manager, Operations Manager, CEO, Super Admin and refused for Support Executive and Sales Executive; the transaction rolled back and user, expense and role-assignment counts were identical before and after |
| Rollback of 8 | `migrate:rollback --path=<m8> --step=1`: DONE, 112 ms; the three columns gone; 7 untouched |
| Rollback of 7 | `migrate:rollback --path=<m7> --step=1`: DONE, 11 ms; permission gone; counts back to 174 permissions, 539 grants and the original role counts (83, 83, 49, 12, 6, 5) |
| Re-apply 7, then 8 | DONE, 322 ms and 185 ms; schema identical to the first application (semantic hash); permission id changed from 175 to 176 on the copy because the id was re-created, which has no effect |
| Pending afterwards | 9 (the Clinic ones) |
| Errors | None in output; no database error |

## 8. `--pretend` results on the development database

Run separately for each migration, with explicit paths, after the target and backup gates. The SQL is identical to the rehearsal (apart from timestamps and the cache expiry value): the migration 7 statements above and the four `alter table` statements of migration 8. After both pretend runs the development state was unchanged (both migrations still absent, no new columns, permission absent, 11 pending). No unexpected SQL, no data-loss statement.

## 9. Actual development database execution

| Step | Command shape | Result |
|---|---|---|
| Target gate | Printed `oralcares_saas @ 127.0.0.1:3307`, `APP_ENV=local`, no `DB_DATABASE` override in the shell; backup file present, checksum equal | Pass |
| Migration 7 | `php artisan migrate --path=database/migrations/2026_12_13_150853_grant_support_targets_permission_to_support_managers.php` | DONE, 283 ms, exit 0. Verified immediately before continuing |
| Migration 8 | `php artisan migrate --path=database/migrations/2026_12_15_125614_add_rejection_to_company_expenses.php` | DONE, 188 ms, exit 0. Verified immediately |

A bare `php artisan migrate` was never run, and the two migrations were never combined.

## 10. Schema and data integrity verification (development database)

| Check | Result |
|---|---|
| Migration history | Both present: 7 at batch 218, 8 at batch 219; 447 rows, highest batch 219 |
| New columns | `rejected_by bigint unsigned null`, `rejected_at timestamp null`, `rejection_reason varchar(500) null`, all default null; foreign key `company_expenses_rejected_by_foreign` to `users` on delete set null |
| Existing records | `company_expenses` had 0 rows and still has 0; all other row counts unchanged except those below |
| Row-count differences before and after (all 350 tables) | `migrations` 445 to 447, `spatie_permissions` 174 to 175, `spatie_role_has_permissions` 539 to 544. Nothing else |
| Schema differences before and after (all 350 tables, semantic) | `company_expenses` only |
| Permission | `manage-support-targets` present (id 175, guard `web`); held by CEO, Customer Success Manager, Operations Manager, Super Admin, Support Manager; not held by Support Executive |
| Existing roles and permissions unchanged | 539 grants not involving the new permission; their checksum (`e4affda4fd1f2e9761df170a0a5c538b`) equals the same checksum computed on the copy restored from the backup; checksum of the 174 other permission names equal (`002e6ef4c052d8bb42c0672df2f661f9`) |
| Integrity | `CHECK TABLE` OK for `company_expenses`, `spatie_permissions`, `spatie_role_has_permissions`, `migrations`; 0 orphan `rejected_by` values |
| Application queries | `CompanyExpense` scopes and filters on the new columns return (0 rows, no error); `Role::hasPermissionTo('manage-support-targets')` true for Support Manager, false for Support Executive |
| Fabricated data | None was created on the development database |

## 11. Company test results (run after the migrations)

| Area | Command | Exit | Result |
|---|---|---|---|
| Migration 7 grant, role limits, role catalogue | `php artisan test --compact tests/Feature/Company/People/CompanyRoleLimitsTest.php tests/Feature/Company/People/CompanyRoleCatalogueSeederTest.php` | 0 | 10 passed, 85 assertions |
| Support targets and operations | `... tests/Feature/Company/Operations/CustomerOperationsTest.php` | 0 | 20 passed, 139 assertions |
| Expense workflows, workplace, finance workspace | `... WorkplaceTest.php FinanceWorkspaceTest.php` | 0 | 57 passed, 385 assertions |
| Roles and permissions | `... StructureAndRolesTest.php RoleHomeTest.php LegacyPermissionBridgeTest.php SuperAdminBypassTest.php` | 0 | 80 passed, 270 assertions |
| Financial (payments, refunds, revenue, collections, void) | `... tests/Feature/Company/Finance` | 0 | 114 passed, 898 assertions |
| **Full Company suite** | `php artisan test --compact tests/Feature/Company` | **0** | **2,660 passed, 13,504 assertions, 0 failed, 0 skipped (692.76 s)** |
| Type check | `npx tsc --noEmit` | 1 | 18 errors, all in `resources/js/ovs/`, 0 in Company pages (the same 18 as before; no new error) |
| Frontend build | `npx vite build --outDir <scratch folder> --emptyOutDir` | 0 | Built in 19.7 s; `public/build` was not touched (its manifest hash was identical before and after) |
| PHP syntax | `php -l` on both migrations | 0 | No syntax errors |

Not run: Pint, because no PHP file was changed by this assignment. The tests use an in-memory SQLite database built from all migrations, so they prove the code and migration logic, not the development MySQL data; the development database was verified separately in section 10.

## 12. Browser verification results

Performed in the built-in browser against a local server (`http://qa.localhost:8791`, own host name so cookies stay separate) that ran the application on the **migrated disposable copy**, with outgoing network blocked, sync queue, mail to the log, cache in memory and sessions in the copy. Throwaway logins were generated on the copy only and removed; no credential appears in this report. The real development database was not browsed: it holds no known login.

| Check | Result |
|---|---|
| Finance Manager: Finance, Expenses page | Loads; cards, tabs, search and "Submit expense" present |
| Submit an expense (1,200) through the form | Saved; shown as Submitted; "Pending approval" card shows 1,200 |
| Reject it through the dialog with a reason | Dialog requires a reason; saved; row shows Rejected with "Reason: ..."; "Pending approval" returns to 0; database row shows status rejected, rejecting user, time, reason, approved and paid empty |
| Support Manager: Support page | Shows "Set response targets" and "Targets" |
| Save an Urgent first-reply target | Saved, toast "Response targets saved." |
| Support Executive: Support page | No targets controls; a direct POST to the targets route returned 403 |
| Master Admin: Dashboard, Finance overview, Expenses (shows the rejected expense), Roles list (18 roles), Support Manager role page ("7 permissions", lists "Manage support targets"), CRM overview, Payments, Support | All loaded with data; no broken buttons or layouts seen |
| Browser console | No application errors. The only errors were three deliberate or environmental ones: a 403 from an early attempt, a 403 from the Support Executive POST test, and a 419 from one sign-in submitted before the page had finished loading |

Three local servers were used in sequence, all bound to the copy. The first used a file cache and file sessions: it returned a 403 for a user who does have the permission, because the file cache is shared with other sessions' servers in this tree; I deleted the six cache files it had written and stopped it. The second used an in-memory cache with file sessions: the Finance Manager, Support Manager, Support Executive checks and the Master Admin dashboard, Finance overview and Support Manager role page ran here, until the Master Admin session was dropped (shared session files are the suspected cause, not reproduced). The third used an in-memory cache with database sessions: the Master Admin checks for Expenses, Roles, CRM overview, Payments and Support ran here without a drop. No result is taken from the first server.

## 13. Clinic isolation verification

- **Schema and data:** 177 tables with Clinic-related prefixes (clinic, patient, clinical, appointment, branch, inventory, lab, treatment, physio, queue, doctor, practitioner, staff, geo, ent, catalog, case, stock, orthodontic, periodontal, tooth, xray, allergy, analytics, whatsapp): 0 changed in schema or row count between the snapshot taken immediately before execution and the end state.
- **Migrations:** the 9 Clinic migrations are still pending and were not run (`migrate:status` shows 9 pending). The 14 untracked Clinic migration files were not opened for writing: their modification times are 14 to 22 December (the newest, `2026_12_22_090000...`, at 01:20 on 22 December, before this assignment started at about 03:30).
- **Files:** no Clinic file was modified by this assignment. Comparing `git status` before and after shows one difference: a new untracked Clinic test file, `tests/Feature/Clinic/Portal/BillingDashboardTest.php` (created 03:43 during the run). It was created by another session working in the same tree, not by me.
- **Cache hygiene:** my QA server had written six file-cache entries in `storage/framework/cache` (an ignored folder); those six files, and only those, were deleted.

## 14. Failures, limitations and unresolved risks

None of these blocks closure.

1. **Browser verification ran on the migrated disposable copy**, not the real development database (no known login; no expenses). The copy had the same schema and data as the backup plus the two migrations.
2. **`--pretend` cannot show the role grants** of migration 7, because the role query returns nothing in pretend mode. The grants were proven on the copy and on development by direct checks.
3. **Tests use SQLite in memory**, so the development MySQL is covered by the section 10 checks and not by the suite.
4. **The development database has no expenses**, so rejection behaviour was exercised on the copy (browser and rolled-back transaction), not on real development rows.
5. **Migration 7 clears the Spatie permission cache** (two keys in `cache`). That is expected; any running development session re-reads permissions.
6. **Concurrent Clinic activity:** other sessions are editing the same working tree (one new Clinic test file appeared). Row counts of Clinic activity tables could in principle change from other sessions; none did between the two fingerprints taken around this execution.
7. **Early-attempt browser problem:** described in section 12; shared `storage/framework` cache and sessions are a hazard for any QA server in this tree. Use an in-memory cache and database sessions.
8. **Nine Clinic migrations remain pending**, and 11 applied-but-untracked Clinic migration files exist on this database (earlier finding). Both belong to the Clinic team.
9. **Production** has not been touched and is not covered by this report: D2a, D10 and a rehearsal on a production-shaped copy remain separate steps.
10. **Nothing was committed**, as instructed. This report is the only new file.

## 15. Recovery procedure and backup location

**Backup:** `C:\Projects\oralcares-backups\oralcares_saas-2026-12-22-033647-before-dg2-migrations-7-8.sql`, SHA-256 `ad70a79171b9cad7999e12e74bef7bbbdad4d787ce07197e3081ca62c2b180ab` (state before either migration).

**Preferred, targeted undo (tested on the copy):** run in this order, one file at a time, after confirming the connected database name:
1. `php artisan migrate:rollback --path=database/migrations/2026_12_15_125614_add_rejection_to_company_expenses.php --step=1` (drops the three columns and the foreign key; discards any rejection data entered since).
2. `php artisan migrate:rollback --path=database/migrations/2026_12_13_150853_grant_support_targets_permission_to_support_managers.php --step=1` (deletes the permission from every role).
Then confirm 174 permissions, 539 grants, and that migrations 7 and 8 are absent from `migrations`. Both were rolled back and re-applied on the copy with identical results.

**Full restore (only if the database is damaged):** stop the application and the other sessions that write to it, create or empty the target, restore the backup with the MySQL 8 client, then verify the table count (350), the `migrations` count (445) and the checksum of the file before and after. Restore to a new database name first and switch only after verification. This returns the database to the state before D-G2 and loses every write made after 03:36:51 on 22 December. It has not been needed and was not run.

## 16. Final Git change inventory

| Item | State |
|---|---|
| HEAD | Unchanged: `c329b7c` |
| Commits made | None |
| Files created by this assignment | `docs/audit/D-G2-MIGRATION-SAFETY-EXECUTION-REPORT.md` (this report, untracked) |
| Tracked or untracked source files modified by this assignment | None |
| Initial snapshot 640 entries | Now 641 plus this report: the extra entry is the Clinic test file created by another session (section 13) |
| Staged files, stashes | 0, 0 |
| Extra git worktrees | None (one worktree: the main checkout) |
| Outside the repository | The backup file in `C:\Projects\oralcares-backups\`; evidence files in the session scratch folder (temporary); the disposable database `oralcares_dg2_rehearsal` was **dropped**; my QA server was stopped; throwaway credentials and the build output were deleted. `oralcares_concurrency_test` is an older database that was already there and was not touched |
| Company-only code or migration fix needed | None. No business logic or migration file was changed |

## 17. Explicit D-G2 closure recommendation

**Close D-G2 as PASS.** Migrations 7 and 8 are applied to the development database, with verified backup, verified restore, rehearsal and rollback, immediate verification, passing Company tests and untouched Clinic work. After the owner confirms, the documents should record it: master blueprint 12.2 (D-G2 row), roadmap section 1 condition (b), submission report section 5 and the safety report section 6, plus a note that the permission matrix counts are now live (175 permissions; role counts 84, 84, 50, 13, 7). Those edits were not made here because Phase 1 is still under the owner's review and nothing was to be committed.

## 18. Phase 2 readiness handover

Prepared from the nine approved architecture documents and the Phase 0 to 18 roadmap. **Phase 2 has not started.**

| Prerequisite | Status |
|---|---|
| Phase 1 formally closed by the owner | **Not yet recorded.** Revision 3 and the final closure round await the owner's acceptance. This is the remaining gate |
| D-G2 (migrations 7 and 8) | **Done** by this report |
| Company code checkpoint | Done (`e73fdb8`) |
| Clinic migrations, untracked Clinic migrations, Clinic changes | Not Company's; remain with the Clinic team. Company phases touch Company paths only |
| Phase 2 decisions still open | None blocks it. Decision A (design system) is made; D-I1 and others fall in later phases |

**Phase 2: Core Foundation and Design System (roadmap section 3).** Scope: one navy, teal and slate token file and the retirement of the six per-module accent pairs; the kit rules; the shell and navigation registry; error pages; splitting `routes/web.php` so Company routes live in `routes/company.php`; the audit-matrix test harness (every mutation route has an audit event); the settings shell. Acceptance: no hard-coded colours or module accents (a grep test), contrast AA, `NavigationPermissionAlignmentTest` passes, all 103 screens looked at on three widths.

**First steps when the owner approves:** (1) record Phase 1 closure and D-G2 in the documents in one documentation commit; (2) take the baseline browser walk of the 103 screens (deferred check D0-1) and an accessibility baseline (D0-7) before any restyle; (3) create the token file and the architecture test that forbids hard-coded colours; (4) restyle the kit in `Company/design` first, then pages by module; (5) split the routes file as its own single-writer change; (6) add the audit harness.

**Cautions for Phase 2:** `routes/web.php` and the design kit are single-writer files and the Clinic sessions also edit `routes/web.php`; coordinate before splitting. QA servers must use an in-memory cache and database sessions (section 14.7). The 9 pending Clinic migrations mean `php artisan migrate` is still unsafe to run bare. Keep the Company test suite (2,660 tests) as the regression gate; Phase 2 must not reduce it.
