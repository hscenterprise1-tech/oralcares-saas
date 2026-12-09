# Clinic Portal: Dental audit and gap analysis (5 Dec 2026)

Scope: Clinic Portal, Dental only. No application code was changed.

## 1. How this was checked

| Check | Result |
|---|---|
| Clinic test folder (`tests/Feature/Clinic`) | 1834 passed, 0 failed, 2 skipped |
| Tests outside that folder (several touch dental, billing, patients) | **Not run** |
| Browser: parameterless Clinic pages, signed in as owner | No server errors (list in section 2) |
| Browser: 1440 px | Command Center, Front desk, Reports, Patient 360, Settings, dental visit |
| Browser: 390 px | Dental visit, Reports, Front desk: no horizontal overflow |
| Browser: 1024, 768, 360 px | **Not checked** |
| Cross-clinic access (6 URLs of another clinic's records) | All 404 |
| Dentist, reception, billing role walk-through | **Not repeated** (last done 21 Nov) |
| The 18-step patient journey of the brief | **Not run** |
| Live WhatsApp, MySQL concurrency, production configuration | **Not verified** |

Browser data: a throwaway SQLite database with the repo's QA seeders. The local `oralcares_saas` database (empty since 2 Dec) was not touched. `npm run build` was run, which rewrote `public/build`.

## 2. Inventory

- 337 routes under `clinic/`: admin 80, consultations 47, patients 40, reception 20, treatments 20, billing 14, onboarding 12, payroll 11, expenses 10, front-desk 10, the rest 73.
- Page groups in `resources/js/pages/ClinicPortal`: Admin, Appointments, Approvals, Billing, CommandCenter, Consultations, Expenses, FollowUps, FrontDesk, Leave, Notifications, Onboarding, Orders, Patients, Payroll, Reports, Settings, Staff, Support, Today, Visits, WhatsApp.
- Pre-auth and intake: `resources/js/pages/Clinic`.
- Dental services: `app/Services/Dental` (7). Money: `PaymentService`, `BillingService`, `app/Services/Billing` (6).
- Scheduled clinic jobs: queue day close, patient messages, calendar-driven messages, morning digest, staff alerts, recurring expenses, deletion-request expiry, subscription lifecycle, backups (production and staging only).

This is an inventory by area. It is not a line-by-line list of every model, migration, component, event and listener.

Pages that answered 200: dashboard, appointments, approvals, billing (+reversals, summary), consultations, expenses, follow-ups, leave, notifications, orders, patients (+create), payroll, queue, reception, reports, support, visits, whatsapp, admin (branches, catalog, consents, departments, employees, roles, rooms, settings, automation, patient form, staff documents). `admin/settings/physio` returns 404 for a dental clinic, which is correct. `admin/catalog/prices` redirects to the dashboard (not investigated).

## 3. What works (evidence)

- Reception: New case, Repeat case, booking, queue with "call next", payments due, day closing.
- Dental visit: FDI tooth grid, complaint, findings, multi-sitting treatments, root canal / implant / braces / lab tab.
- Patient 360: overview, clinical, cases, visits, documents, billing, timeline.
- X-ray and photo **upload** with type, tooth numbers and encounter (`Patient360Controller::uploadDocument`).
- Money: row locks, integer-paise arithmetic, over-payment and over-refund refused, idempotency keys sent by the billing screens, refunds and adjustments audited (`PaymentService`).
- Seed data reconciled: billed ₹15,800 = collected ₹7,500 + outstanding ₹8,300. A ₹500 refund is shown separately.
- Dental Standard seed: ₹2,500 a month, 2 doctor seats, 3 staff seats, 1 branch. Seats are enforced centrally under a lock (`ResourceLimitService::assertSeatAvailable`), with add-ons.
- Settings, role overrides, consents, GST invoice, payroll, leave, expenses with approval, report export.

## 4. Where the brief and the product disagree

1. **Navigation.** The brief says "Zero-Sidebar, persistent top bar" is an existing decision. The code has a left sidebar plus top bar (`resources/js/clinic/shell/Sidebar.tsx`), and the sidebar was approved on 12 and 24 Oct and kept in the 22 Oct rebuild decision. Owner decision needed.
2. **Plan sells features that do not exist.** Dental Standard lists `inventory` (`CompanyPlanSeeder.php:94`). The clinic portal has no inventory route or page. Inventory models and services exist but nothing reaches them. `xray` is listed and is upload-only (no imaging viewer or register).
3. **Dev database has no plans.** After the 2 Dec reset `company_plans` is empty. The seeder creates the plans but `db:seed` does not call it by default.

## 5. Gaps

| Area | Missing | Evidence |
|---|---|---|
| Inventory | Stock, purchases, suppliers, low stock, expiry, usage | no clinic routes |
| Staff | Attendance, shifts; payroll cannot read attendance | no clinic routes |
| Queue | TV display (`QueueDisplayService` unrouted), floors | no routes; `floor` only on unused tables |
| Calendar settings | Clinic holidays | only `company_holidays` exists |
| Data | Whole-clinic data export; clinic-visible backup status | only report exports |
| Security | Two-factor sign-in for clinic users | none found (Owner Mode re-checks the password) |
| Imaging | Viewer, per-tooth image history screen | upload only (history display not checked) |

Not assessed: communication templates end to end, every setting's effect, report-by-report reconciliation.

## 6. Backlog

No confirmed P0 (data leak or wrong money) was found within the checks above. The unrun checks in section 1 could still find one.

**P1**
1. Decide the `inventory` promise: build it, or remove it from Dental Standard before selling.
2. A clinic with no subscription row is unrestricted (`EnsureClinicEntitled.php:52`, `EnforceSubscriptionWindow`). Deliberate for old clinics; backfill, then close.
3. Plan module checks guard only patients, appointments and follow-ups. Billing, consultations, reception, payroll, expenses, orders, WhatsApp and reports have no `clinic_entitled` layer (permissions still apply).
4. Branch limit is checked without a lock (`Admin/BranchController::store`): two simultaneous requests can exceed it. Found by reading, not reproduced.
5. Run the 18-step journey, plus cancel, refund, duplicate patient, two doctors, two branches, and each role.
6. Run the full test suite; verify live WhatsApp; production backup and restore.

**P2**
1. Inventory (if kept).
2. Attendance and shifts, feeding payroll.
3. Clinic holidays blocking booking.
4. Queue TV display.
5. Clinic data export.
6. The Patients report shows gross "Collected" with no refund figure; the Command Center shows both. Align them.
7. Two-factor sign-in for owner and billing.

**P3**
1. Responsive pass at 1024, 768, 360.
2. `/` shows the stock Laravel welcome page (`routes/web.php:172`).
3. `Patient360StressTestSeeder` fails on the allergy safety guard.
4. Local response times of 1.5 to 3 s per page were on PHP's built-in server with SQLite and say nothing about production; measure there.

**P4**
Imaging viewer, floors, 3D tooth chart (parked earlier).

## 7. Proposed order

P1.4 and P1.3 (small, safe) → P1.5 journey and role testing, fixing what it finds → inventory decision → P2 slices → production checks → Dental readiness report. Physio stays untouched.

Dental is **not** production ready today.

## 8. P1 fixes: entitlement and branch limit (5 Dec 2026, uncommitted)

Sections 1 to 7 above describe the product **before** these fixes. This section supersedes P1 items 2, 3 and 4. The owner confirmed the sidebar stays.

### Changes

| Change | Files |
|---|---|
| Branch limit checked and branch created under one clinic row lock | `app/Services/ResourceLimitService.php`, `app/Http/Controllers/Clinic/Admin/BranchController.php` |
| `clinic_entitled:patients` on front desk, queue, desk runs, consultations, prescriptions, orders (incl. consultation order creation), visits; `clinic_entitled:billing` on billing; matching sidebar rules | `routes/web.php`, `app/Support/ClinicNavigation.php` |
| `clinic_entitled:whatsapp` on WhatsApp save and own-number request (the page stays open and says it is not in the plan) | `routes/web.php` |
| Shared search API (`/api/search`) hides patients and bills the plan does not include, and everything once access has ended | `app/Shared/Search/Repositories/SearchRepository.php` |
| A clinic that must have a subscription and has none is refused | `app/Services/Provisioning/EntitlementResolver.php`, `app/Http/Middleware/EnforceSubscriptionWindow.php`, `config/security.php`, `.env.example` |
| Production check fails until the cutoff date is set | `app/Console/Commands/SecurityProductionCheck.php` |
| Backfill keeps WhatsApp, and no longer links an ended subscription | `app/Console/Commands/BackfillLegacySubscriptions.php` |

Database changes: none (no migration, no data change).

New tests: `Clinic/Admin/BranchLimitTest.php`, `Clinic/Security/ModuleEntitlementTest.php`, `Clinic/Security/RequiredSubscriptionTest.php`, `tests/Concurrency/BranchRaceTest.php`. Updated: `Clinic/Security/SecurityControlsTest.php` (production check setup).

### Modules the plan does not sell separately

Reports, payroll, expenses, leave, administration and support have no plan feature. They are open to every plan, closed once the subscription ends (tested), and limited by role permissions. Selling any of them separately is an owner decision.

### Clinics without a subscription

**The gap is closed only after `CLINIC_SUBSCRIPTION_REQUIRED_FROM` is set. It is empty by default.**

A clinic is refused only if it has no subscription, its account has none, and it was created on or after that date. Rollout:

1. Deploy with the value empty.
2. Run `php artisan subscriptions:backfill-legacy` (dry run) on live data and review every row, especially SKIPPED and "would link".
3. Run it with `--apply`.
4. Set the date to the go-live day.

Legacy data inspected: code and the local database only. The local database is empty; production data has not been seen.

### Evidence

| Check | Result |
|---|---|
| Full suite (`pest`, SQLite) | 5202 passed, 0 failed, 9 skipped, 711 s |
| First full-suite attempt | Crashed: out of memory (512 MB) while exporting a value, no totals. Rerun with 3 GB passed. Which test triggered the export is unknown |
| Skipped | 7 in `MasterAdminRouteProtectionTest`, 1 wildcard search test, 1 ClamAV test (no daemon) |
| MySQL branch race (`BranchRaceTest`) | 2 passed: 2 requests for 1 place, 4 requests for 2 places; limit never exceeded |
| MySQL `FinancialRaceTest` / guard tests | **6 failed**, 7 passed. The isolated test database is 56 migrations behind (`patient_billing_payments.status` missing). Migrating it fails: creating triggers needs a MySQL privilege the restricted account lacks |
| Browser | Plan without billing: sidebar hides Billing, `/clinic/billing` shows 403. Branch page at limit: button disabled, direct POST created nothing. New clinic without subscription with a cutoff set: 402 page |

The full suite ran against the working tree, which also holds uncommitted Company Portal work from outside this task.

### Remaining risks

1. The cutoff date and the backfill are deployment steps; until then old behaviour remains.
2. A second clinic added to a paying account (Company Portal) gets no subscription of its own and is still unrestricted, even if the account's subscription has ended. Fixing it needs a Company Portal change.
3. A backfilled legacy clinic gets no plan: seat and branch limits are at least its current size, until sales assigns a plan.
4. The 402 page is headed "Your access has ended" even when no subscription ever existed; the line below explains.
5. A Physio or fallback plan without WhatsApp can no longer save WhatsApp settings (sending was already refused).
6. MySQL financial race tests need the test database brought up to date by a MySQL administrator.
7. The "New branch" button label wraps onto two lines at 1440 px.
8. Not yet done: 18-step patient journey, role walk-throughs, cancel/refund/duplicate/two-doctor/two-branch scenarios.

## 9. Dental patient journey and role verification (6 Dec 2026, uncommitted)

**Verdict: NOT READY** (reasons in 9.9).

Environment: a throwaway SQLite database served on port 8011, QA data only, one login and session per role. The local `oralcares_saas` database was not used. No SMS or WhatsApp provider was configured, so nothing was sent. Browser checks used the built-in browser; role, API and scenario checks were HTTP requests against the same server, with database rows read back.

### 9.1 The 18-step journey

| # | Step | Expected | Actual (browser and database) | Result |
|---|---|---|---|---|
| 1 | New patient arrives | New Case opens from the front desk | New Case opened | Pass |
| 2 | Reception registers | One patient with a number | Meera Joshi, OC-00000002, one row | Pass |
| 3 | Assigned to doctor and floor | Doctor and floor recorded | First run: doctor recorded, no floor could be set (F1). Rechecked after the change in 9.7: floor stored on the queue entry and shown on desk, doctor queue and consultation header. Patient header says "Assigned doctor: Unassigned" (that is the patient-level field) | Pass (recheck) |
| 4 | Correct queue | Waiting in that doctor's queue | Queue #01, queue row `waiting` | Pass |
| 5 | Doctor calls | Patient called | "Start consultation" set `called_at` and `started_at` together. A separate Call click was not exercised | Pass with note |
| 6 | Opens history | History visible | Shown | Pass |
| 7 | Clinical notes | Saved to the encounter | ENC-2627-000002, examination saved, signed | Pass |
| 8 | Dental chart | Finding recorded and updated | Tooth 36 caries, "filled" after treatment | Pass |
| 9 | Treatment plan | Plan recorded | Single-visit plan completed automatically. A multi-visit plan was not run | Pass with note |
| 10 | Prescription | Saved | RX-2627-000001, 2 items | Pass |
| 11 | Proceeds to billing | Visit appears as ready to bill | "1 signed consultation is ready to bill" | Pass |
| 12 | Correct invoice | Matches treatment | INV-2627-00001, 1,800 | Pass |
| 13 | Full or part payment | One payment | 1,000 cash; a double click made one payment | Pass |
| 14 | Receipt | Correct figures | RCT-2627-00001: total 1,800, paid 1,000, due 800 | Pass |
| 15 | Outstanding | 800 | 800 | Pass |
| 16 | Follow-up | Booked | Appointment 12 Dec 09:00; recall due 6 Jun 2027 | Pass |
| 17 | History updated | Visit on timeline | Shown | Pass |
| 18 | Reports reflect it | Money and doctor correct | Money correct; Doctor column was blank (D1, fixed) | Pass after fix |

**Repeat Case** (browser, reception): search by name, check in, double click on confirm. One visit added to the same case, queue #02, no new patient. A second check-in while she waits is refused (422, "already in today's queue").

### 9.2 Roles

| Area | Owner | Dentist | Reception | Billing |
|---|---|---|---|---|
| Home | Command Center | Consultations | Front desk | Billing |
| Front desk, queue, new patient | 200 | 403 | 200 | 403 |
| Appointments | 200 | 200 | 200 | 403 |
| Patient list and record | 200 | 200 | 200 | 200 |
| Consultations | 200 | 200 | 403 | 403 |
| Visits, follow-ups | 200 | 200 | 200 | 403 |
| Billing list | 200 | 403 | 200 | 200 |
| Billing summary | 200 | 403 | 403 | 403 |
| Checkout, bill print | 200 | 200 | 200 | 200 |
| Reports | 200 | 200 (own) | 403 | 403 |
| Payroll, expenses, WhatsApp, admin | 200 | 403 | 403 | 403 |
| Repeat Case check-in | allowed | 403 | allowed | 403 |
| Refunds, admin writes | allowed | 403 | 403 | 403 |
| Appointment write | allowed | 403 | allowed | 403 |
| Dental chart write | allowed | allowed | 403 | 403 |

Sidebars matched: Reception has no Reports; Dentist has "My reports" and no Billing; Billing has Patients, Billing, Notifications, Support. Global search finds patients for all four. Direct URLs and POSTs were tested, not only the sidebar. Billing and dentist posting a valid new-patient body got 403 and nothing was written.

### 9.3 Scenarios

| Scenario | Result |
|---|---|
| Same appointment slot twice | Refused, next free slot offered. Pass |
| Appointment cancellation | Cancelled, reminder cancelled, second cancel refused, slot rebooked. Pass |
| Payment reversal | There is no "void payment"; a refund is the reversal. Bill void refused while money is held; after full refund, billing requested and owner approved the void. Pass |
| Partial and full refund | See 9.4. Pass |
| Duplicate patient | Match shown; re-register 409; double submit made one patient. Same family phone: 409, then 422 without a reason, then registered with a reason (override recorded). Pass |
| Two doctors | Both booked 10:00; each workspace shows own work; the other doctor can read a signed note but not edit it. Pass |
| Seat limit | Third doctor and sixth user refused. Pass |
| Branch limit | Second branch refused at limit 1; allowed after a QA add-on. Pass |
| Branch isolation | East-only reception: Main patient, consultation, bill, print, checkout, payment and check-in all 403; Repeat Case search empty. Global search leaked name and phone (D3, fixed) |
| Staff at two branches | Fresh sign-in had no permissions (D6, fixed) |
| Expired subscription | Pages and writes 402, search empty. Pass |
| Clinic without subscription | 402, search empty (with the cutoff date set). Pass |
| Plan without billing | Billing page and payment 403, the rest works. Pass |

**Two-branch isolation and search privacy** (reception limited to East Branch; Ananya is a Main-only patient):

| Request | Result |
|---|---|
| Main patient record, consultation, bill, bill print, checkout, payment | 403 |
| Check in a Main patient | 403, no visit written |
| Repeat Case search for a Main patient | Empty |
| `/api/search` for a Main-only patient | Empty after the fix; before it, name and phone were returned |
| `/api/search` for a patient also billed at East | Found (correct: she has East activity) |
| Same searches with all-branch access | Both found |

### 9.4 Financial reconciliation (INV-2627-00001, ₹1,800)

| Stage | Billed | Collected | Refunded | Net | Outstanding |
|---|---|---|---|---|---|
| After first payment | 1,800 | 1,000 | 0 | 1,000 | 800 |
| Paid in full (300 + 500) | 1,800 | 1,800 | 0 | 1,800 | 0 |
| After ₹500 refund | | 1,800 | 500 | 1,300 | |
| After ₹1,300 refund | | 1,800 | 1,800 | 0 | |
| After bill void | 0 | 1,800 | 1,800 | 0 | 0 |

- Refused: ₹900 on ₹800 due, a desk-typed "online" payment, ₹1 after full payment, ₹1,400 over-refund, ₹1 after full refund, refund by billing staff.
- Repeated and simultaneous submits with one key made one payment or refund.
- Report, Billing page and Command Center agreed at 1,800 / 1,800 / 0 when paid, and at 0 billed after the void. The Collection report showed 0 / 1,800 / refunded 1,800 / net 0.
- The Patients report showed collected 1,800 with no refund (D2, fixed).
- Two payment requests at once were checked against the SQLite QA server only. See 9.9.

**Branch-wise check.** A second QA bill was raised at East Branch (₹700, ₹500 paid, ₹100 refunded), then the Patients report was read with each branch filter:

| Filter | Billed | Collected | Refunded | Still owed |
|---|---|---|---|---|
| Main Branch | 0 | 1,800 | 1,800 | 0 |
| East Branch | 0 | 0 | 0 | 0 |
| All branches | 700 | 2,300 | 1,900 | 200 |

Main holds none of East's money. East shows zero because this report lists patients by **visits** at the branch, and the seeded East bill has no visit. A bill raised at a branch without a visit there is therefore missing from that branch's Patients report (it is in All branches). Normal billing follows a visit, so this was not changed.

### 9.5 Responsive (1440, 1024, 768, 390, 360)

| Screen | 1440 | 1024 | 768 | 390 | 360 |
|---|---|---|---|---|---|
| Front desk, billing, checkout, appointments, queue | Pass | Pass | Pass | Pass | Pass |
| Patient 360 | Pass | Pass | Pass | Pass after D5 | Pass after D5 |
| Command Center, reports (owner) | Pass (note 1) | Pass (note 1) | Pass (note 1) | Pass | Pass |
| Dentist consultation | Pass | Pass after D7 | Pass | Pass | Pass (note 2) |
| New Case dialog | Used | Not run | Not run | Not run | Usable |

Note 1: a 4px invisible overflow in the Command Center refund figure. Note 2: footer text truncates. Not every role was checked at every width. D7 was re-measured at 1024 as dentist only.

### 9.6 Defects

| ID | Defect | Root cause | Fix | Test |
|---|---|---|---|---|
| D1 | Patients report Doctor column blank | Read only the patient-level doctor | Latest visit's doctor in the period | `ClinicReportsTest` |
| D2 | Patients report omitted refunds | Refunds not queried | "Refunded" card and column | `ClinicReportsTest` |
| D3 | Global search showed other branches' patients and bills | Search index has no branch | Filter by the member's branches | `GlobalSearchIsolationTest` |
| D4 | Patients report counted other branches' money | Branch filter not applied to bills and payments | Filter applied | `ClinicReportsTest` |
| D5 | Patient 360 header buttons overlapped on phones | Buttons forced to shrink | Let them wrap | Browser |
| D6 | Non-owner at two or more branches signed in with no permissions | No branch chosen, and roles are held per branch | Start at a branch they hold a role in, main first; the owner still starts on all branches | `RoleAwareDashboardTest` |
| D7 | Top bar overflowed 11px at 1024 with two branches | Branch button too wide | Narrower between 1024 and 1280 | Browser |
| D8 | A refund made with the Refund dialog's default, "As it was paid", was missing from the day's returned cash and left expected cash too high | The dialog sends neither a method nor a payment, so the refund was stored with no method; Day Closing groups refunds by method and dropped the empty one. Not a race: found by the MySQL tests, because their bill checks compare Day Closing with the refund rows | First fix (superseded in Phase 2): the method of the latest payment was assumed. **Phase 2 rule:** `PaymentService::recordRefund` uses the method chosen, else the named payment's, else the bill's one method when every successful payment used the same one; on a bill paid more than one way it refuses ("Choose how the money is returned") and stores nothing. The Refund dialog marks "Returned by" required then (`refund_method_required` in the bill payload). `DayClosing` counts a refund stored with no method by the bill's one method, or on its own line "Method not recorded" when the bill was paid several ways (never guessed, no data change). Its query is a sub-select, because the first form was refused by MySQL's `ONLY_FULL_GROUP_BY` | `DayClosingTest` (6 new or changed), `FinancialReconciliationTest`, MySQL `ClinicMoneyRaceTest` (each bill test ends with the books check that compares Day Closing with the rows) |

**Proof for D2, D3, D4, D6.** Each fix was removed on its own, its test run, and the file restored byte for byte.

| Fix | Test | Without fix | With fix | Live check |
|---|---|---|---|---|
| D2 refunds shown | "...shows what was refunded" | Fails | Passes | Report: Refunded 1,800 |
| D3 search by branch | "...limited to one branch..." | Fails | Passes | East-only search for a Main patient: empty |
| D4 money by branch | "...money for a patient seen at two branches" | Fails (6,000 instead of 1,000) | Passes | Main excludes East's bill (9.4) |
| D6 default branch | "...works at two branches..." | Fails (403) | Passes | Fresh login: front desk, Main Branch, 22 permissions |

Not fixed:

- **F1** Floor (journey step 3). Owner decided; implemented, see 9.7.
- A Doctor-role invitation without staff type "doctor" takes a doctor seat but cannot be booked.
- Checkout hides the bill button, with no explanation, for a login that has no staff record.
- `/` is still the Laravel welcome page.

### 9.7 Rooms and floors: optional (owner decision, implemented 6 Dec, uncommitted)

The first run found that no screen could record a floor (F1). The owner chose an optional floor on each room, then widened it: rooms and floors are both entirely optional.

| Setup | What the Admin does | What check-in, queue and consultation show |
|---|---|---|
| Rooms | Rooms & chairs: floor on a room; give the doctor the room; rooms switched on in Settings | Room and floor, taken from the booked room, else the doctor's room |
| Floors only | Rooms & chairs, "Where doctors sit": a floor per doctor per branch | Floor, no room |
| Neither | Nothing | Nothing: no empty fields or placeholders |

**Migration** `2026_12_06_014547_add_optional_floors_to_rooms_and_doctors`: additive only. Nullable `clinic_rooms.floor`; new table `clinic_employee_floors` (doctor, branch, floor; one per doctor per branch). It is separate from `clinic_employee_branches` because a row there would limit where a doctor works. No existing row is changed; `down()` drops both. Run on the QA copy and in the test databases only; **it must be run at deploy, before the new code serves requests**.

**Rules**

- One resolver, `QueueRoutingService`. The floor is stored in `clinic_queue_items.current_floor` when the entry is created and again when its doctor or appointment changes. Reception is never asked.
- The stored floor is a snapshot: changing the configuration later does not rewrite today's entries.
- A room's floor wins over the doctor's. A booked room that is not the doctor's own never borrows the doctor's floor.
- Rooms and their floors apply only while rooms are switched on (off by default). A doctor's own floor applies either way.
- Offered to clinics with the Dental specialty, or none set. In a Dental plus Physiotherapy clinic, the shared queue views can show a floor on a physiotherapy visit; Physio screens were not changed.
- Server-checked: the doctor, branch and room must belong to this clinic, and the room to that branch. Setting places needs `branch.manage`.
- Dental onboarding no longer requires a chair; other templates are unchanged.

**Evidence: automated** (`tests/Feature/Clinic/Reception/FloorPlacementTest.php`, 11 tests, 151 assertions, all passing): the three setups across check-in, front desk, doctor queue and consultation header; room without floor and rooms switched off; appointment with a room; doctor change; another branch's room and floor ignored; cross-clinic and cross-branch requests refused; Admin save and clear; Physio-only clinic offered nothing; onboarding optional.

**Evidence: browser** (QA copy, Chromium)

| Check | Result |
|---|---|
| Neither | No floor or room on existing queue entry or Rooms page list |
| Floors only: Admin set floor 2, desk checked a patient in | Result "room none, floor 2"; "Floor 2" on front desk row and dentist panel, doctor's Up next, consultation header |
| Rooms: Admin added Chair 1 on floor 3, gave it to the doctor (own floor still 2), rooms on | Check-in result "Chair 1, floor 3" (read from the response, not viewed on the desk screen) |
| Rooms exist but switched off | Amber notice on the Rooms page |
| Rooms page at 375, 768 and 1366 | No horizontal scroll at 375 and 768; no console errors at 768 |

Found and fixed in the browser: the front desk queue line truncated the floor at 1366, so it now sits beside the patient's name.

**Limits**

- No patient-facing queue screen is routed in the product, so there is none to show a floor on.
- With rooms on, existing booking rules stop two doctors who share one room from being booked at the same time.
- The appointment detail shows a floor only through its room.

### 9.8 Test totals

**Phase 2 (6 Dec, final run, `php -d memory_limit=3G vendor/bin/pest`, 1,653 s): 5,492 passed, 2 failed, 9 skipped** (34,248 assertions). The first attempt died of PHP's 512 MB memory limit after about 2,900 tests, so it was rerun with 3 GB. Failures: (1) `OwnerCommandCenterDashboardTest` "collections by payment method add up", a test of the other area that refunded a bill paid two ways without naming a method, which the new rule refuses; the test now names cash and passes (15 passed, 418 assertions); (2) `ExampleTest`, which expects `/` to answer 200: another session changed `/` to redirect to the Company sign-in (`routes/web.php` line 173). Not touched. After these two, the Billing folder was run again: 102 passed (1,860 assertions). Phase 2 added `IdempotencyRecoveryTest` (5) and one read-back test (`FinancialReconciliationTest`, now 2 tests, 705 assertions), and `DayClosingTest` has 4 more tests.

Earlier (before Phase 2): 6 Dec 09:41 to 09:56, 900 s: **5,321 passed, 0 failed, 9 skipped** (32,730 assertions). The skipped tests are the same nine as before (7 `MasterAdminRouteProtectionTest`, 1 wildcard search that needs MySQL, 1 real ClamAV). Skipped tests are not passes. The count includes tests added by the other session.

That run began before `FinancialReconciliationTest` existed, so afterwards the Billing, Reports and `PatientBillingTest` files were run again: **124 passed** (2,221 assertions), including it.

Earlier full runs: 01:22, 5,236 passed; after the floor change (02:18), 5,310 passed.

One head-office search case in `GlobalSearchIsolationTest` failed once in a Clinic-only run during the floor work. It passed every time alone and in each full run. Cause not established.

### 9.9 MySQL financial concurrency and reconciliation

**Database.** MySQL 8.0.46, isolation REPEATABLE-READ, database `oralcares_concurrency_test` on 127.0.0.1:3307, restricted account `oralcares_ct`. The harness refuses any other database. Each worker is its own PHP process on its own connection, sending the real request through the HTTP kernel. No development or production database was touched and no migration was run on one.

**Results, Phase 2 (6 Dec, run alone on that database): `vendor/bin/pest -c phpunit.mysql.xml`, whole suite, 43 passed, 0 failed, 1,811 assertions, 472 s.** An earlier full run, made while the SQLite suite ran beside it, failed once (the "alive worker" test, below); it is explained there and passed 6 of 6 alone and in this final run. Of the 43, 22 are in `tests/Concurrency/ClinicMoneyRaceTest.php` (16 refund and payment races, the reconciliation, 3 crash and recovery tests, Patient 360 collection, Day Closing during a payment);

Earlier result (before Phase 2): 38 passed, 0 failed, 1,439 assertions, 386 s. Of these, 17 are new, in `tests/Concurrency/ClinicMoneyRaceTest.php`; the rest are the earlier 21 (expense, collection, adjustment, branch, isolation guard and Company bill-payment races).

| Scope | New MySQL tests | Checked |
|---|---|---|
| Refunds | Two refunds that together exceed what was collected; two full refunds; two valid partial refunds; the same refund twice with one key; retry after a lost answer; key reused on another bill; refused refund frees its key; refunds on two bills (numbering); refund and collection at once | One wins when they exceed; both when they fit; refund numbers unique; bill status `refunded` once |
| Duplicate payments | Same form twice with one key; same Collect Payment request twice; retry after a lost answer (form and desk); worker died after claiming its key; two legitimate payments with their own keys; two keyed payments that exceed the due amount; payments on two bills (receipt numbers) | One payment and one receipt per key; separate keys never blocked; a refused payment frees its key |
| Reconciliation | The money story of 9.13, one worker request per step | Every surface agrees after every step |

**How the overlap is proven, not assumed.** The parent holds the bill's row lock and waits until the server shows each worker blocked on it inside its own transaction, then releases. No sleeps. For a repeated key, the second request is turned away before the lock, so only one worker can reach it: the test says so (`expectBlocked: 1`) and waits until the second has already answered while the first still holds its transaction open. Without the row lock in `PaymentService::lock`, two of the tests fail (the workers never block), so the tests do detect a missing lock. Every test ends by checking the books agree (`moneyBooksAgree`): bill figures equal the sums of its payments and refunds; refund at most paid; outstanding equals final less adjusted less paid; no receipt or refund number reused; one audit and one timeline entry per refund and per payment; and Day Closing equals the rows.

**Race conditions found: none.** Row locks, the idempotency claim, integer-paise arithmetic and unique numbers held in every case. One real defect was found by these tests, but it is not a race (D8, 9.6).

**Orphaned idempotency claims (Phase 2, replaces the earlier "answered still-being-saved for ever").** A money request claims its key, then does its work and saves its result in one transaction. A crash in between leaves a claim with no result, and since the work and result commit together, nothing was committed under it. Now: the same user's retry of the same action takes the claim over once it has been silent 300 s (`IntakeSubmissions::STALE_AFTER_SECONDS`), by a compare-and-swap on the claim's own timestamp; the row is never deleted; a warning with clinic and action (no amount or patient) is logged. Fresh claims, other users, other actions and non-money requests (registration, check-in) are refused as before. If the first process was in fact alive, its result save no longer matches, so it is rolled back whole and answered "still being saved" (the retry's work stands). Tested on MySQL with real killed workers (payment and refund) and a live "dead" worker, and on SQLite (5 tests). **The "alive worker" test is meaningful:** with the rollback on a lost claim removed, it fails (two payments instead of one). It failed once in a full run made beside the SQLite suite: the rolled-back request had already flashed "Payment received" and showed it beside its error. No second payment existed; the flash is now cleared on a lost claim.

**Limits:** 300 s is a policy, not measured against production request times; a non-money request that dies after claiming is still refused for ever by design; a rolled-back worker's auto-increment id is not reused (receipt numbers are).


**Verdict on Clinic refund and same-key payment concurrency: verified on MySQL for the paths listed above**, with the limits in 9.10. This does not change the release verdict (9.12).

**Earlier history.** At about 01:11 the test database had 57 pending migrations; they were applied between 01:11 and 01:37 by someone with administrator rights (audit triggers show `definer = root@localhost`, 01:22:44); not by this QA, and the owner should confirm who. At 01:27 a run gave 9 failures because another session ran `PaymentRaceTest` against the same database at once. Never run two at once.

**If the database is rebuilt.** Binary logging is ON and `log_bin_trust_function_creators` is OFF, so `oralcares_ct` cannot create triggers (error 1419) for `2026_11_01_000004_create_patient_clinical_access_audits_table`. An administrator can run these; the setting is server-wide, not persisted, and must be turned off again:

```powershell
mysql -h 127.0.0.1 -P 3307 -u root -p -e "SET GLOBAL log_bin_trust_function_creators = 1;"
```

```powershell
php tests/Concurrency/prepare.php --continue
```

```powershell
mysql -h 127.0.0.1 -P 3307 -u root -p -e "SET GLOBAL log_bin_trust_function_creators = 0;"
```

**Not run on MySQL:** the floor migration (SQLite only).

### 9.10 Remaining production risks

1. Money paths without a passing race test: Dental package sales (the session package service is Physio's; two sales at once deadlocked on MySQL, see 9.14 F3); the front-desk "Collect Payment" is covered, desk checkout (`checkout:`) and instalment plans are not; Company-side money (another session's tests).
2. Live WhatsApp and SMS delivery never exercised; the account setup link depends on it.
3. Production configuration, backup and restore unverified.
4. The subscription cutoff date (`CLINIC_SUBSCRIPTION_REQUIRED_FROM`) and the legacy backfill are deployment steps; until then old behaviour remains.
5. Everything here is uncommitted, in a checkout shared with Company Portal work.
6. The risks in section 8 still apply.
7. Not run: multi-visit treatment plan, a separate "Call" click, Physio (out of scope).
8. Many tests write files into `storage/app/public` rather than a fake disk. Test hygiene, outside this scope.
9. Refunds are against the bill, not a payment: the Refund dialog does not link a payment, so a refund is never capped at one payment's amount, only at what the bill kept. Since Phase 2, "As it was paid" works only on a bill paid one way; on a bill paid several ways the desk must choose, and nothing is assumed. The cap is the bill's, so a refund by a method that took less in than is returned is allowed (cash drawer can go below what cash took in; Day Closing shows it).
10. Refunds stored before D8 with no method: Day Closing counts them by the bill's one method, or on a "Method not recorded" line. The printed bill, the Patient 360 lists and the CSV export do not show a refund's method at all (read back in 9.14).
11. A refund does not give the amount back to the bill's outstanding balance (by design; a paid-then-refunded bill shows balance 0).

### 9.11 Working tree and QA cleanup

- Nothing is staged or committed.
- **Clinic Portal and shared platform changes (this programme):** `ResolveClinicContext`, `EnforceSubscriptionWindow`, `Clinic/Admin/BranchController`, `ClinicReports`, `SearchRepository`, `ResourceLimitService`, `EntitlementResolver`, `ClinicNavigation`, `config/security.php`, `.env.example`, `SecurityProductionCheck`, `BackfillLegacySubscriptions`, `BranchSwitcher.tsx`, `PatientHeaderCard.tsx`, `routes/web.php` (entitlement middleware only), tests `BranchLimitTest`, `ModuleEntitlementTest`, `RequiredSubscriptionTest`, `SecurityControlsTest`, `GlobalSearchIsolationTest`, `ClinicReportsTest`, `RoleAwareDashboardTest`, `tests/Concurrency/BranchRaceTest.php`, and this report.
- **Not part of it (another session):** all `Company` controllers, middleware, pages and tests; finance, CRM, role and provisioning services and models; `FinanceAttributePayments`; the `2026_12_06` payments migration; `PaymentRaceTest` and, apart from the `expectBlocked` argument, `Concurrency/Support/Race.php` (stage that file by hunk); the other `docs/audit` files; `resources/js/lib/*`.
- **Mixed file:** `routes/web.php` also holds the other session's `payments.void` route. It must be staged by hunk.
- **Money work (9.9, 9.13):** `PaymentService` and `Billing/DayClosing` (D8); tests `Concurrency/ClinicMoneyRaceTest` (new), `Concurrency/Support/Race.php` (one optional argument, `expectBlocked`; this file also holds the other session's change), `Feature/Clinic/Billing/FinancialReconciliationTest` (new), `Feature/Clinic/Billing/DayClosingTest` (two tests added), `Support/BillingReconciliation` (new).
- **Floor change (9.7):** the migration; `QueueRoutingService`, `ClinicQueueItem`, `ClinicRoom`, `DoctorRoster`, `QueueBoard`, `FrontDesk`, `IntakeOutcome`, `AppointmentPresenter`, `DoctorToday`, `ConsultationController`, `Clinic/Admin/RoomController`, `ClinicalResourcesSection`; `routes/web.php` (the `rooms.placement` route); `visuals.ts`, the FrontDesk components, intake `types.ts` and `FinalConfirmationView.tsx`, `Today/Index.tsx`, `Consultations/Dental.tsx` and `Workspace.tsx`, Appointments `types.ts` and `DetailDialog.tsx`, `Onboarding/components/ClinicSteps.tsx`, `Admin/Rooms.tsx`; tests `FloorPlacementTest`, `FrontDeskTest`, `DoctorTodayTest`, `StaffQueryScaleTest`.
- `screenshots/` dates from 31 Oct and predates this work.
- **Cleanup:** QA servers stopped; `.claude/launch.json` matches the last commit; no user file or user data was deleted. The local `oralcares_saas` database holds 1 user, no clinics, patients or bills, and no QA accounts (read-only query). QA left behind: its SQLite file in the session scratch folder, a few QA lines in `storage/logs/laravel.log`, cache and session files, and a rebuilt `public/build`. A database backup dated 6 Dec 01:12 in `storage/app/private/db-backups` was not made by any step of this QA; it was left alone.

### 9.12 Verdict (Phase 2, 6 Dec)

**Dental overall: NOT READY.** Four separate verdicts; passing tests do not decide the release.

| Area | Verdict | Basis |
|---|---|---|
| Functional correctness | **Conditionally correct** for the journeys, roles and screens tested (9.1 to 9.7). Not proven for live messaging, and one Physio-owned path misbehaves (F3) | Full SQLite suite 5,492 passed; the 2 failures are one stale test (fixed) and one belonging to another session's `/` change |
| Financial correctness | **Correct in everything tested** on SQLite and MySQL: payments, refunds, duplicates, recovery, Patient 360, print, receipt, export, bills list, summary, collection report, Day Closing. **Not yet released**: F1 and F2 below, and untested paths (desk checkout, instalments, package sales) | 9.9, 9.13, 9.14 |
| Operational readiness | **Not ready** | Live WhatsApp/SMS never exercised; production configuration, backup and restore unverified; the 300 s claim policy unmeasured; deadlock on concurrent package sales returns an error page |
| Deployment readiness | **Not ready** | Floor migration not run on MySQL; migration order, subscription cutoff and backfill are manual steps; everything is uncommitted in a checkout shared with Company work |

### 9.13 Financial reconciliation (6 Dec, Phase 2 story)

Two bills (₹1,000 and ₹600), worked out by hand, read back after **every step** from five places: the raw rows, the bills list totals, the Billing summary, the collection report, and Day Closing (totals and by method), plus the main bill's own figures and status. The same 14-step story runs on SQLite (`FinancialReconciliationTest`) and on MySQL (each step a real request in its own worker, `ClinicMoneyRaceTest`).

| Step | Collected | Refunded | Outstanding | Main bill |
|---|---|---|---|---|
| Two bills raised | 0 | 0 | 1,600 | pending, owes 1,000 |
| Part payment ₹400 cash | 400 | 0 | 1,200 | owes 600 |
| Part payment ₹300 UPI | 700 | 0 | 900 | owes 300 |
| First payment sent again (same key) | 700 | 0 | 900 | unchanged |
| Refund ₹100 naming no method, bill paid two ways | refused | | | unchanged |
| Refund ₹100, UPI chosen | 700 | 100 | 900 | owes 300 |
| The same refund sent again | 700 | 100 | 900 | unchanged |
| Refund ₹50, cash chosen | 700 | 150 | 900 | owes 300 |
| Balance ₹300, cash | 1,000 | 150 | 600 | paid, owes 0 |
| Refund ₹851 (more than the ₹850 kept) | refused | | | unchanged |
| Full refund ₹850, cash | 1,000 | 1,000 | 600 | refunded |
| Other bill: ₹300 UPI, then ₹300 UPI | 1,600 | 1,000 | 0 | unchanged |
| Other bill, refund ₹60 naming no method (paid one way) | 1,600 | 1,060 | 0 | unchanged |

End state by method: cash collected 700, returned 900; UPI collected 900, returned 160. Five receipts, four refunds, every number distinct, no refund without a method. No surface showed anything twice or missed it, at any step.

### 9.14 Phase 2: refund method, recovery, read-back, remaining concurrency

**A. Refund method.** Done (D8, 9.6). Tests: `DayClosingTest` (single-way default; two-way refused; method or payment named; route needs a method only when paid two ways; legacy null-method refund by one method or on its own line), reconciliation stories.

**B. Idempotency recovery.** Done (9.9). Tests: MySQL 3 (payment killed, refund killed, live "dead" worker), SQLite `IdempotencyRecoveryTest` 5 (stale same-user claim recovered once with the same claim row; fresh claim refused; other user or action refused and kept; non-money claim never repeated; claim changed under its owner rolls the work back).

**C. Read-back** (compared with rows in `FinancialReconciliationTest`, second test):

| Surface | Result |
|---|---|
| Bills list, Billing summary, collection report, Day Closing | Agree after every step (9.13) |
| Patient 360 billing section | summary 1,000 / 700 / 100 / 300 equals the rows; payment and refund lists equal the rows' numbers and amounts |
| Patient 360 bill detail | a bill's "paid" is **net of refunds** (600) while the section's summary shows paid 700 and refunded 100 apart. Both are true to the rows; it is a labelling difference, left as is |
| Printed bill and 80 mm receipts | carry the refund number and the bill's figures; every receipt number and amount equals its payment row |
| CSV export (collection by day and method) | rows equal the screen's payment-method rows (cash 400, UPI 300). **F1** |
| Command Center | no refund card exists in the Clinic portal; nothing to read |

**F1 (open, minor).** The collection export lists collected by method only: no refunds, no net, and no per-day rows although it is described as "by day". On screen the summary cards carry those figures; the file does not. A finance reader of the CSV alone sees gross collections.
**F2 (open, minor).** Day Closing's "payments after closing" flag compares whole seconds (`created_at > closed_at`). A payment that commits in the same second as the closing is not flagged, although the closing's figures exclude it (seen on MySQL). The day's own figures and the books are right.
**Printed bill and refund lists do not show the refund's method;** the Day Closing is the only place that does.
**Latent:** payment `status` is always "successful" (one writer), so the collection report's missing status filter cannot over-count today.

**D. MySQL concurrency, remaining.**

| Path | Result |
|---|---|
| Patient 360 collection (its own pay link, two keyed payments at once exceeding the due) | one taken (201), one refused (422); the section and bill detail read back the rows; books agree |
| Day Closing while a payment is saving (closing committed while payment waits on the bill) | closing expected 300 and difference 0; the day then shows 500; F2 noted |
| Dental/treatment package sales (**F3**) | **not verified.** Two sales at once on MySQL hit a deadlock (error 1213) at the `physio.package.created` audit insert in `SessionPackages::sell` (a Physio service, not modified): one request got a 500 and rolled back whole, leaving no half sale; its key is freed. The test was removed rather than left flaky. The service should take its locks in one order or retry on deadlock; this needs the Physio owner's decision |

**E. Unresolved release blockers**

1. Live WhatsApp and SMS delivery, and the account setup link that depends on it.
2. Production configuration, backup and restore.
3. Floor migration on MySQL; deployment order, subscription cutoff date and legacy backfill.
4. F3: concurrent package sales deadlock (Physio service).
5. F1, F2 (minor); desk checkout and instalment plans have no race test; the 300 s claim policy needs a production figure.
6. `ExampleTest` fails because of the other session's `/` redirect; Company money tests are theirs.
7. Everything uncommitted in a shared checkout; stage by hunk (`routes/web.php`, `Concurrency/Support/Race.php` hold the other session's changes).
8. The refund dialog change (`BillDetailDialog.tsx`) was built (`npm run build`) and type-checked, but **not clicked through in a browser** this phase.

**Files, Phase 2:** `PaymentService`, `Billing/DayClosing`, `Patient360Sections` (one field), `IntakeSubmissions`, `IdempotencyClaimLost` (new), `BillDetailDialog.tsx`; tests `IdempotencyRecoveryTest` (new), `FinancialReconciliationTest`, `DayClosingTest`, `OwnerCommandCenterDashboardTest` (one line), `ClinicMoneyRaceTest`, `Support/BillingReconciliation`, `Concurrency/worker.php`, `Concurrency/Support/Race.php` (staged-race arguments; shared file). No migration, no data change, nothing staged or committed.

## 10. Complete product audit — Phase 3 start (6 Dec 2026, uncommitted)

Status: **inventory and responsive sweep done for the owner role; module completion, nav rebuild and the full role/browser QA are NOT done.** Verdicts below are provisional.

### 10.1 Inventory method and counts
- 353 registered `/clinic/*` routes (`php artisan route:list --path=clinic`). 326 sit behind `clinic_portal`, `clinic_context`, `onboarding_completed`, `subscription_window`; 158 add `clinic_entitled:patients`, 14 `clinic_entitled:billing`, 8 `clinic_entitled:appointments`; permission middleware is on the rest.
- 31 clinic routes carry no permission middleware and rely on the controller: Roles (primary owner only, 403 otherwise), Approvals (scoped to clinic and requester unless owner), Branch switch (membership, owner for "all branches"), Reports (403 when no report is available to the user), Leave (request/approve permissions, `canSee`), Support, Search, Notifications, Dashboard, Onboarding, Owner mode. Reports, Leave, Payroll, Expenses and WhatsApp plan entitlements are still unreviewed (from section 9).
- 179 page/component files under `resources/js/pages/ClinicPortal`; navigation is one registry (`ClinicNavigation::DOMAINS`, 17 entries, three sections), gated by `ClinicAccess`, with availability from `ClinicFrontend::AVAILABLE`.
- Earlier role matrix (owner, dentist, reception, billing; GET and empty-body writes) is in the section 9 notes; no new role evidence was gathered in this phase.

### 10.2 Responsive sweep (owner, isolated QA copy, hidden-frame loader)
35 screens (dashboard, appointments, patients list/create/360, reception, billing x3, reports, visits, follow-ups, notifications, support, approvals, consultations list/workspace, investigations, WhatsApp, expenses, leave, payroll, staff list/create, roles, branches, rooms, departments, services, settings x3, consents, document checklist) loaded at 1440, 1024, 768, 390 and 360 px. Measured: page-level horizontal overflow and elements clipped outside the viewport. **Result: none at any width.** (`/clinic/reception/list` returned 404 because I guessed that URL; not a product finding.) Limits: this proves no page-level overflow, not that layouts are good. No screenshots were reviewed per screen, no console or network capture, only the owner role.

### 10.3 Missing or unreachable Dental modules (evidence: no clinic routes or pages)
| Area | Evidence | State |
|---|---|---|
| Inventory / stock | `Inventory*`, `Stock*` models and a `LowStockDetected` event; 0 clinic routes, 0 pages; capability `inventory` exists | MISSING (promised by plan) |
| X-ray records | `XrayRecord`, `XrayAttachment` models and events; no upload/view route or page | MISSING |
| Holidays and booking block | `CompanyHoliday` is Company-only; no clinic holiday route | MISSING |
| Attendance / shifts | `Shift` model; no clinic route; Company attendance is out of scope | MISSING |
| Audit log viewer | audit tables exist (`SecurityAuditLog`, `ClinicSettingAudit`, patient access audit); Patient 360 has an audit section only | PARTIAL |
| Doctor directory / profile | served by Staff (`admin.employees`); no separate Doctors page | NOT REQUIRED if Staff stays the one home |
| Queue TV display | none | MISSING (nice to have) |
| Lab orders | consultation and Patient 360 routes exist; no lab worklist page | PARTIAL |
| Recall / reminders | follow-ups page exists; recall rules not found | PARTIAL |
| Refund and outstanding reports | collection report only; CSV has no refunds (F1) | PARTIAL |
| Backup / data export status | none | MISSING (ops) |

### 10.4 Not yet done in this phase
Per-screen COMPLETE/PARTIAL classification with button-level testing; role-wise sidebar matrix and any nav change; screen rebuilds; the 20 end-to-end workflows by role; the three floor/room configurations in the browser; remaining entitlement review; full SQLite and MySQL runs for new work (no product code was changed in 10, so the section 9.14 results stand).

### 10.5 Provisional verdicts
Product completeness: NOT READY (inventory, X-ray, holidays, attendance absent). UI/UX: not judged beyond no-overflow. Functional: conditional (section 9). Financial: correct in tested paths, F1/F2 open. Security and tenancy: not re-verified here. Operational and deployment: NOT READY.

## 11. Completion phases 1–4 (6 Dec 2026, uncommitted; section 10 above is kept as the baseline)

Environment: isolated QA SQLite copy and the isolated MySQL concurrency database only. The new migrations were run there and nowhere else; dev and production are untouched and still need approval to migrate.

### 11.1 Phase 1: role-wise navigation and role QA
- Method: the sidebar (one registry, `ClinicNavigation`) was left as approved. For owner, Clinic Admin, dentist, reception and billing the visible menu and every direct URL were compared (server-side, then spot-checked in the browser). A hidden menu item is not treated as authorization: each direct URL was requested by each role and refused or served by the route's own permission.
- Result: menus and direct-URL answers agree for all five roles. Dentist: no Reception, Queue, Billing, clinic-wide Reports or Admin. Reception: Billing yes, Consultations 403. Billing: Patients and Billing only. Clinic Admin: no Roles page (primary owner only, by design). `/clinic/approvals` answers 200 to every role as the requester's own view while its menu entry stays "soon".
- Fixed: generic fallback icons for notes, order, leave, wallet, services and inventory (`navigation.ts`). An Investigations menu entry was tried and reverted because `DynamicNavigationDashboardTest` records that it is intentionally not in the menu.
- Browser: owner sweep of 35 screens at five widths (no horizontal overflow); dentist Today and consultation workspace; billing role's Billing page and Patient 360; dentist 403 on Billing. Reception and Clinic Admin were verified by HTTP and Pest, only lightly in the browser.
- Open: the rest of the role/screen cross-product is not button-by-button browser tested.

### 11.2 Phase 2: Dental inventory (required, built)
Built on the existing `Inventory*` family (clinic and branch scoped). The `Stock*` family is a dormant parallel set and was not used.
- Permissions `inventory.view`, `inventory.use`, `inventory.manage` (Clinic Admin all; Doctor view and use; Receptionist view; Billing none). Plan capability `inventory` gates the menu, every route and every action: a plan without it gets 403 whatever the role.
- Screen `/clinic/inventory` with Stock, History and Report tabs: items with on hand, minimum, status (out, low, ok, inactive), expiring within 60 days, expired quantity and stock value; receive a delivery (supplier, unit cost, invoice, batch, expiry); record use (first-expiry-first-out, expired batches skipped); correct a count (count, damaged, expired, lost, other with a note); full movement history with who, when, supplier, cost, invoice.
- Rules enforced on the server: no stock below zero (the old silent floor at zero is now a refusal), no receiving already-expired stock, one expiry per batch number, a batch must belong to the branch and item, requests carry an idempotency key so a double submit counts once, every write is audited.
- Migration `2026_12_07_000100_prepare_inventory_for_clinic_use`: SKU unique per clinic instead of globally, who/supplier/cost/invoice/reason columns on movements, and the role-template permission grants (reversible). Not run on dev or production.
- Tests: 15 Pest feature tests (102 assertions) and 5 MySQL race tests (two uses over stock, two fitting uses, same key twice, two receives into one batch, use against a correction): all pass; 570 related Clinic tests passed.
- Browser (owner): add item, refused expired receive with the reason shown in the dialog, receive 12 at a unit cost, refused over-use, use, damaged correction, History tab with batch, supplier, invoice and user; no overflow at 1440, 1024, 768, 390 (and 360 on Stock). Dentist and reception views checked by HTTP (use allowed, manage not, Billing 403).
- Optional or out of scope (not built, recorded): purchase-order lifecycle (a direct delivery receipt with supplier, cost and invoice stands in), inter-branch transfers in the UI, low-stock and expiry notifications (the events exist; alerts are on-page tiles and filters only), a supplier management page (suppliers are added when receiving).

### 11.3 Phase 3: X-ray records (required, built on the existing documents pipeline)
No second file system was created. X-rays are patient documents of type X-ray, which already have malware scanning, private disk storage, clinical-role policy, audit and removal governance.
- Added: plan capability `xray` on filing an X-ray (403 and the type is not offered without it); the teeth an image shows (FDI numbers validated 11 to 85) in the list and upload form; an in-page viewer (zoom, fit, download) that loads the image through the same authenticated, audited route, never a public link; X-ray rows are flagged in the documents payload.
- Business-rule note: before this, the X-ray type was offered to any clinic; it now needs the plan capability. A clinic with no subscription row has capabilities off, so it is also refused. One existing test was updated to give its clinic an X-ray plan.
- Security observed: files are on the private disk (the storage URL answers 403); reception and billing cannot open an X-ray (403); another clinic's user gets 403; opening is audited (`document.previewed`).
- Tests: `XrayRecordsTest` (4 tests) plus the updated section-links test; 381 Patient tests pass apart from the one noted below.
- Browser (owner): uploaded an image with teeth 16 and 46, saw it listed as X-ray / imaging with its teeth, opened the viewer, zoomed, checked at 390 wide (no overflow).
- Not built (recorded): `XrayRecord` and `XrayAttachment` models remain unused; a request-and-capture X-ray workflow (requested, scheduled, captured, reviewed) is not exposed; per-image annotation, DICOM and side-by-side comparison are out of scope.

### 11.4 Phase 4: clinic holidays and booking restrictions (required, built)
- New table `clinic_holidays` (name, date, repeats yearly, one branch or all). Migration `2026_12_06_234536_create_clinic_holidays_table`, run on the QA copy only.
- One resolver, `ClinicHolidays`, used by both the booking conflict check and the calendar's open/closed days, so booking, rescheduling, the series and the calendar agree. The older date list in appointment settings still works and is read alongside (it closes every branch).
- Decisions recorded, not silent: a yearly 29 February holiday falls on 28 February in a non-leap year; a yearly holiday starts in its first year; a holiday never cancels or moves an appointment already booked; walk-ins and check-in of an existing booking are not blocked on a holiday (a front desk can still receive an emergency). Adding a holiday over booked appointments says how many are affected so the desk can move them.
- Screen: Settings > Holidays (`/clinic/admin/settings/holidays`, `settings.manage`), added as a tab beside General, Patient form, Automation, Consents and WhatsApp (the approved sidebar is unchanged). Lists upcoming and past holidays with branch, yearly marker and booked count; add and remove dialogs; empty state; audit events `clinic.holiday_added` and `clinic.holiday_removed`.
- Tests: `ClinicHolidaysTest` (9 tests, 66 assertions): block and reopen, yearly, 29 February, branch-only, legacy list, the day before, booked appointments untouched and counted, permission and clinic isolation, validation and duplicates. Appointments, Admin, Tenancy, Security and Onboarding suites: 400 passed, 1 failed (see below).
- Browser (owner): empty state, added a yearly East Branch holiday through the dialog, saw it listed, removed it through the confirmation at 390 wide (no overflow).
- Not covered: a booking attempt through the calendar UI on a holiday (covered by Pest only); reception cannot reach the page (Pest).

### 11.5 Known defects and blockers
- `AppointmentManagementTest` "scheduling an appointment records operator" fails when the real clock is close to midnight (an existing test that books relative to the current time; unrelated to holidays).
- Inventory and X-ray migrations and the holiday migration have not been applied to the development database or production. Deployment must run them, then confirm each clinic's plan carries `inventory` and `xray`.
- F1 (CSV export lacks refunds, net and per-day rows), F2 (`after_closing` second-granular) and F3 (package-sale deadlock, Physio service, untouched) remain open from section 9.
- Nothing is staged or committed. `routes/web.php`, `ClinicNavigation.php`, `ClinicFrontend.php` and `ClinicPermission.php` hold other uncommitted work (including another session's), so commits must be made by hunk.

### 11.6 Verdicts (still NOT READY)
Product completeness: Dental's three missing modules now exist; attendance/shifts and a lab worklist remain absent. UI/UX: no overflow found anywhere checked; not every screen has had a design review. Functional: new modules pass their tests; end-to-end workflows by every role are not all browser-walked. Financial: unchanged from section 9 (F1, F2 open). Security and tenancy: new routes are permission, plan and clinic scoped and tested. Operational: backups, monitoring and notifications for low stock are not set up. Deployment: not ready until migrations are approved and the final suites are confirmed (section 11.7).
