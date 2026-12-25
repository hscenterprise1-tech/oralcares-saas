# Dental Patient Management — audit, design and implementation (17 December 2026)

Nothing was committed or pushed. No migration was written or run. No development, staging or production data was touched (tests use in-memory SQLite). No browser audit was done, as instructed.

**Verdict: NOT READY to release yet** — the code and tests are complete, the screens are not yet checked in a browser (section 10).

---

## 1. What the audit found

The module was already largely built: directory, registration, edit, Patient 360, doctor reach and cover, family, documents, follow-ups, consents, deletion approval and a merge engine. The gaps were these.

| # | Gap found in the existing code | Severity | State |
|---|---|---|---|
| 1 | Edit page sent medical notes to reception and admin; they could also rewrite them | Privacy | Fixed |
| 2 | Patient search and top-bar search sent the full mobile to billing staff | Privacy | Fixed |
| 3 | A deleted patient was still in search, and could still be printed, read by section, and its documents downloaded | Privacy | Fixed |
| 4 | Booking a new name on a known mobile named a patient of a branch the member cannot open | Branch leak | Fixed |
| 5 | A booking, link or waiting-list entry accepted any patient id in the clinic, including other branches | Branch leak | Fixed |
| 6 | A merged record could be booked, could have a consultation started, and could take new consents and files | Data integrity | Fixed |
| 7 | A patient could be assigned to a doctor who had left | Data integrity | Fixed |
| 8 | Registration accepted documents from a member without `documents.manage` | Permission | Fixed |
| 9 | Consents could be read by billing staff, who have no Consents section | Permission | Fixed |
| 10 | Full registration form preselected **Female** | Wrong data | Fixed |
| 11 | Full registration form ignored the clinic's field settings; a required field with no input made registration impossible | Workflow | Fixed |
| 12 | Merge existed only on the server: no screen could start it, and the owner did not see which record was kept | Missing screen | Fixed |
| 13 | A deleted patient could never be brought back | Missing workflow | Fixed |
| 14 | No way to make a patient available at another branch; branch desk could only register a duplicate or wait | Missing workflow | Fixed |
| 15 | Directory offered an Active / Inactive filter (both removed by your earlier decision) and had no sorting | UI | Fixed |

---

## 2. Architecture

- **One patient record per clinic.** Branches see it through `patient_branch_activity`; it is never copied or moved.
- **Three separate checks**, all on the server: module in the plan (`clinic_entitled:patients`), action permission (`ClinicPermission`), and which patients (`PatientBranchAccess` + `PatientReach`). No rule reads a role name.
- **Statuses:** current (`active`), `merged`, `deleted`. There is no separate archive: **Delete is the archive** (soft, owner-decided, now restorable).
- **Destructive changes are governed:** delete, restore, merge and voids are asked by staff and decided by the owner in Owner Mode, with a reason.
- **Family is information, not access.** A relative you may not open is shown by relationship only.

---

## Feature inventory

| Feature | State |
|---|---|
| Registration (desk and full page), duplicate check and audited override | Present; full page fixed |
| Repeat visit, search, directory, filters | Present; sorting added |
| Profile (Patient 360), edit, assign doctor | Present; fixed |
| Medical history, allergies, alerts, dental chart and history | Present |
| Documents, consents, print and send | Present; permissions fixed |
| Visits, treatments, prescriptions, follow-ups | Present |
| Family members | Present |
| Duplicate detection and merge | Merge screen added |
| Delete (archive) and restore | Restore added |
| Open at another branch | Added |
| Doctor cover, doctor's own-patient limit | Present |
| Unmerge, structured specialty intake fields | Not built |

## 3. Screen inventory and specification

"Perm" is the permission the server checks. Every screen is also limited to the member's clinic, branches and doctor reach.

