# Dental migrations on the development database (22 Dec 2026)

Approved by the owner for the **development database only**. All nine ran. Nothing was run on staging or production, and nothing was committed or pushed.

## Target

| | |
|---|---|
| Database | `oralcares_saas` |
| Server | MySQL 8.0.46 on `127.0.0.1:3307`, host `LAPTOP-7C7FG6J5` |
| Environment | `APP_ENV=local`, `APP_URL=http://localhost:8000`, no cached config |
| Before | 9 pending, exactly the approved ones |
| After | 0 pending (batches 220 to 228, one per migration) |
| Run | 22:44:22 to 22:44:35 |

**What this database holds:** 1 organisation, 1 user, **no clinic, no staff, no patient**. It was emptied on 2 Dec. So "existing records stay intact" is true, but there are no clinical records in it to lose.

## Backup

| | |
|---|---|
| File | `C:\Projects\oralcares-backups\oralcares_saas-2026-12-22-224159-before-dental-9-migrations.sql` |
| Size | 31,020,966 bytes |
| SHA-256 | `52ddec1e9dbcb0cc6639285fee470d4d986daf90a735a99cc2d4e8908c47326c` |
| Dump completed | 22:42:06 |
| Restore test | Restored into `oralcares_restore_check_20261222`: 350 of 350 tables, 314,215 rows, row count and `CHECKSUM TABLE` identical for every table |
| Before and after snapshots | `…-224159-before-snapshot.json`, `…-224159-after-snapshot.json`, beside the backup |

## Patient merge migration

`patient_merges` had **0 rows**, so no patient had been merged twice, no history could be lost and the rollback's one-merge-per-patient rule could be restored. After the migration, `patient_merges_source_unique` is gone and `patient_merges_source_index` is in place (it repeats the index the foreign key already had; harmless).

## Results

Rehearsed first on the restored copy (9 of 9), then run on the development database.

| # | Migration | Result |
|---|---|---|
| 1 | `2026_12_12_090000_add_workspace_draft_to_clinical_encounters_table` | Done |
| 2 | `2026_12_12_091534_create_clinic_shifts_table` | Done |
| 3 | `2026_12_12_202528_add_examination_findings_to_clinical_encounters_table` | Done |
| 4 | `2026_12_12_223731_add_approval_and_details_to_treatment_plans` | Done |
| 5 | `2026_12_13_090000_add_sitting_record_and_treatment_sign_off` | Done |
| 6 | `2026_12_13_120000_add_quantity_to_prescription_items_and_record_to_images` | Done |
| 7 | `2026_12_15_231117_add_employment_details_to_clinic_employees` | Done |
| 8 | `2026_12_17_140000_add_reversal_to_patient_merges_table` | Done |
| 9 | `2026_12_22_090000_add_department_work_clinic_permissions` | Done |

## Checks after

- 43 new columns present, none missing; 9 foreign keys; the unique employee code per clinic; `clinic_shifts` created.
- Row counts changed only in `migrations` (+9), `spatie_permissions` (+2), `spatie_role_has_permissions` (+2) and `cache` (-1). Every older row in the affected tables is byte-for-byte the same over its old columns.
- `diagnostics.manage` and `dental_lab.manage` exist and the Clinic Admin role holds both. An owner holds every permission by code, not by role row; the development database has no owner to sign in as.
- The application boots on this database: clinic sign-in, company sign-in and forgot password load (200); the dashboard sends a signed-out visitor to sign in.

## Screens and write flows

The development database has no clinic, so the screens could not be exercised on it without creating accounts. They were exercised on the **temporary copy** (migrated the same way), seeded with browser test data, served by the app on MySQL 8.

- 24 affected addresses by 8 logins: no server error.
- Writes that landed: visit draft saved and visit finished with a prescription quantity; prescription print; staff employee ID, designation, employment type and emergency contact; a shift; X-ray call, start and result; lab result; dental lab sent, acknowledged, design; a patient merge and its undo; the Reports and documents list.

## Tests

| Run | Result |
|---|---|
| Consultations, Treatments, Dental, Staff, Patients, Departments (SQLite, as the project runs them) | 990 passed, 1 skipped, 0 failed |
| MySQL concurrency suite (`phpunit.mysql.xml`, isolated database `oralcares_concurrency_test`) | **33 passed, 18 failed** |

The 18 failures are in the money race tests. Those tests act as a Clinic Admin, who has held no money permission since the 16 Dec change, so the requests are refused with 403 before any race happens; the failures I read are all of this kind, and the others follow from a refused request. The tests date from 10 Dec. This is not caused by these migrations, but it means **double-payment protection is not currently proven on MySQL**. Not changed here.

## Found while checking (not caused by the migrations)

**Messages fall back to SMS.** When a clinic's WhatsApp does not carry a template, the after-visit, prescription, feedback and bill messages are queued as `sms` (`PatientMessaging::channelFor`), and the visit screen shows them as "Waiting to go · SMS". No SMS provider is connected: at send time `NotificationService` marks them **skipped**, so nothing is sent and nothing claims to be delivered. It still breaks the pilot's WhatsApp-only rule, and until the message is processed a doctor can believe the patient will be told. Appointment reminders are not affected (WhatsApp or nothing). Not fixed.

*Both findings above were fixed on 23 Dec 2026 and are written up in `dental-phase-2-final-audit.md` (Remediation section).*

## What else was touched

- `oralcares_restore_check_20261222` (temporary copy): the nine migrations, then browser test data with the `Patient360BrowserTestSeeder` and a few extra records. **Still there**, waiting for your word before it is dropped.
- `oralcares_concurrency_test` (the project's test database): brought up to date with `migrate`, then used by the concurrency tests.
- No `fresh`, `reset`, `refresh`, seed, delete or truncate was run on `oralcares_saas`.

## Rollback

Restore the backup file above into `oralcares_saas` (the safest way). Do not use `migrate:rollback` once real data has been entered in the new columns.
