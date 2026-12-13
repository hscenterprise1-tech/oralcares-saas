<?php

namespace App\Services\Dental;

use App\Models\AttachedDocument;
use App\Models\Clinic;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;
use App\Models\ClinicEmployee;
use App\Models\ConsentRecord;
use App\Models\Patient;
use App\Models\PatientDentalChart;
use App\Models\PatientProcedure;
use App\Models\PatientTimelineEvent;
use App\Models\PatientToothStatusHistory;
use App\Models\TreatmentPlan;
use App\Models\TreatmentRecord;
use App\Models\User;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\DentalChartService;
use App\Services\Patient\ConsentService;
use App\Services\Patient\PatientAutomation;
use App\Services\Patient\PatientCareGuard;
use App\Services\ProcedureCatalogService;
use App\Services\Treatment\LegacyTreatmentMirror;
use App\TreatmentStatus;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The dental extension's writer (registry extension `odontogram`), on
 * Patient → Encounter:
 *
 * - the chart: each tooth's current condition and surfaces, changed only by
 *   charting a finding in an open consultation (every change is kept in the
 *   tooth's history);
 * - treatment plans: proposed in a consultation, accepted, then worked
 *   through. Completing an item records the procedure in the consultation
 *   where it was done (which billing reads) and writes the tooth's history.
 *
 * Authorisation is the caller's; this class enforces ownership, state and
 * the FDI vocabulary in `config/clinic_dental.php`.
 */
class DentalRecord
{
    public function __construct(
        protected DentalChartService $fdi,
        protected EncounterWorkspace $workspace,
        protected LegacyTreatmentMirror $mirror,
        protected ProcedureCatalogService $catalogue,
    ) {}

    /**
     * The patient's chart, keyed by tooth.
     *
     * @return Collection<int, PatientDentalChart>
     */
    public function chart(Patient $patient): Collection
    {
        return PatientDentalChart::query()->withoutGlobalScopes()
            ->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
            ->orderBy('tooth_number')->get()->keyBy('tooth_number');
    }

    /**
     * @return Collection<int, PatientToothStatusHistory>
     */
    public function toothHistory(Patient $patient, int $tooth): Collection
    {
        return PatientToothStatusHistory::query()->withoutGlobalScopes()
            ->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)->where('tooth_number', $tooth)
            ->with('doctor:id,name')->latest('id')->get();
    }

    /**
     * Everything the patient's record holds about one tooth besides its history: treatment still to do, treatment
     * done, and the images filed against it. The consultation shows it beside the tooth, so the doctor decides
     * with the whole picture and nothing is searched for.
     *
     * @return array{planned: list<array<string, mixed>>, done: list<array<string, mixed>>, images: list<array<string, mixed>>}
     */
    public function toothRecord(Patient $patient, int $tooth): array
    {
        $planned = TreatmentRecord::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)->where('tooth_number', $tooth)
            ->whereNotIn('status', [TreatmentStatus::Completed->value, TreatmentStatus::Aborted->value])
            ->whereHas('plan', fn ($plan) => $plan->whereNotIn('status', TreatmentPlan::CLOSED))
            ->with('plan:id,title,status')->orderBy('id')->get();

        $done = PatientProcedure::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
            ->where('details->tooth_number', $tooth)->latest('performed_at')->limit(10)->get();

        $images = AttachedDocument::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
            ->whereJsonContains('tooth_numbers', $tooth)->latest('id')->limit(12)->get();

        return [
            'planned' => $planned->map(fn (TreatmentRecord $item) => [
                'id' => $item->id, 'description' => $item->description, 'surfaces' => $item->surfaces ?? [], 'status' => $item->status?->value,
                'plan' => $item->plan?->title, 'plan_status' => $item->plan?->status,
            ])->values()->all(),
            'done' => $done->map(fn (PatientProcedure $procedure) => [
                'name' => $procedure->name, 'surfaces' => $procedure->details['surfaces'] ?? [],
                'date' => ($procedure->performed_at ?? $procedure->created_at)?->toIso8601String(),
            ])->values()->all(),
            'images' => $images->map(fn (AttachedDocument $document) => [
                'id' => $document->id, 'name' => $document->file_name, 'type' => $document->document_type, 'date' => ($document->taken_on ?? $document->created_at)?->toIso8601String(),
                'kind_label' => $document->image_kind ? config("clinic_dental.image_kinds.{$document->image_kind}") : null,
                'remark' => collect($document->remarks ?? [])->last()['text'] ?? null,
                'url' => $document->isCleared() ? route('clinic.patients.documents.download', [$patient->id, $document->id, 'inline' => 1]) : null,
            ])->values()->all(),
        ];
    }

    /**
     * Chart a finding on a tooth in this consultation.
     *
     * @param  list<string>  $surfaces
     */
    public function recordFinding(ClinicalEncounter $encounter, int $tooth, string $condition, array $surfaces, ?string $note, ClinicEmployee $doctor): PatientToothStatusHistory
    {
        $surfaces = $this->validate($tooth, $condition, $surfaces);

        return DB::transaction(function () use ($encounter, $tooth, $condition, $surfaces, $note, $doctor) {
            $encounter = $this->lockOpen($encounter);

            $history = $this->chartTooth($encounter, $tooth, $condition, $surfaces, $note, $doctor, PatientToothStatusHistory::FINDING);
            $this->chartTimeline($encounter, $tooth);

            return $history;
        });
    }

    /**
     * One timeline entry per consultation's charting, listing the teeth
     * charted, rather than one entry per tooth.
     */
    private function chartTimeline(ClinicalEncounter $encounter, int $tooth): void
    {
        $event = PatientTimelineEvent::query()->withoutGlobalScopes()
            ->where('clinic_id', $encounter->clinic_id)->where('patient_id', $encounter->patient_id)
            ->where('event_type', 'dental_chart_updated')->where('context->encounter_id', $encounter->id)
            ->lockForUpdate()->first();

        if ($event) {
            $context = $event->context;
            $context['teeth'] = array_values(array_unique([...($context['teeth'] ?? []), $tooth]));
            sort($context['teeth']);
            $event->forceFill(['context' => $context])->save();

            return;
        }

        PatientTimelineEvent::create([
            'organization_id' => Clinic::query()->whereKey($encounter->clinic_id)->value('organization_id'),
            'clinic_id' => $encounter->clinic_id,
            'patient_id' => $encounter->patient_id,
            'actor_id' => auth()->id(),
            'event_type' => 'dental_chart_updated',
            'context' => ['encounter_id' => $encounter->id, 'encounter_number' => $encounter->encounter_number, 'teeth' => [$tooth]],
        ]);
    }

    /**
     * @param  list<array{tooth_number?: ?int, surfaces?: list<string>, clinical_procedure_id: int, notes?: ?string, priority?: ?string, expected_duration?: ?string, remarks?: ?string, diagnosis_id?: ?int, sittings?: ?int}>  $items
     */
    public function proposePlan(ClinicalEncounter $encounter, string $title, array $items, ?string $notes, ClinicEmployee $doctor): TreatmentPlan
    {
        if ($items === []) {
            throw new InvalidArgumentException('Add at least one treatment to the plan.');
        }
        app(PatientCareGuard::class)->assertEncounterCanTakeNewCare($encounter);

        return DB::transaction(function () use ($encounter, $title, $items, $notes, $doctor) {
            $encounter = $this->lockOpen($encounter);

            $plan = TreatmentPlan::query()->create([
                'clinic_id' => $encounter->clinic_id,
                'patient_id' => $encounter->patient_id,
                'encounter_id' => $encounter->id,
                'title' => trim($title) === '' ? 'Treatment plan' : trim($title),
                'notes' => $notes,
                'status' => TreatmentPlan::PROPOSED,
                'created_by' => $doctor->id,
            ]);

            foreach (array_values($items) as $index => $item) {
                $this->addItem($plan, $item, $index + 1);
            }

            $this->timeline($plan, 'treatment_plan_proposed', ['item_count' => count($items)]);

            return $this->mirrored($plan);
        });
    }

    /**
     * The plan has been shown to the patient, with its estimate, and waits for the answer. Presenting is its own step: the
     * patient's yes (or no) is recorded after it, never assumed by it.
     */
    public function presentPlan(TreatmentPlan $plan, ClinicEmployee $doctor): TreatmentPlan
    {
        return DB::transaction(function () use ($plan, $doctor) {
            $locked = $this->transition($plan, [TreatmentPlan::PROPOSED], TreatmentPlan::PRESENTED, 'treatment_plan_presented', ['presented_at' => now(), 'presented_by' => $doctor->id]);

            return $this->mirrored($locked);
        });
    }

    /**
     * The patient agrees. How they agreed is recorded with the plan (`consent`: method, and who agreed when it was not the
     * patient); a verbal, written or digital agreement also files the clinic's consent record as evidence. Starting the
     * treatment is a separate step: accepting never starts anything.
     *
     * @param  array{method?: ?string, by?: ?string}|null  $consent  null: accepted in the visit itself, nothing more recorded
     */
    public function acceptPlan(TreatmentPlan $plan, ?array $consent = null, ?User $by = null): TreatmentPlan
    {
        $method = isset($consent['method']) && $consent['method'] !== '' ? (string) $consent['method'] : null;
        if ($method !== null && ! in_array($method, TreatmentPlan::CONSENT_METHODS, true)) {
            throw new InvalidArgumentException('Choose how the patient agreed: verbally, in writing or digitally.');
        }
        $agreedBy = filled($consent['by'] ?? null) ? mb_substr(trim((string) $consent['by']), 0, 120) : null;

        return DB::transaction(function () use ($plan, $method, $agreedBy, $by) {
            $plan = $this->lockPlan($plan);
            if (! in_array($plan->status, [TreatmentPlan::PROPOSED, TreatmentPlan::PRESENTED], true)) {
                throw new DomainException('Only a proposed plan can be accepted.');
            }

            $record = $method !== null && $by !== null ? $this->consentRecord($plan, $method, $by) : null;
            $plan->update([
                'status' => TreatmentPlan::ACCEPTED,
                'accepted_at' => now(),
                'consent_method' => $method ?? TreatmentPlan::CHAIRSIDE,
                'consented_by_name' => $agreedBy,
                'consent_record_id' => $record?->id,
            ]);
            $plan->records()->where('status', TreatmentStatus::Proposed->value)->update(['status' => TreatmentStatus::Planned->value]);
            $this->timeline($plan, 'treatment_plan_accepted', array_filter(['consent' => $method, 'agreed_by' => $agreedBy]));

            return $this->mirrored($plan);
        });
    }

    /**
     * The clinic's own consent record for this plan's treatment, as evidence of the agreement: the dental treatment wording
     * when the clinic asks for it, else its general treatment wording.
     */
    private function consentRecord(TreatmentPlan $plan, string $method, User $by): ?ConsentRecord
    {
        $consents = app(ConsentService::class);
        $clinic = Clinic::query()->findOrFail($plan->clinic_id);
        $types = $consents->types($clinic);
        $type = collect(['dental_treatment', 'treatment'])->first(fn (string $key) => in_array($key, $types, true));
        if ($type === null) {
            return null;
        }
        $patient = Patient::query()->withoutGlobalScopes()->findOrFail($plan->patient_id);

        return $consents->capture($patient, ['type' => $type, 'method' => $method], $by);
    }

    /**
     * The patient is sent elsewhere for this work (a specialist, another clinic). Nothing more is done here: what was
     * still to do is closed, what was done stays recorded.
     */
    public function referPlan(TreatmentPlan $plan, string $to, string $reason): TreatmentPlan
    {
        $to = trim($to);
        if (mb_strlen($to) < 2) {
            throw new InvalidArgumentException('Say who the patient is referred to.');
        }

        return DB::transaction(function () use ($plan, $to, $reason) {
            $locked = $this->transition($plan, [TreatmentPlan::PROPOSED, TreatmentPlan::PRESENTED, ...TreatmentPlan::WORKABLE, TreatmentPlan::PAUSED], TreatmentPlan::REFERRED, 'treatment_plan_referred', ['referred_at' => now(), 'referred_to' => mb_substr($to, 0, 150), 'status_reason' => $this->reason($reason)]);
            $locked->records()->whereNotIn('status', [TreatmentStatus::Completed->value, TreatmentStatus::Aborted->value])->update(['status' => TreatmentStatus::Aborted->value]);

            return $this->mirrored($locked);
        });
    }

    /**
     * Start one treatment of an accepted plan, in this consultation: it is now in progress, with who started it and when. The
     * patient's tooth and diagnosis link stay as planned. Nothing is billed by starting; the sittings and the finish do that.
     */
    public function startItem(TreatmentPlan $plan, TreatmentRecord $item, ClinicalEncounter $encounter, ClinicEmployee $doctor): TreatmentRecord
    {
        return DB::transaction(function () use ($plan, $item, $encounter, $doctor) {
            $plan = $this->lockPlan($plan);
            $encounter = $this->lockOpen($encounter);
            $item = TreatmentRecord::query()->withoutGlobalScopes()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ($item->treatment_plan_id !== $plan->id || $encounter->patient_id !== $plan->patient_id) {
                throw new InvalidArgumentException('That treatment belongs to a different plan or patient.');
            }
            if (! in_array($plan->status, TreatmentPlan::WORKABLE, true)) {
                throw new DomainException($plan->status === TreatmentPlan::PAUSED ? 'This plan is paused. Resume it first.' : 'The patient must accept the plan before a treatment is started.');
            }
            if (! in_array($item->status, [TreatmentStatus::Planned, TreatmentStatus::Proposed, TreatmentStatus::Paused], true)) {
                throw new DomainException($item->status === TreatmentStatus::Started || $item->status === TreatmentStatus::Resumed ? 'This treatment is already in progress.' : 'This treatment is already closed.');
            }

            $item->update(['status' => TreatmentStatus::Started, 'started_at' => $item->started_at ?? now(), 'started_by' => $item->started_by ?? $doctor->id]);
            if ($plan->status === TreatmentPlan::ACCEPTED) {
                $plan->update(['status' => TreatmentPlan::ACTIVE]);
            }
            $this->timeline($plan, 'treatment_started', ['item' => $item->description, 'tooth' => $item->tooth_number, 'encounter_id' => $encounter->id, 'encounter_number' => $encounter->encounter_number, 'doctor' => $doctor->name]);
            $this->mirrored($plan);

            return $item;
        });
    }

    /**
     * What the doctor decided about a treatment that is still to do: its priority, how long it is expected to take, remarks,
     * the diagnosis it answers and how many sittings. Nothing is changed on one that is done or closed.
     *
     * @param  array{priority?: ?string, expected_duration?: ?string, remarks?: ?string, diagnosis_id?: ?int, sittings?: ?int}  $details
     */
    public function updateItem(TreatmentPlan $plan, TreatmentRecord $item, array $details): TreatmentRecord
    {
        return DB::transaction(function () use ($plan, $item, $details) {
            $plan = $this->lockPlan($plan);
            $item = TreatmentRecord::query()->withoutGlobalScopes()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($item->treatment_plan_id !== $plan->id) {
                throw new InvalidArgumentException('That treatment belongs to a different plan.');
            }
            if (in_array($plan->status, TreatmentPlan::CLOSED, true) || in_array($item->status, [TreatmentStatus::Completed, TreatmentStatus::Aborted], true)) {
                throw new DomainException('This treatment is already closed.');
            }

            $changes = $this->details($plan, $details);
            if ($changes !== []) {
                $item->update($changes);
            }

            return $item;
        });
    }

    /**
     * The doctor's own words about a treatment, kept to what the vocabulary allows.
     *
     * @param  array<string, mixed>  $details
     * @return array<string, mixed> only the keys that were given
     */
    private function details(TreatmentPlan $plan, array $details): array
    {
        $changes = [];
        if (array_key_exists('priority', $details)) {
            $priority = filled($details['priority']) ? (string) $details['priority'] : null;
            if ($priority !== null && ! array_key_exists($priority, (array) config('clinic_dental.priorities'))) {
                throw new InvalidArgumentException('Choose a priority from the list.');
            }
            $changes['priority'] = $priority;
        }
        if (array_key_exists('expected_duration', $details)) {
            $changes['expected_duration'] = filled($details['expected_duration']) ? mb_substr(trim((string) $details['expected_duration']), 0, 60) : null;
        }
        if (array_key_exists('remarks', $details)) {
            $changes['remarks'] = filled($details['remarks']) ? mb_substr(trim((string) $details['remarks']), 0, 500) : null;
        }
        if (array_key_exists('diagnosis_id', $details)) {
            $id = filled($details['diagnosis_id']) ? (int) $details['diagnosis_id'] : null;
            if ($id !== null && ! ClinicalDiagnosis::query()->withoutGlobalScopes()->whereKey($id)->where('patient_id', $plan->patient_id)->exists()) {
                throw new InvalidArgumentException('That diagnosis is not this patient\'s.');
            }
            $changes['diagnosis_id'] = $id;
        }
        if (array_key_exists('sittings', $details) && filled($details['sittings'])) {
            $sittings = (int) $details['sittings'];
            if ($sittings < 1 || $sittings > 12) {
                throw new InvalidArgumentException('A treatment takes between 1 and 12 sittings.');
            }
            $changes['sittings_total'] = $sittings > 1 ? $sittings : null;
        }

        return $changes;
    }

    /**
     * Do a planned item in this consultation: the procedure is recorded here
     * (and billed from here), and the tooth takes its new condition.
     *
     * @param  list<string>  $surfaces
     */
    public function completeItem(TreatmentPlan $plan, TreatmentRecord $item, ClinicalEncounter $encounter, ClinicEmployee $doctor, ?string $resultingCondition = null, ?string $note = null, ?float $chargedAmount = null): TreatmentRecord
    {
        return DB::transaction(function () use ($plan, $item, $encounter, $doctor, $resultingCondition, $note, $chargedAmount) {
            $plan = $this->lockPlan($plan);
            $encounter = $this->lockOpen($encounter);

            if ($item->treatment_plan_id !== $plan->id) {
                throw new InvalidArgumentException('That treatment belongs to a different plan.');
            }
            if ($encounter->patient_id !== $plan->patient_id) {
                throw new InvalidArgumentException('The consultation is for a different patient.');
            }
            if (! in_array($plan->status, TreatmentPlan::WORKABLE, true)) {
                throw new DomainException($plan->status === TreatmentPlan::PAUSED ? 'This plan is paused. Resume it first.' : 'Treatment is done from an accepted plan.');
            }
            if (in_array($item->status, [TreatmentStatus::Completed, TreatmentStatus::Aborted], true)) {
                throw new DomainException('This treatment is already closed.');
            }

            $procedure = $this->workspace->addProcedure($encounter, [
                'clinical_procedure_id' => $item->clinical_procedure_id,
                'notes' => trim(($item->tooth_number ? "Tooth {$item->tooth_number}".($item->surfaces ? ' ('.implode('', $item->surfaces).')' : '').'. ' : '').(string) $note) ?: null,
                'details' => ['tooth_number' => $item->tooth_number !== null ? (int) $item->tooth_number : null, 'surfaces' => $item->surfaces, 'treatment_record_id' => $item->id],
            ]);

            if ($chargedAmount !== null) {
                $procedure->forceFill(['charged_amount' => $chargedAmount])->save();
            }

            $item->update([
                'status' => TreatmentStatus::Completed,
                'encounter_id' => $encounter->id,
                'completed_at' => now(),
                'patient_procedure_id' => $procedure->id,
                'started_at' => $item->started_at ?? now(),
                'started_by' => $item->started_by ?? $doctor->id,
            ]);

            if ($item->tooth_number) {
                $condition = $resultingCondition ?? $this->chart(Patient::query()->withoutGlobalScopes()->findOrFail($plan->patient_id))->get($item->tooth_number)?->status ?? 'sound';
                $this->validate((int) $item->tooth_number, $condition, $item->surfaces ?? []);
                $history = $this->chartTooth($encounter, (int) $item->tooth_number, $condition, $item->surfaces ?? [], "Done: {$item->description}", $doctor, PatientToothStatusHistory::TREATMENT);
                $history->forceFill(['treatment_record_id' => $item->id, 'patient_procedure_id' => $procedure->id])->saveQuietly();
            }

            if ($plan->status === TreatmentPlan::ACCEPTED) {
                $plan->update(['status' => TreatmentPlan::ACTIVE]);
            }
            $this->closeIfDone($plan);
            $this->mirrored($plan);

            return $item;
        });
    }

    /**
     * One sitting of a treatment that takes several visits: what was done is recorded in this consultation (and its share of the
     * price billed from here) and the treatment stays open, even after its last sitting. Closing it is the doctor's own act
     * (`completeTreatment`). When the sitting leaves the tooth in a new condition, the chart takes it and keeps the history.
     */
    public function recordSitting(TreatmentPlan $plan, TreatmentRecord $item, ClinicalEncounter $encounter, ClinicEmployee $doctor, string $label, ?float $chargedAmount, ?string $condition = null): PatientProcedure
    {
        return DB::transaction(function () use ($plan, $item, $encounter, $doctor, $label, $chargedAmount, $condition) {
            $plan = $this->lockPlan($plan);
            $encounter = $this->lockOpen($encounter);

            if ($item->treatment_plan_id !== $plan->id || $encounter->patient_id !== $plan->patient_id) {
                throw new InvalidArgumentException('That treatment belongs to a different plan or patient.');
            }
            if (! in_array($plan->status, TreatmentPlan::WORKABLE, true)) {
                throw new DomainException($plan->status === TreatmentPlan::PAUSED ? 'This plan is paused. Resume it first.' : 'Treatment is done from an accepted plan.');
            }
            if (in_array($item->status, [TreatmentStatus::Completed, TreatmentStatus::Aborted], true)) {
                throw new DomainException('This treatment is already closed.');
            }

            $procedure = $this->workspace->addProcedure($encounter, [
                'clinical_procedure_id' => $item->clinical_procedure_id,
                'notes' => trim(($item->tooth_number ? "Tooth {$item->tooth_number}. " : '').$label),
                'details' => ['tooth_number' => $item->tooth_number !== null ? (int) $item->tooth_number : null, 'surfaces' => $item->surfaces, 'treatment_record_id' => $item->id],
            ]);
            if ($chargedAmount !== null) {
                $procedure->forceFill(['charged_amount' => $chargedAmount])->save();
            }

            $item->update(['status' => TreatmentStatus::Started, 'started_at' => $item->started_at ?? now(), 'started_by' => $item->started_by ?? $doctor->id]);
            if ($item->tooth_number && filled($condition)) {
                $this->validate((int) $item->tooth_number, $condition, $item->surfaces ?? []);
                $history = $this->chartTooth($encounter, (int) $item->tooth_number, $condition, $item->surfaces ?? [], "Sitting: {$label}", $doctor, PatientToothStatusHistory::TREATMENT);
                $history->forceFill(['treatment_record_id' => $item->id, 'patient_procedure_id' => $procedure->id])->saveQuietly();
            }
            if ($plan->status === TreatmentPlan::ACCEPTED) {
                $plan->update(['status' => TreatmentPlan::ACTIVE]);
            }
            $this->mirrored($plan);

            return $procedure;
        });
    }

    /**
     * The doctor closes a treatment of several sittings, once every sitting planned is done. It is signed off in an open
     * consultation: the final notes, how it turned out, what the patient is told for after, when they are due back, and the
     * tooth's final condition (charted, with its history). The completion date, the doctor and all of this stay on the
     * treatment for good. Payment has no say in it: the bill may be open on a treatment that is medically complete.
     *
     * @param  array{final_notes?: ?string, outcome?: ?string, post_instructions?: ?string, follow_up_on?: ?string, resulting_condition?: ?string, signed_off?: mixed}  $final
     */
    public function completeTreatment(TreatmentPlan $plan, TreatmentRecord $item, ClinicalEncounter $encounter, ClinicEmployee $doctor, array $final): TreatmentRecord
    {
        return DB::transaction(function () use ($plan, $item, $encounter, $doctor, $final) {
            $plan = $this->lockPlan($plan);
            $encounter = $this->lockOpen($encounter);
            $item = TreatmentRecord::query()->withoutGlobalScopes()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ($item->treatment_plan_id !== $plan->id || $encounter->patient_id !== $plan->patient_id) {
                throw new InvalidArgumentException('That treatment belongs to a different plan or patient.');
            }
            if (in_array($item->status, [TreatmentStatus::Completed, TreatmentStatus::Aborted], true)) {
                throw new DomainException('This treatment is already closed.');
            }
            if (! in_array($plan->status, TreatmentPlan::WORKABLE, true)) {
                throw new DomainException($plan->status === TreatmentPlan::PAUSED ? 'This plan is paused. Resume it first.' : 'The plan is not open for treatment.');
            }
            if (! in_array($item->status, [TreatmentStatus::Started, TreatmentStatus::Resumed], true)) {
                throw new DomainException('Start the treatment before completing it.');
            }

            $sittings = $item->sittings()->get();
            $planned = max(1, (int) $item->sittings_total);
            if ($sittings->isEmpty()) {
                throw new DomainException('Record the sittings first. A treatment done in one visit is completed from the visit.');
            }
            if ($sittings->count() < $planned) {
                $left = $planned - $sittings->count();
                throw new DomainException("{$left} ".($left === 1 ? 'sitting is' : 'sittings are').' still to do before this treatment can be completed.');
            }

            $notes = trim((string) ($final['final_notes'] ?? ''));
            if (mb_strlen($notes) < 3) {
                throw new InvalidArgumentException('Write the final notes.');
            }
            $outcome = (string) ($final['outcome'] ?? '');
            if (! array_key_exists($outcome, (array) config('clinic_dental.outcomes'))) {
                throw new InvalidArgumentException('Say how the treatment turned out.');
            }
            if (! filter_var($final['signed_off'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                throw new InvalidArgumentException('Sign the treatment off to complete it.');
            }
            $followUp = filled($final['follow_up_on'] ?? null) ? CarbonImmutable::parse((string) $final['follow_up_on'])->startOfDay() : null;
            if ($followUp !== null && $followUp->lt(CarbonImmutable::parse(now()->toDateString()))) {
                throw new InvalidArgumentException('The follow-up date cannot be in the past.');
            }

            $item->update([
                'status' => TreatmentStatus::Completed,
                'encounter_id' => $encounter->id,
                'completed_at' => now(),
                'completed_by' => $doctor->id,
                'signed_off_at' => now(),
                'outcome' => $outcome,
                'final_notes' => mb_substr($notes, 0, 2000),
                'post_instructions' => filled($final['post_instructions'] ?? null) ? mb_substr(trim((string) $final['post_instructions']), 0, 2000) : null,
                'follow_up_on' => $followUp?->toDateString(),
                'patient_procedure_id' => $sittings->last()->patient_procedure_id ?? $item->patient_procedure_id,
            ]);

            if ($item->tooth_number) {
                $condition = filled($final['resulting_condition'] ?? null)
                    ? (string) $final['resulting_condition']
                    : ($this->chart(Patient::query()->withoutGlobalScopes()->findOrFail($plan->patient_id))->get($item->tooth_number)?->status ?? 'sound');
                $this->validate((int) $item->tooth_number, $condition, $item->surfaces ?? []);
                $history = $this->chartTooth($encounter, (int) $item->tooth_number, $condition, $item->surfaces ?? [], "Completed: {$item->description}", $doctor, PatientToothStatusHistory::TREATMENT);
                $history->forceFill(['treatment_record_id' => $item->id, 'patient_procedure_id' => $item->patient_procedure_id])->saveQuietly();
            }

            $this->timeline($plan, 'treatment_signed_off', [
                'item' => $item->description, 'tooth' => $item->tooth_number, 'encounter_id' => $encounter->id, 'encounter_number' => $encounter->encounter_number,
                'doctor' => $doctor->name, 'outcome' => $outcome, 'sittings' => $sittings->count(),
            ]);
            $this->closeIfDone($plan);
            $this->mirrored($plan);

            return $item;
        });
    }

    /**
     * Pause an accepted or active plan (the patient travelling, a medical
     * hold). Nothing is done from a paused plan until it is resumed.
     */
    public function pausePlan(TreatmentPlan $plan, string $reason): TreatmentPlan
    {
        return DB::transaction(fn () => $this->mirrored($this->transition($plan, TreatmentPlan::WORKABLE, TreatmentPlan::PAUSED, 'treatment_plan_paused', ['paused_at' => now(), 'status_reason' => $this->reason($reason)])));
    }

    public function resumePlan(TreatmentPlan $plan): TreatmentPlan
    {
        return DB::transaction(function () use ($plan) {
            $locked = $this->lockPlan($plan);
            $started = $locked->records()->where('status', TreatmentStatus::Completed->value)->exists();

            return $this->mirrored($this->transition($locked, [TreatmentPlan::PAUSED], $started ? TreatmentPlan::ACTIVE : TreatmentPlan::ACCEPTED, 'treatment_plan_resumed', ['paused_at' => null, 'status_reason' => null]));
        });
    }

    /** The patient declining a proposed plan. */
    public function declinePlan(TreatmentPlan $plan, string $reason): TreatmentPlan
    {
        return DB::transaction(function () use ($plan, $reason) {
            $locked = $this->transition($plan, [TreatmentPlan::DRAFT, TreatmentPlan::PROPOSED, TreatmentPlan::PRESENTED], TreatmentPlan::DECLINED, 'treatment_plan_declined', ['declined_at' => now(), 'status_reason' => $this->reason($reason)]);
            $locked->records()->whereNotIn('status', [TreatmentStatus::Completed->value, TreatmentStatus::Aborted->value])->update(['status' => TreatmentStatus::Aborted->value]);

            return $this->mirrored($locked);
        });
    }

    /**
     * Stop a plan that will not be finished. Treatment already done stays
     * recorded; what was still to do is aborted.
     */
    public function cancelPlan(TreatmentPlan $plan, string $reason): TreatmentPlan
    {
        return DB::transaction(function () use ($plan, $reason) {
            $locked = $this->transition($plan, [TreatmentPlan::DRAFT, TreatmentPlan::PROPOSED, TreatmentPlan::PRESENTED, ...TreatmentPlan::WORKABLE, TreatmentPlan::PAUSED], TreatmentPlan::CANCELLED, 'treatment_plan_cancelled', ['cancelled_at' => now(), 'status_reason' => $this->reason($reason)]);
            $locked->records()->whereNotIn('status', [TreatmentStatus::Completed->value, TreatmentStatus::Aborted->value])->update(['status' => TreatmentStatus::Aborted->value]);

            return $this->mirrored($locked);
        });
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $changes
     */
    private function transition(TreatmentPlan $plan, array $from, string $to, string $event, array $changes): TreatmentPlan
    {
        return DB::transaction(function () use ($plan, $from, $to, $event, $changes) {
            $locked = $this->lockPlan($plan);
            if (! in_array($locked->status, $from, true)) {
                throw new DomainException("A {$locked->status} plan cannot be moved to {$to}.");
            }

            $locked->update(['status' => $to, ...$changes]);
            $this->timeline($locked, $event, array_filter(['reason' => $changes['status_reason'] ?? null, 'referred_to' => $changes['referred_to'] ?? null]));

            return $locked;
        });
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new InvalidArgumentException('Give a reason.');
        }

        return mb_substr($reason, 0, 500);
    }

    public function cancelItem(TreatmentPlan $plan, TreatmentRecord $item): TreatmentRecord
    {
        return DB::transaction(function () use ($plan, $item) {
            $plan = $this->lockPlan($plan);
            if ($item->treatment_plan_id !== $plan->id) {
                throw new InvalidArgumentException('That treatment belongs to a different plan.');
            }
            if ($item->status === TreatmentStatus::Completed) {
                throw new DomainException('A completed treatment cannot be cancelled.');
            }

            $item->update(['status' => TreatmentStatus::Aborted]);
            $this->closeIfDone($plan);
            $this->mirrored($plan);

            return $item;
        });
    }

    /**
     * @param  array{tooth_number?: ?int, surfaces?: list<string>, clinical_procedure_id: int, notes?: ?string}  $item
     */
    private function addItem(TreatmentPlan $plan, array $item, int $order): TreatmentRecord
    {
        $service = ClinicalProcedure::query()->withoutGlobalScopes()
            ->where('clinic_id', $plan->clinic_id)->whereKey($item['clinical_procedure_id'] ?? 0)->first()
            ?? throw new InvalidArgumentException('Each treatment must be a service from the clinic\'s list.');

        $tooth = $item['tooth_number'] ?? null;
        $surfaces = [];
        if ($tooth !== null) {
            $tooth = (int) $tooth;
            if (! $this->fdi->isValidFdiToothNumber($tooth)) {
                throw new InvalidArgumentException("Tooth {$tooth} is not an FDI tooth number.");
            }
            $surfaces = $this->surfaces($item['surfaces'] ?? []);
        }

        // The estimate is the clinic's own price for the service (the branch's
        // when it has one), from the canonical price versions. An unpriced
        // service stays unpriced, never zero.
        $branchId = ClinicalEncounter::query()->withoutGlobalScopes()->whereKey($plan->encounter_id)->value('branch_id');
        $price = $this->catalogue->effectivePrice($plan->clinic_id, $service, $branchId);

        return $plan->records()->create([
            ...$this->details($plan, array_intersect_key($item, array_flip(['priority', 'expected_duration', 'remarks', 'diagnosis_id', 'sittings']))),
            'clinic_id' => $plan->clinic_id,
            'patient_id' => $plan->patient_id,
            'price' => $price,
            'clinical_procedure_id' => $service->id,
            'code' => $service->code,
            'description' => trim($service->name.(! empty($item['notes']) ? ' — '.trim($item['notes']) : '')),
            'tooth_number' => $tooth,
            'surfaces' => $surfaces ?: null,
            'status' => TreatmentStatus::Proposed,
            'sort_order' => $order,
        ]);
    }

    /**
     * @param  list<string>  $surfaces
     */
    private function chartTooth(ClinicalEncounter $encounter, int $tooth, string $condition, array $surfaces, ?string $note, ClinicEmployee $doctor, string $kind): PatientToothStatusHistory
    {
        $current = PatientDentalChart::query()->withoutGlobalScopes()
            ->where('clinic_id', $encounter->clinic_id)->where('patient_id', $encounter->patient_id)->where('tooth_number', $tooth)
            ->lockForUpdate()->first();

        $history = PatientToothStatusHistory::query()->create([
            'clinic_id' => $encounter->clinic_id,
            'patient_id' => $encounter->patient_id,
            'encounter_id' => $encounter->id,
            'tooth_number' => $tooth,
            'kind' => $kind,
            'status' => $condition,
            'previous_status' => $current?->status,
            'surfaces' => $surfaces ?: null,
            'notes' => ($note = trim((string) $note)) === '' ? null : $note,
            'updated_by_doctor_id' => $doctor->id,
        ]);

        $state = ['status' => $condition, 'surfaces' => $surfaces ?: null, 'notes' => $history->notes, 'encounter_id' => $encounter->id, 'updated_by_doctor_id' => $doctor->id];
        $current
            ? $current->forceFill($state)->save()
            : PatientDentalChart::query()->create(['clinic_id' => $encounter->clinic_id, 'patient_id' => $encounter->patient_id, 'tooth_number' => $tooth, ...$state]);

        return $history;
    }

    /**
     * @param  list<string>  $surfaces
     * @return list<string>
     */
    private function validate(int $tooth, string $condition, array $surfaces): array
    {
        if (! $this->fdi->isValidFdiToothNumber($tooth)) {
            throw new InvalidArgumentException("Tooth {$tooth} is not an FDI tooth number.");
        }
        $definition = config("clinic_dental.conditions.{$condition}") ?? throw new InvalidArgumentException('Unknown tooth condition.');

        $surfaces = $this->surfaces($surfaces);
        if ($surfaces !== [] && ! $definition['surface']) {
            throw new InvalidArgumentException("{$definition['label']} applies to the whole tooth, not to surfaces.");
        }

        return $surfaces;
    }

    /**
     * @param  list<string>  $surfaces
     * @return list<string>
     */
    private function surfaces(array $surfaces): array
    {
        $allowed = array_keys(config('clinic_dental.surfaces'));
        $surfaces = array_values(array_unique(array_map('strtoupper', $surfaces)));
        if (array_diff($surfaces, $allowed) !== []) {
            throw new InvalidArgumentException('Surfaces are M, O, D, B and L.');
        }

        return array_values(array_intersect($allowed, $surfaces));
    }

    /**
     * Every change to a proposal bundle is mirrored into `patient_treatments`,
     * the canonical execution record, in the same transaction.
     */
    private function mirrored(TreatmentPlan $plan): TreatmentPlan
    {
        $this->mirror->mirrorPlan($plan);

        return $plan;
    }

    private function closeIfDone(TreatmentPlan $plan): void
    {
        $open = $plan->records()->whereNotIn('status', [TreatmentStatus::Completed->value, TreatmentStatus::Aborted->value])->exists();
        if (! $open) {
            $plan->update(['status' => TreatmentPlan::COMPLETED, 'completed_at' => now()]);
            $this->timeline($plan, 'treatment_plan_completed', []);
            // The routine check-up after the work is done (`PatientAutomation`), once this is saved.
            DB::afterCommit(fn () => app(PatientAutomation::class)->scheduleRecall($plan));
        }
    }

    private function lockOpen(ClinicalEncounter $encounter): ClinicalEncounter
    {
        /** @var ClinicalEncounter $locked */
        $locked = ClinicalEncounter::query()->withoutGlobalScopes()->whereKey($encounter->id)->lockForUpdate()->firstOrFail();
        if (! $locked->isEditable()) {
            throw new DomainException('This consultation is signed. Chart in an open consultation.');
        }

        return $locked;
    }

    private function lockPlan(TreatmentPlan $plan): TreatmentPlan
    {
        return TreatmentPlan::query()->withoutGlobalScopes()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function timeline(TreatmentPlan $plan, string $event, array $context): void
    {
        PatientTimelineEvent::create([
            'organization_id' => Clinic::query()->whereKey($plan->clinic_id)->value('organization_id'),
            'clinic_id' => $plan->clinic_id,
            'patient_id' => $plan->patient_id,
            'actor_id' => auth()->id(),
            'event_type' => $event,
            'context' => ['treatment_plan_id' => $plan->id, 'title' => $plan->title, ...$context],
        ]);
    }
}
