# Phase 2 — Role and permission matrix (Dental Clinic Portal)

Date: 2026-12-16. Generated from `App\ClinicRole::permissions()` (the single definition of what each role holds), then checked against the route middleware (`clinic_permission:*`) and the automated matrix test `AccessSecurityTest › every team page and control is open to the roles that manage staff…`.

The **clinic owner** is not a role in this table. The owner holds every permission at every branch, and sensitive actions also need Owner Mode (or, for a Clinic Admin, a recent password confirmation — see the login-security document).

A Dental clinic can be given only these four roles. There is no Physiotherapist role to offer (`ClinicRole::values()` = Clinic Admin, Doctor, Receptionist, Billing Staff). Two permissions that only mean something to a physiotherapy clinic (`physio.session.confirm`, `package.sell`) are defined on the roles but **hidden from the role screen of any clinic without the Physio specialty** (`ClinicRolePermissions::PHYSIO_ONLY`, covered by `RolePermissionTest`). **Decision (2026-12-16): they stay in the shared role definitions and are module-gated, not removed.** Roles are global and the Physio product uses the same four roles, so removing the entries would break Physio, which Phase 2 must not touch. A Dental user can never use them, through four layers: (1) the role screen hides them; (2) `EnsureClinicPermission` refuses any route guarded by one of them with 403 "This is not part of the care your clinic provides." when the clinic lacks the Physio specialty (added in Phase 2, covered by `DentalPhysioSeparationTest`, five real desk-physio routes, desk staff and owner); (3) the services check the specialty again (`DeskPhysio`, `TreatmentAccess`, `SessionPackages`; Dental "runs no sessions"); (4) custom per-person access does not offer them. `package.sell` has no route guard of its own; its controllers refuse Dental clinics. Browser-checked: a Dental Receptionist posting to the physio programme route gets that 403.

## Who may open the Team screens and use their controls

Probed in an automated test as each role, against every page and every write endpoint below.

| Screen / control | Route | Needs | Owner | Clinic Admin | Doctor | Receptionist | Billing Staff |
|---|---|---|---|---|---|---|---|
| Team overview | `admin.team.overview` | `staff.manage` | ✔ | ✔ | ✘ | ✘ | ✘ |
| Staff directory, profile, add/edit | `admin.employees.*` | `staff.manage` | ✔ | ✔ | ✘ | ✘ | ✘ |
| Doctors directory | `admin.doctors.index` | `staff.manage` | ✔ | ✔ | ✘ | ✘ | ✘ |
| Sign-in access | `admin.logins.index` | `staff.manage` | ✔ | ✔ | ✘ | ✘ | ✘ |
| Invitations (list, send, resend, cancel) | `admin.invitations.*`, `admin.logins.resend` | `staff.manage` | ✔ | ✔ | ✘ | ✘ | ✘ |
| Password link, sign out everywhere, unlock | `admin.logins.reset/sign-out/unlock` | `staff.manage` | ✔ | ✔ | ✘ | ✘ | ✘ |
| Suspend / reactivate / deactivate / archive | `admin.employees.status` | `staff.manage` | ✔ | ✔ | ✘ | ✘ | ✘ |
| Access by branch (read) | `admin.branch-access.index` | `staff.manage` | ✔ | ✔ | ✘ | ✘ | ✘ |
| Change roles branch by branch | `admin.branch-access.update` | `staff.manage` **and** `roles.manage`, plus confirmation | ✔ | ✔ | ✘ | ✘ | ✘ |
| Security activity | `admin.security-activity.index` | `staff.manage` | ✔ | ✔ | ✘ | ✘ | ✘ |
| Verify staff documents | `staff.documents.verify` | — | ✔ | ✔ | ✘ | ✘ | ✘ |

Only Clinic Admin holds `staff.manage`, `roles.manage` and `branch.manage`. `roles.manage` is a **locked** permission: it cannot be granted to a custom role.

## Full permission table (from `ClinicRole::permissions()`)

