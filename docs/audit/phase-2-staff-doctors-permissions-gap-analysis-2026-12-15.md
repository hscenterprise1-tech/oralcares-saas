# Phase 2: Staff, Doctors & Permissions: gap analysis

Date: 2026-12-15. Scope: Dental Clinic Portal only. Method: read the routes, controllers, services, models, pages and tests listed below. Nothing here was exercised in a browser yet, so "COMPLETE" means "built and read in code"; the test run and the browser walk are reported separately.

Status words: COMPLETE (built, reads correct) / PARTIAL (built, a named piece missing) / MISSING / BROKEN / NOT VERIFIED (exists, not yet exercised).

## What already exists (reuse, do not rebuild)

| Area | Where |
|---|---|
| Staff CRUD, status, delete guard | `Clinic/Admin/EmployeeController`, `StaffEnrolment`, `StaffDirectory`, route group `admin.employees.*` behind `clinic_permission:staff.manage` |
| One staff record for doctor and non-doctor | `clinic_employees` + `doctor_profiles` (Practitioner, `clinic_employee_id`). A doctor without a login is a `ClinicEmployee` with `user_id = null` |
| Practitioner record (registration, qualifications, specialties, services, weekly hours) | `StaffProfileController`, `practitioner.manage` |
| Documents, checklist, verify/reject | `StaffDocumentController`, `StaffDocumentService`, `StaffDocumentChecklist` |
| Invitations | `StaffInvitationService` (hashed token, signed URL, 3 days, earlier invitation revoked), `InvitationAcceptance` (new user or existing login at another clinic) |
| Seats | `ResourceLimitService::assertSeatAvailable` (clinic row lock + shared-lock counts); profiles without a login hold no seat |
| Roles and matrix | `ClinicRole` templates, `ClinicRolePermissions` (matrix, overrides, SENSITIVE, LOCKED), `Admin/Roles.tsx` |
| Custom roles, several roles per login, per-login allow/deny | `ClinicCustomAccess`, `CustomAccessController`, `Admin/AccessPeople.tsx` |
| Permission change history with undo | `Staff/AccessHistory`, `Admin/AccessHistory.tsx` |
| Branches | `clinic_employees.primary_branch_id`, `branch_clinic_membership`, `BranchSwitchController`, `StaffDirectory::visible` |
| Sign-in gate | `ClinicLoginController` and `ResolveClinicContext` both refuse an inactive/suspended membership and an inactive/suspended/resigned employee on every request |
| Owner Mode step-up | roles, branch placement and custom access all go through `OwnerMode::requireForSensitiveAction` |

## Screen-by-screen

### Staff

| # | Item | Status | Finding |
|---|---|---|---|
| A | Staff dashboard | MISSING | `ClinicNavigation` says "There is no staff dashboard any more". The directory shows tab counts only. No seats used/left, no pending invitations, no expiring registration or documents, no people without a branch or role |
| B | Directory | PARTIAL | Tabs, search by name/role, type filter. Missing: branch filter, login filter, employee ID column, last sign-in, sort. Loaded as 500 rows and filtered in the browser |
| C | Add staff | PARTIAL | Works, validates, no login required. Missing: employee ID, designation, employment type, emergency contact |
| D | Edit staff | PARTIAL | Same missing fields |
| E | Profile 360 | PARTIAL | Overview, Professional, Services, Hours, Documents, Leave, Appointments, Activity. No Access tab (login, roles, branches, sessions in one place) |
| F | Documents | COMPLETE / NOT VERIFIED in browser | Private storage, verify/reject permission, expiry |
| G | Employment information | PARTIAL | Joining date, status, notes only |
| H | Department and designation | PARTIAL | Department yes. Designation does not exist anywhere |
| I | Branch assignment | COMPLETE | Primary + additional, reach-limited for branch managers, Owner Mode, keeps membership branch access in step |
| J | Login access | PARTIAL | Only "send invitation" on the Overview tab. No resend, no revoke button (route exists, no UI), no sign-out-everywhere, no password reset by an admin |
| K | Invitations | PARTIAL | Back end sound. Revoke route has no button; resend only by sending again with the email retyped |
| L | Suspension | COMPLETE / NOT VERIFIED | Status route + every-request enforcement + seat re-check on reactivation. Existing session rows are not deleted, they stop working at the next request |
| M | Activity history | PARTIAL | Last 20 audit events; the `actor` field is always `null`, so "who did it" is never shown |

### Doctors

