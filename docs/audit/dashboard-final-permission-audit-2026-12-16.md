# Dental portal — final dashboard and permission audit (16 December 2026)

## Verdict: READY

The four blockers and the three decisions are implemented and verified. Nothing was committed or pushed. Staging and production were not touched.

The money-permission migration was run on the development database on 17 December, with approval (`migration-verification-money-permissions-2026-12-17.md`). It still has to be run, with approval, on every other database.

## 1. Blockers

| # | Was | Fix | Evidence |
|---|---|---|---|
| B1 | A doctor could name another doctor's bill, tooth finding or file through an approval request | The patient is checked before anything about the record is used; a record outside reach answers exactly like one that does not exist. A merge checks the patient to keep too. Past requests hide the patient once the asker loses access | 9 tests: unrelated doctor × 5 record types, missing id, other branch, X-ray operator, merge, ended cover |
| B2 | A doctor could read and resend another doctor's payment messages | The payment's patient is checked, with the payment permission; resends are written to the security audit (`payment.messages_resent`, `patient.message_resent`); the message centre lists only patients the member may open | Refused: unrelated doctor, custom roles, another clinic (not found). Allowed and logged: treating doctor |
| B3 | X-ray and stock cards showed without the plan | Cards and the upload popup need the plan capability **and** the permission | Plan changed mid-session: cards go and return; plan alone gives nothing |
| B4 | Cards led to refused pages | Financial Summary shows only to whoever the page admits; "Team today" goes to attendance for someone who cannot open the staff list; patient links only for someone who may open records | Every link on every dashboard opened as that login, with all modules and without X-ray/stock: none refused |

A third dead link was found while testing B4 (the X-ray operator's imaging rows linked to patient files) and is fixed.

## 2. Decisions

### D1 — family

A relative outside the viewer's scope (another branch, or not the doctor's patient) is shown as the relation only: no name, file number, link or amount. Amounts need "See the billing ledger".

### D2 — money permissions

- New: **See money received**, **See expenses**, **See profit**, **See money reports**. Existing: See the billing ledger, See salaries.
- **Clinic Admin holds no money permission** until the owner gives it on the Roles screen. That includes taking payments, bills, discounts, refunds, expenses and payroll.
- The same rule on the dashboard, the Billing and Expenses pages, every money report, and the addresses behind them. Recording expenses includes seeing them.
- Reports each need "See money reports" plus their own data; profit needs profit, billing, salaries and expenses.
- Amounts inside patient messages, and the unpaid total on the payment settings page, are shown only with billing.
- Reception keeps "money received"; billing staff keep it and money reports; the accountant and manager templates keep what they did. Existing clinic roles are carried over by the migration.

### D3 — billing and accounts

- No allergy, alert, medical history, complaint, diagnosis, medicine or note reaches them: patient page, print, every Patient 360 section, directory, search, treatments, bills, dashboard.
- Billing keeps treatment names (needed to charge and sell packages). The accountant reads the charge lines on bills only.
- Reception keeps allergies and alerts, which it needs at check-in.

## 3. Other faults found and fixed during this work

- **Expense self-approval:** "is someone else able to approve this?" looked only at standard roles. An approver given by the owner's role change, a clinic role or a login choice was not counted, so the owner could approve their own expense. Now counted.
- **Branch reach:** a permission the owner had given could be ignored for branch-limited lists when the permission had no database row yet.

## 4. Permission matrix

Defaults; the owner can change any per clinic. Columns: Own owner · Adm clinic admin · Doc doctor · Rec receptionist · Bil billing staff · Acc accountant · XRay X-ray operator · Inv inventory · HR · Cus\* a custom role holding only "request leave".

