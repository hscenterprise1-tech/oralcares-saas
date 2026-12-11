# Dental Clinic Owner Login — Gap Audit (A–Z)

Date: 2026-12-12 · Branch `wip/m0-snapshot-2026-10-22` · Audit only: no code, migration, route, DB, Physio or Company change; nothing staged or committed.
Environment: isolated QA copy (`owner.localhost:8011`, temp sqlite, clinic "Smile Studio (browser test)", 2 branches, 23 patients). Dev/production DB untouched.

## How to read this report

- **Status** = how complete the screen/feature is against the Owner spec, judged from the current tree (routes, pages, controllers, validation probes) plus what loaded in the real browser.
- **Browser QA** says how deep the browser proof is. In this audit the browser pass was: every Owner screen opened and rendered at **1440 / 1024 / 768 / 390 / 360** (51 URLs × 5 widths, real iframes with layout measured, not a hidden overflow sweep alone), console and failed-network checks, real screenshots of key screens at desktop and phone width, and live validation probes on 11 write endpoints. End-to-end create/edit/delete workflows were **not** re-run screen by screen here; earlier owner walk-throughs this session covered the new owner pages. Where a screen needs a deeper click-through, the row says so.
- Module letters A–Z are mapped by me to the 26 Owner modules (the pasted spec's exact lettering is not in my context after the session was compacted); the grouping is functional and complete for the Owner journey.

## Summary table

| Module | Screen | Route | UI | Backend | Database | Permissions | Browser QA | Status | Missing work |
|---|---|---|---|---|---|---|---|---|---|
| A Command Center | Dashboard | /clinic/dashboard | Yes | Yes | Yes | Tests | Render 5 widths, screenshot | COMPLETE | — |
| B Appointments | Calendar (day/week/month, chair) | /clinic/appointments | Yes | Yes | Yes | Tests | Render 5 widths, screenshot | PARTIAL | No edit-details route (reschedule/cancel only); chair view is day-only |
| C Reception | Front desk | /clinic/reception | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| C Reception | Queue + TV screen | /clinic/queue | Yes | Yes | Yes | Tests | Render 5 widths, empty state seen | PARTIAL | No floor-wise queue filter; floor is a text label on rooms only |
| D Patients | Directory | /clinic/patients | Yes | Yes | Yes | Tests | Render 5 widths, screenshot | COMPLETE | Patient-list export only via Reports, not from the directory |
| D Patients | New patient | /clinic/patients/create | Yes | Yes | Yes | Tests | Render 5 widths; empty POST → 422 (first_name,last_name,gender,phone) | COMPLETE | — |
| D Patients | Edit patient | /clinic/patients/{id}/edit | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| E Patient 360 | Patient 360 (18 sections) | /clinic/patients/{id} | Yes | Yes | Yes | Tests | Render 5 widths, screenshot | COMPLETE | Each section not clicked through in this audit |
| F Dental clinical | Consultations list | /clinic/consultations | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| F Dental clinical | Dental workspace (chart, plans, endo, implant, ortho, perio, lab) | /clinic/consultations/{encounter} | Yes | Yes | Yes | Tests | Not opened in this audit | NOT VERIFIED | Open an encounter in QA and walk chart → plan → finish |
| F Dental clinical | Visits | /clinic/visits | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| G Treatment | Treatment plans | /clinic/treatment-plans | Yes | Yes | Yes | Tests | Render 5 widths | PARTIAL | No treatment-conversion report (only accepted/answered counts) |
| G Treatment | Follow-ups & recall | /clinic/follow-ups | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| I Lab | Lab work | /clinic/lab | Yes | Yes | Yes | Tests | Render 5 widths | PARTIAL | No remake / re-do tracking (late days and paid are tracked) |
| J Imaging | X-rays | /clinic/imaging | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| K Billing | Bills & collections | /clinic/billing | Yes | Yes | Yes | Tests | Render 5 widths, screenshot | COMPLETE | — |
| K Billing | Money due | /clinic/billing/outstanding | Yes | Yes | Yes | Tests | Render; total 46,200 = DB | COMPLETE | — |
| K Billing | Financial summaries | /clinic/billing/summary | Yes | Yes | Yes | Tests | Render; figures = DB | COMPLETE | — |
| L Insurance & reversals | Insurance claims | /clinic/billing/claims | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| L Insurance & reversals | Refunds & adjustments | /clinic/billing/reversals | Yes | Yes | Yes | Tests | Render; refund 500 = DB | COMPLETE | — |
| M Expenses | Expenses (categories, vendors, recurring, approve/pay) | /clinic/expenses | Yes | Yes | Yes | Tests | Render; empty POST → 422 | COMPLETE | — |
| N Stock | Stock | /clinic/inventory | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| N Stock | Orders | /clinic/orders | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| O Reports | Reports hub (25 reports, CSV/PDF/queued export) | /clinic/reports | Yes | Yes | Yes | Tests | Render 5 widths, screenshot | PARTIAL | See branch comparison and conversion rows; profit/payroll/doctor-wise figures not reconciled |
| O Reports | Branch comparison report | none | No | No | No | — | — | MISSING | Not built |
| O Reports | Treatment conversion report | none | No | Partial | Partial | — | — | PARTIAL | Only counts on Treatment plans and a drop-off report |
| P Team | Staff list | /clinic/admin/employees | Yes | Yes | Yes | Tests | Render 5 widths, screenshot | PARTIAL | QA shows both staff "No branch" and owner "No role set"; no dedicated doctor-performance screen (Reports → workload only) |
| P Team | Add staff | /clinic/admin/employees/create | Yes | Yes | Yes | Tests + seat checks | Render; empty POST → 422 | COMPLETE | — |
| P Team | Staff document settings | /clinic/admin/staff-documents/settings | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| Q Access | Roles & permissions | /clinic/admin/roles | Yes | Yes | Yes | Tests | Render 5 widths, screenshot | COMPLETE | Low-privilege-user attack not run in browser |
| Q Access | People access | /clinic/admin/access | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| Y Audit | Login / access history | /clinic/admin/access-history | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| R Attendance | Attendance & rosters | /clinic/attendance | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| R Attendance | Leave | /clinic/leave | Yes | Yes | Yes | Tests | Render; empty POST → 422 | COMPLETE | — |
| R Attendance | Shift management | none | No | Partial | Yes | — | — | MISSING | Only per-practitioner weekly shifts and rosters; no clinic-wide shift screen |
| S Payroll | Payroll | /clinic/payroll | Yes | Yes | Yes | Tests | Render; empty POST → 422 | COMPLETE | — |
| T Work | Tasks | /clinic/tasks | Yes | Yes | Yes | Tests | Render; empty POST → 422 | COMPLETE | — |
| T Work | Documents | /clinic/documents | Yes | Yes | Yes | Tests | Render; empty POST → 422 | COMPLETE | — |
| U Branches | Branches | /clinic/admin/branches | Yes | Yes | Yes | Tests | Render; empty POST → 422 | COMPLETE | — |
| U Branches | Rooms & floors | /clinic/admin/rooms | Yes | Yes | Yes | Tests | Render; empty POST → 422 | PARTIAL | Floor is free text; no "no rooms / no floors" set-up path |
| U Branches | Departments | /clinic/admin/departments | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| V Services | Services & prices | /clinic/admin/catalog | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| W Settings | General | /clinic/admin/settings | Yes | Yes | Yes | Tests | Render 5 widths | PARTIAL | No separate Dental, Queue, Security or Inventory settings tabs |
| W Settings | Patient form | /clinic/admin/settings/patient-form | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| W Settings | Automation & messages | /clinic/admin/settings/automation | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| W Settings | Holidays | /clinic/admin/settings/holidays | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| W Settings | Consents (versioned) | /clinic/admin/consents | Yes | Yes | Yes | Tests | Render; empty POST → 422 | COMPLETE | — |
| X Communication | Messages | /clinic/messages | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| X Communication | WhatsApp | /clinic/whatsapp | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | Live Meta approval of new templates still pending |
| X Communication | SMS | none | No | No | No | — | — | MISSING | No SMS provider or screen |
| X Communication | Notifications | /clinic/notifications | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| X Communication | Support | /clinic/support | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| Y Audit | Activity log | /clinic/activity | Yes | Yes | Yes | Tests | Render 5 widths | PARTIAL | Stored fields: event, actor, branch, subject, IP, device, context JSON; a before/after view was not found |
| Y Audit | Approvals | /clinic/approvals | Yes | Yes | Yes | Tests | Render 5 widths | COMPLETE | — |
| Z Plan & data | My plan / subscription | /clinic/subscription | Yes | Yes | Yes | Tests | Render 5 widths | PARTIAL | Dental Standard plan is not in the QA DB, so its limits could not be seen live |
| Z Plan & data | Data & backup (ZIP download, restore) | /clinic/admin/settings/data | Yes | Yes | Yes | Owner Mode | Render 5 widths | PARTIAL | No backup schedule or last-backup status checked; restore not run |

## Totals

- Modules audited: 26 (A–Z). Screens/features audited: 56 rows (51 real URLs opened in the browser at 5 widths each = 255 page loads, plus 5 features that have no screen).
- COMPLETE 40 · PARTIAL 12 · MISSING 3 · BROKEN 0 · NOT VERIFIED 1.
- MISSING: SMS, shift management, branch-comparison report. NOT VERIFIED: Dental workspace in the browser.

## Owner sidebar gap report

- Sidebar is the approved one and was not touched. Main: Home, Calendar, Patients, Billing, Stock, Reports. Manage: Approvals, Team, Branches, Services, Settings. Support and Notifications in the top bar; Activity log and My plan under admin.
- 28 navigation entries, all `available` (none marked "Soon"); all 51 audited URLs returned 200 and rendered. No dead link, duplicate item or wrong route found.
- Dental-only: clinic specialty is Dental; no Physio item in the sidebar; `/clinic/admin/settings/physio` correctly returns 404 for a Dental clinic.
- Expenses has no sidebar key; it is reached from the Billing tabs (Bills, Money due, Insurance, Refunds, Expenses, Financial summaries). Rooms, Departments, Access, Consents and Holidays are reached from Team, Branches and Settings, not from the sidebar. Acceptable, but worth knowing.
- The QA clinic's test plan enables `physiotherapy` and `laboratory` modules even though the clinic is Dental. No screen showed them, but a Dental-only plan should be re-checked once Dental Standard is seeded in QA.

## Backend / database gap report

- SMS: no provider and no screen (NotificationService says SMS has none connected). MISSING.
- Shifts: weekly shifts exist per practitioner per branch and attendance rosters exist, but there is no clinic-wide shift screen.
- Reports: 25 reports exist; no branch-comparison report; treatment conversion is only counts.
- Lab: late days and payment tracked; no remake tracking.
- Settings: billing, case number, check-in, patient flow, quick care and catalogue settings all have endpoints under General, but there is no dedicated Dental / Queue / Security / Inventory tab.
- Audit log: the table keeps event, actor, clinic, branch, subject, IP, user agent, context JSON and time. Whether `context` holds before/after values for every event was not verified; no diff view exists.
- No Pest browser tests exist in the repo; browser proof for any future regression has to be redone by hand.

## Security / permissions gap report

- Server-side: 10 actions are gated by Owner Mode step-up; 17 Security test files and 2140 passing Clinic tests cover roles, branch scope and tenant isolation. In this audit I did **not** log in as a low-privilege or second-branch user in the browser, so branch/clinic isolation is NOT VERIFIED in a real browser. It rests on tests.
- Validation: 11 write endpoints returned 422 with correct field names on an empty submit (expenses, staff, branches, documents, tasks, leave, payroll period, rooms, stock item, patient, consent). No 500s.
- Seats: `ResourceLimitService::assertSeatAvailable` runs on staff invite and on invite acceptance. Staff profiles are not seat-limited, only logins, which matches "unlimited staff profiles subject to login seats".
- File access is audited (document preview and download events).
- Public queue TV shows token numbers and doctor names only, no patient data.

## UI / UX issues (screenshot evidence)

- No horizontal overflow, failed network request, or app-originated console error at any of the 5 widths on any of the 51 screens. The 404/422 lines in the console came from my own probes of JSON-only endpoints and empty-form validation tests.
- One transient blank read on `/clinic/subscription` during the 1440 sweep; two re-loads were fine (724 characters of content, no errors).
- Staff list (phone width screenshot): Dr. Priya Nair and Harsh Contractor both show "No branch", and the owner shows "No role set". For the owner, "No role set" reads like a defect; it is by design (owner has full access). Suggest showing "Owner".
- Billing tab strip at phone width scrolls sideways (first tab cut at the edge). It is a scroll strip, not a bug, but the edge fade is missing.
- Screens captured: Dashboard, Calendar, Patients, Patient 360 (1440); Staff, Reports, Financial summaries (phone width); Queue empty state (accessibility tree).

## Financial reconciliation (QA DB vs screens)

| Figure | Screen | Database | Match |
|---|---|---|---|
| Billed, 1–12 Dec (15 bills) | 93,900 | 93,900 | Yes |
| Collected | 57,600 | 57,600 | Yes |
| By method: UPI / card / cash | 32,000 / 14,500 / 11,100 | 32,000 / 14,500 / 11,100 | Yes |
| Refunded / net collected | 500 / 57,100 | 500 / 57,100 | Yes |
| Adjusted | 100 | 100 | Yes |
| Money due (8 bills) | 46,200 | 46,200 (partial 38,400 + pending 7,800) | Yes |
| Expenses spent / paid / to pay | 39,900 / 33,200 / 6,700 | paid 33,200 + approved 6,700 | Yes (pending 46,200 correctly excluded; equal to Money due only by coincidence) |
| Payments vs bills.paid_amount | — | 0 bills drift | Yes |

Not reconciled in this audit: Profit report, payroll totals, doctor-wise revenue, report CSV/PDF files. Marked as a gap, not as a pass.

## Dental Standard entitlement gaps

- Seeder (`CompanyPlanSeeder`) matches the spec: ₹2,500/month, 5 logins = 2 doctors + 3 staff, 1 branch, features appointments, patients, billing, emr, dental, whatsapp, inventory, lab, xray, analytics; no physio. Add-ons exist for extra doctors, staff, users and branches.
- Gap: the QA DB has no `dental-standard` plan, so the limits, the "plan full" error on the 3rd doctor / 4th staff / 2nd branch, and the add-on purchase were **not seen live**. To close this, seed the plan in QA only and re-run the seat checks.
- Gap: the My plan screen shows usage and bills; buying an add-on from this screen was not exercised.
- The `reports` module appears in the QA clinic's enabled modules but is not in the seeder's feature list; confirm Reports stays visible on Dental Standard (the nav for Reports is not module-gated).

## Priority backlog

**P0 (before go-live)**
1. Decide SMS: connect a provider or remove it from the Owner spec.
2. Seed Dental Standard in QA and verify seats (2 doctors, 3 staff, 1 branch), add-ons and the Reports/Physio visibility in the browser.
3. Walk the Dental workspace on a QA encounter (chart → plan → finish → bill) in the browser.
4. Browser-verify branch and role isolation with a second-branch and a Front Desk login.

**P1**
5. Branch comparison report.
6. Treatment conversion report (quoted → accepted → completed).
7. Clinic-wide shift management screen.
8. Floor-wise queue filter and a room/floor set-up path.

**P2**
9. Dedicated Dental / Queue / Security / Inventory settings tabs (or a settings index that makes the current places obvious).
10. Lab remake tracking.
11. Before/after view in the Activity log, and confirm every event stores it.
12. Backup schedule and last-backup status on Data & backup.

**P3**
13. Owner shows "No role set" → "Owner"; staff "No branch" wording.
14. Edge fade on the Billing tab strip at phone width.
15. Edit-details route for an appointment; chair view for week.

## Final verdict

**Owner Login readiness: CONDITIONAL.** Every routed Owner screen exists, loads, is responsive at 360–1440 px, validates on the server, and the money figures match the database. It is fit for a supervised pilot. It is **not** fully spec-complete: SMS, shift management and the branch-comparison report are missing; several modules are partial; and the Dental Standard limits plus branch/role isolation have not yet been proven live in a browser. Do not call it release-ready until P0 items 1–4 are closed.
