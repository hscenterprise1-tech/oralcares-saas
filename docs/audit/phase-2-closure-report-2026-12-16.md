# Phase 2 — Closure report (Staff, Doctors, Login access, Roles and permissions)

Date: 2026-12-16 (final blocker-resolution pass).

## Verdict

**Ready, pending the two approvals only the owner can give.** Every engineering gate in the brief is met and evidenced: the three MySQL failures are resolved and the complete MySQL suite is green; the browser journeys were run in a real browser except one that cannot be (disclosed); the security re-audit found and fixed gaps; Dental/Physio separation holds at four layers. What remains is not engineering: running the Phase 2 migration on the development database (not run, by instruction) and the owner's closure approval. Nothing here claims production readiness: no production environment was verified, and the migration has not been run on dev, so the new employment fields do not work there yet.

| Gate | State |
|---|---|
| Three `FinancialRaceTest` failures | **Resolved.** Cause found and proven (stale fixture, password-confirmation gate); test fixed, security rule untouched; 7/7 |
| Complete MySQL concurrency suite | **51 passed, 0 failed (1855 assertions)** including the three seat races |
| Browser journeys | D, E, F, M, Q, reasons, role-before-invite, Receptionist / Billing / Doctor / East Admin / Owner navigation browser-run. R (simultaneous seat allocation) is **MySQL-only by nature** |
| Security re-audit | Done; two gaps found and fixed (role-less invitation; links in reasons), typed reasons added |
| Branch permissions | Pass (automated + browser F) |
| Dental/Physio separation | Pass; physio permissions module-gated and now refused at the route; Physio product untouched |
| Regression (SQLite) | Clinic Staff 201 passed; wide Clinic/Auth/Unit 2586 passed, 9 skipped, 0 failed (first run had 3 failures, fixed fixtures, see above); Company 2660 passed |
| Migration reviewed on MySQL and SQLite | Done; **not run on dev** (no approval) |
| Documents | Updated |
| Owner approval (migration, closure) | **Not given** |

## What the final pass found and changed

1. **FinancialRaceTest**: stale test fixture, not a code defect; fixed in the test.
2. **Typed reasons**: `AccessReason` — required to suspend / deactivate / resign, optional for sign-out / unlock / reactivate, 5–300 characters, links refused, kept in the audit as typed text.
3. **Invitation without a role** (found in the browser): a person invited with no role joined and was refused everywhere. Invitation and resend now require a role first.
4. **Physio permissions in Dental**: kept in the shared role definitions (removing them would break Physio), refused at the route for clinics without Physio (`EnsureClinicPermission`, shared middleware), plus the existing service and screen checks.
5. **Reactivation refused for lack of a seat** showed nothing on the page: now a visible notice (Sign-in access and profile).
6. **Pint** formatted `LoginAccess.php`, `StaffInvitationService.php` (import order) and `LoginAccessTest.php`; all are Phase 2 files.

### Existing tests changed (disclosed)

| File | Change | Why |
|---|---|---|
| `tests/Concurrency/FinancialRaceTest.php` | `withAdminConfirmed` for the three racing admins | Gate added after the test was written |
| `tests/Feature/Clinic/Staff/StaffManagementTest.php`, `LoginAccessTest.php`, `SeatEntitlementTest.php`, `AccessSecurityTest.php` | Status changes carry a reason; invited people get a role | New rules |
| `tests/Feature/Clinic/Admin/InvitationTest.php` | 3 fixtures give the invitee a role | New rule; surfaced by the wide regression run |

No test was deleted, skipped, weakened or suppressed.

## Rules followed