| | Own | Adm | Doc | Rec | Bil | Acc | XRay | Inv | HR | Cus* |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| `patient.view` | ● | ● | ● | ● | ● | ● |  |  |  |  |
| `patient.create` | ● | ● |  | ● |  |  |  |  |  |  |
| `patient.edit` | ● | ● |  | ● |  |  |  |  |  |  |
| `patient.search` | ● | ● | ● | ● | ● | ● | ● |  |  |  |
| `appointment.view` | ● | ● | ● | ● |  |  |  |  |  |  |
| `appointment.create` | ● | ● |  | ● |  |  |  |  |  |  |
| `appointment.manage` | ● | ● |  | ● |  |  |  |  |  |  |
| `queue.manage` | ● | ● | ● | ● |  |  |  |  |  |  |
| `front_office.operate` | ● | ● |  | ● |  |  |  |  |  |  |
| `visit.view` | ● | ● | ● | ● |  |  |  |  |  |  |
| `visit.create` | ● | ● |  | ● |  |  |  |  |  |  |
| `clinical.view` | ● | ● | ● |  |  |  |  |  |  |  |
| `clinical.edit` | ● | ● | ● |  |  |  |  |  |  |  |
| `clinical.cross_branch` | ● | ● | ● |  |  |  |  |  |  |  |
| `prescription.manage` | ● | ● | ● |  |  |  |  |  |  |  |
| `treatment.start` | ● | ● | ● |  |  |  |  |  |  |  |
| `treatment.execute` | ● | ● | ● |  |  |  |  |  |  |  |
| `physio.session.confirm` | ● | ● |  | ● |  |  |  |  |  |  |
| `dental.desk.run` | ● | ● |  | ● |  |  |  |  |  |  |
| `catalog.manage` | ● | ● |  |  |  |  |  |  |  |  |
| `specialty.configure` | ● |  |  |  |  |  |  |  |  |  |
| `consent.manage` | ● | ● | ● | ● |  |  |  |  |  |  |
| `patient.merge` | ● | ● |  | ● |  |  |  |  |  |  |
| `documents.manage` | ● | ● | ● | ● |  |  | ● |  |  |  |
| `imaging.manage` | ● | ● |  |  |  |  | ● |  |  |  |
| `billing.view` | ● |  |  | ● | ● | ● |  |  |  |  |
| `billing.view_own_fees` | ● |  | ● |  |  |  |  |  |  |  |
| `billing.create` | ● |  | ● | ● | ● | ● |  |  |  |  |
| `package.sell` | ● |  | ● | ● | ● |  |  |  |  |  |
| `payment.collect` | ● |  | ● | ● | ● | ● |  |  |  |  |
| `discount.apply` | ● |  |  |  | ● |  |  |  |  |  |
| `price.override` | ● |  |  |  | ● |  |  |  |  |  |
| `refund.process` | ● |  |  |  |  |  |  |  |  |  |
| `collections.view` | ● |  |  | ● | ● | ● |  |  |  |  |
| `expense.view` | ● |  |  |  |  | ● |  |  |  |  |
| `profit.view` | ● |  |  |  |  | ● |  |  |  |  |
| `reports.financial` | ● |  |  |  | ● | ● |  |  |  |  |
| `practitioner.manage` | ● | ● |  |  |  |  |  |  |  |  |
| `staff.manage` | ● | ● |  |  |  |  |  |  |  |  |
| `roles.manage` | ● | ● |  |  |  |  |  |  |  |  |
| `branch.manage` | ● | ● |  |  |  |  |  |  |  |  |
| `settings.manage` | ● | ● |  |  |  |  |  |  |  |  |
| `reports.view` | ● | ● |  |  | ● | ● |  |  |  |  |
| `staff.documents.verify` | ● | ● |  |  |  |  |  |  | ● |  |
| `leave.request` | ● | ● | ● | ● | ● | ● | ● | ● | ● | ● |
| `leave.approve` | ● | ● |  |  |  |  |  |  | ● |  |
| `expense.manage` | ● |  |  |  |  | ● |  |  |  |  |
| `expense.approve` | ● |  |  |  |  |  |  |  |  |  |
| `payroll.view` | ● |  |  |  |  | ● |  |  | ● |  |
| `payroll.manage` | ● |  |  |  |  |  |  |  | ● |  |
| `inventory.view` | ● | ● | ● | ● |  |  |  | ● |  |  |
| `inventory.use` | ● | ● | ● |  |  |  |  | ● |  |  |
| `inventory.manage` | ● | ● |  |  |  |  |  | ● |  |  |

## 5. Page access matrix