Dental clinic sidebar, page access, create/edit/delete and approvals follow these permissions; financial visibility is `billing.*`, `payment.collect`, `refund.process`, `payroll.*`, `expense.*`, `reports.view`, `discount.apply`, `price.override`; patient and clinical data are `patient.*`, `clinical.*`, `prescription.manage`, `treatment.*`, `documents.manage`, `consent.manage`.

| Area | Permission | Clinic Admin | Doctor | Receptionist | Billing Staff |
|---|---|---|---|---|---|
| appointment | `appointment.create` | ✔ | – | ✔ | – |
| appointment | `appointment.manage` | ✔ | – | ✔ | – |
| appointment | `appointment.view` | ✔ | ✔ | ✔ | – |
| billing | `billing.create` | ✔ | ✔ | ✔ | ✔ |
| billing | `billing.view` | ✔ | – | ✔ | ✔ |
| billing | `billing.view_own_fees` | ✔ | ✔ | – | – |
| branch | `branch.manage` | ✔ | – | – | – |
| catalog | `catalog.manage` | ✔ | – | – | – |
| clinical | `clinical.cross_branch` | ✔ | ✔ | – | – |
| clinical | `clinical.edit` | ✔ | ✔ | – | – |
| clinical | `clinical.view` | ✔ | ✔ | – | – |
| consent | `consent.manage` | ✔ | ✔ | ✔ | – |
| dental | `dental.desk.run` | ✔ | – | ✔ | – |
| discount | `discount.apply` | ✔ | – | – | ✔ |
| documents | `documents.manage` | ✔ | ✔ | ✔ | – |
| expense | `expense.approve` | ✔ | – | – | – |
| expense | `expense.manage` | ✔ | – | – | – |
| front_office | `front_office.operate` | ✔ | – | ✔ | – |
| inventory | `inventory.manage` | ✔ | – | – | – |
| inventory | `inventory.use` | ✔ | ✔ | – | – |
| inventory | `inventory.view` | ✔ | ✔ | ✔ | – |
| leave | `leave.approve` | ✔ | – | – | – |
| leave | `leave.request` | ✔ | ✔ | ✔ | ✔ |
| package | `package.sell` | ✔ | ✔ | ✔ | ✔ |
| patient | `patient.create` | ✔ | – | ✔ | – |
| patient | `patient.edit` | ✔ | – | ✔ | – |
| patient | `patient.merge` | ✔ | – | ✔ | – |
| patient | `patient.search` | ✔ | ✔ | ✔ | ✔ |
| patient | `patient.view` | ✔ | ✔ | ✔ | ✔ |
| payment | `payment.collect` | ✔ | ✔ | ✔ | ✔ |
| payroll | `payroll.manage` | ✔ | – | – | – |
| payroll | `payroll.view` | ✔ | – | – | – |
| physio | `physio.session.confirm` | ✔ | – | ✔ | – |
| practitioner | `practitioner.manage` | ✔ | – | – | – |
| prescription | `prescription.manage` | ✔ | ✔ | – | – |
| price | `price.override` | ✔ | – | – | ✔ |
| queue | `queue.manage` | ✔ | ✔ | ✔ | – |
| refund | `refund.process` | ✔ | – | – | – |
| reports | `reports.view` | ✔ | – | – | ✔ |
| roles | `roles.manage` | ✔ | – | – | – |
| settings | `settings.manage` | ✔ | – | – | – |
| staff | `staff.documents.verify` | ✔ | – | – | – |
| staff | `staff.manage` | ✔ | – | – | – |
| treatment | `treatment.execute` | ✔ | ✔ | – | – |
| treatment | `treatment.start` | ✔ | ✔ | – | – |
| visit | `visit.create` | ✔ | – | ✔ | – |
| visit | `visit.view` | ✔ | ✔ | ✔ | – |

47 permissions. Nothing in this table was changed by Phase 2.

## Backend enforcement

Every protected operation is enforced on the server by route middleware (`clinic_permission:…`), not by hiding a button. New in Phase 2: every Team page and write endpoint above is covered by one automated test that signs in as each role and fails, naming the URL, if any role gets in or is kept out wrongly. A signed-out visitor is redirected from all of them.

Per-branch enforcement is described in `phase-2-branch-access-matrix-2026-12-16.md`.
