# Dental Phase 1: final architecture and closure register

Date: 2026-12-15. **FINAL STATUS: DENTAL PHASE 1: OFFICIALLY CLOSED (owner approval, 15 December 2026). All packages 1 to 6 are built and verified; see "Official closure" at the end. The status sentence that follows is the historical position at the time this register was written.** Earlier status: A1 to A6 and the eight A7 decisions approved by the owner on 12-15 with the corrections below. Packages 1 to 6 have NOT started.** They wait for V1 to V5 to be closed (see section F) and for the owner's final confirmation of the corrected architecture. Review document: `phase-1-architecture-review-2026-12-15.md`. Builds on `branch-architecture-audit-2026-12-14.md` and `fee-settings-audit-2026-12-14.md`.

## A. Final architecture

### A1. One rule for single and multi branch (approved)
A clinic always has at least one branch. Every branch-aware value is: **branch value if set, else clinic value, else "not set"**. With one branch the owner edits the clinic value and never sees a branch column or selector.

### A2. Fees (approved, with the explicit-zero rule in A7.3)
- New immutable table `clinic_fee_versions`: clinic, branch (null = clinic), doctor (null = any), fee key, enabled, amount, effective from/to, created by.
- Fee keys: `registration`, `consultation_new`, `consultation_repeat`, `consultation_follow_up`, `consultation_emergency`.
- Order: doctor at branch → doctor → branch → clinic.
- No row = not set. Enabled with 0 = free. Disabled = not charged. Removing a branch row = inherit again.
- One `ClinicFees` service writes and resolves. The server classifies the visit; the desk shows the server's itemised quote.
- `patient_billing_items.fee_version_id` records which price a line used. Old bills are never recalculated.

### A3. Procedure and service prices (approved)
Unchanged storage (`catalog_price_versions`). Add "Use clinic price" (closes the branch row). A branch member sees their own branch's price on the card.

### A4. Payments (approved; V1 closed 12-15 with a UPI snapshot per bill and link, section F)
`UPI ID` and accepted methods: clinic default, branch override, stored with the branch settings. Bill QR and payment link use the **bill's** branch.

### A5. Identity on documents and messages (approved, subject to V2: result in section F)
Branch of the record (bill, appointment), never the selected or main branch. Legal name clinic-wide, GSTIN per branch. Appointment slip gets address and phone; messages get branch name, address and phone variables.

### A6. Who may change what (approved, corrected 12-15)

"All-branches Clinic Admin" means an explicitly authorised member: the All-Branch Access flag, plus the permission where the action happens. Only the Owner and such an admin change any fee.

| Action | Owner | Clinic Admin (all branches) | Admin limited to branches |
|---|---|---|---|
| Clinic fees, tax, discount limit, default UPI | yes | yes | no |
| Branch fee override (registration, consultation) | yes | yes | **no, not even their own branch** |
| Procedure and service price at their own branch (existing permission, unchanged) | yes | yes | own branch |
| Branch UPI and payment methods (step-up confirmation, masked audit) | yes | yes | **no** |
| Doctor's own fee | yes | yes | no |
| Service or treatment name, status, stages | yes | yes | no |
| Branch details, hours, holidays, rooms | yes | yes | own branch |

Doctor, Receptionist and Billing Staff change none of these.

### A7. Final decisions (owner, 2026-12-15)
1. *New* = first visit at this clinic; *Repeat* = old patient, new problem; *Follow-up* = same open case. Classification is server-side and clinic-wide across branches.
2. Registration fee: once per patient per clinic. Existing patients are never charged retroactively.
3. Order: doctor at branch, doctor, branch, clinic, not set. **Explicit zero rule:** a doctor fee of 0 today means free, so the backfill writes an explicit zero-fee row for every doctor whose stored fee is exactly 0. A doctor whose fee is empty (never set) gets no row and inherits. Empty and zero stay distinct everywhere.
4. Emergency fee replaces the normal consultation fee when configured; otherwise the normal fee applies.
5. Only the Owner and an explicitly authorised All-Branch Clinic Admin change clinic and branch fees. A Branch Admin cannot change even their own branch's fee.
6. Branch UPI and payment-method changes: Owner and authorised All-Branch Clinic Admin only, with step-up confirmation and a masked audit entry.
7. Free follow-up window: empty by default; when set, counted from the last paid consultation of the same case; clinic-wide setting.
8. Saved registration fees are copied as disabled. Only the Owner confirms activation and chooses the effective start date.