● opens · ↪ redirects · blank = refused · 404 = nothing there for that login.

| | Own | Adm | Doc | Rec | Bil | Acc | XRay | Inv | HR | Cus* |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| `/clinic/activity` | ● |  |  |  |  |  |  |  |  |  |
| `/clinic/admin/access` | ● |  |  |  |  |  |  |  |  |  |
| `/clinic/admin/access-history` | ● |  |  |  |  |  |  |  |  |  |
| `/clinic/admin/branch-access` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/branches` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/catalog` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/catalog/branch-prices` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/consents` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/departments` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/doctors` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/employees` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/employees/create` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/invitations` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/logins` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/profile` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/roles` | ● |  |  |  |  |  |  |  |  |  |
| `/clinic/admin/security-activity` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/settings` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/settings/automation` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/settings/branch-payments` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/settings/data` | ● |  |  |  |  |  |  |  |  |  |
| `/clinic/admin/settings/fees` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/settings/patient-form` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/settings/physio` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/staff-documents/settings` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/admin/team` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/appointments` | ● | ● | ● | ● |  |  |  |  |  |  |
| `/clinic/approvals` | ● | ● | ● | ● | ● | ● | ● | ● | ● | ● |
| `/clinic/attendance` | ● | ● | ● |  |  | ● | ● | ● | ● | ● |
| `/clinic/billing` | ● |  |  | ● | ● | ● |  |  |  |  |
| `/clinic/billing/claims` | ● |  |  | ● | ● | ● |  |  |  |  |
| `/clinic/billing/outstanding` | ● |  |  | ● | ● | ● |  |  |  |  |
| `/clinic/billing/reversals` | ● |  |  | ● | ● | ● |  |  |  |  |
| `/clinic/billing/summary` | ● |  |  |  |  | ● |  |  |  |  |
| `/clinic/consultations` | ● | ● | ● |  |  |  |  |  |  |  |
| `/clinic/consultations/queue` | ↪ | ↪ | ● |  |  |  |  |  |  |  |
| `/clinic/dashboard` | ● | ● | ● | ● | ● | ● | ● | ● | ● | ● |
| `/clinic/dashboard/defaults` | ● |  |  |  |  |  |  |  |  |  |
| `/clinic/documents` | ● | ● | ● | ● | ● | ● | ● | ● | ● | ● |
| `/clinic/expenses` | ● |  |  |  |  | ● |  |  |  |  |
| `/clinic/follow-ups` | ● | ● | ● | ● |  |  |  |  |  |  |
| `/clinic/imaging` | ● | ● | ● |  |  |  | ● |  |  |  |
| `/clinic/inventory` | ● | ● | ● | ● |  |  |  | ● |  |  |
| `/clinic/leave` | ● | ● | ● | ● | ● | ● | ● | ● | ● | ● |
| `/clinic/messages` | ● | ● |  | ● |  |  |  |  |  |  |
| `/clinic/my-profile` | 404 | 404 | ● | 404 | 404 | ● | ● | ● | ● | ● |
| `/clinic/notifications` | ● | ● | ● | ● | ● | ● | ● | ● | ● | ● |
| `/clinic/orders` | ● | ● | ● |  |  |  |  |  |  |  |
| `/clinic/patient-coverage` | ● | ● |  |  |  |  |  |  |  |  |
| `/clinic/patients` | ● | ● | ● | ● | ● | ● |  |  |  |  |
| `/clinic/patients/create` | ● | ● |  | ● |  |  |  |  |  |  |
| `/clinic/payroll` | ● |  |  |  |  | ● |  |  | ● |  |
| `/clinic/preferences/dashboard` | ● | ● | ● | ● | ● | ● | ● | ● | ● | ● |
| `/clinic/queue` | ● | ● |  | ● |  |  |  |  |  |  |
| `/clinic/reception` | ● | ● |  | ● |  |  |  |  |  |  |
| `/clinic/reports` | ● | ● | ● |  | ● | ● |  |  |  |  |
| `/clinic/subscription` | ● |  |  |  |  |  |  |  |  |  |
| `/clinic/support` | ● | ● | ● | ● | ● | ● | ● | ● | ● | ● |
| `/clinic/tasks` | ● | ● | ● | ● | ● | ● | ● | ● | ● | ● |
| `/clinic/visits` | ● | ● | ● | ● |  |  |  |  |  |  |
| `/clinic/whatsapp` | ● | ● |  |  |  |  |  |  |  |  |

### Menu

● in the sidebar · ○ allowed but not in the sidebar · blank = not offered.

| | Own | Adm | Doc | Rec | Bil | Acc | XRay | Inv | HR | Cus* |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| Dashboard | ● | ● | ● | ● | ● | ● | ● | ● | ● | ● |
| Calendar | ● | ● | ○ | ● |  |  |  |  |  |  |
| Patients | ● | ● | ● | ● | ● | ● |  |  |  |  |
| Queue | ● | ● |  | ● |  |  |  |  |  |  |
| Billing | ● |  |  | ● | ● | ● |  |  |  |  |
| Expenses | ● |  |  |  |  | ● |  |  |  |  |
| Stock | ● | ● | ○ | ● |  |  |  | ● |  |  |
| Reports | ● | ● | ● |  | ● | ● |  |  |  |  |
| Visits | ● | ● | ○ | ○ |  |  |  |  |  |  |
| Follow-ups | ● | ● | ● | ○ |  |  |  |  |  |  |
| Lab work | ● | ● |  | ○ |  |  |  |  |  |  |
| Treatment plans | ● | ● | ● | ○ | ○ |  |  |  |  |  |
| Investigations | ○ | ○ |  |  |  |  |  |  |  |  |
| X-rays | ● | ● | ○ |  |  |  | ○ |  |  |  |
| Messages | ● | ● |  | ○ |  |  |  |  |  |  |
| Notifications | ○ | ○ | ○ | ○ | ○ | ○ | ○ | ○ | ○ | ○ |
| Support | ○ | ○ | ○ | ○ | ○ | ○ | ○ | ○ | ○ | ○ |
| Approvals | ● | ● |  |  |  |  |  |  |  |  |
| Team | ● | ● |  |  |  |  |  |  |  |  |
| Roles & permissions | ● |  |  |  |  |  |  |  |  |  |
| Attendance | ● | ● | ○ | ○ | ○ | ○ | ○ | ○ | ○ | ○ |
| Leave | ○ | ○ | ○ | ○ | ○ | ○ | ○ | ○ | ○ | ○ |
| Tasks | ● | ● | ○ | ○ | ○ | ○ | ○ | ○ | ○ | ○ |
| Payroll | ● |  |  |  |  | ● |  |  | ○ |  |
| Documents | ● | ● | ○ | ○ | ○ | ○ | ○ | ○ | ○ | ○ |
| Branches | ● | ● |  |  |  |  |  |  |  |  |
| Services | ● | ● |  |  |  |  |  |  |  |  |
| Settings | ● | ● |  |  |  |  |  |  |  |  |
| Activity log | ● |  |  |  |  |  |  |  |  |  |
| My plan | ● |  |  |  |  |  |  |  |  |  |
| My Day |  |  | ● |  |  |  |  |  |  |  |
| My Queue |  |  | ● |  |  |  |  |  |  |  |
| My profile |  |  | ○ |  |  |  |  |  |  |  |

## 6. Widget, quick action and popup matrices

Standard roles, clinic with every module.

### Widgets

| | Own | Adm | Doc | Rec | Bil | Acc | XRay | Inv | HR | Cus* |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| revenue_today | ● |  |  |  |  | ● |  |  |  |  |
| collection_today | ● |  |  | ● | ● | ● |  |  |  |  |
| patients_total | ● | ● |  |  |  |  |  |  |  |  |
| new_today | ● | ● |  | ● |  |  |  |  |  |  |
| repeat_today | ● | ● |  | ● |  |  |  |  |  |  |
| appointments_today | ● | ● |  |  |  |  |  |  |  |  |
| waiting | ● | ● |  | ● |  |  |  |  |  |  |
| outstanding | ● |  |  | ● | ● | ● |  |  |  |  |
| month_money | ● |  |  |  |  | ● |  |  |  |  |
| revenue_chart | ● |  |  |  |  | ● |  |  |  |  |
| financial_summary | ● |  |  |  |  | ● |  |  |  |  |
| patient_queue | ● | ● |  | ● |  |  |  |  |  |  |
| todays_appointments | ● | ● |  | ● |  |  |  |  |  |  |
| doctor_availability | ● | ● |  | ● |  |  |  |  |  |  |
| floor_queue | ● | ● |  |  |  |  |  |  |  |  |
| treatments_started | ● | ● |  |  |  |  |  |  |  |  |
| treatment_plans_pending | ● | ● |  |  |  |  |  |  |  |  |
| treatments_completed | ● | ● |  |  |  |  |  |  |  |  |
| attendance | ● | ● |  |  |  |  |  |  | ● |  |
| doctor_performance | ● | ● |  |  |  |  |  |  |  |  |
| leave_requests | ● | ● |  |  |  |  |  |  | ● |  |
| pending_invoices | ● |  |  | ● | ● | ● |  |  |  |  |
| recent_transactions | ● |  |  |  | ● | ● |  |  |  |  |
| refunds | ● |  |  |  | ● | ● |  |  |  |  |
| reconciliation | ● |  |  |  | ● | ● |  |  |  |  |
| stock_short | ● | ● |  |  |  |  |  | ● |  |  |
| stock_expiring | ● | ● |  |  |  |  |  | ● |  |  |
| setup_steps | ● |  |  |  |  |  |  |  |  |  |
| needs_attention | ● | ● | ● | ● |  |  |  |  |  |  |
| approvals | ● |  |  |  |  |  |  |  |  |  |
| recent_activity | ● |  |  |  |  |  |  |  |  |  |
| with_doctor |  | ● |  | ● |  |  |  |  |  |  |
| my_waiting |  |  | ● |  |  |  |  |  |  |  |
| my_patients_today |  |  | ● |  |  |  |  |  |  |  |
| my_in_consultation |  |  | ● |  |  |  |  |  |  |  |
| my_completed |  |  | ● |  |  |  |  |  |  |  |
| my_upcoming |  |  | ● |  |  |  |  |  |  |  |
| patient_alerts |  |  | ● |  |  |  |  |  |  |  |
| my_patients |  |  | ● |  |  |  |  |  |  |  |
| my_schedule |  |  | ● |  |  |  |  |  |  |  |
| clinical_work |  |  | ● |  |  |  |  |  |  |  |
| follow_up_patients |  |  | ● |  |  |  |  |  |  |  |
| visits_today |  |  |  | ● |  |  |  |  |  |  |
| completed_visits |  |  |  | ● |  |  |  |  |  |  |
| expense_categories |  |  |  |  |  | ● |  |  |  |  |
| payment_methods |  |  |  |  |  | ● |  |  |  |  |
| payroll_stats |  |  |  |  |  | ● |  |  | ● |  |
| salaries |  |  |  |  |  | ● |  |  | ● |  |
| financial_tasks |  |  |  |  |  | ● |  |  |  |  |
| imaging_pending |  |  |  |  |  |  | ● |  |  |  |
| imaging_requests_today |  |  |  |  |  |  | ● |  |  |  |
| imaging_completed_today |  |  |  |  |  |  | ● |  |  |  |
| imaging_images_today |  |  |  |  |  |  | ● |  |  |  |
| imaging_queue |  |  |  |  |  |  | ● |  |  |  |
| imaging_completed |  |  |  |  |  |  | ● |  |  |  |
| recent_imaging |  |  |  |  |  |  | ● |  |  |  |
| stock_stats |  |  |  |  |  |  |  | ● |  |  |
| stock_orders |  |  |  |  |  |  |  | ● |  |  |
| suppliers |  |  |  |  |  |  |  | ● |  |  |
| stock_movements |  |  |  |  |  |  |  | ● |  |  |
| team_stats |  |  |  |  |  |  |  |  | ● |  |
| attendance_overview |  |  |  |  |  |  |  |  | ● |  |

### Quick actions

| | Own | Adm | Doc | Rec | Bil | Acc | XRay | Inv | HR | Cus* |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| new_case | ● | ● |  | ● |  |  |  |  |  |  |
| repeat_case | ● | ● |  | ● |  |  |  |  |  |  |
| find_patient | ● | ● | ● | ● | ● | ● | ● |  |  |  |
| book_appointment | ● | ● |  | ● |  |  |  |  |  |  |
| doctor_availability_action | ● | ● |  | ● |  |  |  |  |  |  |
| front_desk | ● | ● |  | ● |  |  |  |  |  |  |
| receive_payment | ● |  |  | ● | ● | ● |  |  |  |  |
| create_invoice | ● |  |  | ● | ● | ● |  |  |  |  |
| patient_outstanding | ● |  |  | ● | ● | ● |  |  |  |  |
| process_refund | ● |  |  |  |  |  |  |  |  |  |
| day_closing | ● |  |  | ● |  |  |  |  |  |  |
| add_expense | ● |  |  |  |  | ● |  |  |  |  |
| expenses | ● |  |  |  |  | ● |  |  |  |  |
| financial_summary_page | ● |  |  |  |  | ● |  |  |  |  |
| upload_imaging | ● | ● |  |  |  |  | ● |  |  |  |
| imaging_gallery | ● | ● |  |  |  |  | ● |  |  |  |
| stock | ● | ● |  |  |  |  |  | ● |  |  |
| purchase_orders | ● | ● |  |  |  |  |  | ● |  |  |
| mark_attendance | ● | ● |  |  |  |  |  |  | ● |  |
| leave_requests_page | ● | ● |  |  |  |  |  |  | ● |  |
| payroll | ● |  |  |  |  | ● |  |  | ● |  |
| staff | ● | ● |  |  |  |  |  |  |  |  |
| settings | ● | ● |  |  |  |  |  |  |  |  |
| reports | ● | ● |  |  | ● | ● |  |  |  |  |
| start_consultation |  |  | ● |  |  |  |  |  |  |  |

### Popups

| | Own | Adm | Doc | Rec | Bil | Acc | XRay | Inv | HR | Cus* |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| patients | ● | ● | ● | ● | ● | ● | ● |  |  |  |
| doctors | ● | ● |  | ● |  |  |  |  |  |  |
| expense | ● |  |  |  |  | ● |  |  |  |  |
| bill_url | ● |  |  | ● | ● | ● |  |  |  |  |
| closing_url | ● |  |  | ● |  |  |  |  |  |  |
| upload | ● | ● | ● | ● |  |  | ● |  |  |  |

## 7. Isolation re-checked

Every clinic route (457 per login) was called again as 10 roles, a second clinic's owner and a branch-limited receptionist, against marked records:

- Clinic Admin: no marked amount anywhere.
- Billing: no alert, complaint, diagnosis or medicine. Accountant: also no treatment names.
- Unrelated doctor, inventory, HR, custom role: no patient data. X-ray: patient names on imaging work only.
- Second clinic's owner: nothing of this clinic, read or written.

## 8. Tests

Added: `DashboardBlockersTest` (B1–B4, D1, D2), `BillingClinicalPrivacyTest` (D3), and the earlier combination and money-consistency tests.

Existing tests that assumed a Clinic Admin handles money now give that admin the permissions first, as an owner would (`giveAdminMoney`). Tests that stated the old rules (admin's default pages and permissions, safety flags for billing) were changed to state the new ones. No test was deleted.

**Full regression: 6350 passed, 0 failed, 9 skipped** (17 December, after the last code change).

Frontend: `npm run build` succeeds; the typecheck shows the same 18 errors as before this work.

## 9. Browser audit (local demo database, full schema)

- Ten logins; dashboard at 1440, 1024, 768, 390 and 360 px: no sideways scrolling, clipped cards, uneven rows or console errors.
- 150 sidebar page loads at 1440 and 390 px and 72 popup openings at 1440, 390 and 360 px: no problem.
- The demo clinic was given a plan with every module, and the receptionist billing back, so money and X-ray/stock cards could be seen.
- Only pages in each sidebar were visited, not every page.

| Login | 1440 | 1024 | 768 | 390 | 360 |
|---|---|---|---|---|---|
| owner | [view](dashboard-final-2026-12-16/owner-1440.png) | [view](dashboard-final-2026-12-16/owner-1024.png) | [view](dashboard-final-2026-12-16/owner-768.png) | [view](dashboard-final-2026-12-16/owner-390.png) | [view](dashboard-final-2026-12-16/owner-360.png) |
| admin | [view](dashboard-final-2026-12-16/admin-1440.png) | [view](dashboard-final-2026-12-16/admin-1024.png) | [view](dashboard-final-2026-12-16/admin-768.png) | [view](dashboard-final-2026-12-16/admin-390.png) | [view](dashboard-final-2026-12-16/admin-360.png) |
| doctor | [view](dashboard-final-2026-12-16/doctor-1440.png) | [view](dashboard-final-2026-12-16/doctor-1024.png) | [view](dashboard-final-2026-12-16/doctor-768.png) | [view](dashboard-final-2026-12-16/doctor-390.png) | [view](dashboard-final-2026-12-16/doctor-360.png) |
| reception | [view](dashboard-final-2026-12-16/reception-1440.png) | [view](dashboard-final-2026-12-16/reception-1024.png) | [view](dashboard-final-2026-12-16/reception-768.png) | [view](dashboard-final-2026-12-16/reception-390.png) | [view](dashboard-final-2026-12-16/reception-360.png) |
| billing | [view](dashboard-final-2026-12-16/billing-1440.png) | [view](dashboard-final-2026-12-16/billing-1024.png) | [view](dashboard-final-2026-12-16/billing-768.png) | [view](dashboard-final-2026-12-16/billing-390.png) | [view](dashboard-final-2026-12-16/billing-360.png) |
| accountant | [view](dashboard-final-2026-12-16/accountant-1440.png) | [view](dashboard-final-2026-12-16/accountant-1024.png) | [view](dashboard-final-2026-12-16/accountant-768.png) | [view](dashboard-final-2026-12-16/accountant-390.png) | [view](dashboard-final-2026-12-16/accountant-360.png) |
| xray | [view](dashboard-final-2026-12-16/xray-1440.png) | [view](dashboard-final-2026-12-16/xray-1024.png) | [view](dashboard-final-2026-12-16/xray-768.png) | [view](dashboard-final-2026-12-16/xray-390.png) | [view](dashboard-final-2026-12-16/xray-360.png) |
| inventory | [view](dashboard-final-2026-12-16/inventory-1440.png) | [view](dashboard-final-2026-12-16/inventory-1024.png) | [view](dashboard-final-2026-12-16/inventory-768.png) | [view](dashboard-final-2026-12-16/inventory-390.png) | [view](dashboard-final-2026-12-16/inventory-360.png) |
| hr | [view](dashboard-final-2026-12-16/hr-1440.png) | [view](dashboard-final-2026-12-16/hr-1024.png) | [view](dashboard-final-2026-12-16/hr-768.png) | [view](dashboard-final-2026-12-16/hr-390.png) | [view](dashboard-final-2026-12-16/hr-360.png) |
| custom | [view](dashboard-final-2026-12-16/custom-1440.png) | [view](dashboard-final-2026-12-16/custom-1024.png) | [view](dashboard-final-2026-12-16/custom-768.png) | [view](dashboard-final-2026-12-16/custom-390.png) | [view](dashboard-final-2026-12-16/custom-360.png) |

Popup screenshots at 390 px are in the same folder.

## 10. Remaining

No open blocker.

- **Run the money-permission migration** on staging and production, after checking clinic-level role changes there (see the migration report, section 8).
- The nine earlier migrations are still pending on the development database; screens listed in the previous audit can fail there.
- Not asked, unchanged: "view bills" alone opens nothing without "take payments"; doctors also have "My Day"; HR has no sidebar entry for Payroll; HR/payroll pays without re-entering a password; Clinic Admin still reads clinical records.
- Behaviour to expect: doctors no longer see amounts inside patient messages (they do not hold the billing ledger). The day-closing page still shows the day's takings to whoever collects payments.
- Unrelated, seen in passing: `POST /clinic/admin/settings/catalogue/{kind}` with no name errors instead of asking for one.