| # | Item | Status | Finding |
|---|---|---|---|
| A | Doctor dashboard (management view) | MISSING | A doctor's own "Today" exists. Nothing shows the clinic's doctors together: registration expiry, seat use, who has no schedule or fee |
| B | Doctor directory | PARTIAL | The staff list filtered by type. No specialty, registration state, fee or branch columns |
| C, D | Add / edit doctor | PARTIAL | Via the staff form; a clinical staff type creates the practitioner record. Works with no login |
| E | Doctor profile 360 | PARTIAL | Same page, extra tabs for professional, services, hours |
| F-I | Professional, qualifications, specializations, registration | COMPLETE | Qualification records, registration expiry state (valid / expiring soon / expired) |
| J | Branch assignment | COMPLETE | As staff |
| K | Procedures / capabilities | COMPLETE | `employees.services` |
| L | Consultation fee | COMPLETE / NOT VERIFIED | Clinic-wide viewers only (`can.consultationFee`) |
| M | Schedule | COMPLETE | `PractitionerScheduleEditor` per branch |
| N | Login access | PARTIAL | As staff J |
| O | Activity | PARTIAL | As staff M |
| - | No duplicate profile when login is enabled | NOT VERIFIED | The invitation points at the existing `ClinicEmployee`, so none should be made. No test says so. Add one |

### Roles and permissions

| # | Item | Status | Finding |
|---|---|---|---|
| A | Default role templates | COMPLETE | `ClinicRole` |
| B | Custom roles | COMPLETE | From a template or empty, owner only, audited |
| C | Permission matrix | COMPLETE | `Admin/Roles.tsx` |
| D, E | Module and action permissions | COMPLETE | `ClinicRolePermissions::AREAS` |
| F | Sensitive financial permissions | COMPLETE | `SENSITIVE` list, warning in the matrix; `LOCKED` ones never grantable |
| G | Clinical permissions | COMPLETE | Area "Treatment and clinical notes" |
| H | Branch-level permissions | PARTIAL | Spatie roles are stored per branch, but every screen writes the same role set to all of a person's branches. A person cannot be Doctor at branch A and Receptionist at branch B |
| I | Role assignment | COMPLETE | |
| J | Custom user access | COMPLETE | |
| K | Permission change history | COMPLETE | With undo |
| - | Backend authorization on direct URL / write | NOT VERIFIED | Existing tests cover many routes (`AdminPermissionTest`, `RoleDirectAccessTest`, `StaffAccessIsolationTest`). New routes below get their own |

### Login and access management

| Item | Status | Finding |
|---|---|---|
| All / active / inactive / pending users | MISSING as one screen | `AccessPeople` lists logins for roles only; the staff directory has tabs but no login view |
| Last login | MISSING | `login_histories` has the data (`RecordLoginHistory`); the directory uses audit-log activity instead |
| Locked accounts | MISSING, needs a decision | Lockout is a cache `RateLimiter` key of email + IP (`ClinicLoginRequest::throttleKey`), not a record, so it cannot be listed. Making it listable means changing the approved sign-in. Not done; see Pending decisions |
| Suspend / reactivate | COMPLETE | `employees.status` |
| Password reset by admin | MISSING | Staff can reset their own (`ClinicPasswordResetController`). No admin-sent link |
| Session revocation | MISSING | `sessions` rows are never deleted for a user |
| Invitation resend | PARTIAL | See K above |
| Seat limits respected | COMPLETE | |

### Multi-branch

| Item | Status | Finding |
|---|---|---|
| Primary and additional branches | COMPLETE | |
| Branch switching | COMPLETE | Active, reachable branches only; "all branches" is owner only |
| Branch-scoped records and isolation | COMPLETE / NOT VERIFIED | `ClinicBranchIsolationTest`, `StaffAccessIsolationTest` exist |
| Branch-specific roles | PARTIAL | See roles H |

### Schema

Genuinely missing on `clinic_employees`: `employee_code` (unique per clinic), `designation`, `employment_type`, `emergency_contact_name`, `emergency_contact_phone`. Everything else asked for already has a table. No new tables are proposed.

## Plan

1. Migration (written, **not run** against any real database): the five columns above, `UNIQUE (clinic_id, employee_code)`.
2. Login and Access screen and its back end: list, filter, last login, resend, revoke, suspend/reactivate (reusing the existing seat check), send reset link, sign out everywhere.
3. Team overview (staff + doctors) and a doctor directory view.
4. Staff form and profile carry the new fields; profile gets an Access tab; activity shows who acted.
5. Tests for each new path plus the gaps marked NOT VERIFIED.
6. Browser walk on an isolated QA database at 1440, 1280, 1024, 768, 390, 360.

## Pending decisions

- Locked accounts: needs a change to sign-in (store failed attempts per login). Left untouched.
- Branch-specific roles: needs a per-branch role editor and a rule for the seat count when a person is a doctor at one branch only. Left for approval.
