<?php

namespace App\Services\Clinical;

use App\AppointmentStatus;
use App\LabCaseStatus;
use App\Models\Appointment;
use App\Models\AttachedDocument;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalOrderItem;
use App\Models\ClinicEmployee;
use App\Models\ClinicQueue;
use App\Models\ClinicQueueItem;
use App\Models\LabOrder;
use App\Models\Leave;
use App\Models\Patient;
use App\Models\PatientFollowUp;
use App\Models\PatientProcedure;
use App\Models\PatientTreatment;
use App\Models\PractitionerSchedule;
use App\Models\Prescription;
use App\Models\TreatmentPlan;
use App\Models\TreatmentRecordSitting;
use App\Models\User;
use App\QueueItemStatus;
use App\Services\Appointments\AppointmentPresenter;
use App\Services\Patient\CaseNumberFormatter;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Patient\PatientClinicalEntries;
use App\Services\Reception\QueueBoard;
use App\Services\Reception\VisitLabels;
use App\Services\Treatment\TreatmentReadModel;
use App\Support\ClinicClock;
use App\Support\ClinicFrontend;
use App\Support\Specialty\SpecialtyRegistry;
use App\VisitPriority;
use App\VisitStatus;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The doctor's Today workspace: who is waiting for them, who is with them and
 * who they have finished with, at the working branch, from the one queue
 * Reception checks patients into (no second queue).
 *
 * A practitioner sees their own patients plus walk-ins waiting for any doctor
 * (the same rule as `DoctorQueue`); a clinician who is not a practitioner sees
 * the branch's day. Each row carries only what the day needs: identity,
 * today's visit, safety flags and a short summary of open treatments. Deep
 * history stays in Patient 360.
 *
 * Bounded and batched: one query for the day's queues, one for the items (with
 * their visit, patient, case number and doctor), one for the consultations,
 * two for safety flags, one for open treatments, one for specialties. The
 * number of queries does not grow with the number of patients.
 */
class DoctorToday
{
    /** A branch's day never shows more than this many rows per list. */
    public const LIMIT = 200;

    /** Open treatments summarised on a row; the rest are counted. */
    private const TREATMENTS_PER_ROW = 3;

    public function __construct(
        protected VisitLabels $visitLabels,
        protected PatientClinicalEntries $entries,
        protected TreatmentReadModel $treatments,
        protected PatientBranchAccess $branchAccess,
        protected SpecialtyRegistry $specialties,
    ) {}

    /**
     * @return array{waiting: list<array<string, mixed>>, in_consultation: list<array<string, mixed>>, completed: list<array<string, mixed>>}
     */
    public function build(Clinic $clinic, Branch $branch, ?ClinicEmployee $doctor): array
    {
        $now = ClinicClock::now();
        $queueIds = ClinicQueue::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)
            ->whereOnDate('queue_date', $now)->pluck('id');

        $items = $queueIds->isEmpty() ? collect() : ClinicQueueItem::query()->withoutGlobalScopes()
            ->whereIn('clinic_queue_id', $queueIds)
            ->whereIn('status', [QueueItemStatus::Waiting, QueueItemStatus::Called, QueueItemStatus::InConsultation, QueueItemStatus::Completed])
            ->when($doctor, fn ($query) => $query->where(fn ($mine) => $mine->where('doctor_id', $doctor->id)
                ->orWhere(fn ($any) => $any->whereNull('doctor_id')->where('status', QueueItemStatus::Waiting))))
            ->with([
                'patientVisit' => fn ($q) => $q->withoutGlobalScopes(),
                'patientVisit.patient' => fn ($q) => $q->withoutGlobalScopes(),
                'patientVisit.caseNumber',
                'doctor:id,name',
                'appointment' => fn ($q) => $q->withoutGlobalScopes(),
            ])
            ->limit(self::LIMIT * 2)
            ->get();

