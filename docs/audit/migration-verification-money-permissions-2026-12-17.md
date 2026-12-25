# Money-permission migration on the development database — 17 December 2026

`2026_12_16_120000_separate_money_permissions`, on `oralcares_saas` (MySQL 8.0.46, `127.0.0.1:3307`). Approved for this database only. No other migration was run. Staging and production were not touched. Nothing was committed or pushed.

## 1. What it does

`up()`: adds four permissions (`collections.view`, `expense.view`, `profit.view`, `reports.financial`); gives Receptionist `collections.view` and Billing Staff `collections.view` and `reports.financial`; removes every money permission from Clinic Admin (the intent of D2); copies the new view permissions to clinic custom roles and login grants that had the old ones.

`down()`: removes the four permissions and any grant of them, and gives Clinic Admin the other twelve money permissions again.

No table is created, altered or dropped. No bill, payment, expense, patient or user row is written. It depends on no pending migration.

## 2. Backup

- `C:\Projects\oralcares-backups\oralcares_saas-2026-12-17-before-money-permissions.sql` (31,016,285 bytes)
- SHA-256 `807a91ab9c8ee9f7a6d00315b931d9acbc9c01761961e8c99f5bdd0b89449b52`
- Restored into a temporary database: 350 of 350 tables, 314,195 rows, identical counts and checksums, both triggers. Temporary databases were dropped.

## 3. Role behaviour (rehearsed on the restored copy, with a test clinic)

Money permissions each login holds, asked as the application asks:

| Login | Before | After |
|---|---|---|
| Owner | 16 | 16 |
| Clinic Admin | 13 | **0** |
| Receptionist | 4 | 5 (+ money received) |
| Billing Staff | 6 | 8 (+ money received, money reports) |
| Doctor | 4 | 4 |
| Accountant (custom role made before the upgrade) | 6 | 9 (+ money received, money reports, profit) |

The owner then gave Clinic Admin "See the billing ledger": it held exactly that; taken back, none. Rollback on the copy restored every role grant exactly.

The test clinic existed only in the temporary copy.

## 4. Run

```
2026_12_16_120000_separate_money_permissions ... 569.32ms DONE   (batch 216)
```

## 5. Verification on `oralcares_saas`

- New permission rows: ids 168–171, guard `web`.
- Role grants changed: 12 removed from Clinic Admin; 1 added to Receptionist; 2 added to Billing Staff. No other role changed.
- Holders: `collections.view` Receptionist, Billing Staff; `reports.financial` Billing Staff; `expense.view`, `profit.view` nobody (the owner holds everything without a grant).
- 346 of 350 earlier tables identical. Changed: `migrations` (+1), `spatie_permissions` (+4), `spatie_role_has_permissions` (−9 net), `cache` (permission cache cleared).
- Compared with the backup: no earlier permission or migration row is missing or altered. `users`, roles, role assignments and `organizations` unchanged. The database still holds no clinic or patient.

## 6. Tests after the run

Role, permission, privacy and blocker tests: 180 passed (3743 assertions).

They run on in-memory SQLite. Behaviour on MySQL is section 3.

## 7. Rollback (not run)

```powershell
php artisan migrate:rollback --batch=216
```

On this database it restores exactly the previous grants: Clinic Admin held exactly the twelve permissions `down()` gives back. Any grant of the four new permissions made later would be removed. The backup restores everything, into an empty database.

## 8. Found while inspecting — before staging or production

The migration carries the new views to custom roles and login grants, **not** to a clinic's changes to a standard role. If an owner had given, say, Doctor "See the billing ledger", that doctor would not gain "money received" or "money reports". This database has no such changes. Check `clinic_role_permission_overrides` on the other databases first; if it has rows for money permissions, the migration should be extended.

## 9. Pending

The nine migrations of 12–15 December are still pending here.
