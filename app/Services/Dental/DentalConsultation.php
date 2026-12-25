<?php

namespace App\Services\Dental;

use App\AppointmentSource;
use App\AppointmentStatus;
use App\ClinicPermission;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalOrder;
use App\Models\ClinicalOrderItem;
use App\Models\ClinicalProcedure;
use App\Models\ClinicEmployee;
use App\Models\ClinicQueueItem;
use App\Models\Patient;
use App\Models\PatientClinicalEntry;
use App\Models\PatientDentalChart;
use App\Models\PeriodontalExam;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\TreatmentPlan;
use App\Models\TreatmentRecord;
use App\Models\TreatmentRecordSitting;
use App\Models\User;
use App\Services\Appointments\AppointmentAvailabilityService;
use App\Services\Appointments\AppointmentBookingService;
use App\Services\Appointments\AppointmentSettingsService;
use App\Services\Appointments\DoctorAppointmentBrief;
use App\Services\Billing\EncounterCheckout;
use App\Services\Clinical\Departments;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\Clinical\PrescriptionAllergyCheck;
use App\Services\ClinicalPrescriptionService;
use App\Services\Patient\CrossBranchClinicalAccess;
use App\Services\Patient\Patient360\Patient360Summary;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Patient\PatientClinicalEntries;
use App\Services\ProcedureCatalogService;
use App\Services\Treatment\LegacyTreatmentMirror;
use App\Support\Clinical\DefaultClinicalCatalogue;
use App\Support\ClinicClock;
use App\TreatmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * The dental visit as one screen: the complaint, what the doctor finds on
 * which tooth, the plan, what was done today, and the next visits. It owns
 * no tables: charting, plans and procedures go through `DentalRecord`, the
 * narrative and signature through `EncounterWorkspace`, and what is billed
 * is whatever the signed visit recorded (`EncounterCheckout`).
 */
class DentalConsultation
{
    public const SPECIALTY = 'dental';

    /** Why the patient came: tapped, then written into the chief complaint. */
    public const COMPLAINTS = [
        'pain' => 'Tooth pain', 'sensitivity' => 'Sensitivity', 'swelling' => 'Swelling', 'bleeding' => 'Bleeding gums', 'broken' => 'Broken tooth',
        'missing' => 'Missing tooth', 'chewing' => 'Difficulty chewing', 'cosmetic' => 'Cosmetic concern',
        'cavity' => 'Cavity', 'cleaning' => 'Cleaning', 'breath' => 'Bad breath', 'braces' => 'Braces', 'checkup' => 'Check-up', 'other' => 'Other',
    ];

    private const BOOKING_DAYS = 21;

    /**
     * Treatments that take more than one sitting, as [visits, days between]: the screen offers to book them once the doctor
     * plans them. A service the clinic names differently simply gets none.
     */
    public const SITTINGS = [
        'root canal' => [3, 5], 'rct' => [3, 5], 'pulpectomy' => [2, 5], 'implant' => [3, 14], 'crown' => [2, 7], 'bridge' => [2, 7],
        'veneer' => [2, 7], 'denture' => [3, 7], 'surgical' => [2, 7], 'wisdom' => [2, 7], 'gum' => [2, 7], 'flap' => [2, 7],
    ];

    /**
     * The visits a treatment is made of, by its service name: what each does and the days until the next.
     *
     * @return list<array{name: string, days: int}>
     */
    public static function stagesOf(?string $text): array
    {
        $text = strtolower((string) $text);
        foreach ((array) config('clinic_dental.stages') as $needle => $stages) {
            if (str_contains($text, (string) $needle)) {
                return array_map(fn (array $stage) => ['name' => $stage[0], 'days' => (int) $stage[1]], $stages);
            }
        }

        return [];
    }

