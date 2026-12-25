# Doctor patient access, and dashboard preferences — 16 December 2026

Nothing was committed or pushed. No migration was run on the development database, and staging and production were not touched.

## 1. Doctor patient access

### What the system did before

A doctor could open and read any patient at their branches. Only clinical **writes** were held to the assigned doctor (`PatientPolicy::writeClinicalData`). The Patients page offered doctors an "All patients" tab.

### The rule now

A doctor reaches a patient when any of these is true:

- the patient is assigned to them;
- they saw, treated, booked or followed up the patient themselves;
- the patient is waiting today for them, or for whichever doctor is free, at their branch;
- they hold a running cover for the patient.

Work done **while covering** does not count towards the second point, so the record closes again when the cover ends. A booking still to come does count: the front desk put the patient with that doctor.

Who is limited: a practitioner who holds neither the management workspace nor the front desk. The owner, clinic administrators and reception are unchanged. A **doctor-owner in Doctor Mode is limited like any doctor**; switching on Owner Mode (password) opens every patient, and the refusal offers it.

The rule is in one place, `app/Services/Patient/PatientReach.php`.

### Where it is enforced

| Surface | How |
|---|---|
| Directory, profile, Patient 360, imaging, tasks, messages, dashboard | `PatientBranchAccess` (shared by all of them) |
| Any route naming a patient or a patient's record, by page, API or typed address | `EnsurePatientReach` middleware |
| Consultations and clinical orders | their policies |
| Follow-up board, investigations, visits, calendar, lab orders, treatment board | each list query |
| Top-bar and patient search | search queries |

Another clinic's record still answers "not found", and a route the member has no permission for still refuses for that reason first.

### Temporary cover

Page: **Patients → Doctor cover** (`/clinic/patient-coverage`), for the owner and clinic administrators.

- Records patient, original treating doctor, covering doctor, start, end (at most 90 days), reason, permissions and status.
- Permissions: view always; then start a consultation, write notes/chart/prescriptions, manage treatment. The doctor's own role still applies.
- A second cover for the same patient, doctor and time is refused, so "End" really ends access.
- Ends on its date (checked on every request); `patient-coverage:expire` marks it expired every five minutes.
- The patient stays with the original doctor. Consultations made under cover are attributed to the doctor who did them.

### Audit log

`patient.coverage_assigned`, `patient.coverage_revoked`, `patient.coverage_expired`, `patient.record_viewed` (once per 15 minutes per doctor and patient, with "own" or "cover"), `patient.covered_change` (original and performing doctor, action).

## 2. Dashboard header and preferences

- "Last 30 days" and "Customize" are gone from the dashboard header. Nothing replaced them.
- Date filters sit in the section headers of Financial analytics, Clinical overview and Staff overview, each with its own dates. Today's figures always show today.
- **Profile menu → My preferences → Dashboard preferences**: show/hide, order, full width, the dates analytics open on, reset.
- **Clinic Settings → Default dashboards** (owner): a starting layout for everyone or for one role. It only arranges; it cannot grant a widget the role may not see.
- Layouts are stored on `clinics.dashboard_config`. No migration.

One older mechanism remains: `DashboardVisibility` (role-keyed hidden widgets on the same column). It has no screen and is still read by the Owner Command Center. It was not removed here.

## 3. Migrations

Both were run on the development database, with approval, on 16 December: `patient_coverages` and `imaging.manage`. Details and rollback: `migration-verification-2026-12-16.md`. Nine older migrations are still pending there.

## 4. Tests

- `tests/Feature/Clinic/Patients/DoctorPatientAccessTest.php`: own patient, another doctor's without cover, typed address, search, tabs, valid / expired / revoked cover, permissions, cross-branch, audit, duplicate cover, access after cover.
- Existing tests that assumed a doctor could reach any patient were updated to give the doctor that patient.
- Full suite: 6314 passed, 1 failed, 9 skipped. The failure was the new cover-expiry schedule missing `onOneServer()`; fixed, and that file and the access tests rerun (24 passed). The "access after cover" fix was made while the full run was in progress and is covered by the rerun access tests.
- Frontend: `npm run build` succeeds; typecheck shows the same 18 errors as before this work.

Problems the tests and the walk-through found, all fixed: patient merge did not know the new table; a doctor-owner lost the Owner Mode prompt on another doctor's patient; a dashboard property was dropped by the header change; a duplicate cover could be created; the doctor's tabs pushed the phone page sideways; a covering doctor kept access after the cover through their own consultation.

## 5. Browser check (local demo data, not your database)

- Nine logins (owner, admin, reception, billing, doctor, accounts, X-ray, stock, HR) at 1440, 1024, 768, 390 and 360 px: no console errors, no sideways scrolling on the Dashboard. The only "cut" flags are screen-reader labels and the lists that scroll inside their card by design.
- No "Last 30 days" or "Customize" in the header; each analytics section has its own dates.
- Preferences, default layouts and Doctor cover walked at desktop and phone width.
- End to end: the owner gave Dr. Meera cover for another doctor's patient; Meera got the Covering tab and could open the patient; a second identical cover was refused; without cover the typed address answered 403.

## 6. Limits worth knowing

- After a cover ends, the covering doctor cannot open the record, including their own notes from the cover. An unsigned note left at expiry needs a new cover to finish it.
- A follow-up set during a cover, under the covering doctor's name, is worked by the front desk after the cover ends.
- A cover's permissions are coarse: any route about treatment needs "treatment", starting a consultation needs "consult", every other change needs "notes".
- A doctor's calendar now lists only their own and covered patients' bookings.
- The reach query was run on the development MySQL database without the cover table; the cover part is tested on SQLite only.
