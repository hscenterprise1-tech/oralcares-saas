# Doctor Workspace and Consultation (Dental Phase 2, 21 December 2026)

No migration, no staging or production change, nothing committed. **No browser audit** (deferred until all Dental modules are done), so no screen has been seen on a real display. Release: **NOT READY**.

Screens before this round: `C:\Projects\oralcares-backups\doctor-ui-before-rebuild-2026-12-21`.

## Screen inventory

"Rebuilt" = new layout on the design kit. "Restyled" = same layout and forms, now drawn by the design kit's cards, buttons and dialogs.

| Asked for | Where it lives | This round |
|---|---|---|
| Doctor dashboard (dentist) | `Today/DoctorDay` | Rebuilt: header, figures, patient and appointment cards |
| Today's / waiting patients | the same, and `Today/Queue` (My Queue) | Rebuilt |
| Today for support staff and non-dental practitioners | `Today/Index` (second view) | **Not rebuilt** (queue rows restyled only); not the dentist's screen |
| My patients | Patient directory, "mine" tab | Rebuilt earlier (Patient Management) |
| Covering patients | `PatientCoverage/Index` | Rebuilt |
| Consultation workspace (dental visit) | `Consultations/Dental` with `DentalPanels`, `ToothPanel`, `VisitAside`, `VisitSteps` | **Restyled**, layout kept |
| Consultation record (notes, diagnosis, prescription, orders, procedures, addenda) | `Consultations/Workspace`, `ClinicalPanels` | Header and side column rebuilt, sections restyled |
| Dental chart, tooth-wise diagnosis, root canal, implants, braces | `Dental`, `ToothPanel`, `DentalSpecialty` | Restyled |
| Patient 360, medical and dental history, allergies | `Patients/*` | Rebuilt earlier, unchanged |
| Treatment planning | `TreatmentPlans/Index` | Rebuilt |
| Treatment history, consultation history | Patient 360; "Earlier consultations" on the record | Restyled on the record |
| Prescriptions | inside the consultation | Restyled |
| X-ray / imaging | `Imaging/Index` | Rebuilt |
| Lab records | `Lab/Index`, `Orders/Index`, `Orders/Show` | Lab and Orders list rebuilt; order detail: header and cards rebuilt, result table kept |
| Follow-ups | `FollowUps/Index` | Rebuilt |
| Doctor availability | duty line on My Day; leave in Appointments | Unchanged logic |
| Physiotherapy consultation | `Consultations/Physio` | Not touched |

## Journey

Check-in → doctor queue → call next → open consultation → history and safety → diagnosis → dental chart → treatment plan → prescription → follow-up → sign. One test (`DoctorJourneyTest`) walks it and checks that every record carries the same patient and clinic, the encounter the right branch and doctor, the queue entry is completed and the audit holds each step.

## Security

- A doctor's lists (treatment plans, orders, imaging, lab, follow-ups, cover) are narrowed by `PatientReach` and branch access; records opened by address are checked by `EnsurePatientReach` and `ClinicalEncounterPolicy`. Another doctor cannot open, write or sign a consultation by its address (tested).
- Clinical audit already covered diagnoses, notes, procedures, prescriptions, dental chart and plans. Added: follow-ups and lab orders.
- My Day's follow-up and lab counts now respect the doctor's branches.
- The dental consultation record carries no physiotherapy part (tested).

## Missing features (not built, not assumed)

- A doctor cannot call again or skip a patient from their own screens; only "call next". The desk does the rest.
- No separate "Consultation history" page; history is per patient.
- No separate "Waiting patients" page; it is My Queue.

## Known limits

1. No browser audit; the frontend has no automated tests.
2. The dental consultation and its specialty panels were restyled, not laid out afresh.
3. Phone layouts have not been checked.
4. MySQL concurrency tests were not run.

## Tests

| Run | Result |
|---|---|
| `DoctorJourneyTest` | 3 passed |
| Targeted regression (Consultations, Dental, Patients, Portal, Security, Reception, Appointments, Treatments, Visits, FollowUps, Governance, Foundation, Shell, Staff, Communication, Tenancy, Cases, Billing, Business, Practitioner, and files that read the audit) | 2,474 passed, 2 skipped (environment-dependent), 0 failed |
| Production build | succeeds |
| TypeScript | only the 18 older errors in `resources/js/ovs/` |

The scope is wide because the audit observer and reach rules are shared. The full suite was not run.

## Second round: consultation and specialty layout (21 December)

**Status: development implementation complete; release NOT READY.** The screen behaviour has been checked by types, build and server tests only, not in a browser. This section replaces the "restyled" entries above for the consultation screens.

### Classification before the work

| Class | Items |
|---|---|
| A, left alone | Draft autosave and restore, signing and its blockers, FDI chart drawing and numbering, tooth history, X-ray attach per tooth, treatments and packages (`CarePanel`), investigation detail, allergy check |
| B, working with an old layout | Consultation workspace, chart and tooth panel, diagnosis, treatment planning and work, prescription, completion, root canal, implants, braces, lab, record view |
| C, partly there | Periodontal charting: only in the full record view, not in the visit |
| D, missing | None found among the items asked for |

### Layout now

