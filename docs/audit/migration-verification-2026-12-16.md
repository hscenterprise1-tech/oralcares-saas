# Two migrations on the development database — 16 December 2026

Database: `oralcares_saas`, MySQL 8.0.46, `127.0.0.1:3307`. Staging and production were not touched. Nothing was committed or pushed.

## 1. Migrations and dependencies

| File | Needs | Present before the run |
|---|---|---|
| `2026_12_16_090000_add_imaging_manage_clinic_permission.php` | Spatie permission tables, the "Clinic Admin" role | yes |
| `2026_12_17_090000_create_patient_coverages_table.php` | `clinics`, `patients`, `clinic_employees`, `users` | yes |

Neither depends on any of the nine other pending migrations.

## 2. Backup

- File: `C:\Projects\oralcares-backups\oralcares_saas-2026-12-16-before-coverage-imaging.sql` (31,013,428 bytes)
- SHA-256: `9411d6ba113dcc780138fcc3d070b631644641ef57995b483285760462ef8b56`
- Verified by restoring into a temporary database: 349 of 349 tables, 314,191 rows, identical row counts and checksums, both triggers. The temporary database was dropped afterwards.

## 3. Rehearsal on the restored copy

Migrate, roll back, remove the permission by hand, migrate again: all succeeded. After the full rollback the only difference from the backup was one cache entry.

## 4. Run on `oralcares_saas`

```
2026_12_16_090000_add_imaging_manage_clinic_permission ... 36.22ms DONE
2026_12_17_090000_create_patient_coverages_table ....... 663.96ms DONE
```

Both are batch 215. The nine other migrations (12–15 December) are still pending.

## 5. Verification

- `patient_coverages`: InnoDB, utf8mb4_unicode_ci, 15 columns, empty.
- Indexes: primary key, `patient_coverages_reach_idx (clinic_id, covering_doctor_id, status, expires_at)`, `patient_coverages_patient_idx (patient_id, status)`, and one for each other foreign key.
- Foreign keys: `clinic_id`, `patient_id`, `covering_doctor_id` cascade; `original_doctor_id` sets null; `created_by`, `revoked_by` restrict. A row naming missing records is refused (tried on the copy).
- Permission: `imaging.manage` (id 167), held by Clinic Admin only.
- The doctor reach query, with the cover table, runs on MySQL.

## 6. Existing data

- 345 of the 349 earlier tables are identical. The four that changed: `migrations` (+2), `spatie_permissions` (+1), `spatie_role_has_permissions` (+1), `cache` (permission cache cleared).
- Compared row by row with a fresh restore of the backup: no earlier permission, role grant or migration row is missing or altered.
- `users` 1 and `organizations` 1, unchanged. **The development database holds no clinics, patients, employees or clinic memberships**, both before and after, so there was no clinic or patient data to affect, and the screens cannot be tried on it until a clinic is created.

## 7. Tests

114 passed (2,237 assertions): doctor access and cover, patient merge, permission dashboard (including the X-Ray role), X-ray review, X-ray records, clinical imaging, prescriptions and imaging, investigations.

These run on an in-memory SQLite database, not on `oralcares_saas`; the dev database was unchanged by the run.

## 8. Rollback

1. Drop the cover table and forget both migrations (any cover given by then is lost):
   ```powershell
   php artisan migrate:rollback --batch=215
   ```
2. The imaging migration's rollback deliberately leaves the permission. To remove it too:
   ```sql
   DELETE FROM spatie_role_has_permissions WHERE permission_id = 167;
   DELETE FROM spatie_permissions WHERE id = 167;
   ```
   then
   ```powershell
   php artisan permission:cache-reset
   ```
3. Last resort: restore the backup into an **empty** database. It overwrites everything written since 18:40.

## Still open

The nine pending migrations add columns and tables the current code expects, so some screens may fail on this database until they are reviewed and run.
