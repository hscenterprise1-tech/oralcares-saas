# Phase 2 — Handover (Staff, Doctors, Login access, Roles and permissions)

Date: 2026-12-16. Nothing is staged, committed or pushed. The dev database has not been migrated. Phase 3 has not been started.

## Where things live

| Concern | Files |
|---|---|
| Team screens | `resources/js/pages/ClinicPortal/Staff/{Overview,Doctors,Logins,Invitations,BranchAccess,SecurityActivity}.tsx`, `Index.tsx`, `Form.tsx`, `Show.tsx`, `components/{TeamTabs,ProfileTabs,BranchRolesModal,format,types}` |
| Controllers | `app/Http/Controllers/Clinic/Admin/{TeamOverview,LoginAccess,BranchAccess,SecurityActivity,Employee,EmployeeInvitation}Controller.php` |
| Services | `app/Services/Staff/`: `LoginAccess` (rows, invitations, unlock, end sessions), `SignInLocks`, `BranchRoles`, `SecurityActivity`, `TeamOverview`, `TeamLinks`, `StaffDirectory` (visibility), `StaffInvitationService`, `StaffProfileView` |
| Seats | `app/Services/ResourceLimitService.php` (`assertSeatAvailable`, add-ons) |
| Password links | `app/Services/Auth/ClinicPasswordTokenService.php` (single use, ends sessions on reset) |
| Sign-in | `app/Http/Requests/Auth/ClinicLoginRequest.php` (records failures for the lock view) |
| Routes | `routes/web.php`, group `clinic_permission:staff.manage` (`admin.team.overview`, `admin.logins.*`, `admin.invitations.*`, `admin.branch-access.*`, `admin.security-activity.index`) |
| Migration | `database/migrations/2026_12_15_231117_add_employment_details_to_clinic_employees.php` |
| Tests | `tests/Feature/Clinic/Staff/{LoginAccessTest,AccessSecurityTest,SeatEntitlementTest}.php`, `tests/Concurrency/StaffSeatRaceTest.php` |

## How to run the checks

```powershell
php artisan test --compact tests/Feature/Clinic/Staff
vendor/bin/pest -c phpunit.mysql.xml tests/Concurrency/StaffSeatRaceTest.php
```

The second needs `.env.concurrency` (already present, git-ignored) and the isolated MySQL database `oralcares_concurrency_test`. It refuses any other database. SQLite results are never evidence for locking behaviour.

## Isolated QA copy

`.claude/launch.json` has the entry `oralcares-qa-phase2` (SQLite file in the session scratchpad, `SESSION_DRIVER=database`, `CACHE_STORE=file`, mail to log, queue sync). Browse it as `http://phase2.localhost:8765`. Use your own hostname: other QA servers on `qa.localhost` share cookies across ports and will sign you out. The scratchpad is session-private and may be cleared.

## Things the next person must know

1. **Run order for the migration:** see the migration plan. Without it the new staff-form fields fail on save.
2. **Production settings that matter:** `SESSION_DRIVER=database`, a shared persistent `CACHE_STORE`, SMTP and a queue worker (`--queue=critical,…`). Without the first two, the active-device count and the lock view silently degrade (see limitations).
3. **Seat enforcement is in one place.** Anything new that gives a login a seat must call `ResourceLimitService::assertSeatAvailable` inside its transaction. Do not count seats in a controller.
4. **Visibility is in one place.** A new Team screen must scope by `StaffDirectory::visible/canSee` and re-check on every write.
5. **Owner Mode / password confirmation** guards role changes; the controller calls `OwnerMode::requireForSensitiveAction('staff.roles', …)`.
6. The audit writer scrubs secrets by key name. Do not put a token in a context key whose name does not contain one of the scrubbed words.
7. `tests/Feature/Clinic/Staff/LoginAccessTest.php` was created in this phase; it is untracked like the rest.

## Not done / handed back

Production-sized data check of the migration; a browser run of concurrent seat allocation (it is a MySQL test by nature). Resolved since the first handover: typed reasons, the three `FinancialRaceTest` failures (stale fixture, test fixed, security rule unchanged), browser runs of D, E, F, M, Q and per-role navigation. Phase 3 has not been started.

Added in the final pass: `AccessReason` (one reason rule everywhere), `ReasonField.tsx`, `DentalPhysioSeparationTest`, a role-before-invite rule in `StaffInvitationService::roleError`, a route-level refusal of physio-only permissions in `EnsureClinicPermission` (shared middleware, edited), and a page-level notice on Sign-in access / profile when a reactivation is refused for lack of a seat.