Boundaries: the Dental fee switch may be turned on for Dental clinics first. The Physio fee switch defaults OFF and existing Physio behaviour stays unchanged. Physio package commercial pricing is unchanged.

## B. Open issue register

| # | Issue | Status |
|---|---|---|
| 1 | Bill line price changed without permission | Fixed 12-14 |
| 2 | Branch admin changes clinic money settings | Fixed 12-14 |
| 3 | Catalogue price set for another branch | Fixed 12-14 |
| 4 | Branch admin changes a doctor's consultation fee | Fixed 12-15 |
| 5 | Branch admin renames or switches off shared services | Fixed 12-15 |
| 6 | Treatment checkout ignores the discount limit | Fixed 12-15 |
| 7 | Doctor fee change audited without amounts | Fixed 12-15 |
| 8 | Registration fee saved but never charged | Package 1 |
| 9 | New, repeat, follow-up, emergency charge the same | Package 1 |
| 10 | Repeat Case does not send the visit type | Package 1 |
| 11 | Double consultation line (catalogue service) | **Reproduced 12-15** (V4): the doctor's fee line and a recorded "Dental consultation" service are both offered at checkout. Fix in Package 1 |
| 12 | Branch price cannot go back to clinic price | Package 2 |
| 13 | Service card shows clinic price to a branch member | Package 2 |
| 14 | One UPI ID for all branches | Package 3 |
| 15 | Appointment slip and messages carry no branch address | Package 4 |
| 16 | Lists differ: selected branch or all the member's branches | Package 5, verify with two branches |
| 17 | Departments shared by all branches; no special opening hours; no branch code or email | **Reviewed 12-15:** special hours (`branches.special-hours`), branch email and manager, and a unique branch code (the branch `slug`, repeat refused) already exist in the Branches module and are covered by `ClinicBranchManagementTest` (22 tests). Departments stay clinic-wide with staff membership: no approved decision asks for per-branch departments, so none was invented. Listed as a limitation. |
| 18 | New branch dialog, hours, holiday and queue saves not re-checked in a browser | Package 6 |
| 19 | Long names truncate at 1024/390/360; wide logo squashed in the sidebar | Package 6 |
| 20 | New Case form long, PIN marked required; small tap targets; native confirm popups; Attendance bare 403 | Package 6 |
| 21 | Dentist visit screen is one long page | Package 6, design shown first |
| 22 | A test fails when run late at night (books "now + 2 days") | Fixed 12-15: the test runs on a fixed clinic morning |
| 23 | Physio session package: the seller types any price, including ₹0 (no bill raised); `price.override` and the discount limit do not apply; the audit entry omitted the price | **Option A approved and done 12-15 (audit only).** `package.sold` now records price, bill raised, bill id, seller, branch, treatment, sessions, time and the entry point, for all four sale paths. Commercial model, ₹0 behaviour and seller-entered price unchanged. No floor, reference price, template or new permission without separate approval |
| 24 | A branch admin can still create a new service, which appears in every branch without a price | Fixed 12-15 by item 29 (blocked: new service needs all-branch access) |
| 25 | A discount over the staff limit still showed the reduced total | Fixed 12-15: full amount payable until the owner decides; status on checkout, bill and receipt |
| 26 | A login with no staff record saw no bill button and no reason | Fixed 12-15: says why; creates nothing |
| 27 | The money permissions are shared with Physio | Decided by the user 12-15: keep the rules in both. Stock item and clinical-list changes also locked to all-branch access |
| 28 | A branch-limited admin could still add shared stock items, clinical-list entries and suppliers, and edit consent wording | Approved and fixed 12-15: stock items, suppliers (also a new name typed on a delivery), expense vendors, clinical lists and consent wording need all-branch access, in Dental and Physio; changes are on record |
| 29 | A branch-limited admin could still add a new shared service and expense categories | Approved and fixed 12-15: new service, edit, on/off, stock used, library import (also through the setup wizard) and new expense category need all-branch access, in Dental and Physio. No screen or route exists to rename or remove an expense category |
| 30 | Recording an expense, or setting a repeating one, does not check the branch: a branch-limited login with expense permission can record it against another branch | **Approved and fixed 12-15.** Recording, repeating, pausing and resuming an expense now need the permission at that branch; a whole-clinic expense needs all-branch access. The repeating list shows only branches in reach. **Rule (owner decision 12-15):** a branch needs the All-Branch flag only for Whole Clinic, and always needs the expense permission at that branch; Whole Clinic needs the flag AND the permission at every branch. Same for approve and pay. Closed provisionally |
| 31 | The treatment package route (`POST /clinic/treatments/{id}/packages`) had no specialty gate, so a Dental treatment could be sold a package by an API call | Fixed 12-15 (found while testing item 23): only a treatment that runs sessions (physiotherapy) takes a package, as on the patient route and at treatment start. No screen used it |
| 32 | A UPI ID change redirects old unpaid payment links and reprinted bills to the new account (the public page and the print QR read the clinic's current UPI ID) | V1 finding 12-15. **Owner decision 12-15: snapshot the UPI on every bill and payment link** (design in section F, V1). Built in Package 3 |
| 33 | **New (owner, 12-15).** Branch-specific doctor filtering: the Koregaon Park desk lists Dr. Asha Mehta and Dr. Bala Iyer, who are not placed at that branch | Seen in V5 (reception desk data at branch 2 listed 3 doctors, 1 placed there). Rule to build: a branch's desk, booking and check-in lists show only doctors assigned to that branch. Package 5. Desktop and phone re-check after the fix |
| 34 | **New (owner, 12-15).** Active filter indicator: the Filters button on Billing, Expenses, Refunds and Summary does not show how many filters are applied, and there is no clear-all inside the button area | Seen in V5 on the phone (Billing, Filters button with no count; Patients already shows a count). Rule to build: count badge on the button, and a Clear all in the same state, one shared component. Package 5. Desktop and phone re-check after the fix |

Not yet audited, to be done inside Package 6: billing and admin logins end to end, onboarding screens, printed PDFs.

## C. Build packages (after V1 to V5 and the owner's final confirmation)

1. Fees: table, resolver, visit classification, desk quote, Fees page.
2. Branch Prices tab and "Use clinic price".
3. Branch UPI and payment methods.
4. Address on documents and messages.
5. Branch filtering with two branches; departments, special hours, code and email.
6. Cleanup, browser QA for every role at desktop, tablet and phone, full regression, historical-record check, handover report.

Each package ends with its own tests and browser check.

## D. Database

| Migration | State |
|---|---|
| `price.override` role permissions | Run on local dev 12-15 |
| Chair inside room | Written, not run |
| 7 other pending on dev (clinical notes, shifts, treatment plans, sittings, prescriptions, a Company support permission) | Not run; each needs its own approval, the Company one stays out |
| New for this plan: `clinic_fee_versions`, `fee_version_id`, branch code/email, special hours | To be written in their packages; additive only; not run without approval |

Stored doctor fees keep working unchanged. Nothing is backfilled into old bills. The fee backfill is: doctor fee above 0 becomes a fee row at that amount; doctor fee exactly 0 becomes an **explicit zero (free) row**; an empty fee gets no row and inherits. Saved registration fees are copied as disabled. None of the 8 pending migrations has been run; the Company support-permission one is not to be run.
## E. Item 23 (Physio package pricing): done as Option A

Approved: audit only. Every package sale now writes one `package.sold` entry with price, whether a bill was raised, the bill id, seller (staff and login), branch, treatment, session count, time and the entry point. There are four sale paths and all go through `SessionPackages::sell`, so one place records them: `patient_sale` (patient route), `treatment_sale` (treatment route), `treatment_start` (package chosen when starting a treatment) and `owner_template` (a package the owner defined for a Physio problem). Seller-entered price and the ₹0 / empty behaviour (no bill) are unchanged. Dental still sells nothing: the patient route and treatment start were already refused, and the treatment route was closed on 12-15 (item 31). Tests: `BillingPermissionSeparationTest` (all paths, priced and unpriced, Dental refused), `ConsultationCareTest`, `PhysioConsultationTest`. Correction to the earlier Item 23 report: the owner's package templates for Physio problems already exist (`PhysioCatalogue`); the free-typed price is the other path.

## F. Verification V1 to V5 (12-15)

### V1. Old unpaid UPI / payment link: **closed with a finding**
- The payment link is a signed, 7-day address that names only the bill. It stores no UPI ID. `PaymentRequestController::show` reads the clinic's **current** `billing_config.upi_id` each time it is opened. The bill print QR (`upi_qr.blade.php`) also reads the current ID at print time, and only while money is due; a paid bill prints no QR.
- Evidence: `PaymentRequestTest`, "V1: a link sent earlier opens with the clinic's current UPI ID" and "V1: a reprinted bill ... carries the current UPI ID, and a paid bill carries none". Both pass, confirming the behaviour.
- **Final (owner, 12-15): snapshot approved.** Design for Package 3: every bill and every payment link stores the UPI ID (and the branch it came from) at creation; the link and the print QR read that snapshot, never the live ID. New bills take the current effective UPI of their recorded branch. A reprint keeps the original destination. Before any UPI change the Owner is shown how many unpaid bills and links it affects; nothing is redirected silently. Migrating old unpaid links to a new UPI is a separate, explicit, authorised action (Owner or authorised All-Branch Admin, step-up), applied to the bills the Owner selects. Every UPI change and every such migration is audited, with IDs masked. Needs a new column on bills (a migration, to be written in Package 3; none run now). Bills created before the migration have no snapshot and keep reading the clinic's UPI ID at the time of migration, which is recorded as their snapshot on first backfill.
- Superseded earlier text (the finding, kept for the record): changing the UPI ID sends every unpaid link and every reprint to the new account. Paid bills, receipts and paper copies already printed are not affected (paper keeps the old QR and cannot be recalled).
- For Package 3 (to confirm): the link resolves the **bill's branch** UPI at open time, falling back to the clinic ID. Any UPI change (clinic or branch) needs step-up confirmation, a masked audit entry, and an owner-facing notice of how many unpaid links it affects. Alternative (needs your word): snapshot the UPI on the bill when the link is sent, so old links keep paying the old account.
- Limitation: the "I have paid" notice goes to the primary owner only.

### V2. WhatsApp template provider re-approval: **closed with a limitation**
- The code sends a message only through a `whatsapp_templates` row with `status = 'approved'` (`ClinicWhatsApp::templateFor`); otherwise it records "No approved template for this message" and sends nothing. The template body and variable list are in `config/clinic_whatsapp.php`. The code does not submit templates to the provider or read approval back; status is set outside the clinic app (Company Portal / provider), which this plan does not touch.
- Evidence: `PaymentRequestTest`, "V2: a payment request is not sent while its template is not approved" (passes). The existing `ManualShareTest` covers the approved path.
- What this means: adding a branch name, address or phone variable to a message changes the template body, so a new template version must be approved by the provider before it can be sent; until then those messages are not sent (a safe failure, not a wrong message). Whether the provider needs re-approval for a body change is the provider's rule and cannot be proven from this repository: confirm it with the provider before Package 4.
- For Package 4: add variables as a new template version, keep the current version active until the new one is approved, and send the new one only when the approved row's variable count matches the config.

### V3. SeedPackageService and hard-coded package prices: **closed**
- **Done 12-15 (owner approved deletion): `app/Services/SeedPackageService.php` deleted.** Reference audit before deleting: the class name, its four method names (`seedProcedures`, `seedNotificationTemplates`, `seedCommunicationPreferences`, `seedDefaultWorkflow`) and any string or container form were searched in `app`, `bootstrap`, `config`, `routes`, `database` (seeders, migrations), `tests` and `resources/js`: zero references other than the file itself (no import, injection, binding, dynamic call, job, schedule, seeder or test). Only audit documents mention it. Autoload regenerated; no test depended on it. Physio package pricing and selling untouched. Original finding: it has **no caller** anywhere in `app`, `database`, `config`, `routes` or `tests`. It is dead code. It creates two US-coded procedures (120 and 80) in the procedure table and nothing reads them as catalogue prices. (Deleted, see above.)
- All four package sale paths take the price from the request or from the owner's own template. No constant, default or seeded package price exists. The starter service prices in `config/clinic_onboarding.php` (for example consultation 500, follow-up 300) are suggestions the owner must confirm; Physio catalogue defaults are 0.

### V4. Double consultation line: **reproduced**
- Test `ConsultationLineDuplicationTest`: with a doctor fee of 500 and the catalogue service "Dental consultation" (500) recorded on the visit, checkout offers `Consultation 500` and `Dental consultation 500`. With only a treatment, one consultation line. The desk can untick a line, but nothing prevents or warns about the second one, and the check-in charge path does not stop the catalogue service either.
- Package 1 must mark consultation-type services so they cannot be billed on top of the automatic consultation line (already planned). The two tests record today's behaviour and change in Package 1.

### V5. Two-branch browser walkthrough: **closed with observations**
Data: the QA copy of the dev database (never the real one) was given a second branch's data: Koregaon Park with Dr Koregaon (fee 700), two patients registered there with a bill each, and one existing patient who also visited. Main Branch had five patients and four bills.
- **Patient list (owner):** the list is by access, not by the branch selected in the header: it shows both branches' patients whichever branch is active. The branch filter works (Koregaon Park: 3, Main: 5 including the patient seen at both, shown against the last branch with "+1").
- **Billing (owner):** same: all six bills whichever branch is active; branch filter gives 2 (₹1,400) for Koregaon Park and 4 for Main. Bill numbers run in a per-branch series, so INV-2627-00001 exists in both branches.
- **Check-in:** a patient checked in at Koregaon Park with Dr Koregaon joined only that branch's queue; Main's queue stayed empty. The fee is collected after consultation by default, so check-in raised no charge.
- **Branch-limited admin (Main only):** sees only Main's patients and bills (the patient seen at both shows against Main); cannot switch to Koregaon Park (403) and cannot check a patient in there (403).
- **Fees:** only the doctor's own fee exists today (500 at Main, 700 at Koregaon Park); there is no fees page yet.
- **Observations for Package 5:** (a) lists do not say which branch they show, as already registered (item 16); (b) the Koregaon Park desk offers two doctors who are not placed at that branch (they are listed everywhere): confirm whether unplaced doctors should appear at every branch; (c) on Billing and Expenses the new Filters button does not show how many filters are applied; the Clear button appears when one is.
- Limitations: one clinic, desktop and 375 px only for the filter pages, no Physio branch in this walkthrough, and no real fee screen to walk because it does not exist yet. Observations (b) and (c) are now register items 33 and 34. On 12-15 the QA browser tab stopped rendering after the walkthrough, so items 33 and 34 have not been re-checked on desktop since; they are verified from the phone screenshot and the desk data, and both must be re-checked on desktop and phone after Package 5.

## F2. Case closure rule (owner, 12-15)

**Case closure rule (owner, 12-15, final).** A *case* is one treatment plan.
- Plans that are Proposed, Presented, Accepted, Scheduled, In Progress (`active`) or On Hold (`paused`) keep the case **open**. In the code a plan is open when its status is not one of `TreatmentPlan::CLOSED`; so Draft also counts as open, because it is unfinished and not closed.
- Completed, Declined, Cancelled and Referred plans **close** the case.
- A later visit for the same closed case or problem is **Repeat**, not Follow-up.
- A different branch's open case still qualifies for Follow-up (history is clinic-wide).
- Different treatment plans are separate cases. A visit is a Follow-up only for the plan the desk names as "same problem". Naming a closed plan, or no plan, gives Repeat.
- Edge cases verified by test before classification is used: several open plans (the named one decides); one open and one closed plan (named closed gives Repeat, named open gives Follow-up); a named plan belonging to another patient or clinic is ignored (Repeat); an open plan at another branch gives Follow-up; a plan closed after the last paid visit gives Repeat.

## G. Remaining blockers before Package 1

1. **Authorization given 12-15** to proceed through Packages 1 to 6 as one programme, without running any migration (each needs separate approval), without commit, push or deploy, and without Phase 2.
2. **Provider confirmation (V2)** that a changed template body needs re-approval: before Package 4, not Package 1.
3. **Package 1 open definitions: settled 12-15** (case closure rule in F2); unplaced doctors do not appear at a branch (item 33).
4. **Migrations, none run:** 8 pending on dev (including one Company support permission that must stay out) plus the new ones for fees (Package 1) and the bill UPI snapshot (Package 3).
5. **Shared checkout:** Company Portal has 11 modified files, one new migration (`2026_12_15_125614_add_rejection_to_company_expenses.php`) and one new handover document from another work session. Not touched, staged or reset by this work; they must be kept out of any commit of this work. Never `git add -A`.
6. **Items 33 and 34** (doctor filtering, filter indicator) are registered, built in Package 5, and need desktop and phone re-check.
7. **Closed this round:** V1 (decision made), V3 (file deleted), Item 23 (Option A, Dental 403 on all entry points, audit fields kept).

## H. Implementation status (Packages 1 to 6, built 12-15, nothing committed)

| Package | State | Tests added | Browser check (QA copy, owner) |
|---|---|---|---|
| 1 Fees | Built. Table `clinic_fee_versions`, resolver (`ClinicFees`), classifier and quote (`VisitFees`), desk quote endpoint, itemised check-in and checkout lines, Fees page. Per-clinic switch **off by default**; Physio visits never use it. | `ClinicFeesTest` 13, `FeeRulesAtDeskTest` 5 | Fees page renders at desktop and phone, no overflow |
| 2 Branch prices | Built. Page `admin.catalog.branch-prices`, set price and "Use clinic price" (history kept, audited). | `BranchPricesTest` 3 | Renders at desktop and phone |
| 3 Branch UPI and methods | Built. Bill keeps its UPI ID (`patient_billings.upi_snapshot`); branch UPI ID and accepted methods; impact count before a change; step-up password; masked audit; old links move only when the owner ticks the box. | `BranchPaymentsTest` 7, two V1 tests rewritten to the snapshot rule | Page renders; set UPI as owner shows the impact line, then the password dialog, then saves; audit holds `ko***@okaxis`; no overflow at phone |
| 4 Branch on documents and messages | Built without a migration or new template. Message "clinic" variable becomes "Clinic · Branch" when the clinic has two or more active branches (same variable count, so no provider re-approval, V2). Appointment slip now carries the branch address and phone (bill, prescription, estimate, consent, summary, physio sheets already did). | `BranchIdentityTest` 4 | Not browsed (print views) |
| 5 Branch filtering | Built. Issue 33: desk, booking and a patient's page list only doctors placed at the branch; a doctor placed nowhere shows everywhere **only while the clinic has one active branch** (`BranchPlacement`). Issue 34: shared `FilterBar` shows the applied-filter count on the button and "Clear all"; used on Billing, Refunds, Summary, Expenses. Departments, special hours, branch code and email: **not built** (see risks). | `BranchDoctorListsTest` 4; three older two-branch fixtures now place their doctor explicitly | Billing with 2 filters: "Filters 2" and "Clear all", no overflow at phone |
| 6 Cleanup and regression | Full suite and handover: see the handover report. | | |

### Migrations written for this programme (none run on the dev database)

| File | What it does | Rehearsed |
|---|---|---|
| `2026_12_15_132601_create_clinic_fee_versions_table` | New table | QA copy |
| `2026_12_15_132603_add_fee_columns_to_patient_billing_items` | Three nullable columns | QA copy |
| `2026_12_15_132604_backfill_clinic_fee_versions` | Doctor fee above 0 becomes rows; exactly 0 becomes explicit zero rows; empty gets none; clinic registration fee becomes a clinic-wide **disabled** row | QA copy, run twice (idempotent) |
| `2026_12_15_135032_add_upi_snapshot_and_branch_payment_settings` | Branch `upi_id`, `payment_methods`; bill `upi_snapshot`; unpaid bills get the clinic's current ID as their snapshot | QA copy |

The code writes the new bill columns only when they exist, so the app keeps working on a database where these are not yet run.

### Corrections to earlier wording

- The fee table's doctor column is `doctor_id` (the clinic employee), not `practitioner_id`.
- A disabled emergency fee falls back to the normal consultation fee.
- A branch-limited administrator either gets 403 on the Fees, Branch prices and Where-patients-pay pages (test fixture) or opens them read-only with a lock banner (QA data); **every write is 403 in both cases** (browser-verified: fee, UPI and switch writes all 403 for the QA branch manager). All-Branch Admin may change a **branch's** fee or UPI ID where they hold `settings.manage` at that branch; a **clinic-wide** fee needs it at every branch. Where patients pay needs the password confirmation for the owner and for an administrator.
- Item 33 wording in section G is implemented as stated, with the one-branch exception above.

---

## Official closure (15 December 2026)

# DENTAL PHASE 1: OFFICIALLY CLOSED

The owner approved the official closure of Dental Phase 1 on 15 December 2026. Phase 1 is closed and is not reopened for unrelated Phase 2 work.

### Verified facts

- All approved Phase 1 implementation packages (1 to 6) are complete.
- Five approved migrations ran successfully on `oralcares_saas` (127.0.0.1:3307, MySQL 8.0.46, local development), each by its own path and verified before the next: rooms parent, fee versions table, bill-line fee columns, fee backfill, UPI snapshot and branch payment settings.
- MySQL 8.0.46 migration verification is complete: restore of the backup into an isolated database on the same engine, migrate, backfill, rollback, re-migrate and a repeated backfill, with bill, line and financial totals identical throughout.
- 243 focused post-migration tests passed (Billing, branch identity, branch doctor lists), 0 failed.
- Final full regression before the migration, in one run after the last code change: **6147 passed, 9 skipped, 0 failed** (40,647 assertions). It was not combined with any other run.
- Backup verified: `C:\Users\R.C Gandhi03\oralcares-backups\oralcares_saas-pre-phase1-20261215.sql`, 31,004,902 bytes, SHA-256 `55cb8a70ec19531efe6c847acb951607d52751d0fec32438ac43bbaed072fd98` (re-checked before the run and again before the rehearsal database was dropped). The file is untouched.
- The temporary rehearsal database `oralcares_phase1_rehearsal` was dropped on the owner's instruction. No other database was changed.
- Eight unrelated migrations remain Pending and untouched: six clinical (12_12_090000, 12_12_091534, 12_12_202528, 12_12_223731, 12_13_090000, 12_13_120000) and two Company Portal (12_13_150853, 12_15_125614).
- The fee-rules switch remains OFF. No clinic fee activation has been authorized.
- Company Portal remains protected: none of its files or migrations were modified by Phase 1.
- Physio commercial pricing and clinical workflows are unchanged; Physio never uses the Dental fee rules.
- No commit, push or deployment was performed. Nothing is staged.

### Remaining limitations (stated honestly)

1. The actual dev database holds no clinic (and no Owner), so no Owner browser check was possible against it. Owner pages were verified on the QA copy and the data logic on the MySQL rehearsal.
2. Browser verification of the desk fee quote with the fee rules switched ON is still outstanding (covered by tests only).
3. PDF downloads and Physio pages were not browser-verified.
4. TypeScript reports 18 errors, all in three legacy, unimported OVS files (`ovs/calendar/scheduler.tsx`, `ovs/patterns/odontogram.tsx`, `ovs/patterns/prescription-builder.tsx`). They are outside Phase 1 scope; none are in Phase 1 files.
5. The WhatsApp provider assumption remains documented: no template text was changed, and provider confirmation is still an assumption.
6. Departments stay clinic-wide, and in a clinic with two or more active branches a doctor must be placed at a branch to appear there (documented earlier in this page set).

### Still needing a separate owner decision

Which Dental clinics get the fee-rules switch ON; any production migration; commit, push and deployment.
