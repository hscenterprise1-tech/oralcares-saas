# Day-closing migrations on the development database — 17 December 2026

`oralcares_saas` (MySQL 8.0.46, `127.0.0.1:3307`), approved for this database only. Staging and production were not touched. The development database was not rolled back. Nothing was committed or pushed.

## 1. Executed

| Migration | Batch | Time |
|---|---|---|
| `2026_12_17_130000_add_review_to_daily_cash_closings_table` | 217 | 449.71 ms |
| `2026_12_17_130100_add_day_closing_permissions` | 217 | 220.17 ms |

The nine migrations of 12–15 December are still pending.

## 2. Before the run

| Check | Result |
|---|---|
| Earlier backup `oralcares_saas-2026-12-17-before-day-closing.sql` | 31,031,019 bytes, SHA-256 `648f9aad3c1d088503cdd77c38413c5113e9a72c8ba1fa31e4365036b9dcdee0`, complete; restored: 350 tables, 2 triggers, identical to the live database |
| Fresh backup `oralcares_saas-2026-12-17-1012-before-day-closing-run.sql` | 31,031,019 bytes, SHA-256 `996b02bbeb9b652c417ee20b73665ae26d340b6170977fd5dcf6de661bf872c4`, restored and identical |
| Both migrations | Pending |
| `up()` | Four nullable columns with two foreign keys; three permission rows; two grants to Reception; carry-over inserts only. No table, column or business row is removed or changed |
| `down()` | Drops the four columns and removes the three permissions and their grants. Rollback only; not run |
| SQL preview | No `drop`, `truncate` or `update`; the only deletes are the permission cache entries |

Both backups are in `C:\Projects\oralcares-backups\`.

## 3. Database after the run

- **Columns** on `daily_cash_closings`, after `closed_at`: `reviewed_by` (bigint, null), `reviewed_at` (timestamp, null), `reopened_by` (bigint, null), `reopened_at` (timestamp, null).
- **Indexes and foreign keys:** `daily_cash_closings_reviewed_by_foreign` and `..._reopened_by_foreign` → `clinic_employees`, set null on delete. The unique branch-and-day index is unchanged.
- **Permissions:** `day_closing.view` (172), `day_closing.perform` (173), `day_closing.approve` (174).
- **Grants:** Receptionist gained view and perform. No other role changed; approve is held by nobody (the owner holds everything without a grant).
- **Data:** 346 of 350 tables identical to just before the run. Changed: `migrations` (+2), `spatie_permissions` (+3), `spatie_role_has_permissions` (+2), `cache`. No earlier permission, grant or migration row is missing or altered. Users 1, roles 31, clinics 0, closings 0. Both triggers present.

## 4. Workflows — on a copy of the migrated database (MySQL)

The development database holds no clinic, so the workflows ran on a restored copy with test clinics, through the real routes. **31 of 31 passed.**

| Area | Verified |
|---|---|
| Reception | Sees the ledger figure; a difference needs a reason; closes once; cannot approve or reopen |
| Owner | Performs, approves, corrects (needs approval again), reopens; the day is closed again on the same record; history and audit keep the old figures |
| Billing staff | No access while only taking payments; view grant gives view only; perform grant closes; revoke removes both |
| Accountant | Reads; close, approve, reopen and correct all refused |
| Self-approval | Button not offered to the closer; server refuses |
| Branches | Another branch has its own day; approve, reopen and correct from it give 404; a role held at one branch gives nothing at another; another clinic's owner gets 404 |
| Doctor-owner | Refused in Doctor Mode; closes in Owner Mode |
| Screens | Day closings report, owner dashboard and morning reminder run |

The copy was dropped. The development database was unchanged by these tests.

## 5. Automated tests

Day closing, permissions, single-doctor, clinic sizes, direct access and reports: **81 passed (1,693 assertions)**, on SQLite. The full suite ran earlier today (6,375 passed, 1 outdated expectation since corrected, 9 skipped); no application code has changed since.

## 6. Rollback (not run)

```powershell
php artisan migrate:rollback --batch=217
```

Batch 217 holds only these two. It removes the four columns, with any approvals or reopenings recorded in them (the security audit keeps the history), and every grant of the three permissions.

## 7. Elsewhere

Staging and production need these two migrations together with the code, and the money-permission migration with the check described in `migration-verification-money-permissions-2026-12-17.md`.
