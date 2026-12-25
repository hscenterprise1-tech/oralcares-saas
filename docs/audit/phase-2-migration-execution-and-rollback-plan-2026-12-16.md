# Phase 2 — Migration review, execution plan and rollback plan

Date: 2026-12-16. **No migration has been run on the development or production database.** The only databases migrated in this phase are the in-memory SQLite test database and the isolated MySQL database `oralcares_concurrency_test` (restricted account, guarded by `ConcurrencyDatabase::assertIsolated()`).

## 1. The Phase 2 migration

`2026_12_15_231117_add_employment_details_to_clinic_employees` (uncommitted, written in Phase 2)

| Change | Detail |
|---|---|
| New columns on `clinic_employees` | `employee_code` varchar(30) null, `designation` varchar(100) null, `employment_type` varchar(30) null, `emergency_contact_name` varchar(120) null, `emergency_contact_phone` varchar(50) null |
| New index | unique `clinic_employees_clinic_code_unique` on (`clinic_id`, `employee_code`) — name is 35 characters, inside MySQL's 64 |
| Existing rows | All five columns are NULL; nothing is rewritten, no backfill |
| Locking | Adds nullable columns plus one index; on MySQL 8 this is online `ALGORITHM=INPLACE` for the columns; the index build scans the table once. `clinic_employees` is small (one row per staff member); dev currently has **0 rows** |
| `down()` | Drops the unique index first, then the five columns. **Data loss on rollback:** every employee ID, designation, employment type and emergency contact entered after the migration is lost |

### Verified on MySQL 8.0.46 (isolated database)

