# Patient Management — UI rebuild (17–21 December 2026)

Specification: `docs/design-review/patient-management/ui-spec.md`. Nothing committed or pushed. No staging or production was touched, and no migration was run. **No browser audit** (your instruction), so no screen below has been seen on a real display.

**Status (21 December, accepted by the owner): development implementation COMPLETE; release NOT READY** — see "Why not ready". The migration below stays pending until separately approved. The browser audit is consolidated, after all Dental modules.

## Screen by screen

| # | Screen | State | Where |
|---|---|---|---|
| 1–3 | Directory, search, filters, sorting | Rebuilt | `Patients/Index.tsx` |
| 4 | New patient registration (full page) | Rebuilt | `Patients/Create.tsx` |
| 5 | Repeat patient: search, patient banner, care choice, dental and physio check-in | Rebuilt | `Reception/intake/RepeatCaseSteps.tsx` |
| 6–8 | Patient 360 header, tabs, overview, personal details | Rebuilt | `patient360/record/`, `Patients/Edit.tsx` |
| 9 | Medical history (view and form) | Rebuilt | `patient360/shared/MedicalProfile.tsx` |
| 10 | Dental history | Rebuilt | `tabs/DentalTab.tsx`, `tabs/SpecialtyRecords.tsx` |
| 11 | Allergies and alerts | Rebuilt | header and medical history |
| 12 | Documents, X-rays, reports, consents | Rebuilt | `tabs/DocumentsTab.tsx`, `tabs/ImagingPanel.tsx` |
| 13 | Clinical records and physiotherapy | Rebuilt | `tabs/ClinicalTab.tsx`, `tabs/PhysioRecord.tsx` |
| 14 | Treatment: plans, sittings, lab, cases, procedures | Rebuilt | `tabs/TreatmentTab.tsx`, `TreatmentPlans.tsx`, `LabCases.tsx`, `CasesPanel.tsx` |
| 15 | Prescriptions | Rebuilt | `tabs/PrescriptionsTab.tsx` |
| 16 | Appointments and visit history | Rebuilt | `tabs/AppointmentsTab.tsx` |
| 17 | Billing and advance | Rebuilt | `tabs/BillingTab.tsx`, `v2/AdvanceCard.tsx` |
| 18 | Follow-ups | Rebuilt | `tabs/FollowUpsTab.tsx` |
| 19–20 | Family, assign doctor | Rebuilt | `record/FamilyTab.tsx`, `v2/AssignDoctorDialog.tsx` |
| 21–23 | Duplicates, merge, undo merge | Rebuilt; undo needs the migration | `v2/MergePatientDialog.tsx` |
| 24–25 | Branch sharing and withdrawal | Rebuilt | `record/BranchAccessDialog.tsx` |
| 26–27 | Delete, restore | Rebuilt | `v2/DeletePatientDialog.tsx`, `Patients/Deleted.tsx` |
| 28 | Activity: timeline, messages, requests, who looked | Rebuilt | `tabs/ActivityTab.tsx` |
| 29 | Registration field settings: fields, safety, lists, templates, preview | Rebuilt | `Settings/PatientForm.tsx`, `Settings/patient-form/` |
| — | Print and send | Rebuilt | `shared/PrintSend.tsx` |

Kept on purpose:

- **Front desk New Case / Repeat Case flow.** `ReceptionIntakeDialog` keeps the state, rules and requests. Only the Repeat Case step layouts and its two footer buttons changed. New Case, the search used before it, and the shared payment panel are unchanged.
- **Tooth drawings** (`ArchChart`, `Odontogram`) are the same graphics inside new layouts.
- Approvals and Doctor cover screens were not part of this.

The shared parts are `clinic/patients/kit.tsx` (cards, buttons, dialogs) and `clinic/patients/records.tsx` (figures, segmented switch, table that becomes cards, dated rows).

## Behaviour notes

- Same tabs for every role; each appears only if the server opened its sections. Old `?tab=` links still land.
- Each tab shows one part at a time behind a switch (for example Documents: Files, X-rays, Reports, Consents) instead of stacking everything.
- Plans, lab cases and prescriptions were two near-copies (dentist and everyone else); each is now one component. Non-dentists still do not see the dentist's repeat or visit links.
- A non-dentist who has plans or lab work sees them under Dental Chart, as before.
- Deleted patients are at `/clinic/patients/deleted`.
- A branch share can be withdrawn only if that branch has recorded nothing. A merge can be undone only while nothing new has been recorded on the kept record.

## Permissions and patient data isolation

No backend or permission code changed in this round; the screens read the same endpoints.

- All 171 clinic routes that name a patient or a patient's record are behind the clinic portal and clinic context, which runs the patient reach guard for doctors (`RequireClinicContext` → `EnsurePatientReach`).
- 54 of them check permission inside the handler rather than on the route. A source scan found a permission check in every one. A scan shows a check exists, not that it is correct; the behaviour is covered by the feature tests.