- **Visit workspace:** patient identity and safety at every width; a sticky section bar (this visit's six steps, then root canal, implants, braces, gums, lab, then packages, earlier visits, orders and X-ray); a live "This visit so far" column; one action bar to sign.
- **Teeth:** from 1280px the chart sits beside the chosen tooth (finding, surfaces, note, diagnosis, usual treatments, images, history). Narrower screens show the tooth under the chart.
- **Diagnosis** is its own step, after Teeth.
- **Record view:** tabs for notes, diagnosis and treatment, prescription, orders and X-ray. All stay mounted, so autosave and half-filled forms are kept.
- **Specialty panels:** reached from the section bar, records in a two-column grid on wide screens. **The content of each record card and each form is the same as before.**
- **Gums:** added to the visit (same route, validation and record), with the last six exams.

"Show everything on one page" and the Patient 360 links that open a step still work by the same keys. Nothing changed for `Physio.tsx`, the Dashboard or other modules.

### Concerns

- The unsent visit draft is kept in the browser's local storage until signing (unchanged behaviour). On a shared computer that is clinical text left in the browser.
- Gum exam history is per patient across the clinic's branches, as in Patient 360.
- The frontend has no automated tests. No security or tenancy rule was changed.

### Tests for this round

| Run | Result |
|---|---|
| `tests/Feature/Clinic/Consultations` and `Dental` | 225 passed, 1 failed (the new gum test signed a visit with no complaint); setup corrected, then `DoctorJourneyTest` 4 passed |
| Production build | succeeds |
| TypeScript | 18 errors, all older, in `resources/js/ovs/` |

The last two edits after that test run were screen-only (a hint's wording and where "add a diagnosis" leaves you), followed by a type check and build.

## Third round: branch isolation, draft privacy, final check (2026-12-22)

Doctor Workspace is **not release-ready**: the consolidated browser audit and full-project regression are still to come.

### 1. Gum history branch isolation — gap found, fixed on the visit page

- Before: `PeriodontalRecord::history` and `DentalConsultation::history` (previous visits, with complaint and work done) filtered by clinic and patient only. Opening that other-branch consultation itself is refused by `ClinicalEncounterPolicy`, so the summaries bypassed the rule. The patient-reach rule did apply.
- After: both follow `CrossBranchClinicalAccess`: own branches only, or all while the patient attends the member's working branch today and the member holds `clinical.cross_branch`; each other-branch item shown is written to `patient_clinical_access_audits`. Owners and all-branch members are unaffected.
- **Open, not changed:** the Patient 360 dental section reads gum history with no branch filter (`Patient360DentalWorkspace`, `history($patient, 8)`), although its consultations list is branch-limited. Patient Management was out of bounds.
- **Open, needs a decision:** the tooth chart, open treatment plans and root canal / implant / braces / lab records on the visit page are patient-wide across branches.

### 2. Browser draft privacy — gap found, fixed

- Before: the draft sat in `localStorage` as plain text under the consultation id. Another user could not see it through the app, but could read it in the browser's storage after logout or session expiry. The page (with the server draft) could also be restored from browser history.
- After: the browser copy is AES-GCM sealed (`draftVault.ts`) with a key derived per clinic and user, sent only to whoever may still work the visit; storage keys carry clinic and user. The visit page uses Inertia history encryption; sign-in and sign-out clear it.
- Logout / session expiry: the copy stays, unreadable to others, and returns when the same user signs in. User or clinic switch: different key and storage name. Branch switch: unchanged (the draft belongs to the consultation; opening it is still policy-checked).
- Old plain copies are read once by whoever opens that visit, then removed. A copy from before this change on a visit never reopened stays in that browser.
- Limits: where the page is not on HTTPS (or localhost) nothing is kept in the browser, only the server draft. After a session expiry with no new sign-in, Back in the same tab can still show the last page. Other clinic pages do not use history encryption.

### 3. Test evidence

- New `VisitPrivacyTest`: 3 passed (18 assertions).
- Consultations, Dental, Clinic auth, session switch, Owner Mode, Patient 360 role visibility: 281 passed (3,194 assertions), 0 failed.
- Sealing checked in Node: round trip, other key reads nothing, 100 KB draft.
- `npm run build` passed. TypeScript: 18 errors, all `resources/js/ovs` (unchanged baseline).
- No frontend automated test or browser check of draft restore, `?repeat=` after restore, or the two last screen edits.
- No migration, production/staging change, commit or push.

## Fourth round: Patient 360 gum data (2026-12-22)

Closes the Patient 360 item left open in the third round. Doctor Workspace **security fixes are complete**; release-ready status waits for the consolidated browser audit.

Four Patient 360 readers ignored branches; all now use the rule for opening the consultation (`CrossBranchClinicalAccess`):

| Reader | What leaked |
|---|---|
| Dental section history, latest chart and summary | stage, grade, BOP, pocket figures, per-tooth sites |
| Tooth detail (`360/dental/teeth/{tooth}`) | the latest six-site measurements |
| Gum teeth filter (`contexts.periodontal`) | which teeth had deep or bleeding sites |
| Timeline "Periodontal chart recorded" | BOP and sites of 4 mm or more |

- Own branches: always. Another branch: only while the patient attends the working branch today and the member holds `clinical.cross_branch`; audited as `periodontal_exam`. Owner and all-branch members: unchanged, not audited.
- One shared reader: `PeriodontalRecord::visibleTo`, also used by the visit page.
- Not changed, as instructed: treatment, plan, tooth-chart and specialty records stay patient-wide for continuity. Other timeline entries were not reviewed for branch limits.
- The consultation tooth panel carries no gum data.

Tests: `Patient360GumBranchTest` 5 passed (unauthorised, attending, no permission, owner, all-branch). Patient 360, Consultations and Dental together: 302 passed (3,782 assertions), 0 failed. `npm run build` passed; TypeScript 18 older `resources/js/ovs` errors. No migration, production/staging change, commit or push. No browser check.