### 3.1 Patient Directory — `/clinic/patients`
- **Purpose:** find a patient and open, edit or check in.
- **Layout:** view tabs, search, filters popup, list, newer/older pages.
- **Information:** name, patient ID, mobile (or last 4 digits), age, gender, specialties, last visit and branch, assigned doctor, alerts (permitted roles only), dues (`billing.view`).
- **Actions:** New patient, open, edit, check in, Doctor cover (managers).
- **Search / filters / sort:** name, ID, mobile, case number. Branch, doctor, gender, treatment status, new/repeat, age, registration and visit dates, specialty, follow-up due, money due. Sort: newest, oldest, name.
- **Views:** Today, All, My patients, Follow-ups, Covering — only those the server offers.
- **Validation:** date and age ranges must be in order.
- **Perm:** `patient.view`.
- **Backend:** `PatientDirectory` (cursor pages, batched columns, no COUNT).
- **States:** empty (per view, and "no match" with clear), loading bar, "Patients could not be loaded" with retry.

### 3.2 Add Patient (full page) — `/clinic/patients/create`
- **Purpose:** register without (or before) a visit.
- **Sections:** personal, contact and address, more details, medical history (those who may record it), specialty notes, documents (`documents.manage`), summary and duplicate panel.
- **Fields:** first name and mobile always required; all others required / optional / hidden by the clinic's settings.
- **Buttons:** Register Patient, Cancel.
- **Popups:** leave-with-unsaved-changes confirmation; possible-duplicate panel with "different person" plus a reason.
- **Validation:** phone 7–15 digits, email, date of birth not in the future, age 0–120.
- **Perm:** `patient.create`.
- **Backend:** `RegisterPatientRequest`, `PatientRegistrar`, clinic row lock, idempotency key.
- **States:** field errors, form error, saving, connection failure keeps what was typed.

### 3.3 New Case / Repeat Case dialog (Front Desk)
- **Purpose:** register and check in, or check in a returning patient.
- **Search:** name, mobile, ID, inside the member's branches.
- **Perm:** `patient.create` / `queue.manage`. **Related:** queue, billing (fee at check-in), appointments.
- Unchanged by this work.

### 3.4 Edit Patient — `/clinic/patients/{id}/edit`
- **Fields:** identity, contact, address, emergency contact, preferred channel. A field not sent is not changed.
- **Clinical:** allergies, alerts and notes need `clinical.edit` to change and `clinical.view` to see.
- **Perm:** `patient.edit`. Merged opens the kept record; deleted is refused.

### 3.5 Patient 360 — `/clinic/patients/{id}`
- **Purpose:** everything about one patient, shaped by permission.
- **Desk / billing / owner tabs:** Overview, Clinical Records, Treatment, Appointments, Billing, Documents, Messages & History.
- **Dentist tabs:** Overview, Clinical Records, Dental Chart, Treatment Plans, Prescriptions, Files & Timeline.
- **Actions:** check in, book, start/continue consultation, prescribe, order, bill, collect, follow-up, upload, edit, assign doctor, print and send, **Open at another branch**, **Merge duplicate**, delete.
- **Backend:** `Patient360SectionPolicy` decides every section; each endpoint asks again.
- **States:** merged opens the kept record; deleted returns to the list with a message.

### 3.6 Assign doctor (popup)
Doctor (active practitioners only), optional reason. `patient.edit`. History kept in `patient_doctor_assignments`.

### 3.7 Merge duplicate (popup, new)
- **Sections:** records that look alike, search, "which record do you keep", warning of what moves, reason (10+ characters), confirmation.
- **Perm:** `patient.merge` asks; the owner merges directly. **Backend:** `GET /{patient}/duplicates`, `patient.merge`, `PatientMergeService`.
- **States:** looking, none found, load failure, server refusal.

### 3.8 Open at another branch (popup, new)
Branch list shows only branches where the patient is not yet open. `patient.edit` and able to open the patient. `POST /{patient}/branches`; on the timeline and in the security audit.

### 3.9 Delete patient (popup)
Reason and confirmation. `patient.edit` asks; owner deletes directly. Cancels coming bookings and follow-ups, skips messages, keeps all records.

### 3.10 Approvals — `/clinic/approvals`
Open, Decided, and (owner only) **Deleted patients** with who, when, why and Restore (reason, Owner Mode). A merge now shows the record being kept.

