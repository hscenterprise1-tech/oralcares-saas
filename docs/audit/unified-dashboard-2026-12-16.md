# Unified Dashboard — quality audit and refinement (16 Dec 2026)

Nothing is committed or pushed. No migration was run. No production or staging database was touched.

## 1. Architecture (unchanged)

One route `clinic.dashboard`, one page `ClinicPortal/Dashboard/Index`, one engine (`DashboardEngine` + `WidgetRegistry`), widgets chosen by `ClinicAccess::allows()`. No role tabs, no role pages. Layouts are kept on `clinics.dashboard_config`.

New: `DashboardFocus` decides only the *starting arrangement* (which buttons come first, which widgets wait in Customize) from permissions and ownership, never a role's name. It grants nothing.

| Focus (from permissions) | Buttons put first | Widgets hidden until switched on |
|---|---|---|
| owner | new_case, reports, add_expense, settings | 37 |
| manager | new_case, repeat_case, find_patient, book_appointment | 36 |
| desk | new_case, repeat_case, find_patient, book_appointment | 7 |
| doctor | find_patient, start_consultation | 2 |
| accounts | receive_payment, add_expense, financial_summary_page | 5 |
| billing | receive_payment, create_invoice, patient_outstanding | 10 |
| imaging | find_patient, upload_imaging | 1 |
| stock | stock, purchase_orders | none |

## 2. What changed, by your list

