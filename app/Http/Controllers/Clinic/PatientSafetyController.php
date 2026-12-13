<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientAlert;
use App\Models\PatientClinicalEntry;
use App\Models\PatientMedicalHistory;
use App\Models\PatientTimelineEvent;
use App\PatientStatus;
use App\Services\ClinicContext;
use App\Services\Patient\PatientClinicalEntries;
use App\Support\Clinical\DefaultClinicalCatalogue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Clinical staff managing a patient's safety alerts and medical-history
 * notes from Patient 360. Authorised by `PatientPolicy::writeClinicalData`
 * (clinical.edit, the member's branches, the assigned practitioner).
 *
 * - An alert records who added it; removing one resolves it (who, when),
 *   never deletes it. Only staff-recorded alerts (`manual`, `flag`) are
 *   managed here; the copies kept of allergies and conditions follow their
 *   source records.
 * - Notes record who changed them and when; the previous text goes to the
 *   timeline, so earlier versions stay readable.
 */
class PatientSafetyController extends Controller
{
    public function __construct(private ClinicContext $clinicContext) {}

    public function storeAlert(Request $request, Patient $patient): RedirectResponse
    {
        $this->authorizeWrite($patient);
        $validated = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'severity' => ['required', Rule::in(DefaultClinicalCatalogue::SEVERITIES)],
        ]);

        $alert = $patient->alerts()->create([
            'clinic_id' => $patient->clinic_id,
            'type' => 'manual',
            'description' => trim($validated['description']),
            'severity' => $validated['severity'],
            'created_by' => $request->user()->id,
        ]);
        $this->timeline($patient, $request, 'safety_alert_added', ['alert_id' => $alert->id, 'description' => $alert->description, 'severity' => $alert->severity]);

        return back()->with('success', 'Safety alert added.');
    }

    public function resolveAlert(Request $request, Patient $patient, int $alert): RedirectResponse
    {
        $this->authorizeWrite($patient);
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        /** @var PatientAlert $record */
        $record = $patient->alerts()->whereIn('type', ['manual', 'flag'])->findOrFail($alert);
        $record->forceFill(['resolved_at' => now(), 'resolved_by' => $request->user()->id])->save();
        $this->timeline($patient, $request, 'safety_alert_resolved', ['alert_id' => $record->id, 'description' => $record->description, 'reason' => $validated['reason'] ?? null]);

        return back()->with('success', 'Safety alert removed. It stays in the patient\'s history.');
    }

    public function updateNotes(Request $request, Patient $patient): RedirectResponse
    {
        $this->authorizeWrite($patient);
        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:5000']]);
        DB::transaction(fn () => $this->saveNotes($patient, $request, $validated['notes'] ?? null));

        return back()->with('success', 'Notes saved.');
    }

    /**
     * The whole medical history from the doctor's one form: conditions,
     * medicines the patient takes, allergies, safety alerts, blood group and
     * notes. Each list sent is the full active list (what is left out is
     * resolved and kept as history); a part that is not sent is left alone.
     */
    public function updateHistory(Request $request, Patient $patient, PatientClinicalEntries $entries): RedirectResponse
    {
        $this->authorizeWrite($patient);
        $validated = $request->validate([
            'conditions' => ['sometimes', 'array', 'max:30'],
            'conditions.*.key' => ['nullable', 'string', 'max:64'],
            'conditions.*.label' => ['required', 'string', 'max:160'],
            'medications' => ['sometimes', 'array', 'max:30'],
            'medications.*.label' => ['required', 'string', 'max:160'],
            'allergies' => ['sometimes', 'array', 'max:30'],
            'allergies.*.label' => ['required', 'string', 'max:160'],
            'no_known_allergy' => ['sometimes', 'boolean'],
            'alerts' => ['sometimes', 'array', 'max:20'],
            'alerts.*.id' => ['nullable', 'integer'],
            'alerts.*.text' => ['required', 'string', 'max:255'],
            'blood_group' => ['sometimes', 'nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($patient, $request, $validated, $entries) {
            $clinic = $this->clinicContext->clinic();
            $specialties = DB::table('patient_specialties as ps')->join('clinic_specialties as cs', 'cs.id', '=', 'ps.clinic_specialty_id')
                ->where('ps.clinic_id', $clinic->id)->where('ps.patient_id', $patient->id)->where('ps.status', 'active')->pluck('cs.specialty_key')->all();

            foreach (['conditions' => DefaultClinicalCatalogue::KIND_CONDITION, 'medications' => DefaultClinicalCatalogue::KIND_MEDICATION, 'allergies' => DefaultClinicalCatalogue::KIND_ALLERGY] as $field => $kind) {
                if (! array_key_exists($field, $validated)) {
                    continue;
                }
                $entries->adoptLegacy($patient, $kind);
                // What stays keeps how serious it was and its details: the form only sends names.
                $had = PatientClinicalEntry::withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
                    ->where('kind', $kind)->where('status', PatientClinicalEntry::ACTIVE)->get()->keyBy(fn (PatientClinicalEntry $entry) => mb_strtolower($entry->label));
                $list = collect($validated[$field])->map(function (array $row) use ($had) {
                    $existing = $had->get(mb_strtolower(trim($row['label'])));

                    return ['key' => $row['key'] ?? $existing?->catalogue_key, 'label' => trim($row['label']), 'severity' => $existing?->severity, 'details' => $existing?->details];
                })->all();
                $prepared = $entries->prepare($patient->clinic_id, $kind, $list, $field, $specialties, $entries->activeKeys($patient, $kind));
                if ($entries->replace($patient, $kind, $prepared, 'clinical', $request->user())) {
                    $this->timeline($patient, $request, 'clinical_entries_updated', ['kind' => $kind, 'updated_by' => $request->user()->name]);
                }
            }

            if (array_key_exists('allergies', $validated) || array_key_exists('no_known_allergy', $validated)) {
                $recorded = ($validated['allergies'] ?? $entries->allergyLabels($patient)) !== [];
                $patient->profile()->updateOrCreate([], [
                    'clinic_id' => $patient->clinic_id,
                    'organization_id' => $clinic->organization_id,
                    'allergy_status' => $recorded ? 'recorded' : (($validated['no_known_allergy'] ?? false) ? 'none_known' : null),
                ]);
            }

            if (array_key_exists('alerts', $validated)) {
                $this->syncAlerts($patient, $request, $validated['alerts']);
            }
            if (array_key_exists('blood_group', $validated) && $patient->blood_group !== $validated['blood_group']) {
                $patient->forceFill(['blood_group' => $validated['blood_group']])->save();
            }
            if (array_key_exists('notes', $validated)) {
                $this->saveNotes($patient, $request, $validated['notes']);
            }
        });

        return back()->with('success', 'Medical history saved.');
    }

    /**
     * The staff-recorded alerts become exactly this list: a row that keeps its
     * id stays as it is, one left out is resolved, one without an id is new.
     *
     * @param  list<array{id?: ?int, text: string}>  $rows
     */
    private function syncAlerts(Patient $patient, Request $request, array $rows): void
    {
        $current = $patient->alerts()->whereIn('type', ['manual', 'flag'])->get();
        $kept = $current->whereIn('id', collect($rows)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all());

        foreach ($current->diff($kept) as $record) {
            $record->forceFill(['resolved_at' => now(), 'resolved_by' => $request->user()->id])->save();
            $this->timeline($patient, $request, 'safety_alert_resolved', ['alert_id' => $record->id, 'description' => $record->description, 'reason' => null]);
        }

        $known = $kept->map(fn (PatientAlert $alert) => mb_strtolower($alert->description))->all();
        foreach ($rows as $row) {
            $text = trim($row['text']);
            if (! empty($row['id']) || in_array(mb_strtolower($text), $known, true)) {
                continue;
            }
            $known[] = mb_strtolower($text);
            $alert = $patient->alerts()->create(['clinic_id' => $patient->clinic_id, 'type' => 'manual', 'description' => $text, 'severity' => 'high', 'created_by' => $request->user()->id]);
            $this->timeline($patient, $request, 'safety_alert_added', ['alert_id' => $alert->id, 'description' => $text, 'severity' => 'high']);
        }
    }

    /** New notes, with who and when; the earlier text goes to the timeline. */
    private function saveNotes(Patient $patient, Request $request, ?string $text): void
    {
        $notes = trim((string) $text) === '' ? null : trim((string) $text);
        $history = PatientMedicalHistory::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)->lockForUpdate()->first()
            ?? new PatientMedicalHistory(['clinic_id' => $patient->clinic_id, 'organization_id' => $this->clinicContext->clinic()?->organization_id, 'patient_id' => $patient->id]);
        $previous = $history->notes;
        if ($previous === $notes) {
            return;
        }
        $history->forceFill(['notes' => $notes, 'notes_updated_by' => $request->user()->id, 'notes_updated_at' => now()])->save();
        $this->timeline($patient, $request, 'medical_notes_updated', ['previous' => $previous]);
    }

    private function authorizeWrite(Patient $patient): void
    {
        $clinic = $this->clinicContext->clinic();
        abort_unless($clinic && $patient->clinic_id === $clinic->id, 404);
        $this->authorize('writeClinicalData', $patient);
        abort_unless(in_array($patient->status?->value ?? PatientStatus::Active->value, PatientStatus::working(), true), 403, 'Merged records are read-only.');
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function timeline(Patient $patient, Request $request, string $event, array $context): void
    {
        PatientTimelineEvent::create([
            'organization_id' => $this->clinicContext->clinic()?->organization_id,
            'clinic_id' => $patient->clinic_id,
            'patient_id' => $patient->id,
            'actor_id' => $request->user()->id,
            'event_type' => $event,
            'context' => [...$context, 'by' => $request->user()->name],
        ]);
    }
}