### 3.11 Doctor cover, patient form settings, search
Cover: `/clinic/patient-coverage` (owner / managers), patient, covering doctor, dates (90 days max), reason. Field settings: Clinic Settings → patient form. Top-bar search and the booking picker follow the same reach and contact rules.

---

## 4. Workflows

| Workflow | Path | Server rules |
|---|---|---|
| New patient | Front Desk → New Case, or Add Patient | duplicate gate, override needs a reason and is audited |
| Repeat patient | Front Desk → Repeat Case → pick → check in | merged, deleted and already-queued refused |
| Search | directory, top bar, pickers | branch and doctor reach; 2+ characters; throttled |
| View profile | directory → Patient 360 | section policy; doctor views audited |
| Update details | Patient 360 → Edit details | changed fields on the timeline |
| Medical / dental history | Patient 360 medical editor; consultation and dental chart | `writeClinicalData`; entries resolved, never deleted |
| Visits and treatment | Patient 360 Appointments / Treatment tabs | branch-held records limited to the member's branches |
| Follow-up | Patient 360 or follow-up board | `appointment.create` or `clinical.edit` |
| Family | Patient 360 Overview → Family | `patient.edit`; grants no access |
| Duplicates and merge | Patient 360 → Merge duplicate → Approvals | ledger in `patient_merges`; per-patient facts never overwritten |
| Delete and recover | Patient 360 → Delete; Approvals → Deleted patients → Restore | owner decides; cancelled bookings stay cancelled |
| Branch transfer | Patient 360 → Open at another branch | adds access, moves nothing |
| Doctor cover | Patients → Doctor cover | time-limited; ends by itself |

---

## Connected modules

Checked by the automated suite (server behaviour only, not screens).

| Module | How patient data connects | Effect of this work |
|---|---|---|
| Reception, queue | check-in creates the visit and queue entry | deleted records no longer block re-registration |
| Appointments, waiting list | booking takes a patient id | now refuses other-branch and merged records |
| Doctor workspace, clinical records | reach, cover, consultation policy | no consultation on a merged record |
| Dental chart, treatment plans, prescriptions | written inside consultations | unchanged |
| Billing, payments | bills and advances belong to the patient and move on merge | advances on a deleted record stay usable |
| X-ray / imaging, documents | files belong to the patient | no new files on a closed record |
| WhatsApp | one messaging choke point skips deleted and merged | unchanged |
| Reports | exclude deleted and merged | unchanged |

## 5. Role and permission matrix (standard templates)

