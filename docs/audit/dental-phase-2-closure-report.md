# Dental Phase 2: closure report (22 Dec 2026)

## Verdict: NOT READY FOR PHASE 2 CLOSURE

**The current report is sections 1 to 11 of [dental-phase-2-final-audit.md](dental-phase-2-final-audit.md) (23 Dec). The verdict and figures below are historical.**

> **Update, later on 22 Dec:** you approved the migrations and all nine are now run on the development database (backup taken and restore-tested first). See [migration-verification-dental-2026-12-22.md](migration-verification-dental-2026-12-22.md), which replaces reason 2 and section 9 below. It also records two things found while checking: patient messages fall back to **SMS** when WhatsApp cannot carry them (against the WhatsApp-only rule; nothing is actually sent), and **18 of 51 MySQL concurrency tests fail** because they act as a Clinic Admin who no longer holds money permissions. **Both were fixed on 23 Dec** (WhatsApp only; 51 of 51 concurrency tests pass): see the Remediation section of [dental-phase-2-final-audit.md](dental-phase-2-final-audit.md). The verdict stands.

The product works end to end on a migrated QA copy, on a phone, a tablet and a desktop, for every role that was tested. Three things stop me from calling Phase 2 closed, and none of them is a code defect I could fix from here:

1. **Camera capture was not tested.** The browser available here has no camera. The X-ray and lab screens ask a phone for the camera (`capture="environment"` on the file field) and I confirmed that attribute is there, but I only tested choosing a file. You asked me not to call that verified, so I do not. It needs ten minutes on a real phone.
2. **Nine migrations are pending on your development database and need your approval.** Everything below was verified on a throwaway copy that had them. The app on your real development database will fail on the screens that use them until they are run (section 9).
3. **Not tested at all:** a real phone, MySQL under load, and a real WhatsApp send.

