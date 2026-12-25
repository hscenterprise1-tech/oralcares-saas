# Single-doctor compatibility fixes (G1–G5) — 17 December 2026

Follows `clinic-size-compatibility-2026-12-17.md`. Staging and production were not touched. Nothing was committed or pushed. **The two new migrations have not been run on any real database** (section 4).

## Verdict: READY

All five gaps are closed and verified. The two day-closing migrations were run on the development database on 17 December, with approval (`migration-verification-day-closing-2026-12-17.md`). Every other database needs them together with the code.

## 1. Status of each gap

| Gap | Status | What changed |
|---|---|---|
| G1 — owner pages open in Doctor Mode | **Fixed** | Roles, People & access, Access history (and preview, undo), Activity log, Plan, leave policy and the data pages now need the owner's privileges. Every method. A doctor-owner is asked for the password; anyone else is refused. |
| G2 — solo doctor needed Owner Mode for desk work | **Fixed (option 1)** | Doctor Mode holds the desk's patient work: register, search, repeat visit, check-in, queue, appointments, start visits. No billing list, refunds, day closing, expenses, payroll, money reports or settings. |
| G3 — billing staff could not close the day | **Fixed** | Three permissions: `day_closing.view`, `day_closing.perform`, `day_closing.approve`, per branch, for standard roles, custom roles and single logins. Taking payments gives none of them. Approve, correct and reopen added, all audited. |
| G4 — "See money reports" alone did nothing | **Genuine, fixed** | It now carries "See reports". |
| G5 — refusal told the owner to "ask an admin" | **Genuine, fixed** | It tells the owner to turn on Owner Mode. |

## 2. How G2 and G3 behave

**Doctor-owner in Doctor Mode**

- **Records stay a doctor's.** With another doctor in the clinic, the owner can register, find, book and check in any patient, but cannot open a colleague's patient record or visit. With no other doctor, every patient is theirs and all records open. The limit returns by itself when a second doctor joins.
- **Where someone else can run the desk** at that branch (decided from permissions, not role names), the Dashboard stays the doctor's: desk cards and desk quick actions are left out. The access itself stays, in the New menu and the sidebar. This follows "Owner-Doctor ka access automatically khatam na ho". If you want the access removed once a receptionist exists, that is a small change.
- With one doctor who is also the desk, counts that would appear twice are shown once.
- Home stays the doctor's day, not the Front Desk.
- The patient Messages page opens too, as it does for reception.

**Day closing**

| Who | Default after upgrade |
|---|---|
| Owner (not a doctor, or in Owner Mode) | view, perform, approve |
| Owner-doctor in Doctor Mode | none — closes in Owner Mode |
| Reception | view, perform (as before) |
| Billing staff | none until the owner grants |
| Clinic Admin | none until the owner grants; asks password to review |
| Custom role that could close before | keeps view and perform |
| Custom role that read closings in money reports, and a new "Accountant" role | view (read only) |

- Only the owner may approve a day they closed themselves.
- Reopening sends the day back to be counted again, on the same record. A reopened day counts as not closed in the report, the dashboard and the morning reminder.
- A correction needs a reason, keeps the day's payments as closed, and needs approving again.
- Every step writes the old and new figures to the security audit; the closing screen shows that history.

**Behaviour that changed on purpose**

- Billing staff no longer see the "Day closing status" card or closing report without `day_closing.view`.
- A one-doctor clinic's doctor-owner now has an "All" tab in Patients.

## 3. Tests

Whole test suite (Clinic, Company, Portal and the rest): **6375 passed, 1 failed, 9 skipped** (44,766 assertions, 21 minutes). The failure was `RoleDirectAccessTest`: its list did not yet say that an accountant may open the day closing to read it. The list was updated, a check that the accountant can neither close nor review was added, and both files passed (29 tests). No application code changed after the full run.

| Your case | Evidence |
|---|---|
| 1 Only owner-doctor · 2 + Reception · 3 + Billing · 4 Multiple doctors · 5 Multiple staff · 6 Custom roles | `ClinicSizeCompatibilityTest`: registration → appointment → check-in → visit → chart → prescription → bill → payment → refund → day close → repeat visit → messages. In shape 1 everything up to payment is done **without a password**. |
| 7 Owner Mode v Doctor Mode · 8 Direct URL and API | `SingleDoctorModeTest`: every owner page and write refused and unchanged; a route-by-route comparison shows Doctor Mode opens nothing a doctor cannot except desk work. |
| 9 Grant and revoke · 10 Branch isolation · 11 Closing and audit | `DayClosingPermissionsTest` (10 tests), with the existing `DayClosingTest`. |
| 12 Responsive | Browser, demo SQLite data: one-doctor screens (dashboard, New menu, front desk, New Case, booking, refusal) and Owner Mode screens (dashboard, roles, day closing) at 1440, 1024, 768, 390 and 360; two-login clinic at 1440 and 390; a closing walked through close → correct → reopen → close again at 390. No sideways scroll, no console error. Screenshots: `docs/audit/single-doctor-fixes-2026-12-17/`. |

Tests changed because the behaviour was changed by these decisions: `FrontDeskTest` (Doctor Mode now opens the desk), `RoleDashboardsTest` (billing has no closing card by default), `PatientDirectoryTabsTest` (its "no All tab" case now has a colleague doctor), `RoleDirectAccessTest` (the accountant may read the closings).

## 4. Migrations — run on development, needed elsewhere

| File | Why |
|---|---|
| `2026_12_17_130000_add_review_to_daily_cash_closings_table` | Four nullable columns: who approved or reopened a closing, and when. |
| `2026_12_17_130100_add_day_closing_permissions` | Creates the three permissions; keeps closing for reception and for whoever could close or read closings before. |

- **The code needs them.** Without them the day closing screen, the closing report and the status card fail, and reception cannot close. Ship code and migrations together.
- **Backup taken:** `C:\Projects\oralcares-backups\oralcares_saas-2026-12-17-before-day-closing.sql` (31,031,019 bytes), SHA-256 `648f9aad3c1d088503cdd77c38413c5113e9a72c8ba1fa31e4365036b9dcdee0`.
- **Rehearsed on restored copies (MySQL 8):** run, then rollback. With a test clinic: a custom front-desk role kept closing; a desk that had lost payment taking did not gain it; a Clinic Admin with the money reports got view only. Rollback left nothing behind. Temporary copies dropped.
- **On this database** the run adds three permissions, two grants to Reception and four columns. It holds no closing and no clinic-level change.
- **Rollback:** `php artisan migrate:rollback --batch=<batch shown by migrate:status>`. It removes the columns (with any approvals or reopenings recorded in them; the audit keeps the history) and every grant of the three permissions.

```powershell
php artisan migrate --path=database/migrations/2026_12_17_130000_add_review_to_daily_cash_closings_table.php --path=database/migrations/2026_12_17_130100_add_day_closing_permissions.php
```

The rollback of the earlier money-permission migration was also corrected to name the twelve permissions it removed, so it cannot hand out the new ones.

## 5. Remaining risks and limits

- The upgrade keeps closing by **role**. A login whose front desk and payment taking came from two different roles, or from single-login choices, needs the owner to grant day closing.
- Automated tests run on SQLite; MySQL was used for the migrations only.
- New Case was opened in the browser; submitting the whole journey was verified through the routes, not by typing in the browser.
- Real WhatsApp delivery and physiotherapy were not tested.
- The other databases still need the money-permission migration, with the check described in `migration-verification-money-permissions-2026-12-17.md`.
