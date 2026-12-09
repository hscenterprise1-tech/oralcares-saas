# P0 blocker work: checkpoint before changes (2026-12-06)

## Repository state

- Branch `wip/m0-snapshot-2026-10-22`; HEAD `399b703` (2026-12-05 18:31). Recent: `aae5397`, `4c45a9f`.
- All commits are authored "Antigravity", so git cannot tell the sessions apart. Ownership below comes from this session's own record and file times.
- No stashes. Nothing committed or pushed by this session.
- Backup of the tracked diff and untracked files (except `screenshots/`) is in this session's scratchpad, `checkpoint-p0/`. It is temporary storage.

## Uncommitted: Company audit safe fixes (this session, preserved)

| Fix | Files |
|---|---|
| S2 ended staff lose access | `CompanyPortalMiddleware.php`, `EndedStaffAccessTest.php` |
| S3a no company role for clinic users; role changes audited | `RoleController.php`, `CompanyRoleService.php`, `StructureAndRolesTest.php` |
| D1 permission cache in role seeder | `CompanyRoleCatalogueSeeder.php`, `CompanyRoleCatalogueSeederTest.php` |
| L1 lead cannot be created as Won | `StoreLeadRequest.php`, `LeadControllerTest.php` |
| L3 provisioning transaction | `CustomerProvisioningEngine.php`, `CustomerProvisioningFoundationTest.php` |
| W1 stale CSRF token on uploads | `resources/js/lib/xsrf.ts` and five components |
| F6 dashboard caption | `CompanyDashboardService.php` |

Test expectations changed with S2: `DailyCheckInTest.php`, `RenewalWorkspaceRebuildTest.php` (query limit 26 to 27).

Report: `company-portal-audit-2026-12-05.md`.

## Uncommitted: another session (Clinic work, not touched here)

`.claude/launch.json`, `.env.example`, `BackfillLegacySubscriptions.php`, `SecurityProductionCheck.php`, `Clinic/Admin/BranchController.php`, `EnforceSubscriptionWindow.php`, `EntitlementResolver.php`, `ResourceLimitService.php`, `SearchRepository.php`, `ClinicNavigation.php`, `config/security.php`, `routes/web.php`, `SecurityControlsTest.php`, `clinic-dental-audit-2026-12-05.md`, `BranchRaceTest.php`, `BranchLimitTest.php`, `ModuleEntitlementTest.php`, `RequiredSubscriptionTest.php`.

`screenshots/` is older and not from this session.

## Test baseline

Last full run (2026-12-05): 5,145 passed, 9 skipped, 1 failed. The failure was `Clinic/Security/AuditTrailIntegrityTest`, which asserts a short string is absent from random hex; it passed three reruns and was not changed. The other session has edited files since.

## Limits for this work

- No existing financial data is modified without approval of a preview report.
- No Clinic Portal changes. `routes/web.php` is shared: any route added there is appended without altering the other session's lines.