| Check | Result |
|---|---|
| Whole migration chain from scratch, including this one | Applied cleanly |
| Columns, types, nullability, collation | As above, `utf8mb4_unicode_ci` (case- and accent-insensitive) |
| Index | Unique on (clinic_id, employee_code) |
| Same ID, same clinic | Refused (duplicate key 1062) |
| `emp-1` beside `EMP-1`, same clinic | **Refused** (MySQL's collation treats them as equal) |
| `"EMP-1 "` with a trailing space | Refused (MySQL pads for comparison) |
| Same ID, other clinic | Allowed |
| Two rows with no ID in one clinic | Allowed (NULLs are distinct) |
| 31 characters | Refused (column is 30) |
| Rollback of this migration alone, then migrate again | Columns and index gone, then back; exit 0 both times |

SQLite compares case-sensitively and would have accepted `emp-1` next to `EMP-1`. The application now trims and upper-cases the ID before validating, so both databases behave the same (tested on SQLite; the MySQL result above is the check that the database agrees).

### Name conflicts and code references

No existing column or code uses these five names in a conflicting way (`PayrollController` uses `designation` only as an output key). Laravel's `ConvertEmptyStringsToNull` turns a blank form field into NULL, so a blank ID never collides.

## 2. All nine pending migrations on the development database

`php artisan migrate:status --pending` on dev lists nine. **Eight are not Phase 2 work**; they are already committed by earlier phases, and are pending only because nobody has migrated the dev database since. Running a plain `php artisan migrate` would apply all nine in this order.

| # | Migration | Origin (commit) | Effect | Depends on | Rollback |
|---|---|---|---|---|---|
| 1 | `2026_12_12_090000_add_workspace_draft_to_clinical_encounters_table` | 850af5b | + nullable json `workspace_draft` on `clinical_encounters` | `clinical_encounters` | drops the column (draft text lost) |
| 2 | `2026_12_12_091534_create_clinic_shifts_table` | 913f22a | new `clinic_shifts` (unique clinic+name); + nullable FK `clinic_shift_id` on `clinic_duty_hours` | `clinics`, `clinic_duty_hours` | drops FK/column then table (shifts lost) |
| 3 | `2026_12_12_202528_add_examination_findings_to_clinical_encounters_table` | 913f22a | + nullable json `examination_findings` | `clinical_encounters` | drops the column |
| 4 | `2026_12_12_223731_add_approval_and_details_to_treatment_plans` | 913f22a | 7 nullable columns/FKs on `treatment_plans`; 6 on `treatment_records` | `clinic_employees`, `consent_records`, `clinical_diagnoses` | drops FKs then columns |
| 5 | `2026_12_13_090000_add_sitting_record_and_treatment_sign_off` | 913f22a | 5 nullable columns/FK on `treatment_record_sittings`; 6 on `treatment_records` | `treatment_record_sittings`, `clinic_employees` | drops FKs then columns |
| 6 | `2026_12_13_120000_add_quantity_to_prescription_items_and_record_to_images` | 913f22a | + `quantity` on `prescription_items`; + `taken_on`, `image_kind`, `remarks` on `attached_documents` | those tables | drops the columns |
| 7 | `2026_12_13_150853_grant_support_targets_permission_to_support_managers` | 5fa4a2e | **data migration** (Company portal): creates a permission and grants it to support-manager roles | Spatie tables | deletes the permission |
| 8 | `2026_12_15_125614_add_rejection_to_company_expenses` | 3584198 | **Company portal**: + `rejected_by`, `rejected_at`, `rejection_reason` on `company_expenses` | `company_expenses`, `users` | drops FK and columns |
| 9 | `2026_12_15_231117_add_employment_details_to_clinic_employees` | **Phase 2** | see section 1 | `clinic_employees` | see section 1 |

All nine are additive (nullable columns, one new table, one permission). None drops or rewrites existing data. #7 and #8 belong to the Company portal and are outside Phase 2; running them is a separate decision.

All nine also applied cleanly on real MySQL 8 in the isolated database, in this order.

## 3. Recommended execution

Approval is required first. To apply **only** the Phase 2 migration, leaving the other eight pending:

```powershell
php artisan migrate --path=database/migrations/2026_12_15_231117_add_employment_details_to_clinic_employees.php
```

To apply all nine (recommended only if the owner wants the dev database current with the committed code):

```powershell
php artisan migrate
```

Before either: confirm `config('database.default')` and the database name, and take the usual backup. The migration is additive, so no downtime is needed; dev has no staff rows, so there is nothing to backfill.

Without this migration the staff form's employee ID, designation, employment type and emergency contact fields cannot be saved (the new columns would be missing). The Team overview, Doctors directory, Sign-in access, Invitations, Access by branch and Security activity do not depend on it.

## 4. Rollback plan

| Scope | Command | Effect |
|---|---|---|
| Phase 2 migration only | `php artisan migrate:rollback --path=database/migrations/2026_12_15_231117_add_employment_details_to_clinic_employees.php` | Drops the unique index and the five columns. **Entered IDs, designations, employment types and emergency contacts are lost.** Take an export first if any exist |
| Whole batch | `php artisan migrate:rollback` | Rolls back everything applied in the last `migrate` batch (up to all nine if run together). Not recommended: it includes Company-portal and clinical-column changes |

After a rollback, the staff form would fail on save until the code is rolled back as well (the code writes the new columns). Roll back the code and the migration together.

## 5. What this plan does not prove

- It was never run on the development database, so the dev `migrations` table is untouched.
- A real production-sized copy was not available; the check on MySQL used an empty isolated database plus rows inserted and rolled back by the checking script. The migration only adds nullable columns, so volume affects only index-build time.

## Re-confirmed at the end of the final pass (2026-12-16)

`php artisan migrate:status --pending` (read-only) on the development database lists nine pending migrations: eight from earlier work (`2026_12_12_090000` workspace draft, `2026_12_12_091534` clinic shifts, `2026_12_12_202528` examination findings, `2026_12_12_223731` treatment-plan approval, `2026_12_13_090000` sitting record, `2026_12_13_120000` prescription quantity, `2026_12_13_150853` support-targets permission [Company], `2026_12_15_125614` expense rejection [Company]) and the Phase 2 one (`2026_12_15_231117_add_employment_details_to_clinic_employees`). The final pass added **no new migration**. Nothing was run on the development or production database; only the isolated MySQL test database and an isolated SQLite QA copy were migrated.