        // Consultations are stamped in real UTC; the clinic's day starts at its own midnight.
        $today = CarbonImmutable::now(ClinicClock::timezone())->startOfDay()->setTimezone(config('app.timezone'));
        $encounters = ClinicalEncounter::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)
            ->when($doctor, fn ($query) => $query->where('doctor_id', $doctor->id))
            ->where(fn ($query) => $query->where('status', VisitStatus::InProgress->value)->orWhere('started_at', '>=', $today))
            ->with(['patient' => fn ($q) => $q->withoutGlobalScopes(), 'doctor:id,name'])
            ->latest('started_at')->limit(self::LIMIT)->get()->keyBy('id');

        $patients = $items->map(fn (ClinicQueueItem $item) => $item->patientVisit?->patient)->filter()
            ->merge($encounters->pluck('patient')->filter())->keyBy('id');
        $patientIds = $patients->keys()->all();
        $safety = $this->entries->safetyFlags($clinic->id, $patientIds);
        $care = $this->treatments->activeCareFor($clinic->id, $patientIds, $this->branchAccess->branchIds());

        $row = fn (?ClinicQueueItem $item, ?ClinicalEncounter $encounter) => $this->row($clinic, $item, $encounter, $doctor, $safety, $care, $now);

        $linked = $items->pluck('encounter_id')->filter()->flip();
        $loose = $encounters->reject(fn (ClinicalEncounter $e) => $linked->has($e->id));

        $waiting = QueueBoard::order($items->whereIn('status', [QueueItemStatus::Waiting, QueueItemStatus::Called]), $now)
            ->take(self::LIMIT)->map(fn (ClinicQueueItem $item) => $row($item, null));

        $inConsultation = $items->where('status', QueueItemStatus::InConsultation)->sortBy('started_at')
            ->map(fn (ClinicQueueItem $item) => $row($item, $encounters->get($item->encounter_id)))
            ->concat($loose->filter(fn (ClinicalEncounter $e) => $e->isEditable())->map(fn (ClinicalEncounter $e) => $row(null, $e)));

        $completed = $items->where('status', QueueItemStatus::Completed)->sortByDesc('completed_at')
            ->map(fn (ClinicQueueItem $item) => $row($item, $encounters->get($item->encounter_id)))
            ->concat($loose->filter(fn (ClinicalEncounter $e) => $e->isFinalized())->map(fn (ClinicalEncounter $e) => $row(null, $e)));

        return [
            'waiting' => $waiting->values()->all(),
            'in_consultation' => $inConsultation->take(self::LIMIT)->values()->all(),
            'completed' => $completed->take(self::LIMIT)->values()->all(),
        ];
    }

    /**
     * Results back from the lab or imaging for orders this member placed,
     * still waiting for their review (`ClinicalOrderItem::RESULTED`), oldest
     * first: the first ten, and how many there are.
     *
     * @return array{total: int, rows: list<array<string, mixed>>}
     */
    public function resultsToReview(Clinic $clinic, User $user): array
    {
        $query = ClinicalOrderItem::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('status', ClinicalOrderItem::RESULTED)
            ->whereHas('order', fn ($order) => $order->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('ordered_by', $user->id));

        $rows = (clone $query)->with(['order' => fn ($order) => $order->withoutGlobalScopes()->select(['id', 'patient_id'])->with(['patient' => fn ($patient) => $patient->withoutGlobalScopes()->select(['id', 'first_name', 'last_name', 'uhid'])])])
            ->orderBy('resulted_at')->limit(10)->get(['id', 'clinical_order_id', 'item_name', 'category', 'resulted_at']);

        return [
            'total' => $query->count(),
            'rows' => $rows->map(fn (ClinicalOrderItem $item) => [
                'id' => $item->id,
                'test' => $item->item_name,
                'category' => $item->category,
                'patient' => $item->order?->patient ? ['name' => $item->order->patient->full_name, 'uhid' => $item->order->patient->uhid] : null,
                'resulted_at' => $item->resulted_at?->toIso8601String(),
                'waiting_days' => $item->resulted_at ? (int) $item->resulted_at->diffInDays(now()) : null,
                'url' => route('clinic.orders.show', $item->clinical_order_id),
            ])->values()->all(),
        ];
    }

    /**
     * The doctor's unfinished clinical work, as counts with the page that
     * holds each: consultations from earlier days never signed, plans proposed
     * and not yet decided, X-rays nobody has marked as seen and prescriptions
     * still in draft. Today's own unsigned notes are read from the day's queue
     * rows. Treatments, follow-ups and lab cases have their own sections.
     * Scoped to this doctor's own consultations, prescriptions and assigned patients.
     *
     * @return list<array{key: string, label: string, count: int, url: string|null}>
     */
    public function pendingWork(Clinic $clinic, ClinicEmployee $doctor, User $user): array
    {
        $mine = fn () => Patient::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('current_practitioner_id', $doctor->id)->select('id');
        $dayStart = CarbonImmutable::now(ClinicClock::timezone())->startOfDay()->setTimezone(config('app.timezone'));

        $drafts = ClinicalEncounter::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('doctor_id', $doctor->id)
            ->whereNull('finalized_at')->whereNull('voided_at')->where('status', '!=', VisitStatus::Cancelled->value)->where('started_at', '<', $dayStart);
        $oldestDraft = (clone $drafts)->orderBy('started_at')->first(['id']);
        $plans = TreatmentPlan::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->whereIn('status', [TreatmentPlan::PROPOSED, TreatmentPlan::PRESENTED])->whereIn('patient_id', $mine())->limit(1000)->count();
        $xrays = AttachedDocument::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('document_type', 'xray')
            ->whereNull('reviewed_at')->whereIn('patient_id', $mine())->limit(1000)->count();
        $prescriptions = Prescription::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('prescribed_by', $user->id)->where('status', Prescription::DRAFT);
        $firstPrescription = (clone $prescriptions)->orderBy('id')->first(['id', 'encounter_id']);
        $link = fn (string $route, array $query = []) => ClinicFrontend::available($route) ? route($route, $query) : null;

        return [
            ['key' => 'drafts', 'label' => 'Draft consultations', 'count' => (clone $drafts)->limit(1000)->count(), 'url' => $oldestDraft ? route('clinic.consultations.show', $oldestDraft->id) : null],
            ['key' => 'plans', 'label' => 'Treatment plans awaiting review', 'count' => $plans, 'url' => $link('clinic.treatment-plans.index')],
            ['key' => 'xrays', 'label' => 'X-rays awaiting interpretation', 'count' => $xrays, 'url' => $link('clinic.imaging.index', ['waiting' => 1])],
            ['key' => 'prescriptions', 'label' => 'Prescriptions to complete', 'count' => (clone $prescriptions)->limit(1000)->count(), 'url' => $firstPrescription?->encounter_id ? route('clinic.consultations.show', $firstPrescription->encounter_id) : null],
        ];
    }

    /**
     * The doctor's open treatment cases (planned, in progress or on hold), the
     * ones in progress first: what is being treated, which tooth, how many
     * sittings are done of those planned (an estimate, never a clinical
     * completion), when the last sitting was and what comes next. No amounts.
     *
     * @return array{total: int, rows: list<array<string, mixed>>}
     */
    public function activeTreatments(Clinic $clinic, ClinicEmployee $doctor): array
    {
        $query = $this->treatments->query($clinic->id, $this->branchAccess->branchIds())
            ->where('practitioner_id', $doctor->id)->whereIn('status', TreatmentReadModel::OPEN);
        $rows = (clone $query)->orderByRaw("case status when 'in_progress' then 0 when 'planned' then 1 else 2 end")->latest('id')->limit(4)->get();
        $patients = Patient::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->whereIn('id', $rows->pluck('patient_id'))
            ->get(['id', 'uhid', 'first_name', 'middle_name', 'last_name', 'name'])->keyBy('id');

        return [
            'total' => (clone $query)->count(),
            'rows' => collect($this->treatments->present($rows, false))->map(function (array $treatment) use ($patients) {
                $patient = $patients->get($treatment['patient_id']);
                $last = ($treatment['progress']['done'] ?? 0) > 0
                    ? (collect($treatment['stages'])->pluck('completed_at')->filter()->max() ?? $treatment['started_at'])
                    : null;

                return [
                    'id' => $treatment['id'],
                    'patient' => $patient ? ['id' => $patient->id, 'name' => $patient->full_name, 'uhid' => $patient->uhid] : null,
                    'title' => $treatment['title'],
                    'teeth' => collect($treatment['targets'])->flatten(1)->pluck('tooth_number')->filter()->unique()->values()->all(),
                    'status' => $treatment['status'],
                    'progress' => $treatment['progress'],
                    'last_visit' => $last,
                    'next' => $treatment['next_stage']['name'] ?? null,
                    // Every sitting planned is done and the doctor has not signed the treatment off: the last sitting does not close it.
                    'ready_to_complete' => $treatment['status'] === 'in_progress' && ($treatment['progress']['unit'] ?? null) === 'stages'
                        && ($treatment['progress']['total'] ?? 0) > 1 && ($treatment['progress']['done'] ?? 0) >= $treatment['progress']['total'],
                    'url' => $patient ? route('clinic.patients.show', $patient->id) : null,
                ];
            })->values()->all(),
        ];
    }

    /**
     * Whether the doctor is on duty at this branch today: on approved leave,
     * the hours of their weekly timetable, a day off, or no timetable at all.
     *
     * @return array{state: 'on'|'leave'|'off'|'unset', hours: list<array{from: string, to: string}>}
     */
    public function availability(Clinic $clinic, Branch $branch, ClinicEmployee $doctor): array
    {
        $now = ClinicClock::now();
        $day = $now->toDateString();

        $onLeave = Leave::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('employee_id', $doctor->id)
            ->where('status', Leave::APPROVED)->whereDate('start_date', '<=', $day)->whereDate('end_date', '>=', $day)->exists();
        if ($onLeave) {
            return ['state' => 'leave', 'hours' => []];
        }

        $timetable = fn () => PractitionerSchedule::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->where('branch_id', $branch->id)->where('clinic_employee_id', $doctor->id)
            ->where(fn ($query) => $query->whereNull('effective_from')->orWhereDate('effective_from', '<=', $day))
            ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $day));
        $hours = $timetable()->where('day_of_week', $now->dayOfWeek)->where('is_available', true)->orderBy('start_time')->get(['start_time', 'end_time'])
            ->map(fn (PractitionerSchedule $window) => ['from' => substr((string) $window->start_time, 0, 5), 'to' => substr((string) $window->end_time, 0, 5)])
            ->values()->all();

        if ($hours !== []) {
            return ['state' => 'on', 'hours' => $hours];
        }

        return ['state' => $timetable()->exists() ? 'off' : 'unset', 'hours' => []];
    }

    /**
     * The doctor's follow-ups still due, split into today, overdue and the
     * next seven days, with the nearest few listed.
     *
     * @return array{today: int, overdue: int, upcoming: int, rows: list<array<string, mixed>>}
     */
    public function followUps(Clinic $clinic, ClinicEmployee $doctor): array
    {
        $today = ClinicClock::now()->toDateString();
        $soon = CarbonImmutable::parse($today)->addDays(7)->toDateString();
        $branchIds = $this->branchAccess->branchIds();
        $base = fn () => PatientFollowUp::query()->where('clinic_id', $clinic->id)->where('practitioner_id', $doctor->id)->where('status', PatientFollowUp::DUE)
            ->when($branchIds !== null, fn ($query) => $query->where(fn ($mine) => $mine->whereIn('branch_id', $branchIds)->orWhereNull('branch_id')));
        $rows = $base()->whereDate('due_on', '<=', $soon)->orderBy('due_on')->limit(5)
            ->with(['patient' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'uhid', 'first_name', 'middle_name', 'last_name', 'name'])])->get();

        return [
            'today' => $base()->whereDate('due_on', $today)->count(),
            'overdue' => $base()->whereDate('due_on', '<', $today)->count(),
            'upcoming' => $base()->whereDate('due_on', '>', $today)->whereDate('due_on', '<=', $soon)->count(),
            'rows' => $rows->map(fn (PatientFollowUp $followUp) => [
                'id' => $followUp->id,
                'patient' => $followUp->patient ? ['id' => $followUp->patient->id, 'name' => $followUp->patient->full_name, 'uhid' => $followUp->patient->uhid] : null,
                'reason' => $followUp->reason,
                'due_on' => $followUp->due_on?->toDateString(),
                'overdue' => $followUp->due_on?->toDateString() < $today,
                'url' => $followUp->patient ? route('clinic.patients.show', $followUp->patient->id) : null,
            ])->values()->all(),
        ];
    }

    /**
     * The doctor's own lab requests in four numbers: still at the lab, ready
     * there, received at the clinic (not yet fitted) and running late.
     *
     * @return array{pending: int, ready: int, received: int, delayed: int}
     */
    public function labCases(Clinic $clinic, ClinicEmployee $doctor): array
    {
        $branchIds = $this->branchAccess->branchIds();
        $base = fn (array $statuses) => LabOrder::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('requesting_doctor_id', $doctor->id)->whereIn('status', $statuses)
            ->when($branchIds !== null, fn ($query) => $query->where(fn ($mine) => $mine->whereIn('branch_id', $branchIds)->orWhereNull('branch_id')));
        $atLab = [LabCaseStatus::Requested, LabCaseStatus::Accepted, LabCaseStatus::Design, LabCaseStatus::InProduction, LabCaseStatus::QualityCheck];

        return [
            'pending' => $base($atLab)->count(),
            'ready' => $base([LabCaseStatus::ReadyForDelivery, LabCaseStatus::Dispatched])->count(),
            'received' => $base([LabCaseStatus::Delivered, LabCaseStatus::Trial, LabCaseStatus::TrialAccepted])->count(),
            'delayed' => $base([...$atLab, LabCaseStatus::ReadyForDelivery, LabCaseStatus::Dispatched])->whereNotNull('delivery_due_date')->whereDate('delivery_due_date', '<', ClinicClock::now()->toDateString())->count(),
        ];
    }

    /** How a lab case's stage reads on the doctor's list. */
    private const LAB_STAGE_LABELS = [
        'draft' => 'To send', 'requested' => 'Sent', 'accepted' => 'Accepted by lab', 'design' => 'Being designed', 'dispatched' => 'On its way', 'in_production' => 'Being made',
        'quality_check' => 'Lab checking', 'ready_for_delivery' => 'Ready at lab', 'delivered' => 'Received', 'trial' => 'Tried in', 'trial_accepted' => 'Trial accepted',
    ];

    /**
     * The doctor's own lab requests not yet fitted, the late and nearest due
     * first, each opening on the patient's record. A fitted, completed or
     * cancelled case is not pending. Cases at branches the member may not
     * work are left out.
     *
     * @return list<array<string, mixed>>
     */
    public function pendingLabCases(Clinic $clinic, ClinicEmployee $doctor): array
    {
        $today = ClinicClock::now()->toDateString();
        $branchIds = $this->branchAccess->branchIds();

        return LabOrder::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)->where('requesting_doctor_id', $doctor->id)
            ->whereIn('status', array_keys(self::LAB_STAGE_LABELS))
            ->when($branchIds !== null, fn ($query) => $query->where(fn ($mine) => $mine->whereIn('branch_id', $branchIds)->orWhereNull('branch_id')))
            ->with(['patient' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'uhid', 'first_name', 'middle_name', 'last_name', 'name'])])
            ->orderByRaw('case when delivery_due_date is null then 1 else 0 end')->orderBy('delivery_due_date')->orderBy('id')
            ->limit(8)->get()
            ->map(function (LabOrder $order) use ($today) {
                $due = $order->delivery_due_date?->toDateString();
                $status = $order->status instanceof LabCaseStatus ? $order->status->value : (string) $order->status;

                return [
                    'id' => $order->id,
                    'patient' => $order->patient ? ['name' => $order->patient->full_name, 'uhid' => $order->patient->uhid] : null,
                    'work' => $order->restoration ?: ($order->material ?: 'Lab work'),
                    'teeth' => collect((array) $order->requested_teeth)->filter()->implode(', ') ?: null,
                    'status' => self::LAB_STAGE_LABELS[$status] ?? str($status)->headline()->toString(),
                    'due_on' => $due,
                    'delayed' => $due !== null && $due < $today && ! in_array($status, ['delivered', 'trial', 'trial_accepted'], true),
                    'url' => route('clinic.patients.show', ['patient' => $order->patient_id, 'tab' => 'plans', 'view' => 'lab']),
                ];
            })->values()->all();
    }

    /**
     * The patients this doctor has consulted most recently at the working
     * branch, one line per patient.
     *
     * @return list<array<string, mixed>>
     */
    public function recentPatients(Clinic $clinic, Branch $branch, ClinicEmployee $doctor): array
    {
        return ClinicalEncounter::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->where('doctor_id', $doctor->id)
            ->whereNull('voided_at')->where('status', '!=', VisitStatus::Cancelled->value)
            ->with(['patient' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'uhid', 'first_name', 'middle_name', 'last_name', 'name'])])
            ->latest('updated_at')->limit(30)->get()
            ->filter(fn (ClinicalEncounter $encounter) => $encounter->patient !== null)
            ->unique('patient_id')->take(5)
            ->map(fn (ClinicalEncounter $encounter) => [
                'key' => "e{$encounter->id}",
                'name' => $encounter->patient->full_name,
                'uhid' => $encounter->patient->uhid,
                'what' => $encounter->isFinalized() ? 'Visit finished' : 'Visit in progress',
                'at' => ($encounter->finalized_at ?? $encounter->updated_at)?->timezone(ClinicClock::timezone())->toDateString(),
                'url' => route('clinic.patients.show', $encounter->patient_id),
            ])->values()->all();
    }

    /**
     * Today's visits of this doctor that will not happen: cancelled or skipped
     * queue entries, and bookings cancelled or marked as not come that never
     * reached the queue.
     *
     * @return list<array<string, mixed>>
     */
    public function gone(Clinic $clinic, Branch $branch, ClinicEmployee $doctor): array
    {
        $now = ClinicClock::now();
        $queueIds = ClinicQueue::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->whereOnDate('queue_date', $now)->pluck('id');
        $items = $queueIds->isEmpty() ? collect() : ClinicQueueItem::query()->withoutGlobalScopes()
            ->whereIn('clinic_queue_id', $queueIds)->where('doctor_id', $doctor->id)
            ->whereIn('status', [QueueItemStatus::Cancelled, QueueItemStatus::Skipped])
            ->with([
                'patientVisit' => fn ($q) => $q->withoutGlobalScopes(),
                'patientVisit.patient' => fn ($q) => $q->withoutGlobalScopes(),
            ])->limit(self::LIMIT)->get();

        $queued = $items->map(function (ClinicQueueItem $item) {
            $patient = $item->patientVisit?->patient;

            return [
                'key' => "q{$item->id}",
                'name' => $patient?->full_name ?? 'Patient',
                'uhid' => $patient?->uhid,
                'time' => null,
                'reason' => $item->patientVisit?->visit_reason,
                'what' => $item->status === QueueItemStatus::Skipped ? 'Skipped' : 'Cancelled',
                'url' => $patient ? route('clinic.patients.show', $patient->id) : null,
            ];
        });

        $booked = Appointment::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->where('practitioner_id', $doctor->id)
            ->whereOnDate('scheduled_at', $now)->whereIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value])
            ->whereDoesntHave('queueItem')
            ->with(['patient' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'uhid', 'first_name', 'middle_name', 'last_name', 'name'])])
            ->orderBy('scheduled_at')->limit(self::LIMIT)->get()
            ->map(fn (Appointment $appointment) => [
                'key' => "a{$appointment->id}",
                'name' => $appointment->patient?->full_name ?? 'New patient',
                'uhid' => $appointment->patient?->uhid,
                'time' => $appointment->scheduled_at?->format('g:i a'),
                'reason' => $appointment->cancellation_reason,
                'what' => $appointment->status === AppointmentStatus::NoShow ? 'Did not come' : 'Cancelled',
                'url' => $appointment->patient_id ? route('clinic.patients.show', $appointment->patient_id) : null,
            ]);

        return $queued->concat($booked)->values()->all();
    }

    /**
     * The doctor's own clinical output (never money): consultations signed this
     * week and this month, and treatments completed this month.
     *
     * @return array{consultations_week: int, consultations_month: int, treatments_month: int}
     */
    public function performance(Clinic $clinic, ClinicEmployee $doctor): array
    {
        $now = CarbonImmutable::now(ClinicClock::timezone());
        $signed = fn (CarbonImmutable $from) => ClinicalEncounter::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('doctor_id', $doctor->id)
            ->whereNotNull('finalized_at')->where('finalized_at', '>=', $from->setTimezone(config('app.timezone')))->count();
        $month = $now->startOfMonth();

        return [
            'consultations_week' => $signed($now->startOfWeek()),
            'consultations_month' => $signed($month),
            'treatments_month' => PatientTreatment::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('practitioner_id', $doctor->id)
                ->where('status', PatientTreatment::COMPLETED)->where('completed_at', '>=', $month->setTimezone(config('app.timezone')))->count(),
        ];
    }

    /**
     * The practitioner's booked day at this branch, for the dashboard's
     * appointments panel: the same appointments and statuses the calendar
     * shows (`AppointmentPresenter`), in time order, with the safety flags
     * of the patients on it. Cancelled bookings are left out; no-shows stay.
     *
     * @return list<array<string, mixed>>
     */
    public function appointments(Clinic $clinic, Branch $branch, ClinicEmployee $doctor, CarbonImmutable $date): array
    {
        $appointments = Appointment::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)
            ->where('practitioner_id', $doctor->id)
            ->whereBetween('scheduled_at', [$date->startOfDay(), $date->endOfDay()])
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->with(['patient' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'clinic_id', 'first_name', 'middle_name', 'last_name', 'name', 'uhid', 'phone']), 'practitioner:id,name', 'service:id,name', 'queueItem'])
            ->orderBy('scheduled_at')->limit(self::LIMIT)->get();
        $safety = $this->entries->safetyFlags($clinic->id, $appointments->pluck('patient_id')->filter()->unique()->values()->all());

        return $appointments->map(function (Appointment $appointment) use ($safety) {
            $row = AppointmentPresenter::toArray($appointment, false);

            return [
                'id' => $row['id'],
                'start' => $row['start'],
                'end' => $row['end'],
                'patient' => $row['patient'] ? collect($row['patient'])->only(['id', 'name', 'uhid'])->all() : null,
                'new_case' => $row['new_case'] ? ['name' => $row['new_case']['name']] : null,
                'service' => $row['service']['name'] ?? null,
                'status' => $row['display_status'],
                'safety' => $appointment->patient_id ? array_slice($safety[$appointment->patient_id] ?? [], 0, 2) : [],
                'patient_url' => $appointment->patient_id ? route('clinic.patients.show', $appointment->patient_id) : null,
            ];
        })->values()->all();
    }

    /**
     * What a dentist reads before calling a patient in, keyed by patient: the
     * open treatment with its tooth and next sitting, the last signed visit,
     * the sitting noted at that visit and the lab case still open. No money. One query
     * per part, however many patients are asked for.
     *
     * @param  list<int>  $patientIds
     * @return array<int, array{work: array<string, mixed>|null, last: array<string, mixed>|null, sitting: array<string, mixed>|null, lab: array<string, mixed>|null, medicines: list<string>, xrays: int}>
     */
    public function briefs(Clinic $clinic, array $patientIds): array
    {
        if ($patientIds === []) {
            return [];
        }
        $branchIds = $this->branchAccess->branchIds();
        $inReach = fn ($query) => $query->when($branchIds !== null, fn ($q) => $q->where(fn ($mine) => $mine->whereIn('branch_id', $branchIds)->orWhereNull('branch_id')));

        $open = $this->treatments->query($clinic->id, $branchIds)->whereIn('patient_id', $patientIds)->whereIn('status', TreatmentReadModel::OPEN)
            ->orderByRaw("case status when 'in_progress' then 0 when 'planned' then 1 else 2 end")->latest('id')->get()->unique('patient_id');
        $work = collect($this->treatments->present($open->values(), false))->keyBy('patient_id');

        $encounters = $inReach(ClinicalEncounter::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id))
            ->whereIn('id', $inReach(ClinicalEncounter::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id))
                ->whereIn('patient_id', $patientIds)->whereNotNull('finalized_at')->whereNull('voided_at')
                ->selectRaw('max(id)')->groupBy('patient_id'))
            ->get(['id', 'patient_id', 'chief_complaint', 'finalized_at']);
        $done = $encounters->isEmpty() ? collect() : PatientProcedure::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->whereIn('encounter_id', $encounters->pluck('id'))->whereNotNull('performed_at')->orderBy('id')->get(['encounter_id', 'name'])->groupBy('encounter_id');

        $sittings = TreatmentRecordSitting::query()->withoutGlobalScopes()->where('treatment_record_sittings.clinic_id', $clinic->id)
            ->join('treatment_records', 'treatment_records.id', '=', 'treatment_record_sittings.treatment_record_id')
            ->whereIn('treatment_record_sittings.encounter_id', $encounters->pluck('id'))->orderBy('treatment_record_sittings.id')
            ->get(['treatment_records.patient_id', 'treatment_record_sittings.stage', 'treatment_record_sittings.note', 'treatment_record_sittings.next_plan'])
            ->keyBy('patient_id');

        $lab = $inReach(LabOrder::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id))
            ->whereIn('patient_id', $patientIds)->whereIn('status', array_keys(self::LAB_STAGE_LABELS))
            ->orderByDesc('id')->get()->keyBy('patient_id');

        // The last signed prescription and the X-rays on file, for the same patients.
        $prescriptions = Prescription::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->whereIn('id', Prescription::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('status', Prescription::FINALIZED)
                ->whereIn('patient_id', $patientIds)
                ->whereIn('encounter_id', $inReach(ClinicalEncounter::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id))->whereIn('patient_id', $patientIds)->select('id'))
                ->selectRaw('max(id)')->groupBy('patient_id'))
            ->with(['items' => fn ($query) => $query->withoutGlobalScopes()])->get()->keyBy('patient_id');
        $xrays = AttachedDocument::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('clinic_id', $clinic->id)->where('document_type', 'xray')
            ->whereIn('patient_id', $patientIds)->groupBy('patient_id')->selectRaw('patient_id, count(*) as total')->toBase()->pluck('total', 'patient_id');

        $last = $encounters->keyBy('patient_id');

        return collect($patientIds)->unique()->mapWithKeys(function (int $id) use ($work, $last, $done, $sittings, $lab, $prescriptions, $xrays) {
            $treatment = $work->get($id);
            $visit = $last->get($id);
            $sitting = $sittings->get($id);
            $case = $lab->get($id);
            $stage = $case?->status instanceof LabCaseStatus ? $case->status->value : (string) $case?->status;

            return [$id => [
                'work' => $treatment ? [
                    'title' => $treatment['title'],
                    'teeth' => collect($treatment['targets'])->flatten(1)->pluck('tooth_number')->filter()->unique()->values()->all(),
                    'done' => $treatment['progress']['done'],
                    'total' => $treatment['progress']['total'],
                    'next' => $treatment['next_stage']['name'] ?? null,
                ] : null,
                'last' => $visit ? [
                    'on' => $visit->finalized_at->timezone(ClinicClock::timezone())->toDateString(),
                    'complaint' => $visit->chief_complaint,
                    'done' => $done->get($visit->id)?->pluck('name')->unique()->values()->all() ?? [],
                ] : null,
                'sitting' => $sitting && ($sitting->stage || $sitting->note || $sitting->next_plan)
                    ? ['stage' => $sitting->stage, 'note' => $sitting->note, 'next_plan' => $sitting->next_plan] : null,
                'lab' => $case ? [
                    'work' => $case->restoration ?: ($case->material ?: 'Lab work'),
                    'status' => self::LAB_STAGE_LABELS[$stage] ?? str($stage)->headline()->toString(),
                    'due_on' => $case->delivery_due_date?->toDateString(),
                ] : null,
                'medicines' => $prescriptions->get($id)?->items->map(fn ($item) => trim("{$item->drug_name} {$item->strength}"))->filter()->values()->all() ?? [],
                'xrays' => (int) ($xrays[$id] ?? 0),
            ]];
        })->all();
    }

    /**
     * @param  array<int, list<array<string, mixed>>>  $safety
     * @param  array<int, list<array<string, mixed>>>  $care
     * @return array<string, mixed>
     */
    private function row(Clinic $clinic, ?ClinicQueueItem $item, ?ClinicalEncounter $encounter, ?ClinicEmployee $doctor, array $safety, array $care, DateTimeInterface $now): array
    {
        $visit = $item?->patientVisit;
        /** @var Patient|null $patient */
        $patient = $visit?->patient ?? $encounter?->patient;
        $treatments = $patient ? ($care[$patient->id] ?? []) : [];
        $status = $item?->status->value ?? ($encounter?->isFinalized() ? 'completed' : 'in_consultation');
        $mineToStart = $item && $doctor && in_array($item->status, [QueueItemStatus::Waiting, QueueItemStatus::Called, QueueItemStatus::InConsultation], true)
            && ($item->doctor_id === null || $item->doctor_id === $doctor->id);

        return [
            'key' => $item ? "q{$item->id}" : "e{$encounter?->id}",
            'queue_item_id' => $item?->id,
            'status' => $status,
            'priority' => ($item?->priority ?? VisitPriority::Normal)->value,
            'patient' => $patient ? [
                'id' => $patient->id,
                'name' => $patient->full_name,
                'uhid' => $patient->uhid,
                'age' => $patient->age,
                'gender' => $patient->gender,
            ] : null,
            'case' => $visit?->caseNumber ? CaseNumberFormatter::shortLabel($visit->caseNumber->sequence) : null,
            'visit' => collect($this->visitLabels->for($clinic, $visit, $encounter?->specialty, $encounter?->chief_complaint))->except('type_key')->all(),
            'doctor' => ($item?->doctor ?? $encounter?->doctor)?->name,
            'floor' => $item?->current_floor,
            'registration' => $visit?->registration_type?->value,
            // Queue times are the clinic's wall clock (see ClinicClock): sent without an offset, shown as they are.
            'booked_for' => $item?->appointment?->scheduled_at?->format(QueueBoard::DATETIME),
            'checked_in_at' => $item?->checked_in_at?->format(QueueBoard::DATETIME),
            'started_at' => $item?->started_at?->format(QueueBoard::DATETIME) ?? $encounter?->started_at?->toIso8601String(),
            'completed_at' => $item?->completed_at?->format(QueueBoard::DATETIME) ?? $encounter?->finalized_at?->toIso8601String(),
            'wait_minutes' => $item?->checked_in_at && in_array($item->status, [QueueItemStatus::Waiting, QueueItemStatus::Called], true)
                ? (int) $item->checked_in_at->diffInMinutes($now) : null,
            'safety' => $patient ? array_slice($safety[$patient->id] ?? [], 0, 3) : [],
            'safety_more' => $patient ? max(0, count($safety[$patient->id] ?? []) - 3) : 0,
            'treatments' => array_slice($treatments, 0, self::TREATMENTS_PER_ROW),
            'treatments_more' => max(0, count($treatments) - self::TREATMENTS_PER_ROW),
            'encounter' => $encounter ? [
                'id' => $encounter->id,
                'number' => $encounter->encounter_number,
                'status' => $encounter->isFinalized() ? 'signed' : 'draft',
                'url' => route('clinic.consultations.show', $encounter),
            ] : null,
            'links' => [
                'start' => $mineToStart ? route('clinic.consultations.start-from-queue', $item) : null,
                'patient' => $patient ? route('clinic.patients.show', $patient->id) : null,
            ],
        ];
    }
}