    /**
     * The visit names a clinic gave its own services (`metadata.sittings.stages`), by lower-cased service name.
     *
     * @return array<string, list<string>>
     */
    public static function ownStageNames(int $clinicId): array
    {
        return ClinicalProcedure::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)->whereNotNull('metadata')->get(['name', 'metadata'])
            ->filter(fn (ClinicalProcedure $service) => ! empty($service->metadata['sittings']['stages']))
            ->mapWithKeys(fn (ClinicalProcedure $service) => [strtolower(trim($service->name)) => array_values(array_map('strval', (array) $service->metadata['sittings']['stages']))])->all();
    }

    /** @return array{visits: int, step: int} */
    public static function sittingsOf(?string $text): array
    {
        if (($stages = self::stagesOf($text)) !== []) {
            return ['visits' => count($stages), 'step' => max(1, $stages[0]['days'])];
        }
        $text = strtolower((string) $text);
        foreach (self::SITTINGS as $needle => [$visits, $step]) {
            if (str_contains($text, $needle)) {
                return ['visits' => $visits, 'step' => $step];
            }
        }

        return ['visits' => 1, 'step' => 7];
    }

    public function __construct(
        protected DentalRecord $dental,
        protected EncounterWorkspace $workspace,
        protected ProcedureCatalogService $catalogue,
        protected AppointmentAvailabilityService $availability,
        protected AppointmentSettingsService $appointmentSettings,
    ) {}

    /**
     * Everything the screen shows for this visit.
     *
     * @return array<string, mixed>
     */
    public function payload(ClinicalEncounter $encounter, User $user, ?ClinicEmployee $me): array
    {
        $clinic = Clinic::query()->findOrFail($encounter->clinic_id);
        $branch = Branch::query()->withoutGlobalScopes()->findOrFail($encounter->branch_id);
        $patient = Patient::query()->withoutGlobalScopes()->findOrFail($encounter->patient_id);

        // Another branch's visits and gum exams follow the rule for opening that consultation (`CrossBranchClinicalAccess`); each one shown is audited.
        $crossBranch = app(CrossBranchClinicalAccess::class);
        $branchIds = $crossBranch->encounterBranchIds($user, $patient);
        $history = $this->history($patient, $encounter, $user, $branchIds);
        $exams = app(PeriodontalRecord::class)->visibleTo($patient, $user, 6);

        $plans = TreatmentPlan::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('patient_id', $patient->id)
            ->whereIn('status', [TreatmentPlan::PROPOSED, TreatmentPlan::PRESENTED, TreatmentPlan::ACCEPTED, TreatmentPlan::ACTIVE])
            ->with(['records' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'), 'records.sittings', 'records.diagnosis' => fn ($query) => $query->withoutGlobalScopes()])->latest('id')->limit(10)->get();

        $ownStages = self::ownStageNames($clinic->id);
        // Services whose visits the clinic has set itself, by name (a plan item carries the name it was planned under).
        $ownSittings = ClinicalProcedure::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->whereNotNull('metadata')->get(['id', 'name', 'metadata'])
            ->filter(fn (ClinicalProcedure $service) => isset($service->metadata['sittings']))
            ->mapWithKeys(fn (ClinicalProcedure $service) => [strtolower(trim($service->name)) => self::sittingsFor($service)])->all();

        return [
            'consultation' => [
                'complaint' => $encounter->chief_complaint,
                // What the doctor typed beside the structured examination (its generated lines are shown from `examination.saved`).
                'findings' => $this->typedExamination($encounter),
                'advice' => $encounter->follow_up_note,
                'diagnoses' => $encounter->diagnoses()->withoutGlobalScopes()->orderByDesc('is_primary')->pluck('description')->all(),
            ],
            // Treatments already started on earlier visits: where each stands, so the doctor resumes without searching.
            'continuing' => $plans->flatMap(fn (TreatmentPlan $plan) => $plan->records->map(fn (TreatmentRecord $item) => [$plan, $item]))
                ->filter(fn (array $pair) => $pair[1]->sittings->isNotEmpty() && ! in_array($pair[1]->status, [TreatmentStatus::Completed, TreatmentStatus::Aborted], true))
                ->map(function (array $pair) use ($ownStages, $encounter) {
                    [$plan, $item] = $pair;
                    $progress = $this->progress($item, $ownStages);

                    return [
                        'id' => $item->id, 'label' => $item->description, 'tooth' => $item->tooth_number !== null ? (int) $item->tooth_number : null, ...$progress,
                        // Every sitting planned is done: the doctor signs the treatment off (it is not closed by its last sitting).
                        'finish_url' => $progress['all_done'] && ! $encounter->isFinalized() && in_array($plan->status, TreatmentPlan::WORKABLE, true)
                            ? route('clinic.consultations.dental.plans.items.finish', [$encounter, $plan, $item]) : null,
                        'final_condition' => self::resultingCondition($item),
                    ];
                })
                ->values()->all(),
            'outcomes' => collect(config('clinic_dental.outcomes'))->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all(),
            'complaints' => collect(self::COMPLAINTS)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all(),
            // The patient and the visit at a glance: who sees them, why they are here now, when they were last seen, what is open.
            'context' => $this->context($encounter, $plans, $history),
            // The clinical examination: its parts, and what was recorded (a signed visit shows exactly that).
            'examination' => [
                'parts' => collect(config('clinic_dental.examination'))->map(fn (array $part, string $key) => ['key' => $key, 'label' => $part['label'], 'link' => $part['link'], 'presets' => $part['presets'], 'grades' => $part['grades'] ?? null])->values()->all(),
                'regions' => config('clinic_dental.regions'),
                'saved' => array_values((array) $encounter->examination_findings),
            ],
            'diagnosis' => [
                'saved' => $encounter->diagnoses()->withoutGlobalScopes()->orderByDesc('is_primary')->orderBy('id')->get()->map(fn ($diagnosis) => [
                    'description' => $diagnosis->description, 'status' => $diagnosis->status,
                    'teeth' => array_map('intval', (array) ($diagnosis->details['teeth'] ?? [])), 'severity' => $diagnosis->details['severity'] ?? null,
                    'priority' => $diagnosis->details['priority'] ?? null, 'procedure_id' => $diagnosis->details['procedure']['id'] ?? null,
                    'procedure' => $diagnosis->details['procedure']['name'] ?? null, 'notes' => $diagnosis->details['notes'] ?? null,
                ])->values()->all(),
                'severities' => collect(config('clinic_dental.severities'))->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all(),
                'priorities' => collect(config('clinic_dental.priorities'))->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all(),
            ],
            'teeth' => $this->dental->chart($patient)->map(fn (PatientDentalChart $tooth) => [
                'tooth' => (int) $tooth->tooth_number, 'status' => $tooth->status, 'surfaces' => $tooth->surfaces ?? [], 'notes' => $tooth->notes,
                'at' => $tooth->updated_at?->toIso8601String(),
            ])->values()->all(),
            'conditions' => config('clinic_dental.conditions'),
            'surfaces' => config('clinic_dental.surfaces'),
            'services' => $this->services($clinic, $branch),
            // Open plans: what was proposed or accepted on earlier visits and is still to do.
            'plans' => $plans->map(fn (TreatmentPlan $plan) => [
                'id' => $plan->id, 'title' => $plan->title, 'status' => $plan->status,
                'estimate_url' => route('clinic.patients.dental.plans.estimate', [$patient->id, $plan->id]),
                // The patient's yes comes before any treatment starts: shown first, then accepted (and how).
                'present_url' => ! $encounter->isFinalized() && $plan->status === TreatmentPlan::PROPOSED && $user->hasClinicPermission(ClinicPermission::ClinicalEdit)
                    ? route('clinic.patients.dental.plans.transition', [$patient->id, $plan->id, 'present']) : null,
                'accept_url' => ! $encounter->isFinalized() && in_array($plan->status, [TreatmentPlan::PROPOSED, TreatmentPlan::PRESENTED], true)
                    ? route('clinic.consultations.dental.plans.accept', [$encounter, $plan]) : null,
                'can_record_consent' => $user->hasClinicPermission(ClinicPermission::ConsentManage),
                'items' => $plan->records->reject(fn (TreatmentRecord $item) => in_array($item->status, [TreatmentStatus::Completed, TreatmentStatus::Aborted], true))
                    ->map(fn (TreatmentRecord $item) => [
                        'id' => $item->id, 'description' => $item->description, 'tooth' => $item->tooth_number !== null ? (int) $item->tooth_number : null,
                        'surfaces' => $item->surfaces ?? [], 'price' => $item->price !== null ? (float) $item->price : null,
                        'priority' => $item->priority, 'duration' => $item->expected_duration, 'remarks' => $item->remarks, 'diagnosis' => $item->diagnosis?->description,
                        'started_at' => $item->started_at?->toIso8601String(),
                        // The condition the tooth is left in when the treatment is signed off (the doctor may change it).
                        'final_condition' => self::resultingCondition($item),
                        'start_url' => ! $encounter->isFinalized() && in_array($plan->status, TreatmentPlan::WORKABLE, true) && in_array($item->status, [TreatmentStatus::Planned, TreatmentStatus::Paused], true)
                            ? route('clinic.consultations.dental.plans.items.start', [$encounter, $plan, $item]) : null,
                        ...($ownSittings[strtolower(trim((string) $item->description))] ?? self::sittingsOf($item->description)),
                        ...$this->progress($item, $ownStages),
                    ])->values()->all(),
            ])->filter(fn (array $plan) => $plan['items'] !== [])->values()->all(),
            // What this visit has recorded so far (done today), so a reload shows the work.
            'today' => $encounter->procedures()->withoutGlobalScopes()->orderBy('id')->get(['id', 'name', 'quantity', 'details'])
                ->map(fn ($procedure) => ['id' => $procedure->id, 'name' => $procedure->name, 'tooth' => $procedure->details['tooth_number'] ?? null])->values()->all(),
            'history' => $history,
            'booking' => $this->slots($clinic, $branch, $me, $patient),
            // Root canal, implant, braces and lab work: the patient's records, written in this visit.
            'specialty' => app(DentalSpecialtyView::class)->forVisit($encounter, $patient, $user->can('writeExtension', [$encounter, 'odontogram'])),
            'periodontal' => [
                'url' => $user->can('writeExtension', [$encounter, 'odontogram']) ? route('clinic.consultations.dental.periodontal', $encounter) : null,
                'vocabulary' => config('clinic_dental.periodontal'),
                'exams' => $exams->map(fn (PeriodontalExam $exam) => [
                    'id' => $exam->id, 'on' => $exam->created_at?->toIso8601String(), 'by' => $exam->examiner?->name,
                    'bop_percent' => $exam->bop_percent !== null ? (float) $exam->bop_percent : null, 'sites_4mm_plus' => $exam->sites_4mm_plus,
                    'stage' => $exam->stage, 'grade' => $exam->grade,
                ])->values()->all(),
            ],
            'orders' => $this->orders($encounter, $patient, $user),
            // What the doctor must not miss, always on screen: documented allergies and the patient's active conditions.
            'alerts' => $this->alerts($patient),
            // The whole medical history, read and updated from the visit, and what may be printed or sent for this patient.
            'medical' => $this->medical($patient, $user),
            'suggestions' => config('clinic_dental.suggestions'),
            'rx' => [
                'can_prescribe' => $user->hasClinicPermission(ClinicPermission::PrescriptionManage),
                'templates' => config('clinic_dental.prescription_templates'),
                'allergy' => app(PrescriptionAllergyCheck::class)->stateFor($patient),
                'timings' => config('clinic_prescriptions.timings'),
                // Who signs it and when, shown on the screen the way the print will say it.
                'prescriber' => $me ? ['name' => $me->name, 'registration' => $me->practitionerProfile?->registration_number] : null,
                'on' => ClinicClock::now()->toDateString(),
                'previous' => $this->previousPrescriptions($patient, $encounter, $user),
                'issued' => ($issued = $encounter->prescriptions()->withoutGlobalScopes()->where('status', 'finalized')->latest('id')->first(['id', 'prescription_number']))
                    ? ['number' => $issued->prescription_number, 'print_url' => route('clinic.prescriptions.print', $issued->id)] : null,
            ],
            // What signing will do by itself, and after it, what was queued.
            'automation' => app(VisitAutomation::class)->for($encounter),
            'finished' => $encounter->isFinalized(),
            'to_bill' => $encounter->isFinalized()
                ? round(collect(app(EncounterCheckout::class)->lines($encounter))->sum(fn (array $line) => $line['quantity'] * $line['unit_price']), 2)
                : 0.0,
        ];
    }

    /**
     * Finish the visit: notes, the findings charted, the plan made, the work
     * done today recorded, the visit signed, the next visits booked.
     *
     * @param  array<string, mixed>  $input  consultation{complaint,findings,diagnosis,advice}, findings[{tooth,condition,surfaces}],
     *                                       work[{id?, procedure_id?, tooth?, surfaces?, done}], booking{date,time,step,count}
     * @return array{done: int, planned: int, booked: int, booking_problem: ?string}
     */
    public function finish(ClinicalEncounter $encounter, array $input, ClinicEmployee $me, User $by): array
    {
        $consultation = (array) ($input['consultation'] ?? []);
        $findings = array_values((array) ($input['findings'] ?? []));
        $work = array_values((array) ($input['work'] ?? []));
        $examination = self::cleanExamination((array) ($input['examination'] ?? []));
        $diagnoses = $this->cleanDiagnoses($encounter->clinic_id, (array) ($input['diagnoses'] ?? []));
        $hasComplaint = trim((string) ($consultation['complaint'] ?? $encounter->chief_complaint)) !== '' || trim((string) ($consultation['diagnosis'] ?? '')) !== '' || $diagnoses !== [];
        if (! $hasComplaint && $work === [] && $findings === []) {
            throw new InvalidArgumentException('Record why the patient came, a finding, or the work done.');
        }

        $prescription = (array) ($input['prescription'] ?? []);
        $counts = DB::transaction(function () use ($encounter, $consultation, $findings, $work, $me, $by, $prescription, $examination, $diagnoses) {
            $fresh = ClinicalEncounter::query()->withoutGlobalScopes()->findOrFail($encounter->id);
            $notes = array_filter(['chief_complaint' => $consultation['complaint'] ?? null, 'examination' => $consultation['findings'] ?? null,
                'follow_up_note' => $consultation['advice'] ?? null], fn ($value) => $value !== null);
            if ($examination !== []) {
                // The structure is kept, and its readable text leads the examination notes the doctor typed.
                $notes['examination_findings'] = $examination;
                $notes['examination'] = trim(self::examinationText($examination)."\n".trim((string) ($consultation['findings'] ?? '')));
            }
            if ($notes !== []) {
                $this->workspace->autosave($fresh, $notes, (int) $fresh->lock_version);
            }
            if ($diagnoses !== []) {
                // Several diagnoses, each with its teeth, severity, priority and proposed procedure; the first is the primary one.
                foreach ($diagnoses as $diagnosis) {
                    if (! $fresh->diagnoses()->withoutGlobalScopes()->where('description', $diagnosis['description'])->exists()) {
                        $this->workspace->addDiagnosis($fresh, ['description' => $diagnosis['description'], 'status' => $diagnosis['status'], 'details' => $diagnosis['details']]);
                    }
                }
            } else {
                // "Dental caries, Dental abscess" is two diagnoses, the first the primary one, so each can be reported and coded on its own.
                foreach (array_unique(array_filter(array_map('trim', preg_split('/[,;\n]+/', (string) ($consultation['diagnosis'] ?? '')) ?: []))) as $diagnosis) {
                    if (! $fresh->diagnoses()->withoutGlobalScopes()->where('description', $diagnosis)->exists()) {
                        $this->workspace->addDiagnosis($fresh, ['description' => $diagnosis, 'status' => 'confirmed']);
                    }
                }
            }

            foreach ($findings as $finding) {
                $this->dental->recordFinding($fresh->fresh(), (int) $finding['tooth'], (string) $finding['condition'], (array) ($finding['surfaces'] ?? []), $finding['note'] ?? null, $me);
            }

            [$done, $planned] = $this->work($fresh->fresh(), $work, $me);
            // Written before the visit is signed: signing settles any draft left open.
            $this->prescribe($fresh->fresh(), $prescription, $me, $by);

            $locked = ClinicalEncounter::query()->withoutGlobalScopes()->whereKey($encounter->id)->lockForUpdate()->firstOrFail();
            if (trim((string) $locked->chief_complaint) === '' && ! $locked->diagnoses()->withoutGlobalScopes()->exists()) {
                $locked->forceFill(['chief_complaint' => $done > 0 ? 'Dental treatment' : 'Dental consultation'])->save();
            }
            $this->workspace->finalize($locked->fresh(), $me);

            return [$done, $planned];
        });

        [$booked, $problem] = $this->book($encounter, $me, $by, $input['booking'] ?? null);
        $this->noteNextVisit($encounter, $me);

        return ['done' => $counts[0], 'planned' => $counts[1], 'booked' => $booked, 'booking_problem' => $problem];
    }

    /**
     * The patient and visit at a glance, for the strip under the header: the doctor, the booking this visit answers, the last
     * visit and the treatments still open.
     *
     * @param  Collection<int, TreatmentPlan>  $plans  the patient's open plans, with their items
     * @return array<string, mixed>
     */
    private function context(ClinicalEncounter $encounter, Collection $plans, array $history): array
    {
        $booking = ClinicQueueItem::query()->withoutGlobalScopes()->where('encounter_id', $encounter->id)->with('appointment')->latest('id')->first()?->appointment;
        $last = $history[0] ?? null;

        return [
            'doctor' => $encounter->doctor()->withoutGlobalScopes()->value('name'),
            'appointment' => $booking ? [
                'at' => $booking->scheduled_at?->format('Y-m-d\TH:i:s'),
                'type' => DoctorAppointmentBrief::typeLabel($booking->appointment_type),
            ] : null,
            'previous_visit' => $last ? ['date' => $last['date'], 'complaint' => $last['complaint'], 'doctor' => $last['doctor'], 'work' => $last['work']] : null,
            'open_plans' => $plans->map(fn (TreatmentPlan $plan) => [
                'title' => $plan->title, 'status' => $plan->status,
                'open' => $plan->records->reject(fn (TreatmentRecord $item) => in_array($item->status, [TreatmentStatus::Completed, TreatmentStatus::Aborted], true))->count(),
            ])->filter(fn (array $plan) => $plan['open'] > 0)->values()->all(),
        ];
    }

    /**
     * The examination as the doctor entered it, kept to what the vocabulary allows: a part of the examination, a finding in
     * words, and what it is tied to (a tooth or a region; mobility also a grade).
     *
     * @param  array<int, mixed>  $rows
     * @return list<array{part: string, finding: string, tooth: ?int, region: ?string, grade: ?string}>
     */
    public static function cleanExamination(array $rows): array
    {
        $parts = (array) config('clinic_dental.examination');
        $clean = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            $part = (string) ($row['part'] ?? '');
            $finding = trim((string) ($row['finding'] ?? ''));
            if (! isset($parts[$part]) || $finding === '') {
                continue;
            }
            $tooth = isset($row['tooth']) && $row['tooth'] !== '' ? (int) $row['tooth'] : null;
            $grade = isset($row['grade']) && array_key_exists((string) $row['grade'], (array) ($parts[$part]['grades'] ?? [])) ? (string) $row['grade'] : null;
            $clean[] = [
                'part' => $part,
                'finding' => mb_substr($finding, 0, 300),
                'tooth' => $tooth !== null && $tooth >= 11 && $tooth <= 85 ? $tooth : null,
                'region' => filled($row['region'] ?? null) ? mb_substr(trim((string) $row['region']), 0, 60) : null,
                'grade' => $grade,
            ];
        }

        return array_slice($clean, 0, 60);
    }

    /** The examination notes without the lines generated from the structured examination. */
    private function typedExamination(ClinicalEncounter $encounter): ?string
    {
        $saved = array_values((array) $encounter->examination_findings);
        $text = (string) $encounter->examination;
        $generated = $saved === [] ? '' : self::examinationText($saved);
        if ($generated !== '' && str_starts_with($text, $generated)) {
            $text = trim(substr($text, strlen($generated)));
        }

        return $text === '' ? null : $text;
    }

    /**
     * The examination as the lines a reader of the record expects, one part at a time.
     *
     * @param  list<array{part: string, finding: string, tooth: ?int, region: ?string, grade: ?string}>  $examination
     */
    public static function examinationText(array $examination): string
    {
        $parts = (array) config('clinic_dental.examination');

        return collect($examination)->groupBy('part')->map(function (Collection $rows, string $part) use ($parts) {
            $lines = $rows->map(function (array $row) use ($parts, $part) {
                $where = $row['tooth'] !== null ? 'tooth '.$row['tooth'] : $row['region'];
                $grade = $row['grade'] !== null ? ($parts[$part]['grades'][$row['grade']] ?? null) : null;

                return $row['finding'].($grade ? ' ('.$grade.')' : '').($where ? ' — '.$where : '');
            });

            return ($parts[$part]['label'] ?? $part).': '.$lines->implode('; ');
        })->implode("\n");
    }

    /**
     * Diagnoses as entered: a name, the teeth it affects, how severe, how soon, what is proposed and a note. Rows without a name
     * are dropped; the first is the primary one.
     *
     * @param  array<int, mixed>  $rows
     * @return list<array{description: string, status: string, details: array<string, mixed>}>
     */
    private function cleanDiagnoses(int $clinicId, array $rows): array
    {
        $clean = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            $description = mb_substr(trim((string) ($row['description'] ?? '')), 0, 255);
            if ($description === '') {
                continue;
            }
            $procedure = filled($row['procedure_id'] ?? null)
                ? ClinicalProcedure::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)->whereKey((int) $row['procedure_id'])->first(['id', 'name'])
                : null;
            $details = array_filter([
                'teeth' => array_values(array_unique(array_filter(array_map('intval', (array) ($row['teeth'] ?? [])), fn (int $tooth) => $tooth >= 11 && $tooth <= 85))),
                'severity' => array_key_exists((string) ($row['severity'] ?? ''), (array) config('clinic_dental.severities')) ? (string) $row['severity'] : null,
                'priority' => array_key_exists((string) ($row['priority'] ?? ''), (array) config('clinic_dental.priorities')) ? (string) $row['priority'] : null,
                'procedure' => $procedure ? ['id' => $procedure->id, 'name' => $procedure->name] : null,
                'notes' => filled($row['notes'] ?? null) ? mb_substr(trim((string) $row['notes']), 0, 500) : null,
            ], fn ($value) => $value !== null && $value !== []);
            $clean[] = ['description' => $description, 'status' => ($row['status'] ?? 'confirmed') === 'provisional' ? 'provisional' : 'confirmed', 'details' => $details];
        }

        return array_slice($clean, 0, 20);
    }

    /**
     * Where a multi-visit treatment stands: its stages with done / next / later, and what the doctor wrote last time.
     *
     * @return array{sittings_total: ?int, sittings_done: int, next_stage: ?string, last_note: ?string, last_date: ?string, last_materials: ?string, last_plan: ?string, last_instructions: ?string, all_done: bool, stages: list<array{name: string, state: string}>}
     */
    private function progress(TreatmentRecord $item, array $ownStages = []): array
    {
        $done = $item->sittings->count();
        $names = $ownStages[strtolower(trim((string) $item->description))] ?? array_column(self::stagesOf($item->description), 'name');
        $total = $item->sittings_total !== null ? (int) $item->sittings_total : (count($names) > 1 ? count($names) : null);
        $stages = [];
        for ($i = 1; $i <= max($total ?? 0, $done); $i++) {
            $stages[] = ['name' => $names[$i - 1] ?? 'Sitting '.$i, 'state' => $i <= $done ? 'done' : ($i === $done + 1 ? 'next' : 'later')];
        }
        $last = $item->sittings->last();

        return [
            'sittings_total' => $total,
            'sittings_done' => $done,
            'next_stage' => collect($stages)->firstWhere('state', 'next')['name'] ?? null,
            'last_note' => $last?->note,
            'last_date' => $last?->done_at?->toDateString(),
            // What the doctor left for this sitting: the work still to do and what the patient was told.
            'last_materials' => $last?->materials,
            'last_plan' => $last?->next_plan,
            'last_instructions' => $last?->next_instructions,
            'all_done' => $total !== null && $total > 1 && $done >= $total,
            'stages' => $stages,
        ];
    }

    private function medical(Patient $patient, User $user): array
    {
        $context = app(Patient360Summary::class)->context($patient, $user);

        return [
            'record' => [
                'conditions' => collect($context['medical_conditions'])->map(fn (array $row) => Arr::only($row, ['key', 'label', 'recorded_on', 'recorded_by']))->values(),
                'alerts' => $context['alerts'],
                'medications' => $context['medications']['reported'],
                // What this clinic prescribed in the last 30 days, beside what the patient says they take.
                'recent_medicines' => collect($context['medications']['prescribed'])->pluck('name')->values()->all(),
                'allergies' => $context['allergies'],
                'no_known_allergy' => $context['no_known_allergy'],
                'blood_group' => $patient->blood_group,
                'notes' => $context['medical_notes'],
                'notes_by' => $context['medical_notes_updated_by'],
                'notes_on' => $context['medical_notes_updated_on'],
            ],
            'editor' => $user->can('writeClinicalData', $patient)
                ? [
                    'url' => route('clinic.patients.medical-history.update', $patient, false),
                    'custom_allowed' => ! app(PatientClinicalEntries::class)->conditionsFromCatalogue($patient->clinic_id),
                ] : null,
            'print_send_url' => $user->can('view', $patient) ? route('clinic.patients.print-and-send', $patient, false) : null,
        ];
    }

    /**
     * @return list<array{kind: string, label: string}>
     */
    private function alerts(Patient $patient): array
    {
        $allergies = collect(app(PrescriptionAllergyCheck::class)->stateFor($patient)['allergies'])
            ->map(fn (array $allergy) => ['kind' => 'allergy', 'label' => $allergy['label']]);
        // Precautions staff recorded ("on blood thinners"): the doctor must see them before treating.
        $precautions = app(Patient360Summary::class)->safetyAlerts($patient)->take(8)
            ->map(fn (array $alert) => ['kind' => 'alert', 'label' => $alert['text'], 'severity' => $alert['severity']]);
        $conditions = PatientClinicalEntry::withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
            ->where('kind', DefaultClinicalCatalogue::KIND_CONDITION)->where('status', PatientClinicalEntry::ACTIVE)->orderBy('label')->limit(8)->pluck('label')
            ->map(fn (string $label) => ['kind' => 'condition', 'label' => $label]);

        return $allergies->concat($precautions)->concat($conditions)->values()->all();
    }

    /**
     * The patient's earlier prescriptions the doctor may read, newest first, with each medicine as written so it can be repeated.
     * A cancelled one is shown (it is part of the history) but cannot be repeated: it was withdrawn.
     *
     * @return list<array<string, mixed>>
     */
    private function previousPrescriptions(Patient $patient, ClinicalEncounter $encounter, User $user): array
    {
        return app(Patient360Summary::class)->prescriptions($patient)->where('status', '!=', Prescription::DRAFT)->where('encounter_id', '!=', $encounter->id)
            ->with(['items', 'prescribingDoctor:id,name'])->latest('id')->limit(6)->get()
            ->filter(fn (Prescription $rx) => $user->can('view', $rx))
            ->map(fn (Prescription $rx) => [
                'id' => $rx->id, 'number' => $rx->prescription_number, 'status' => $rx->status,
                'date' => ($rx->finalized_at ?? $rx->created_at)?->toDateString(), 'doctor' => $rx->prescribingDoctor?->name,
                'repeatable' => $rx->isFinalized(), 'cancellation_reason' => $rx->cancellation_reason,
                'print_url' => $user->can('print', $rx) ? route('clinic.prescriptions.print', $rx) : null,
                'items' => $rx->items->map(fn (PrescriptionItem $line) => [
                    'drug_name' => $line->drug_name, 'form' => $line->form, 'strength' => $line->strength, 'dosage' => $line->dosage,
                    'frequency' => config("clinic_prescriptions.frequencies.{$line->frequency}") ?? $line->frequency, 'duration' => $line->duration,
                    'quantity' => $line->quantity, 'route' => $line->route, 'timing' => $line->timing, 'instructions' => $line->instructions,
                ])->values()->all(),
            ])->values()->all();
    }

    /**
     * The earlier prescription this one repeats, when the doctor repeated one: it must be this patient's, signed, not cancelled, and
     * readable by the doctor. Anything else is refused, so a repeat is always of a real, valid prescription.
     */
    private function repeatSource(ClinicalEncounter $encounter, mixed $id, User $by): ?Prescription
    {
        if (blank($id)) {
            return null;
        }

        $source = Prescription::query()->withoutGlobalScopes()->where('clinic_id', $encounter->clinic_id)->where('patient_id', $encounter->patient_id)
            ->where('status', Prescription::FINALIZED)->whereKey((int) $id)->first();
        if (! $source || ! $by->can('view', $source)) {
            throw new InvalidArgumentException('That earlier prescription cannot be repeated. Only a signed prescription of this patient that has not been cancelled can.');
        }

        return $source;
    }

    /**
     * The prescription written on the visit screen, issued with the visit. Where the patient has documented allergies the doctor
     * must have said they reviewed them (the same rule as the prescription studio); the review is recorded against the
     * allergy list the screen showed.
     *
     * @param  array<string, mixed>  $prescription  items[{drug_name, dosage, frequency, duration, instructions?}], allergy_fingerprint?
     */
    private function prescribe(ClinicalEncounter $encounter, array $prescription, ClinicEmployee $me, User $by): void
    {
        $items = array_values(array_filter((array) ($prescription['items'] ?? []), fn ($line) => trim((string) ($line['drug_name'] ?? '')) !== ''));
        if ($items === []) {
            return;
        }
        if (! $by->hasClinicPermission(ClinicPermission::PrescriptionManage)) {
            throw new InvalidArgumentException('You cannot write prescriptions at this clinic.');
        }

        $service = app(ClinicalPrescriptionService::class);
        $source = $this->repeatSource($encounter, $prescription['repeated_from'] ?? null, $by);
        $draft = $service->draftFor($encounter, $me);
        if ($source) {
            $draft->forceFill(['details' => [...($draft->details ?? []), 'repeated_from' => ['id' => $source->id, 'number' => $source->prescription_number]]])->save();
        }
        foreach ($items as $line) {
            $service->addItem($draft, $line);
        }
        $state = $service->allergyState($draft);
        if ($state['status'] === PrescriptionAllergyCheck::DOCUMENTED) {
            $service->reviewAllergies($draft, $by, (string) ($prescription['allergy_fingerprint'] ?? ''));
        }
        $service->finalize($draft->fresh(), $me);
    }

    /**
     * What the doctor plans or did: items of an open plan are done in place;
     * new ones done today go on a plan accepted in the visit (the patient is
     * having the treatment), and new ones only planned go on a plan that stays
     * proposed until the patient answers.
     *
     * @param  list<array<string, mixed>>  $work
     * @return array{0: int, 1: int} done today, left on the plan
     */
    private function work(ClinicalEncounter $encounter, array $work, ClinicEmployee $me): array
    {
        $done = 0;
        $planned = 0;
        // New treatments go on two plans: what is done today (the patient is having it, so it is accepted in the visit) and what is only
        // planned, which waits for the patient's answer. Planning a treatment is never the patient agreeing to it.
        $created = [];
        $day = ClinicClock::now()->format('d M Y');
        foreach (['Visit '.$day => true, 'Planned on '.$day => false] as $title => $doneToday) {
            $positions = array_keys(array_filter($work, fn (array $row) => empty($row['id']) && ! empty($row['done']) === $doneToday));
            if ($positions === []) {
                continue;
            }
            $plan = $this->dental->proposePlan($encounter, $title, array_map(fn (int $position) => [
                'clinical_procedure_id' => (int) $work[$position]['procedure_id'], 'tooth_number' => $work[$position]['tooth'] ?? null, 'surfaces' => (array) ($work[$position]['surfaces'] ?? []),
                'notes' => $work[$position]['notes'] ?? null, ...$this->itemDetails($encounter, $work[$position]),
            ], $positions), null, $me);
            foreach ($plan->records()->orderBy('sort_order')->get() as $index => $record) {
                $created[$positions[$index]] = $record;
            }
        }

        foreach ($work as $position => $row) {
            $item = empty($row['id']) ? $created[$position] : TreatmentRecord::query()->withoutGlobalScopes()->where('clinic_id', $encounter->clinic_id)
                ->where('patient_id', $encounter->patient_id)->findOrFail((int) $row['id']);
            $plan = TreatmentPlan::query()->withoutGlobalScopes()->findOrFail($item->treatment_plan_id);
            if (! empty($row['done']) && in_array($plan->status, [TreatmentPlan::PROPOSED, TreatmentPlan::PRESENTED], true)) {
                $plan = $this->dental->acceptPlan($plan);
            }
            if (! empty($row['id']) && ! in_array($plan->status, TreatmentPlan::CLOSED, true) && ! in_array($item->status, [TreatmentStatus::Completed, TreatmentStatus::Aborted], true)) {
                $this->dental->updateItem($plan, $item, $this->itemDetails($encounter, $row));
            }
            // A treatment of several visits remembers how many it was planned for, from the first time it is worked on or planned.
            $visits = max(0, min(8, (int) ($row['visits'] ?? 0)));
            if ($item->sittings_total === null && $visits > 1) {
                $item->update(['sittings_total' => $visits]);
            }
            if (! empty($row['done'])) {
                if ((int) $item->fresh()->sittings_total > 1) {
                    $this->sitting($plan, $item->fresh(), $encounter->fresh(), $me, $row);
                } else {
                    $this->dental->completeItem($plan, $item->fresh(), $encounter->fresh(), $me, $row['condition'] ?? $this->resultingCondition($item), null);
                }
                $done++;
            } else {
                $planned++;
            }
        }

        return [$done, $planned];
    }

    /**
     * What the doctor wrote about a treatment on the visit screen, as the plan keeps it. Only what was sent is returned, so a
     * row that carries nothing leaves the plan's own words alone. The diagnosis is named by its words and found among the
     * patient's own, this visit's first.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function itemDetails(ClinicalEncounter $encounter, array $row): array
    {
        $details = [];
        foreach (['priority' => 'priority', 'duration' => 'expected_duration', 'remarks' => 'remarks'] as $from => $to) {
            if (array_key_exists($from, $row)) {
                $details[$to] = $row[$from];
            }
        }
        if (array_key_exists('diagnosis', $row)) {
            $name = trim((string) $row['diagnosis']);
            $details['diagnosis_id'] = $name === '' ? null : ClinicalDiagnosis::query()->withoutGlobalScopes()
                ->where('patient_id', $encounter->patient_id)->where('description', $name)
                ->orderByRaw('case when encounter_id = ? then 0 else 1 end', [$encounter->id])->orderByDesc('id')->value('id');
        }

        return $details;
    }

    /**
     * Today's visit of a treatment that takes several: recorded once per consultation as a record of its own (the doctor, what was
     * done, the materials, what the next sitting is for) and billed its share of the price (the last visit takes the remainder, so
     * the shares always add up to the price). The treatment stays open after its last sitting: the doctor closes it, with the
     * final notes and a sign-off, either here (`complete`) or from a later visit.
     *
     * @param  array<string, mixed>  $row
     */
    private function sitting(TreatmentPlan $plan, TreatmentRecord $item, ClinicalEncounter $encounter, ClinicEmployee $me, array $row): void
    {
        if ($item->sittings()->where('encounter_id', $encounter->id)->exists()) {
            return;
        }
        $total = (int) $item->sittings_total;
        $number = $item->sittings()->count() + 1;
        if ($number > $total) {
            throw new InvalidArgumentException("All {$total} sittings of {$item->description} are done. Complete the treatment instead of recording another sitting.");
        }
        $names = self::ownStageNames((int) $item->clinic_id)[strtolower(trim((string) $item->description))] ?? array_column(self::stagesOf($item->description), 'name');
        $stage = $names[$number - 1] ?? 'Sitting '.$number;
        $final = $number >= $total;
        $price = $item->price !== null ? (float) $item->price : null;
        $share = $price === null ? null : round($price / $total, 2);
        $charged = $price === null ? null : ($final ? round($price - $share * ($total - 1), 2) : $share);
        $text = fn (string $key, int $max): ?string => filled($row[$key] ?? null) ? mb_substr(trim((string) $row[$key]), 0, $max) : null;
        $note = $text('sitting_note', 500);
        $label = "{$stage}, sitting {$number} of {$total}".($note ? '. '.$note : '');
        $complete = ! empty($row['complete']) ? (array) $row['complete'] : null;
        // Signing the treatment off charts the tooth's final condition itself, so the sitting charts only when it is not the sign-off.
        $condition = $complete === null && filled($row['condition'] ?? null) ? (string) $row['condition'] : null;

        $procedureId = $this->dental->recordSitting($plan, $item, $encounter, $me, $label, $charged, $condition)->id;

        TreatmentRecordSitting::query()->create([
            'clinic_id' => $item->clinic_id, 'treatment_record_id' => $item->id, 'encounter_id' => $encounter->id, 'doctor_id' => $me->id, 'patient_procedure_id' => $procedureId,
            'number' => $number, 'stage' => $stage, 'note' => $note, 'materials' => $text('materials', 300), 'next_plan' => $text('next_plan', 500),
            'next_instructions' => $text('next_instructions', 500), 'charged' => $charged, 'done_at' => now(),
        ]);
        // The treatment lists (today's patients, Patient 360) read the mirrored treatment: bring its visit count up to date.
        app(LegacyTreatmentMirror::class)->mirrorRecord($item->fresh(), $plan->fresh());

        if ($complete !== null) {
            $this->dental->completeTreatment($plan->fresh(), $item->fresh(), $encounter->fresh(), $me, [...$complete, 'resulting_condition' => filled($complete['resulting_condition'] ?? null) ? $complete['resulting_condition'] : ($row['condition'] ?? self::resultingCondition($item))]);
        }
    }

    /**
     * The condition a tooth is left in by a treatment, read from the service: a filling leaves it filled, a root canal root-canal
     * treated, and so on. Null leaves the tooth as charted.
     */
    public static function resultingCondition(TreatmentRecord $item): ?string
    {
        $name = strtolower(($item->code ?? '').' '.($item->description ?? ''));

        return match (true) {
            str_contains($name, 'implant') => 'implant',
            str_contains($name, 'root canal'), str_contains($name, 'rct'), str_contains($name, 'pulpectomy') => 'root_canal',
            str_contains($name, 'extraction'), str_contains($name, 'exodontia') => 'extracted',
            str_contains($name, 'crown'), str_contains($name, 'cap') => 'crown',
            str_contains($name, 'veneer') => 'veneer',
            str_contains($name, 'bridge') => 'bridge',
            str_contains($name, 'sealant') => 'sealant',
            str_contains($name, 'filling'), str_contains($name, 'composite'), str_contains($name, 'restoration'), str_contains($name, 'gic'), str_contains($name, 'amalgam') => 'filled',
            default => null,
        };
    }

    /** @return list<array{id: int, code: ?string, name: string, category: ?string, price: ?float}> */
    private function services(Clinic $clinic, Branch $branch): array
    {
        return ClinicalProcedure::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('specialty_key')->orWhere('specialty_key', self::SPECIALTY))
            ->orderBy('name')->limit(500)->get()
            ->map(fn (ClinicalProcedure $service) => [
                'id' => $service->id, 'code' => $service->code, 'name' => $service->name, 'category' => $service->category,
                'price' => $this->catalogue->effectivePrice($clinic->id, $service, $branch->id),
                ...self::sittingsFor($service),
                'stages' => ! empty($service->metadata['sittings']['stages']) ? array_values(array_map('strval', (array) $service->metadata['sittings']['stages'])) : array_column(self::stagesOf($service->name), 'name'),
            ])->values()->all();
    }

    /**
     * The visits a service usually takes: the clinic's own setting on the service when it has one,
     * else the standard hint for its name.
     *
     * @return array{visits: int, step: int}
     */
    public static function sittingsFor(ClinicalProcedure $service): array
    {
        $own = $service->metadata['sittings'] ?? null;

        return is_array($own) && isset($own['visits'], $own['step'])
            ? ['visits' => (int) $own['visits'], 'step' => (int) $own['step']]
            : self::sittingsOf($service->name);
    }

    /** @return list<array{id: int, date: ?string, doctor: ?string, complaint: ?string, work: list<string>}> */
    private function history(Patient $patient, ClinicalEncounter $current, User $user, ?array $branchIds): array
    {
        $visits = ClinicalEncounter::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
            ->whereKeyNot($current->id)->whereNotNull('finalized_at')->with(['doctor:id,name', 'procedures' => fn ($query) => $query->withoutGlobalScopes()])
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds ?: [0]))
            ->latest('started_at')->limit(8)->get();
        $visits->each(fn (ClinicalEncounter $visit) => app(CrossBranchClinicalAccess::class)->record($user, $visit, 'encounter_summary'));

        return $visits
            ->map(fn (ClinicalEncounter $visit) => [
                'id' => $visit->id, 'date' => $visit->started_at?->toDateString(), 'doctor' => $visit->doctor?->name, 'complaint' => $visit->chief_complaint,
                'work' => $visit->procedures->map(fn ($procedure) => trim($procedure->name.(isset($procedure->details['tooth_number']) ? ' · '.$procedure->details['tooth_number'] : '')))->values()->all(),
            ])->values()->all();
    }

    /**
     * The patient's X-ray and lab orders at the member's branches, what is waiting first: which are pending, which reports have
     * arrived. Ordering is offered only for the departments the clinic has.
     *
     * @return array<string, mixed>
     */
    private function orders(ClinicalEncounter $encounter, Patient $patient, User $user): array
    {
        $departments = app(Departments::class)->for(Clinic::query()->findOrFail($encounter->clinic_id));
        $branchIds = app(PatientBranchAccess::class)->branchIds();
        $items = ClinicalOrderItem::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)
            ->whereIn('clinical_order_id', ClinicalOrder::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
                ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds ?: [0]))->select('id'))
            ->where('status', '!=', ClinicalOrderItem::CANCELLED)
            ->orderByRaw("case status when 'resulted' then 0 when 'ordered' then 1 when 'collected' then 1 else 2 end")->latest('id')->limit(20)->get();

        return [
            'url' => $user->can('place', [ClinicalOrder::class, $encounter]) ? route('clinic.consultations.orders.store', $encounter) : null,
            'categories' => collect(ClinicalOrderItem::CATEGORIES)
                ->reject(fn (array $category, string $key) => ($department = Departments::ofCategory($key)) !== null && $departments[$department]['mode'] === Departments::NONE)
                ->map(fn (array $category, string $key) => ['key' => $key, 'label' => $category['label']])->values()->all(),
            'items' => $items->map(fn (ClinicalOrderItem $item) => [
                'id' => $item->id, 'name' => $item->item_name, 'category' => $item->category, 'status' => $item->status, 'site' => $item->body_site,
                'provider' => $item->external_provider, 'on' => $item->created_at?->toDateString(), 'this_visit' => $item->order()->withoutGlobalScopes()->value('encounter_id') === $encounter->id,
                'url' => route('clinic.orders.show', $item->clinical_order_id),
            ])->values()->all(),
        ];
    }

    /** Free days and times for the coming visits, and what is already booked. */
    private function slots(Clinic $clinic, Branch $branch, ?ClinicEmployee $me, Patient $patient): array
    {
        $duration = (int) $this->appointmentSettings->resolve($clinic)['default_duration_minutes'];
        if (! $me) {
            return ['duration' => $duration, 'days' => [], 'upcoming' => []];
        }
        $from = ClinicClock::now()->addDay()->startOfDay();
        $free = collect($this->availability->freeSlots($clinic, $branch, [$me->id], $from, self::BOOKING_DAYS, $duration, 1000))
            ->groupBy(fn (array $slot) => substr($slot['start'], 0, 10));

        return [
            'duration' => $duration,
            'days' => collect(range(0, self::BOOKING_DAYS - 1))->map(fn (int $i) => $from->addDays($i)->toDateString())
                ->map(fn (string $date) => ['date' => $date, 'times' => $free->get($date, collect())->map(fn (array $slot) => substr($slot['start'], 11, 5))->values()->all()])
                ->values()->all(),
            'upcoming' => $this->upcoming($clinic, $patient, $me)->map(fn (Appointment $a) => ['date' => $a->scheduled_at->toDateString(), 'time' => $a->scheduled_at->format('H:i')])->values()->all(),
        ];
    }

    /**
     * The date the patient is due back is kept on the sitting just recorded, once the next visit is booked: the next appointment
     * of this doctor, for a treatment that is still open.
     */
    private function noteNextVisit(ClinicalEncounter $encounter, ClinicEmployee $me): void
    {
        $open = TreatmentRecord::query()->withoutGlobalScopes()->where('clinic_id', $encounter->clinic_id)->where('patient_id', $encounter->patient_id)
            ->whereNotIn('status', [TreatmentStatus::Completed->value, TreatmentStatus::Aborted->value])->select('id');
        $sittings = TreatmentRecordSitting::query()->withoutGlobalScopes()->where('clinic_id', $encounter->clinic_id)->where('encounter_id', $encounter->id)
            ->whereNull('next_visit_on')->whereIn('treatment_record_id', $open);
        if (! $sittings->exists()) {
            return;
        }
        $next = $this->upcoming(Clinic::query()->findOrFail($encounter->clinic_id), Patient::query()->withoutGlobalScopes()->findOrFail($encounter->patient_id), $me)->first()?->scheduled_at;
        if ($next !== null) {
            $sittings->update(['next_visit_on' => $next->toDateString()]);
        }
    }

    /** @return Collection<int, Appointment> */
    private function upcoming(Clinic $clinic, Patient $patient, ClinicEmployee $me)
    {
        return Appointment::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('patient_id', $patient->id)->where('practitioner_id', $me->id)
            ->where('scheduled_at', '>=', ClinicClock::now()->addDay()->startOfDay())
            ->whereIn('status', array_map(fn (AppointmentStatus $status) => $status->value, AppointmentStatus::awaitingArrival()))
            ->orderBy('scheduled_at')->limit(60)->get();
    }

    /**
     * Book the coming visits: `count` visits, `step` days apart from the first
     * date, at one time; a day already booked or not free is skipped.
     *
     * @param  array{date?: ?string, time?: ?string, step?: ?int, count?: ?int}|null  $booking
     * @return array{0: int, 1: ?string}
     */
    private function book(ClinicalEncounter $encounter, ClinicEmployee $me, User $by, ?array $booking): array
    {
        if (! $booking || empty($booking['date']) || empty($booking['time'])) {
            return [0, null];
        }
        $clinic = Clinic::query()->findOrFail($encounter->clinic_id);
        $branch = Branch::query()->withoutGlobalScopes()->findOrFail($encounter->branch_id);
        $patient = Patient::query()->withoutGlobalScopes()->findOrFail($encounter->patient_id);
        $duration = (int) $this->appointmentSettings->resolve($clinic)['default_duration_minutes'];
        $first = CarbonImmutable::parse($booking['date'].' '.$booking['time'], ClinicClock::timezone());
        $step = max(1, min(60, (int) ($booking['step'] ?? 7)));
        $count = max(1, min(12, (int) ($booking['count'] ?? 1)));
        $taken = $this->upcoming($clinic, $patient, $me)->map(fn (Appointment $a) => $a->scheduled_at->toDateString())->flip();

        $freeDays = collect($this->availability->freeSlots($clinic, $branch, [$me->id], $first->startOfDay(), min(120, $count * $step + 14), $duration, 4000))
            ->filter(fn (array $slot) => substr($slot['start'], 11, 5) === $first->format('H:i'))
            ->map(fn (array $slot) => substr($slot['start'], 0, 10))->unique()->values();

        $dates = [];
        $next = $first->toDateString();
        foreach ($freeDays as $day) {
            if (count($dates) >= $count) {
                break;
            }
            if ($day >= $next && ! isset($taken[$day])) {
                $dates[] = $day;
                $next = CarbonImmutable::parse($day)->addDays($step)->toDateString();
            }
        }
        if ($dates === []) {
            return [0, 'That time is not free on those days. Book the next visit from the calendar.'];
        }

        $booked = 0;
        foreach ($dates as $date) {
            try {
                app(AppointmentBookingService::class)->book($clinic, $branch, $patient, $me, [
                    'scheduled_at' => CarbonImmutable::parse($date.' '.$first->format('H:i'), ClinicClock::timezone()),
                    'duration_minutes' => $duration, 'appointment_type' => 'follow_up', 'source' => AppointmentSource::Doctor, 'notes' => 'Dental treatment visit',
                ], $by);
                $booked++;
            } catch (Throwable) {
                // A slot taken meanwhile is skipped; the rest still book.
            }
        }

        return [$booked, $booked < $count ? "Booked {$booked} of {$count}: the other days were not free at that time." : null];
    }
}