Effective permissions from `ClinicPermission::defaultRolePermissions()`. "Own" = doctor reach (assigned, own care, today's queue, cover).

| Capability | Owner | Owner+Doctor (Doctor Mode) | Doctor | Reception | Billing / Accounts | Clinic Admin | Custom role |
|---|---|---|---|---|---|---|---|
| See patients | all | own; any on desk screens | own | branch | branch | branch | by permission |
| Register | yes | yes | no | yes | no | yes | `patient.create` |
| Edit details | yes | yes | no | yes | no | yes | `patient.edit` |
| Full mobile / email | yes | yes | yes | yes | no | yes | edit, book or clinical edit |
| Allergies and alerts | yes | yes | yes | yes | no | yes | clinical view or desk work |
| History, diagnosis, notes | yes | yes | yes | no | no | yes | `clinical.view` |
| Change clinical record | yes | yes | yes | no | no | yes | `clinical.edit` |
| Billing and balance | yes | own fees | own fees | yes | yes | only if granted | `billing.view` |
| Documents (upload) | yes | yes | yes | yes | no | yes | `documents.manage` |
| Consents | yes | yes | yes | yes | no | yes | `consent.manage` to record |
| Ask to merge | direct | direct | no | yes | no | yes | `patient.merge` |
| Ask to delete | direct | direct | no | yes | no | yes | `patient.edit` |
| Restore deleted | yes | yes (Owner Mode) | no | no list | no list | no list | owner only |
| Open at another branch | yes | yes | no | yes | no | yes | `patient.edit` |
| Doctor cover | yes | yes (Owner Mode) | no | no | no | yes | manage staff |

"Accountant" has no template of its own: use Billing Staff or a custom role. Custom roles and per-login allow/deny are made by the owner; the same checks apply to them.

**Clinic sizes.** One product, no size switch: an owner-doctor alone holds the desk work in Doctor Mode; adding reception, billing, doctors, branches, staff or custom roles only changes who holds which permission and reach. Covered by the existing single-doctor, role and branch tests, which pass (section 8).

---

## 6. Backend and database changes

**Database:** no migration, no new table or column. Two new values in existing text columns: `deletion_requests.action_type = patient.restore`, `patient_branch_activity.first_source = shared`.

**New routes:** `GET clinic/patients/{patient}/duplicates`, `POST clinic/patients/{patient}/branches`.

**New classes:** `Governance/Actions/RestorePatient`.

**Changed rules:** `PatientPolicy::view` refuses deleted records (`handleMoney` keeps advances usable); `PatientCareGuard` refuses merged as well as deleted (treatment work keeps its existing read-only rule); `ClinicalEncounterPolicy::start` refuses merged; `PatientSearch` and duplicate detection drop deleted; directory accepts `sort`.

**Deploy:** ship the code with a fresh frontend build and `route:cache`. Migrations still pending from earlier phases are unchanged by this work.

---

## 7. Implementation summary

- Backend: patient, appointment, waiting-list, consent, approvals, Patient 360 and directory controllers; care guard, search, duplicate detection, branch access, directory service, deletion governance.
- Screens: new merge, branch-sharing, restore and extra-details components; registration form, Patient 360 headers, directory sort and filters, approvals.
- Tests: `tests/Feature/Clinic/Patients/PatientManagementModuleTest.php` (14).

## 8. Test results

| Run | Result |
|---|---|
| Patient tests before any change (baseline) | 422 passed, 1 skipped |
| New module tests | 14 passed |
| **Full regression suite, final code** | **6,391 passed, 9 skipped, 0 failed** (44,890 assertions) |
| Frontend build | succeeds |
| TypeScript | 18 errors, all older ones in `resources/js/ovs/`; none in this work |

Run the full suite with more memory, since the default 512 MB runs out before the end:

```powershell
php -d memory_limit=3G vendor/bin/pest --compact
```

Two earlier full runs during this work failed one or two tests because of the new rules (an extra field in the search response; a different refusal for merged records in treatment work). The code was corrected; no existing test was edited.

## 9. Pending issues

**Needs your decision**
- A branch desk that meets another branch's patient sees a masked match and must ask someone who can open the record to share it. There is no in-app "request access" button.
- Sharing with a branch cannot be withdrawn, and a merge cannot be undone from a screen.
- Full registration does not ask for preferred channel or message consent; consent is recorded in Patient 360.
- Dental and physio answers on the full form are saved as labelled lines inside medical notes (1,000 characters in all), not as structured fields.

**Not verified**
- No browser, mobile or visual check (saved for the final consolidated audit). The new popups and the changed registration form are type-checked and built, not clicked. The frontend has no automated tests.
- No load test at 100,000-clinic scale. Queries stay clinic-first and paged; name sorting was not `EXPLAIN`ed on large MySQL data.

**Minor**
- Patient 360 still sends endpoint URLs for sections a member cannot open (they answer 403).
- `PatientHeaderCard.tsx` is no longer used; removing it needs your approval.
- 18 older TypeScript errors in `resources/js/ovs/` (unused calendar and odontogram modules).

## 10. Verdict

**NOT READY to release.**

- **Ready:** server rules, permissions, branch isolation and workflows — implemented and covered by a green full suite.
- **Not ready:** the new and changed screens have never been opened in a browser. That was your instruction for this stage; release should wait for the consolidated browser audit.
- **For that audit:** merge popup, open-at-another-branch popup, deleted-patients tab and restore, full registration form (with a clinic that requires and hides fields), directory sorting and filters, the Patient 360 "More" menu for desk and dentist, at desktop and phone widths.