| Point | Done |
|---|---|
| Header | Compact: date, greeting and name, clinic and branch, date filter, Customize. 104–178px (a new clinic's setup button adds about 50px). |
| Quick actions | 4 per row on desktop, 3 at 1024px, 2 below; two rows, then "More actions". Own primary buttons first. |
| Columns | Key figures 4 / 3 / 2 / 2 / 2 at 1440 / 1024 / 768 / 390 / 360. |
| Owner | Eight sections; starts with eight key figures. Detail waits in Customize. |
| Empty states | A widget with nothing in it is one line with its reason and a link to its page. |
| Phones | Long lists show 4 rows and tables 3, then "Show all". Stock figures are two to a row. Shorter chart. |
| Doctor | Alerts first. Every clinical-work line opens a page. Open slots need booking permission. Search and patient count cover own patients. |
| Billing / accounts | Financial summary shows revenue billed, amount collected, outstanding, refunds, expenses and net separately, plus this month's profit. |
| Clinic Admin | No money figures or charts. Their billing permissions and pages are unchanged. |
| X-Ray | New template has no patient directory. |

## 3. Money definitions

- **Revenue billed** — bills raised in the dates, cancelled ones left out.
- **Amount collected** — payments received in the dates.
- **Refunds** — refunds recorded in the dates.
- **Outstanding** — unpaid balance of all open bills, as of now.
- **Expenses** — approved and paid expenses dated in the dates.
- **Net after expenses** — collected − refunds − expenses. Billed revenue plays no part. Salaries are not in it.
- **This month's profit** — the Profit & loss report's own figure: collected − refunds − expenses − salaries, all branches. Shown only to someone who sees every branch and may read that report.

A test builds bills, a payment, a refund and four expenses and checks each figure against them (1200 billed, 700 collected, 100 refunded, 200 spent, net 400).

## 4. Permission audit: three levels

| Level | How it is enforced today | Gap |
|---|---|---|
| Module | Plan module + `*.view` permission, on routes and widgets | none found |
| Action | `billing.create`, `payment.collect`, `refund.process`, `reports.view`, `expense.manage`, `appointment.create`, `clinical.edit`, `prescription.manage`, `treatment.start` … | "View outstanding" is part of `billing.view`. Diagnosis and clinical notes share `clinical.edit`. |
| Data | Own clinic; own branches (`BranchReach`); a doctor's dashboard shows own patients; imaging-only sees patients with an open request | No "own patients / all patients" permission: the Patients page's "All" tab and record opening are unchanged for doctors. |

Closing either gap needs a new permission and therefore a migration. Not done.

## 5. Widget registry and permission matrix (108 widgets)

### Quick actions (31)

| Widget ID | Name | Needs | Data source |
|---|---|---|---|
| `new_case` | New Case | any signed-in member · workspace front_desk, plan module patients, one branch selected, access to clinic.reception.intake | `ActionSources::newCase` |
| `repeat_case` | Repeat Case | any signed-in member · workspace front_desk, plan module patients, one branch selected, access to clinic.reception.intake | `ActionSources::repeatCase` |
| `find_patient` | Search Patient | patient.search · plan module patients | `ActionSources::findPatient` |
| `book_appointment` | Book Appointment | appointment.create · plan module appointments | `ActionSources::bookAppointment` |
| `doctor_availability_action` | Doctor Availability | appointment.view · one branch selected — not for own-patients-only members | `ActionSources::doctorAvailabilityAction` |
| `front_desk` | Check-in, Doctor & Floor | any signed-in member · workspace front_desk, access to clinic.reception | `ActionSources::frontDesk` |
| `start_consultation` | Start Consultation | clinical.view · workspace today, plan module patients, one branch selected, practitioner | `ActionSources::startConsultation` |
| `dental_chart` | Dental Chart | clinical.edit · workspace today, plan module patients, one branch selected, practitioner | `ActionSources::dentalChart` |
| `add_diagnosis` | Add Diagnosis | clinical.edit · workspace today, plan module patients, one branch selected, practitioner | `ActionSources::addDiagnosis` |
| `treatment_plan` | Treatment Plan | clinical.edit · workspace today, plan module patients, one branch selected, practitioner | `ActionSources::treatmentPlan` |
| `prescription` | Prescription | prescription.manage · workspace today, plan module patients, one branch selected, practitioner | `ActionSources::prescription` |
| `receive_payment` | Receive Payment | billing.view + payment.collect · workspace command_center/front_desk/billing, plan module billing | `ActionSources::receivePayment` |
| `create_invoice` | Create Invoice | billing.view + billing.create · workspace command_center/front_desk/billing, plan module billing | `ActionSources::createInvoice` |
| `patient_outstanding` | Patient Outstanding | billing.view · workspace command_center/front_desk/billing, plan module billing | `ActionSources::patientOutstanding` |
| `process_refund` | Process Refund | billing.view + refund.process · workspace command_center/front_desk/billing, plan module billing | `ActionSources::processRefund` |
| `day_closing` | Day Closing | payment.collect + queue.manage · workspace front_desk | `ActionSources::dayClosing` |
| `add_expense` | Add Expense | expense.manage | `ActionSources::addExpense` |
| `expenses` | Expenses | expense.manage or expense.approve | `ActionSources::expenses` |
| `financial_summary_page` | Financial Summary | billing.view + reports.view · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `ActionSources::financialSummaryPage` |
| `upload_imaging` | Upload Imaging | documents.manage + imaging.manage + patient.search · plan module patients | `ActionSources::uploadImaging` |
| `imaging_gallery` | All Images | imaging.manage | `ActionSources::imagingGallery` |
| `stock` | Stock In / Out | inventory.use or inventory.manage · plan module inventory — not for own-patients-only members | `ActionSources::stock` |
| `purchase_orders` | Purchase Orders | inventory.manage · plan module inventory | `ActionSources::purchaseOrders` |
| `mark_attendance` | Mark Attendance | leave.approve or staff.manage | `ActionSources::markAttendance` |
| `leave_requests_page` | Leave | leave.approve | `ActionSources::leaveRequestsPage` |
| `payroll` | Payroll | payroll.view | `ActionSources::payroll` |
| `staff` | Staff | staff.manage | `ActionSources::staff` |
| `settings` | Settings | settings.manage | `ActionSources::settings` |
| `reports` | Reports | reports.view · workspace command_center/billing | `ActionSources::reports` |
| `my_attendance` | My Attendance | payroll.view or payroll.manage — only with no workspace; not shown with `mark_attendance` | `ActionSources::myAttendance` |
| `request_leave` | Request Leave | leave.request + (payroll.view or payroll.manage) — only with no workspace; not shown with `leave_requests_page` | `ActionSources::requestLeave` |

### Key figures (21)

| Widget ID | Name | Needs | Data source |
|---|---|---|---|
| `my_waiting` | Waiting for you | clinical.view · workspace today, plan module patients, one branch selected, practitioner | `OwnDaySources::myWaiting` |
| `my_patients_today` | My patients today | clinical.view · workspace today, plan module patients, one branch selected, practitioner | `OwnDaySources::myPatientsToday` |
| `my_in_consultation` | In consultation with you | clinical.view · workspace today, plan module patients, one branch selected, practitioner | `OwnDaySources::myInConsultation` |
| `my_completed` | Completed by you | clinical.view · workspace today, plan module patients, one branch selected, practitioner | `OwnDaySources::myCompleted` |
| `my_upcoming` | Your upcoming appointments | appointment.view · workspace today, plan module patients, one branch selected, practitioner | `OwnDaySources::myUpcoming` |
| `imaging_pending` | Pending imaging | imaging.manage · plan module patients | `ImagingSources::imagingPending` |
| `imaging_requests_today` | Today's imaging requests | imaging.manage · plan module patients | `ImagingSources::imagingRequestsToday` |
| `imaging_completed_today` | Imaging completed today | imaging.manage · plan module patients | `ImagingSources::imagingCompletedToday` |
| `imaging_images_today` | Images filed today | imaging.manage · plan module patients | `ImagingSources::imagingImagesToday` |
| `revenue_today` | Today's revenue | billing.view · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::revenueToday` |
| `collection_today` | Today's collection | billing.view · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::collectionToday` |
| `patients_total` | Total patients | patient.view · plan module patients | `FrontOfficeSources::patientsTotal` |
| `visits_today` | Today's patients | visit.view · plan module patients — not for own-patients-only members | `FrontOfficeSources::visitsToday` |
| `new_today` | New patients | visit.view · plan module patients — not for own-patients-only members | `FrontOfficeSources::newToday` |
| `repeat_today` | Repeat patients | visit.view · plan module patients — not for own-patients-only members | `FrontOfficeSources::repeatToday` |
| `appointments_today` | Today's appointments | appointment.view · plan module appointments — not for own-patients-only members | `FrontOfficeSources::appointmentsToday` |
| `waiting` | Waiting patients | queue.manage · plan module patients — not for own-patients-only members | `FrontOfficeSources::waiting` |
| `with_doctor` | With a doctor | queue.manage · plan module patients — not for own-patients-only members | `FrontOfficeSources::withDoctor` |
| `completed_visits` | Completed visits | queue.manage · plan module patients — not for own-patients-only members | `FrontOfficeSources::completedVisits` |
| `outstanding` | Outstanding payments | billing.view · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::outstanding` |
| `pending_bills` | Bills pending today | billing.view · workspace command_center/front_desk/billing, plan module billing — not shown with `outstanding` | `FrontOfficeSources::pendingBills` |

### Financial analytics (7)

| Widget ID | Name | Needs | Data source |
|---|---|---|---|
| `month_money` | This month's money | billing.view + reports.view · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::monthMoney` |
| `revenue_chart` | Revenue, collection and expenses | billing.view + reports.view · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::revenueChart` |
| `financial_summary` | Financial summary | billing.view + reports.view · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::financialSummary` |
| `expense_categories` | Expense categories | expense.manage — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::expenseCategories` |
| `payment_methods` | Payment methods | billing.view + (payment.collect or reports.view) · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::paymentMethods` |
| `branch_summary` | Branch-wise summary | billing.view + reports.view · workspace command_center/front_desk/billing, plan module billing, several branches — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::branchSummary` |
| `numbers` | Numbers for any dates | reports.view · workspace command_center | `ManagementSources::numbers` |

### Clinic operations (14)

| Widget ID | Name | Needs | Data source |
|---|---|---|---|
| `patient_alerts` | Patient alerts | clinical.view · workspace today, plan module patients, one branch selected, practitioner | `OwnDaySources::patientAlerts` |
| `my_patients` | My patients today | clinical.view · workspace today, plan module patients, one branch selected, practitioner | `OwnDaySources::myPatients` |
| `my_schedule` | My schedule | appointment.view · workspace today, plan module patients, one branch selected, practitioner | `OwnDaySources::mySchedule` |
| `free_slots` | Available slots today | appointment.view + (appointment.create or appointment.manage) · workspace today, plan module patients, one branch selected, practitioner | `OwnDaySources::freeSlots` |
| `imaging_queue` | Imaging queue | imaging.manage · plan module patients | `ImagingSources::imagingQueue` |
| `imaging_completed` | Completed imaging | imaging.manage · plan module patients | `ImagingSources::imagingCompleted` |
| `recent_imaging` | Recent imaging records | imaging.manage · plan module patients | `ImagingSources::recentImaging` |
| `patient_queue` | Patient queue | queue.manage · workspace front_desk, plan module patients, one branch selected | `FrontOfficeSources::patientQueue` |
| `waiting_queue` | Waiting queue | queue.manage · plan module patients — not for own-patients-only members; not shown with `patient_queue` | `FrontOfficeSources::waitingQueue` |
| `todays_appointments` | Today's appointments | appointment.view · plan module appointments — not for own-patients-only members | `ManagementSources::todaysAppointments` |
| `doctor_availability` | Doctor availability | appointment.view · one branch selected — not for own-patients-only members | `ManagementSources::doctorAvailability` |
| `floor_queue` | Waiting by floor | queue.manage · workspace command_center/front_desk, plan module patients | `ManagementSources::floorQueue` |
| `rooms` | Rooms and chairs | appointment.view · workspace command_center, one branch selected | `ManagementSources::rooms` |
| `upcoming_appointments` | Upcoming appointments | appointment.view · plan module appointments — not for own-patients-only members | `ManagementSources::upcomingAppointments` |

### Clinical overview (10)

| Widget ID | Name | Needs | Data source |
|---|---|---|---|
| `clinical_work` | Clinical work | clinical.view · workspace today, plan module patients, one branch selected, practitioner | `OwnDaySources::clinicalWork` |
| `follow_up_patients` | Your follow-up patients | clinical.view · workspace today, plan module patients, one branch selected, practitioner | `OwnDaySources::followUpPatients` |
| `treatments_started` | Treatments started | reports.view + visit.view | `ManagementSources::treatmentsStarted` |
| `treatment_plans_pending` | Pending treatment plans | reports.view + clinical.view · plan module patients — not for own-patients-only members | `ManagementSources::treatmentPlansPending` |
| `treatments_completed` | Completed treatments | reports.view + clinical.view · plan module patients — not for own-patients-only members | `ManagementSources::treatmentsCompleted` |
| `callbacks` | Follow-up patients to call | clinical.edit or appointment.create · plan module patients — not for own-patients-only members | `ManagementSources::callbacks` |
| `follow_through` | Patient follow-through | reports.view + patient.view · plan module patients | `ManagementSources::followThrough` |
| `dental_cases` | Dental cases running | reports.view + patient.view · plan module patients | `ManagementSources::dentalCases` |
| `patient_growth` | Patient growth | reports.view + patient.view · plan module patients | `ManagementSources::patientGrowth` |
| `new_vs_repeat` | New and repeat visits | reports.view + visit.view | `ManagementSources::newVsRepeat` |

### Staff overview (7)

| Widget ID | Name | Needs | Data source |
|---|---|---|---|
| `team_stats` | Team today | leave.approve or staff.manage | `TeamSources::teamStats` |
| `attendance` | Staff attendance today | leave.approve or staff.manage | `TeamSources::attendance` |
| `doctor_performance` | Doctor performance | reports.view + staff.manage | `ManagementSources::doctorPerformance` |
| `attendance_overview` | Attendance overview | leave.approve or staff.manage | `TeamSources::attendanceOverview` |
| `leave_requests` | Pending leave requests | leave.approve | `TeamSources::leaveRequests` |
| `payroll_stats` | Payroll summary | payroll.view — money: not shown to someone who manages staff but does not own the clinic | `TeamSources::payrollStats` |
| `salaries` | Salaries to be paid | payroll.view — money: not shown to someone who manages staff but does not own the clinic | `TeamSources::salaries` |

### Financial operations (6)

| Widget ID | Name | Needs | Data source |
|---|---|---|---|
| `pending_invoices` | Pending invoices | billing.view · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::pendingInvoices` |
| `recent_transactions` | Recent transactions | billing.view + payment.collect · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::recentTransactions` |
| `refunds` | Refunds and discount requests | billing.view + reports.view · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::refunds` |
| `reconciliation` | Day closing status | billing.view + reports.view · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::reconciliation` |
| `outstanding_patients` | Patient outstanding | billing.view + reports.view · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::outstandingPatients` |
| `recent_invoices` | Recent invoices | billing.view + reports.view · workspace command_center/front_desk/billing, plan module billing — money: not shown to someone who manages staff but does not own the clinic | `MoneySources::recentInvoices` |

### Inventory alerts (6)

| Widget ID | Name | Needs | Data source |
|---|---|---|---|
| `stock_stats` | Stock at a glance | inventory.manage · plan module inventory, one branch selected | `StockSources::stockStats` |
| `stock_short` | Low and out of stock | inventory.manage · plan module inventory, one branch selected | `StockSources::stockShort` |
| `stock_expiring` | Expiring products | inventory.manage · plan module inventory, one branch selected | `StockSources::stockExpiring` |
| `stock_orders` | Pending purchase orders | inventory.manage · plan module inventory, one branch selected | `StockSources::stockOrders` |
| `suppliers` | Suppliers | inventory.manage · plan module inventory, one branch selected | `StockSources::suppliers` |
| `stock_movements` | Recent stock movements | inventory.manage · plan module inventory, one branch selected | `StockSources::stockMovements` |

### Alerts and activity (6)

| Widget ID | Name | Needs | Data source |
|---|---|---|---|
| `setup_steps` | Clinic setup steps | settings.manage | `ManagementSources::setupSteps` |
| `needs_attention` | Needs your attention | clinical.view or queue.manage or appointment.manage | `ManagementSources::needsAttention` |
| `approvals` | Waiting for your approval | specialty.configure | `ManagementSources::approvals` |
| `financial_tasks` | Pending financial tasks | expense.manage or expense.approve | `MoneySources::financialTasks` |
| `my_tasks` | My tasks | any signed-in member | `TeamSources::myTasks` |
| `recent_activity` | Recent activity | any signed-in member · access to clinic.activity.index | `ManagementSources::recentActivity` |

## 6. Test results

- Full suite: **6297 passed, 0 failed, 9 skipped**.
- Dashboard tests cover: every job, custom combinations, grant and revoke, one money action revoked on its own, endpoint refusals, another clinic, another branch, own-patient and imaging-only scope, imaging upload allowed and refused, money against records, owner default layout, loading, error and empty states.

## 7. Browser audit (local demo data, headless Edge)

10 logins × 5 widths (50 screenshots in `docs/audit/dashboard-2026-12-16/`, not committed). No sideways page scroll, no role tabs, no console errors, key figures level in every row. At 390px: patient search, doctor availability, date range, day closing, expense, customise, queue and bill popups fitted; hide, reorder, save and reset worked.

| Page height | Before | After |
|---|---|---|
| Owner, 1440px | 10761 | 4908 |
| Reception with billing, 390px | 5481 | 2983 |

From 768px up a long list scrolls inside its card.

## 8. Remaining defects and limits

- Owner on a phone is still long (about 6,400px): queue, appointments, staff and money lists are all real content. Hide what is not needed in Customize, or set a clinic default.
- Doctor data scope is the dashboard only (see section 4).
- Reception without `billing.view` still has **Day Closing**, which follows `payment.collect`.
- An X-Ray role **already created** on the real database still holds `patient.view`; untick it on the Roles page.
- "My Attendance" and "Request Leave" buttons now need an HR permission; both pages stay in the account menu.
- Demo data had no payroll and no image files; no image was uploaded through the browser (the upload is covered by a test).
- Migration `2026_12_16_090000_add_imaging_manage_clinic_permission` not run; it only gives Clinic Admin `imaging.manage`.
- Old unused card code under `CommandCenter/` and `DashboardWidgets::compose()` is still there.

## 9. Files changed in this pass

- New: `app/Support/Dashboards/DashboardFocus.php`, `app/Services/Clinical/ImagingRequests.php`.
- `app/Support/Dashboards/` — `Widget`, `WidgetRegistry`, `DashboardEngine`, `DashboardPreferences`, `Sources/{ActionSources, FrontOfficeSources, OwnDaySources, ImagingSources, ManagementSources, MoneySources}`.
- `ClinicDashboardController` (own-patient and imaging search, layout differences), `Patient360Controller` (image upload for an open request), `PatientDirectory` (one method made public), `ClinicCustomAccess` (X-Ray template).
- `resources/js/pages/ClinicPortal/Dashboard/{blocks, DashboardView}.tsx`, `CommandCenter/month.tsx`.
- Tests: `RoleDashboardsTest`, `OwnerNumbersAndReportsTest`, `ClinicAppShellTest`.

The first consolidation's file list is in git against `refs/backup/pre-unified-dashboard-2026-12-16`.