## Migration awaiting your approval (not run)

File: `database/migrations/2026_12_17_140000_add_reversal_to_patient_merges_table.php`

**Up (MySQL, previewed with `--pretend`):**

1. add index `patient_merges_source_index (source_patient_id, clinic_id)`
2. drop unique index `patient_merges_source_unique`
3. add `reverted_at` (nullable)
4. add `reverted_by` (nullable)
5. foreign key `reverted_by` → `users.id`, set null on delete

No existing row is changed. The development database has 0 rows in `patient_merges`. Until it runs, **Undo merge is simply not offered**; everything else works.

**Before running:** back up the database to `C:\Projects\oralcares-backups` (at minimum the `patient_merges` table).

**Run only this file** — nine older migrations are also pending on the development database:

```powershell
php artisan migrate --path=database/migrations/2026_12_17_140000_add_reversal_to_patient_merges_table.php
```

**Rollback:**

```powershell
php artisan migrate:rollback --path=database/migrations/2026_12_17_140000_add_reversal_to_patient_merges_table.php
```

**The methods, as written:**

```php
public function up(): void
{
    Schema::table('patient_merges', function (Blueprint $table) {
        // The source foreign key needs an index of its own before the unique one goes (MySQL).
        $table->index(['source_patient_id', 'clinic_id'], 'patient_merges_source_index');
    });
    Schema::table('patient_merges', function (Blueprint $table) {
        $table->dropUnique('patient_merges_source_unique');
        $table->timestamp('reverted_at')->nullable();
        $table->foreignId('reverted_by')->nullable()->constrained('users')->nullOnDelete();
    });
}

public function down(): void
{
    Schema::table('patient_merges', function (Blueprint $table) {
        $table->dropConstrainedForeignId('reverted_by');
        $table->dropColumn('reverted_at');
        // Fails if a record has since been merged twice; that history must be kept.
        $table->unique('source_patient_id', 'patient_merges_source_unique');
    });
    Schema::table('patient_merges', function (Blueprint $table) {
        $table->dropIndex('patient_merges_source_index');
    });
}
```

**Index changes:**

| Index | Before | After `up()` | After `down()` |
|---|---|---|---|
| `patient_merges_source_unique` (`source_patient_id`) | present | dropped | restored |
| `patient_merges_source_index` (`source_patient_id`, `clinic_id`) | absent | added | dropped |
| `patient_merges_survivor_index` (`clinic_id`, `survivor_patient_id`) | present | unchanged | unchanged |

While the unique index is gone, "one merge in force per record" is kept by the service, not the database.

`down()` drops the two columns and the foreign key, restores the unique index, then drops the plain index. Its risks:

- It fails if any record has been merged twice (after an undo). Check first: `SELECT source_patient_id FROM patient_merges GROUP BY source_patient_id HAVING COUNT(*) > 1;` — if rows come back, do not roll back; keep the history.
- Dropping `reverted_at` loses the fact that a merge was undone. If any undo has happened, export the table before rolling back.

MySQL does not wrap these steps in a transaction. If one fails part-way, compare the table's indexes and columns with the list above and complete or undo by hand from the backup.

## Removed files

Replaced screens were deleted. Copies as they were are in `C:\Projects\oralcares-backups\patient-ui-before-rebuild-2026-12-17` (this round: `record-tabs-round2/`).

## Tests

Scope: targeted, per the test policy of 21 December. This round changed only the frontend, but the module is at completion and carries earlier backend changes (permissions, merge undo), so the whole module plus security and tenancy was run once.

| Run | Result |
|---|---|
| `Clinic/` Patients, Reception, Security, Governance, Tenancy, Foundation, Shell, Portal; plus patient registration, UHID, check-in and X-ray feature files | **1,292 passed, 2 skipped, 0 failed** (13,732 assertions) |
| Production frontend build | succeeds |
| TypeScript | only the 18 older errors in `resources/js/ovs/` |

Skipped: the wildcard search test (needs MySQL; tests run on SQLite) and the real-ClamAV scan test (`CLAMAV_TEST_HOST` not set).

Not run: the full project suite (deferred until all Dental modules are complete; a run started earlier this day was stopped part-way and counts for nothing) and the MySQL concurrency tests.

The frontend has no automated tests: the screens are type-checked and built, not clicked.

## Why not ready

1. No screen has been opened in a browser: layout, spacing, responsive behaviour and every button are unverified on a real display.
2. The undo-merge migration is not run.

## For the browser audit

Each role at desktop, laptop, tablet and phone: directory (every view, filters, empty state), add patient (required and hidden fields, a duplicate, a file), edit, every record tab and each of its parts, the dentist's tooth chart and plan actions, merge, undo, branch access, delete, restore, settings tabs and a field's settings, and a full Repeat Case check-in for dental and physio.