No staging, committing, pushing, stashing or reverting. No migration on the dev or production database. Only the isolated MySQL database and an isolated SQLite QA copy were migrated or written to (QA copy: plan limits raised and the QA dentist's password reset to the seeder default, both in the QA copy only). Physio, Company and Phase 1 code were not modified. No public pricing, plan limit or billing rule was changed. Phase 3 was not started. `pint --dirty` was not run in this pass.

One earlier disclosed slip: during the first Phase 2 pass I ran `pint --dirty`, which reformatted a few files I do not own (`Patient360Controller`, `PaymentRequestController`, `HandleInertiaRequests`, `BillingService`, import style in `routes/web.php`). The net diffs are formatting-only and nothing was reverted so as not to touch other uncommitted work.

## Working-tree inventory

322 paths are dirty (212 modified, 107 untracked, 3 deleted), up from 312 at the start of the pass: the difference is my new files (see below) plus other work streams; none were staged, committed, stashed or reverted.

**Phase 2 — mine, modified:** `EmployeeController`, `EmployeeInvitationController`, `StaffProfileController` (small), `ClinicLoginRequest`, `ClinicPasswordTokenService`, `ResourceLimitService`, `ClinicRolePermissions` (a label), `InvitationAcceptance`, `StaffEnrolment`, `StaffInvitationService`, `StaffProfileView`, `config/clinic_staff.php`, `routes/web.php` (Team routes only), `Staff/Form.tsx`, `Index.tsx`, `Show.tsx`, `components/ProfileTabs.tsx`, `components/types.ts`, tests `SeatEntitlementTest`, `StaffManagementTest`, `InvitationTest`, `FinancialRaceTest`, `.claude/launch.json` (QA entry only), **`app/Http/Middleware/EnsureClinicPermission.php`** (the physio route gate: a pre-existing file also carrying other work; my change is the one block at the top of `handle()` and its import).

**Phase 2 — mine, new:** controllers `TeamOverviewController`, `LoginAccessController`, `BranchAccessController`, `SecurityActivityController`; `StaffPasswordResetLinkMail` + view; services `AccessReason`, `BranchPlacement`, `BranchRoles`, `LoginAccess`, `SecurityActivity`, `SignInLocks`, `TeamLinks`, `TeamOverview`; the migration `2026_12_15_231117_add_employment_details_to_clinic_employees.php`; React `Overview`, `Doctors`, `Invitations`, `Logins`, `BranchAccess`, `SecurityActivity`, `components/BranchRolesModal`, `ReasonField`, `TeamTabs`, `format.ts`; tests `LoginAccessTest`, `AccessSecurityTest`, `DentalPhysioSeparationTest`, `StaffSeatRaceTest`; eleven `docs/audit/phase-2-*` documents.

**Not mine, left alone:** Phase 1 clinic/branch setup (Branches, Rooms, Holidays, Settings controllers and pages, `docs/audit/phase-1-*`), Company portal (`Company/Admin/PackageController`, `Crm/QuotationController`, expense rejection), Clinic expense, inventory, consultation, checkout, reception and Patient 360 controllers, `OwnerCommandCenter`, the three deleted files (`SeedPackageService.php`, `ClinicPortal/Admin/Rooms.tsx`, `Settings/Holidays.tsx`), untracked `screenshots/`, and the rest. `public/build` was rebuilt by me and is git-ignored.

**Confirm before committing:** `routes/web.php`, `ClinicPermission.php` and `EnsureClinicPermission.php` contain edits from more than one piece of work; `BranchPlacement.php` and `ClinicRolePermissions.php` were also touched by Phase 1. Commit them with someone who knows each.

## Acceptance criteria

| Criterion | Status |
|---|---|
| Ten screens, responsive, no horizontal overflow | Met (measured; last small additions seen, not re-measured at every width) |
| Branch-specific roles, per-branch editor, cross-branch denial | Met (automated + browser E, F) |
| Backend enforcement on every Team route and write | Met (role-by-page matrix test; browser probes for four roles) |
| Login lifecycle: unlock, sessions ended after suspend and reset | Met (automated + browser) |
| Seat concurrency safe | Met on MySQL (3 race tests, fail without the fix); browser covers the stale-tab refusal |
| No secrets in audit; typed reasons without friction | Met (tests; key scrub; links refused) |
| Dental users never get Physio functionality | Met (four layers; 4 tests; browser 403) |
| Migration reviewed, execution and rollback plan | Met; execution awaits approval |
| MySQL suite green | **Met: 51/51** |
| Owner approval of migration and closure | **Not given** |

## Remaining blockers

1. Owner approval, then running the Phase 2 migration on the dev database.
2. Owner approval to close Phase 2.

Limitations still disclosed in `phase-2-known-limitations-2026-12-16.md` (production `.env` must use database sessions and a shared cache; SMTP and queue worker for live email; MySQL 8 only; free-text reasons; not verified at production data size; concurrent allocation not a browser journey).

## Actions requiring approval

- Run only the Phase 2 migration on dev (command in the migration plan).
- Whether to also migrate the other eight pending migrations (not recommended as part of Phase 2).
- Staging and committing (nothing staged).
