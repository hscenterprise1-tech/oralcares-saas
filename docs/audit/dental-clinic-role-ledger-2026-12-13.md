# Dental Clinic Portal: role completion ledger (13 Dec 2026)

Scope: Dental Clinic Portal only. Nothing committed, pushed, deployed or migrated.

## Roles that exist

Standard roles: Clinic Owner (primary membership), Clinic Admin, Doctor, Receptionist, Billing Staff.
Custom role templates: Accountant, Manager, Nurse, Dental Assistant, Lab / Technician.
There is no Inventory Manager, X-ray or generic Staff role, and none was added.

## Status by role

| Role | Home | Menu | Status | Changed in this work |
|---|---|---|---|---|
| Owner | Command Center | Full grouped sidebar | Regression only | None (approved design left as is) |
| Clinic Admin | Command Center | Owner's, without Roles, Activity Log, My Plan | Tests only | None |
| Doctor | Dashboard | Dashboard, My Patients, My Queue, Treatment Plans, Follow-ups, My Reports | Done | Clinical workspace, lab trial stages, lab order for a treatment, reminder status, current medicines |
| Receptionist | Front Desk | Home, Calendar, Patients, Billing, Stock | Done | New / repeat counts on today's patients |
| Billing Staff | Billing | Patients, Billing, Reports | Done, one decision open | Today's money strip; three money reports |
| Accountant | Billing | Patients, Billing, Expenses, Reports, Payroll | Done, limits below | Billing lists were empty (fixed); money reports; financial summary; day closings report |
| Nurse | Today | Today, Calendar, Patients, Stock | Done, limits below | New home: the branch's patients today, read-only |
| Dental Assistant | Today | Today, Calendar, Patients, Stock | Done, limits below | Same as Nurse |
| Lab / Technician | Lab work | Patients, Stock, Lab work | Read-only by design | Lab work is now home and in the sidebar |
| Manager | Command Center | Operations, billing, staff, reports | Done | Billing figures were empty (fixed) |

## Defects found and fixed

1. **Custom roles saw no money.** `BranchReach` ignored custom roles and per-login choices, so an Accountant or Manager saw ₹0 and empty billing and expense lists. It now counts them, and owner edits to standard roles.
2. Billing Staff and Accountant held `reports.view` but `/clinic/reports` refused them.
3. Accountant's Expenses, Payroll and Reports were hidden in the account menu.
4. Nurse and Dental Assistant had no page showing who is waiting.
5. Lab technician landed on the patient list.
6. Lab stages had no trial / accepted step.
7. Visit step labels broke mid-word at 360 px; Treatment Plans search overflowed at 360 px.

## Who can open what (locked by `RoleDirectAccessTest`)

| Page | Admin | Doctor | Reception | Billing | Nurse / Assistant / Lab | Accountant | Manager |
|---|---|---|---|---|---|---|---|
| Roles, Activity Log, My Plan | no | no | no | no | no | no | no |
| Staff list | yes | no | no | no | no | no | yes |
| Clinic settings | yes | no | no | no | no | no | no |
| Billing | yes | no | yes | yes | no | yes | yes |
| Financial summary | yes | no | no | no | no | yes | yes |
| Expenses, Payroll | yes | no | no | no | no | yes | no |
| Reports | yes | own | no | money (3) | no | money (all) | yes |
| Clinical consultations | yes | yes | no | no | yes (read) | no | no |
| Day closing | yes | no | yes | no | no | no | no |

The same test opens every menu entry of every role and fails on a refused one.

## Decisions for the owner

- **Day closing for Billing Staff and Accountant.** They take or review money, but closing the day is front desk only. Unchanged. The Accountant can read closings in Reports.
- **Lab technician updating lab status.** The template is read-only. Allowing updates means granting a new permission.

## Not available in the product

- Vitals: removed from the product earlier; not brought back.
- Preparation checklists, sterilisation and room readiness.
- Attachments on lab orders (needs a database migration).
- A separate X-ray or inventory login.
- Audit trail page for the Accountant (owner only).
- Expense and work alerts are not sent to people who hold the permission only through a custom role (`ClinicExpenses`, `ClinicWorkAlerts`). Not changed.

## Browser QA (isolated QA database)

- Widths 1440, 1280, 1024, 768, 390, 360: no horizontal overflow on the pages checked for Doctor, Receptionist, Billing Staff, Accountant, Nurse, Lab technician and Manager.
- Dental Assistant: home screen checked at 1280 only (same screens as Nurse).
- Clinic Admin: not checked in the browser.
- Screenshots: `screenshots/dental-roles/`.

## Tests, build, migrations

- Full Clinic suite on the final code: 2255 passed, 2 skipped, 0 failed (20,897 assertions).
- `tsc --noEmit`: no errors outside the existing `resources/js/ovs`. `npm run build` passes.
- Tests run on in-memory SQLite (`phpunit.xml`).
- This role work added no migration. The working tree holds five earlier Clinic migrations (12–13 Dec) not run on development or production, and one Company migration that is not part of this work.
- Physio: no physiotherapy files changed. The shared fixes (branch reach, support home) also apply to other clinic types.
- Company Portal: the Company changes in `git status` are not part of this work.

## Files changed by the role work

`app/Support`: ClinicNavigation, ClinicWorkspaces, ClinicFrontend, BillingTabs, ClinicAccess/BranchReach.
`app/Services`: Reports/ClinicReports, Reception/FrontDesk, LaboratoryWorkflowService, Dental/DentalSpecialtyView, Dental/DentalConsultation, Dental/DentalContextFilter, Clinical/DoctorToday, Patient/PatientDirectory.
`app/Http/Controllers/Clinic`: Consultation, Checkout, BillingRegister, Lab, FollowUpBoard.
`app/LabCaseStatus.php`, `routes/web.php`.
`resources/js/pages/ClinicPortal`: Today/Index, Today/Queue, Billing/Index, Lab/Index, FollowUps/Index, FrontDesk/Index, TreatmentPlans/Index, Consultations (Dental, DentalSpecialty, DentalPanels, VisitSteps).
Tests: BillingRegisterTest, ClinicReportsTest, SupportRoleHomeTest (new), RoleDirectAccessTest (new), DynamicNavigationDashboardTest, DentistQueueTest (new), DentalSpecialtyTest, DentalVisitPageTest, DoctorTodayTest, FollowUpBoardTest, ReceptionControlCenterTest, RoleAwareDashboardTest.