No critical or high-severity defect is open that I know of. The full test suite: 6,489 passed, 1 failed (another worker's half-written Company test, passing now), 9 skipped.

Nothing was committed. No migration was run on your database. No production or staging system was touched.

---

## 1. What was reconciled first

I read the earlier reports (Phase 2 final audit, dashboard audit, Doctor Workspace, Appointments, Reception and Queue, Patient Management, department work, the Billing decision) and checked each claim against the code and the running app. Two claims were out of date:

| Earlier claim | What is true now |
|---|---|
| 11 pending migrations | **9** are pending on the development database (`php artisan migrate:status`, read only). Two company-side ones (`2026_12_13_150853_grant_support_targets_permission…`, `2026_12_15_125614_add_rejection_to_company_expenses`) have been run since, by someone else |
| "Unified patient Reports/Documents page: not built"; "X-ray operator patient calling: not built" | Both built this round (section 2 and 3) |

### Definitive list, at the start of this round

| | |
|---|---|
| Complete | Patient Management, Appointments, Reception and Queue, Doctor consultation, Patient 360, treatment, billing, branches, role dashboards, department modes and work lists (X-ray, lab, dental lab) |
| Incomplete | Unified Reports/Documents list; patient calling for the X-ray room; a duplicate-file guard on the Files upload |
| Bugs found this round | New Case on a phone: pressing "Proceed" with the visit reason missing did nothing visible (the message was off screen); patient name links 18 to 20 px tall on touch screens; the full-width tooth chart on a phone gave no sign that it scrolls; one imported class missing in the new alert code (caught by my test, the notice was being swallowed) |
| Unverified | Camera capture; a real device; real WhatsApp (MySQL concurrency was run and passes since 23 Dec); Dental lab file attachments (there is no way to attach one, see 2) |
| Security notes | Section 6 |
| Existing test failures | None known at the start. The last full run before this round: 6,475 passed, 9 skipped, 0 failed |
| Browser gaps | The earlier sweeps measured layout only. This round clicked through the workflows (section 5) |

## 2. Unified patient Reports and Documents (built)

Patient 360, Documents tab, new first view **All reports**. One list, newest first, of everything on file that reads like a report or a document, with a filter by kind (X-rays, Lab reports, Dental lab, Prescriptions, Clinical files, Other) and a count for each.

- **Where it reads from:** the records the app already keeps (orders and results, attached files, signed prescriptions, dental lab cases). It stores nothing of its own and creates no second file store. Server code: `PatientReportsFeed`, served by the existing Documents section address with `?feed=1`.
- **Each entry says:** what it is and where it came from, date, state (Report in / Reviewed / Filed / Being scanned / Sent to lab …), the visit it belongs to (a link), the teeth, the report text and values, an "Abnormal" mark, and its files with **View** (image viewer with zoom, or the PDF in a new tab) and **Download**.
- **Versions:** a report entered again before review keeps the earlier wording as an "earlier version" (from the patient's timeline). A dental lab case lists each step with its date. Files are never overwritten.
- **No duplicates:** a file filed against an X-ray or lab order is shown once, under its report, not again on its own. The Files upload now refuses a file that is already on the record with the same kind, visit and order (a retry or double tap files it once, nothing stored twice).
- **Permissions:** each kind is read only by whoever may read it. A doctor sees all. The front desk sees only its administrative papers (ID proofs), not X-rays, reports or clinical files. Billing staff and the department operators have no Documents section and get 403. Another clinic's patient is refused.
- **Phone:** one column; filter chips scroll in a line; buttons 40 px or taller; the upload dialog works with the phone's own file or camera chooser.
- **Not possible without a migration:** the dental lab cannot attach a file to a case (there is no column linking a file to a lab case; the old `lab_order_attachments` table has no screen and no download route). The dental lab entry shows the case and its steps only.

Tests: `PatientReportsFeedTest`, 7 tests.

## 3. X-ray operator workflow (completed)

New: **Call patient**. The operator taps it on an order that has not started. It records when, by whom and how many times, shows "Called 4:08 am · 2×" and "Call again", and tells the front desk at that branch once per call (in-app notification, sent so the patient is sent along). It is refused once the work has started, refused to a member of another department, throttled, and written to the audit log (`department.patient_called`). The list also shows who started a study.

Walked by hand on a 390 px phone, as the X-ray login: the list shows only the patient's name, UHID, age and sex, the order and the doctor; Call patient, Start imaging, Add images and send (image file chosen, uploaded, "With the doctor"); then as the doctor: the bell showed "A result has arrived", Patient 360 showed "Report awaited: IOPA", and the image sat in All reports under X-ray with tooth 16 and the visit link, with the viewer and download working. The same file sent twice filed once (tested). The X-ray login gets 403 on the patient record, the patient list, the orders page, billing and the document feed.

Tests: `DepartmentWorkTest` (12 tests, one new).

## 4. Doctor consultation (walked, 390 px and 768 px)

By hand on a phone, as the dentist: open the patient from My Day; safety alerts (no medical history recorded, last medicines); tap tooth 16 on the FDI chart; record caries; add the suggested composite filling (the bill total follows: ₹1,800); prescription from the one-tap set (two medicines, editable lines); place an IOPA order for the tooth; the work is saved as you go (the draft came back after a reload); **Finish visit** signed the visit, booked the next visit, raised the bill, and an edit after signing answered 403. The signed prescription appeared in All reports with its PDF. On a tablet the whole two-jaw chart fits without scrolling.

Covered by automated tests rather than by hand: RCT, implant, braces and gum treatment records, treatment sittings, historical versus current data, amendments, a single-doctor clinic with no departments, and a multi-department clinic (`DepartmentWorkTest`, `DentalExtensionTest`, `DoctorJourneyTest`, the Consultations, Dental and Treatments folders). No automatic clinical decision was added. The next-visit suggestion on the Finish step is the existing one, and only books if the box is ticked.

## 5. Mobile, tablet and desktop: what was actually done

Environment: Chrome in the app's browser pane, throwaway SQLite copy (migrated and seeded), 8 logins. Interactive tests were run by tapping and typing; layout checks by loading each page in a frame at six widths and measuring.

### Phone (390 px, interaction)

| Mandatory test | Result |
|---|---|
| Odontogram selection and interaction | Pass (tooth ring, panel, finding, diagnosis, treatment). The adult chart is wider than a phone and scrolls sideways inside its card; added a one-line hint "Swipe the chart sideways" |
| Consultation and treatment planning | Pass |
| Prescription creation and saving | Pass (saved in the draft, then signed) |
| Billing and payment entry | Pass: the bill opened from the Billing dashboard, ₹700 cash recorded, bill "Paid", receipt number issued; over-paying keeps the button disabled |
| X-ray image upload | Pass (file chosen) |
| **Camera capture** | **Not tested.** The field carries `capture="environment"`; no camera here |
| Diagnostic lab report upload | Pass (PDF and result text, "With the doctor") |
| Dental lab status updates | Pass: New, Received, Design, In progress, Ready, Dispatched; case left the lab's list; the doctor is told on ready and dispatched (by automated test, not seen by hand) |
| Reports/Documents preview and upload | Pass (viewer, download, upload dialog filed a PDF, scan clean) |
| Reception New Case | Pass after one fix (see below) |
| Reception Repeat Case | Pass (check-in, place in queue #1) |
| Appointments and Queue | Pass: appointment booked from free slots; queue "Call" then "Call again" |
| Owner, Doctor My Day, Billing, department dashboards | Pass (loaded at all six widths, screenshots for owner, My Day, billing, lab) |

**Fixed because of this:** on New Case, tapping "Proceed to Billing" with the visit reason missing did nothing you could see, because the message sat below the screen. The form now scrolls to the first message.

### Tablet (768 px and 1024 px)

Screenshots: Owner Dashboard, Doctor My Day (Patients and Appointments toggle), Reception (queue, payments due, lab cases), the X-ray work list, consultation with the full chart and tooth panel, Reports/Documents. Billing, the diagnostic and dental lab lists and Appointments: loaded and measured (no overflow, no error) but not photographed at tablet width.

### Six-width sweep

360, 390, 430, 768, 1024, 1440; 8 logins; 180 page loads (owner 7 pages, dentist 5, reception 5, billing 3, admin 4, and the three department logins 2 each). Result: **0 horizontal overflow, 0 error pages, 0 empty pages** (two pages first measured as empty during a heavy load and were fine when loaded alone). The one "clipped card" the check reported is the Patient 360 tab strip, which is meant to scroll.

**Small tap targets on a phone:** patient name links in the Reception queue, the Reception side panel and the Patients list were 18 to 20 px tall. They now have a touch-screen padding that makes the tap area 44 px without moving the layout (measured by reading the styles; the test browser reports a mouse, so the new height was not re-measured). Switches in Settings (24 px) are unchanged.

## 6. Roles, permissions, scope and audit

Each login was used to request the same 18 addresses. Result matrix (200 = opens, 403 = refused):

| Address | Owner | Dentist | Reception | Billing | Clinic admin | X-ray | Lab | Dental lab |
|---|---|---|---|---|---|---|---|---|
| Dashboard | 200 | 200 | 200 | 200 | 200 | 200 | 200 | 200 |
| Consultations | 200 | 200 | 403 | 403 | 200 | 403 | 403 | 403 |
| Patient list | 200 | 200 | 200 | 200 | 200 | 403 | 403 | 403 |
| Patient record | 200 | 200 | 200 | 200 | 200 | 403 | 403 | 403 |
| Reports and documents feed | 200 | 200 | 200 (admin papers only) | 403 | 200 | 403 | 403 | 403 |
| Clinical file download | 200 | 200 | 403 | 403 | 200 | 403 | 403 | 403 |
| Department work | 200 | 403 | 403 | 403 | 200 | 200 | 200 | 200 |
| Billing | 200 | 403 | 200 | 200 | 403 | 403 | 403 | 403 |
| Financial summary, expenses, payroll | 200 | 403 | 403 | 403 | 403 | 403 | 403 | 403 |
| Day closing | 200 | 403 | 200 | 403 | 403 | 403 | 403 | 403 |

- **Owner-Doctor:** signs in on the doctor side; billing, expenses, payroll, day closing and department work answer 403. A wrong password for Owner Mode is refused (422); the right one unlocks all of them. (A doctor profile was added to the QA owner for this.)
- **Master Admin:** signs in to the Company portal (200) and gets 403 on every clinic address, including a patient's record and the document feed. (A QA master admin was created on the scratch copy.)
- **Billing:** unchanged from the earlier decision. No expenses, salaries, profit or day closing by default; the three day-closing permissions stay separate; the owner approves. Billing alerts and "Your billing today" were rechecked on a phone.
- **Clinic and branch isolation:** the QA copy has one clinic and one branch, so cross-clinic and cross-branch refusals are proved by the automated tests (`DepartmentWorkTest`, `PatientReportsFeedTest`, `CrossTenantAccessTest`, the Patient 360 branch tests, `PatientBranchAccess` tests), not by hand.
- **Audit log (read from the QA copy):** logins and logouts, document uploads, previews and downloads, order and result events, dental lab steps (acknowledge, design, start, ready, dispatch), `department.patient_called`, `queue.call`, bill and payment events, Owner Mode activation, refusal and failed verification.
- **Observation, not changed:** the Appointments patient search shows the full mobile number to reception, while Repeat Case masks it. The booking screen may need it; please confirm that is intended.

## 7. Module status

| Module | Status | Evidence |
|---|---|---|
| Patient Management | Complete | Registration, Repeat Case on a phone; automated suites |
| Appointments and Scheduling | Complete; WhatsApp reminders unproven | Booked on a phone; no real WhatsApp send has ever been made |
| Reception | Complete | New Case, Repeat Case, queue calls on a phone |
| Queue and Check-in | Complete | Check-in to queue #1 and #2, Call and Call again |
| Doctor Workspace and Consultation | Complete | Phone walk to a signed visit; draft recovery; sign protection |
| Treatment Management | Complete | Planned and done in the visit; specialties by automated tests |
| X-ray and Imaging | Complete except camera test | Phone walk, call, start, upload, notify, feed |
| Diagnostic Lab | Complete | Phone walk, PDF and text result |
| Dental Prosthetic Lab | Complete except file attachments | Phone walk through all steps; no attachment link column |
| Billing and Finance | Complete | Payment on a phone; Billing decision kept |
| Branch and Floor/Room Operations | Complete by automated tests only | One branch in QA |
| Reports and Documents | Complete (new this round) | Feed, filters, preview, upload |
| Role-based Dashboards | Complete | Eight logins at six widths, billing cards |
| Notifications and Follow-ups | In-app complete; WhatsApp unproven | Doctor's and desk's notices seen; follow-ups by tests |

## 8. Tests, build, TypeScript

**Full suite on the final code** (22 Dec, after the last code edit): **6,489 passed, 1 failed, 9 skipped** (46,002 assertions, 1,660 s).

- The one failure was `Tests\Feature\Company\Foundation\CompanyFoundationTest > example`. It is not part of this work: another worker was creating that untracked file while the suite ran, and the suite caught its empty starter test. Run on its own a few minutes later, the finished file gave 35 passed. No Dental test failed.
- Skipped tests are the environment-dependent ones the suite has always skipped; none was added.
- The permission, tenancy, billing, money, department, patient and dashboard tests are all inside that run.
- Run separately today while working: Departments 12 passed; Patients and Security 664 passed (2 skipped); Portal, Billing and Departments 572 passed; the new Reports list 7 passed.

- **Frontend bundle:** `npm run build` passes (final run after the last screen edit).
- **TypeScript:** 18 errors, all in `resources/js/ovs` (the old unused calendar and odontogram modules). There are none in any other folder. (During the day 11 more appeared in the Company portal files that another worker was editing in the same folder; they were gone again a few minutes later and are not part of this work.)
- **Pint:** run only on the PHP files I changed this round; it reported no change needed after the last run.
- **No automated frontend tests exist**; screens were checked in the browser.
- **Unrelated modules:** this round touched the Patient 360 documents section, the department work page, the New Case dialog (one scroll-to-error line), the odontogram (one hint line), two list name links, and the dashboard cards earlier today. Physio, Phase 1 and the Company portal were not edited by me.

## 9. Database and migrations

I did not run any migration on any database. `php artisan migrate:status --pending` (read only) lists nine on the development database:

| Migration | Purpose | Still needed | Depends on | Rollback | Data impact |
|---|---|---|---|---|---|
| `2026_12_12_090000_add_workspace_draft_to_clinical_encounters_table` | JSON column for the unsaved visit draft | Yes: draft recovery fails without it | `clinical_encounters` | Drops the column | Adds a nullable column; drafts in flight are lost on rollback |
| `2026_12_12_091534_create_clinic_shifts_table` | Named shifts, and a shift link on duty hours | Yes: duty hours and the "No shift set" note | `clinic_duty_hours` (2026_12_11) | Drops the link, then the table | New table; none lost |
| `2026_12_12_202528_add_examination_findings_to_clinical_encounters_table` | JSON for dental examination findings | Yes: the examination step | `clinical_encounters` | Drops the column | Nullable; findings lost on rollback |
| `2026_12_12_223731_add_approval_and_details_to_treatment_plans` | Plan presented/consent/referral fields; treatment priority, remarks, diagnosis link, started-by | Yes: plan approval | `consent_records`, `clinical_diagnoses`, `clinic_employees` | Drops the keys and columns | Nullable columns; values lost on rollback |
| `2026_12_13_090000_add_sitting_record_and_treatment_sign_off` | What was done at each sitting; treatment sign-off (outcome, final notes, follow-up) | Yes: multi-sitting treatment | `treatment_record_sittings`, `treatment_records` | Drops the keys and columns | Nullable; sign-off data lost on rollback |
| `2026_12_13_120000_add_quantity_to_prescription_items_and_record_to_images` | Medicine quantity on the prescription; image taken-on date, kind and doctors' remarks | Yes: prescriptions and the X-ray record | `prescription_items`, `attached_documents` | Drops the columns | Nullable; remarks lost on rollback |
| `2026_12_15_231117_add_employment_details_to_clinic_employees` | Employee code, designation, employment type, emergency contact; unique code per clinic | Yes: staff profile | `clinic_employees` | Drops the unique key and columns | Nullable (many NULL codes are allowed by the unique key); lost on rollback |
| `2026_12_17_140000_add_reversal_to_patient_merges_table` | Lets a merge be undone; replaces a one-time-only rule with an index | Yes: merge undo | `patient_merges` (the 2026_10_03 table) | **Can fail** if a patient has since been merged twice (the old unique key is restored); that history must be kept | Drops a unique key; the added columns are nullable. On MySQL it needs an index first (the migration creates it) |
| `2026_12_22_090000_add_department_work_clinic_permissions` | Creates `diagnostics.manage` and `dental_lab.manage` and gives them to the Clinic Admin role | Yes: without it existing admins do not hold them (owners do) | Spatie `permissions` and `roles` | Nothing: a permission someone may hold is left in place | Adds two permissions; changes the Clinic Admin role |

- **Order:** run in file-name order. None depends on a pending one; all depend only on tables that already exist.
- **Environment:** take a backup first (restoring it is the rollback). MySQL needs the index step in the patient merges one; SQLite does not. The permission migration needs the permission tables.
- **Plans:** the clinic's plan must carry `xray` and `inventory` for those modules.

## 10. Known limitations and risks

- Camera capture, a real phone and real WhatsApp are untested (verdict, above). MySQL concurrency was run on 23 Dec: 51 of 51 pass.
- WhatsApp: templates are recorded as approved when staff save them, nothing checks Meta; one app secret serves all webhooks.
- Dental lab files cannot be attached to a case without a migration.
- The waiting-room TV link is signed but never expires and cannot be revoked.
- Patient 360 documents, follow-ups and messages are not limited by branch (undecided). The new list follows the Files rule for files; orders follow the branch rule.
- The odontogram scrolls sideways on a phone (the hint tells the doctor).
- Small switches in Settings and Roles are 24 px.
- No "X-Ray Operator", "Lab Staff" or "Dental Lab Staff" role template; the owner makes each as a custom role with the matching permission.
- Everything of mine is uncommitted, in a working tree that another worker is editing and committing to (Company portal commits and new files appeared on this branch today). Commit the Dental work carefully, file by file.

## 11. Deployment requirements

Database backup and the nine migrations (after your approval); `npm run build` and `route:cache`; a queue worker (queues `critical`, `notifications`) and the scheduler; the malware scanner configured (uploads are refused if it cannot scan); private and quarantine storage disks; plan entitlements `xray` and `inventory`; WhatsApp business account, numbers, approved templates and the webhook address; outside-provider names in Settings, Departments; the roles for department staff.

## 12. What would let me change the verdict

1. ~~Your approval to run the nine migrations~~ (done, 22 Dec). A short walk-through on the development database is still open; it has no clinic or patient records yet.
2. Ten minutes on a real phone: take an X-ray photo with the camera from Department work, and from the Documents upload.
3. A decision on the open items in section 10 that are yours to make (branch limits for documents, the TV link, the phone number on the booking search).
