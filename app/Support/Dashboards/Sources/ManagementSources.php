<?php

namespace App\Support\Dashboards\Sources;

use App\AppointmentStatus;
use App\BillingStatus;
use App\ClinicPermission;
use App\Models\Appointment;
use App\Models\ClinicalEncounter;
use App\Models\DeletionRequest;
use App\Models\DiscountRequest;
use App\Models\Patient;
use App\Models\PatientFollowUp;
use App\Models\PatientTreatment;
use App\Models\TreatmentPlan;
use App\QueueItemStatus;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Reception\DoctorRoster;
use App\Support\ClinicClock;
use App\Support\Dashboard\DashboardWidgets;
use App\Support\Dashboards\Block;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Running the clinic: today's appointments and doctors, analytics, what needs
 * a decision and what changed. Each widget has its own requirement.
 */
class ManagementSources extends Source
{
    private const INACTIVE_DAYS = 180;

    /** The card draws the `numbers` prop, which the controller reads from the address. */
    public function numbers(): array
    {
        return ['type' => 'numbers', 'title' => 'Numbers for any dates'];
    }

    public function todaysAppointments(): ?array
    {
        $schedule = $this->section('schedule');
        if (! $schedule) {
            return null;
        }

        return Block::table('todays_appointments', "Today's appointments", 'calendar', 'teal', [
            ['key' => 'time', 'label' => 'Time'],
            ['key' => 'patient', 'label' => 'Patient'],
            ['key' => 'doctor', 'label' => 'Doctor'],
            ['key' => 'status', 'label' => 'Status'],
        ], array_map(fn (array $row) => [
            'id' => $row['id'],
            'href' => $row['href'],
            'cells' => ['time' => $row['time'], 'patient' => $row['patient'], 'doctor' => $row['doctor'] ?? 'Any doctor', 'status' => str_replace('_', ' ', ucfirst($row['status']))],
        ], array_slice($schedule['rows'], 0, 10)), 'No appointments today.', $schedule['href']);
    }

    public function doctorAvailability(): ?array
    {
        if (! $this->context->branch()) {
            return null;
        }

        return Block::list('doctor_availability', 'Doctor availability', 'stethoscope', 'violet', $this->doctorRows(), 'No doctors are set up at this branch.', $this->link('clinic.appointments.index', ['view' => 'day']));
    }

    /** Each doctor at the branch being worked: on duty, how many wait, who they have seen. @return list<array<string, mixed>> */
    public function doctorRows(): array
    {
        $branch = $this->context->branch();
        if (! $branch) {
            return [];
        }
        $free = collect($this->section('schedule')['free']['doctors'] ?? [])->keyBy('id');
        $queue = $this->queueToday()->whereNotNull('clinic_queue_items.doctor_id')
            ->groupBy('clinic_queue_items.doctor_id', 'clinic_queue_items.status')
            ->selectRaw('clinic_queue_items.doctor_id as doctor, clinic_queue_items.status as status, count(*) as total')->get()->groupBy('doctor');
        $count = fn (int $id, array $statuses) => (int) ($queue->get($id)?->whereIn('status', $statuses)->sum('total') ?? 0);

        return app(DoctorRoster::class)->forBranch($this->clinic(), $branch)
            ->map(function (array $entry) use ($count, $free) {
                $id = $entry['employee']->id;
                $waiting = $count($id, [QueueItemStatus::Waiting->value, QueueItemStatus::Called->value]);
                $with = $count($id, [QueueItemStatus::InConsultation->value]);
                $seen = $count($id, [QueueItemStatus::Completed->value]);
                $next = $free->get($id);

                return [
                    'id' => $id,
                    'primary' => $entry['employee']->name,
                    'secondary' => "{$waiting} waiting · {$with} in chair · {$seen} seen".($next && $next['next'] ? " · next free {$next['next']}" : ''),
                    'badge' => $entry['shift_label'],
                    'tone' => match ($entry['shift']) {
                        'on_shift' => 'green',
                        'on_leave' => 'rose',
                        default => 'slate',
                    },
                ];
            })->values()->all();
    }

    public function floorQueue(): array
    {
        $floors = $this->queueToday()->whereIn('clinic_queue_items.status', [QueueItemStatus::Waiting->value, QueueItemStatus::Called->value])
            ->groupBy('clinic_queue_items.current_floor')->selectRaw('clinic_queue_items.current_floor as floor, count(*) as total')->get();

        return Block::bars('floor_queue', 'Waiting by floor', 'layers', 'blue', $floors->map(fn (object $row) => [
            'label' => $row->floor !== null && $row->floor !== '' ? 'Floor '.$row->floor : 'No floor set',
            'value' => (int) $row->total,
        ])->values()->all(), 'Nobody is waiting.');
    }

    /** A room is in use while a booking made for it is in progress now. */
    public function rooms(): ?array
    {
        $branch = $this->context->branch();
        if (! $branch) {
            return null;
        }
        $rooms = DB::table('clinic_rooms')->where('branch_id', $branch->id)->where('is_active', true)->orderBy('name')->limit(40)->get(['id', 'name']);
        if ($rooms->isEmpty()) {
            return null;
        }
        $busy = Appointment::withoutGlobalScopes()->where('clinic_id', $this->clinic()->id)->whereIn('room_id', $rooms->pluck('id'))
            ->where('status', AppointmentStatus::InConsultation->value)->whereBetween('scheduled_at', [$this->today()->startOfDay(), $this->today()->endOfDay()])
            ->pluck('room_id')->flip();

        return Block::list('rooms', 'Rooms and chairs', 'door', 'teal', $rooms->map(fn (object $room) => [
            'id' => $room->id,
            'primary' => $room->name,
            'badge' => $busy->has($room->id) ? 'In use' : 'Free',
            'tone' => $busy->has($room->id) ? 'amber' : 'green',
        ])->all(), 'No rooms are set up.', total: $rooms->count());
    }

    public function dentalCases(): ?array
    {
        $dental = $this->section('dental');

        return $dental ? ['type' => 'dental', 'title' => 'Dental cases running', 'icon' => 'tooth', 'tone' => 'violet', 'cases' => $dental['cases'], 'href' => $dental['href'] ?? null] : null;
    }

    public function doctorPerformance(): array
    {
        $from = $this->dayStart($this->range->from);
        $to = $this->dayStart($this->range->to->addDay());

        $seen = $this->scoped(ClinicalEncounter::query()->withoutGlobalScopes()->where('clinic_id', $this->clinic()->id), 'branch_id', ClinicPermission::VisitView)
            ->whereNull('voided_at')->whereNotNull('doctor_id')->where('started_at', '>=', $from)->where('started_at', '<', $to)
            ->groupBy('doctor_id')->selectRaw('doctor_id, count(distinct patient_id) as total')->toBase()->pluck('total', 'doctor_id');
        $treatments = fn () => $this->table('patient_treatments', ClinicPermission::VisitView)->whereNotNull('practitioner_id');
        $done = $treatments()->where('status', PatientTreatment::COMPLETED)->where('completed_at', '>=', $from)->where('completed_at', '<', $to)
            ->groupBy('practitioner_id')->selectRaw('practitioner_id, count(*) as total')->pluck('total', 'practitioner_id');
        $open = $treatments()->whereIn('status', PatientTreatment::OPEN)
            ->groupBy('practitioner_id')->selectRaw('practitioner_id, count(*) as total')->pluck('total', 'practitioner_id');
        // What each doctor billed is money: only for those who may see the ledger.
        $billed = $this->access->allows(DashboardWidgets::BILLING_AUDIENCE)
            ? $this->register->bills($this->clinic()->id, $this->register->reach(ClinicPermission::BillingView), ['q' => '', 'status' => null, 'branch' => $this->branchId(), 'from' => $this->range->from->toDateString(), 'to' => $this->range->to->toDateString(), 'method' => null, 'type' => null])
                ->where('patient_billings.status', '!=', BillingStatus::Cancelled->value)->whereNotNull('patient_billings.doctor_id')
                ->selectRaw('patient_billings.doctor_id, sum(final_amount) as total')->groupBy('patient_billings.doctor_id')->pluck('total', 'doctor_id')
            : null;

        $ids = $seen->keys()->merge($done->keys())->merge($open->keys())->merge($billed?->keys() ?? [])->unique()->values();
        $names = DB::table('clinic_employees')->where('clinic_id', $this->clinic()->id)->whereIn('id', $ids)->pluck('name', 'id');

        return Block::table('doctor_performance', 'Doctor performance · '.$this->range->label(), 'award', 'violet', array_values(array_filter([
            ['key' => 'name', 'label' => 'Doctor'],
            ['key' => 'patients', 'label' => 'Patients'],
            ['key' => 'done', 'label' => 'Treatments done'],
            $billed !== null ? ['key' => 'revenue', 'label' => 'Revenue', 'money' => true] : null,
            ['key' => 'pending', 'label' => 'Pending treatments'],
        ])), $ids->map(fn ($id) => [
            'id' => (int) $id,
            'cells' => [
                'name' => (string) ($names[$id] ?? 'Doctor'),
                'patients' => (int) ($seen[$id] ?? 0),
                'done' => (int) ($done[$id] ?? 0),
                'pending' => (int) ($open[$id] ?? 0),
            ] + ($billed !== null ? ['revenue' => round((float) ($billed[$id] ?? 0), 2)] : []),
        ])->sortByDesc(fn (array $row) => [$row['cells']['revenue'] ?? 0, $row['cells']['patients']])->take(10)->values()->all(), 'No work recorded in this period.');
    }

    /** New patient records per month, the last six, among the patients this member may see. */
    public function patientGrowth(): array
    {
        $start = $this->today()->startOfMonth()->subMonths(5);
        $points = [];
        for ($month = $start; $month <= $this->today(); $month = $month->addMonth()) {
            $points[] = [
                'label' => $month->format('M'),
                'patients' => $this->patients()->where('patients.created_at', '>=', $this->dayStart($month))->where('patients.created_at', '<', $this->dayStart($month->addMonth()))->count(),
            ];
        }

        return Block::chart('patient_growth', 'Patient growth', 'trending', 'teal', [['key' => 'patients', 'label' => 'New patients', 'tone' => 'teal']], $points, note: 'Last 6 months');
    }

    public function newVsRepeat(): array
    {
        $counts = $this->table('patient_visits', ClinicPermission::VisitView)
            ->where('visit_date', '>=', $this->range->from->toDateString())->where('visit_date', '<', $this->range->to->addDay()->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('visit_status')->orWhere('visit_status', '!=', 'cancelled'))
            ->groupBy('registration_type')->selectRaw('registration_type, count(*) as total')->pluck('total', 'registration_type');
        $new = (int) ($counts['new'] ?? 0);
        $repeat = (int) ($counts['repeat'] ?? 0);

        return Block::bars('new_vs_repeat', 'New and repeat visits · '.$this->range->label(), 'users', 'blue', $new + $repeat === 0 ? [] : [
            ['label' => 'New', 'value' => $new],
            ['label' => 'Repeat', 'value' => $repeat],
        ], 'No visits in this period.');
    }

    public function treatmentsStarted(): array
    {
        $rows = $this->table('patient_treatments', ClinicPermission::VisitView)
            ->where('patient_treatments.status', '!=', PatientTreatment::CANCELLED)
            ->where('patient_treatments.created_at', '>=', $this->dayStart($this->range->from))
            ->where('patient_treatments.created_at', '<', $this->dayStart($this->range->to->addDay()))
            ->groupBy('title')->selectRaw('title, count(*) as total')->orderByDesc('total')->limit(6)->get();

        return Block::bars('treatments_started', 'Treatments started · '.$this->range->label(), 'activity', 'violet', $rows->map(fn (object $row) => [
            'label' => (string) ($row->title ?: 'Treatment'),
            'value' => (int) $row->total,
        ])->all(), 'No treatments started in this period.', href: $this->link('clinic.treatment-plans.index'));
    }

    public function treatmentPlansPending(): array
    {
        $plans = TreatmentPlan::query()->withoutGlobalScopes()->where('clinic_id', $this->clinic()->id)
            ->whereIn('status', [TreatmentPlan::PROPOSED, TreatmentPlan::PRESENTED])
            ->whereIn('patient_id', $this->patients()->select('patients.id'));
        $total = (clone $plans)->count();
        $rows = $plans->latest('id')->limit(8)->get(['id', 'patient_id', 'title', 'status']);
        $names = $this->patientNames($rows->pluck('patient_id')->all());

        return Block::list('treatment_plans_pending', 'Pending treatment plans', 'clipboard', 'amber', $rows->map(fn (TreatmentPlan $plan) => [
            'id' => $plan->id,
            'primary' => $names[$plan->patient_id] ?? 'Patient',
            'secondary' => $plan->title,
            'badge' => ucfirst((string) $plan->status),
            'tone' => 'amber',
            'href' => $this->patientLink($plan->patient_id),
        ])->all(), 'No treatment plan is waiting for an answer.', $this->link('clinic.treatment-plans.index'), $total);
    }

    public function treatmentsCompleted(): array
    {
        $done = $this->table('patient_treatments', ClinicPermission::VisitView)->where('patient_treatments.status', PatientTreatment::COMPLETED)
            ->where('patient_treatments.completed_at', '>=', $this->dayStart($this->range->from))
            ->where('patient_treatments.completed_at', '<', $this->dayStart($this->range->to->addDay()));
        $total = (clone $done)->count();
        $rows = $done->orderByDesc('completed_at')->limit(8)->get(['id', 'patient_id', 'title']);
        $names = $this->patientNames($rows->pluck('patient_id')->all());

        return Block::list('treatments_completed', 'Completed treatments · '.$this->range->label(), 'check', 'green', $rows->map(fn (object $row) => [
            'id' => $row->id,
            'primary' => $names[$row->patient_id] ?? 'Patient',
            'secondary' => $row->title ?: 'Treatment',
            'href' => $this->patientLink($row->patient_id),
        ])->all(), 'No treatment was completed in this period.', $this->link('clinic.treatment-plans.index'), $total);
    }

    public function followThrough(): array
    {
        $due = $this->scoped(PatientFollowUp::query()->where('clinic_id', $this->clinic()->id), 'branch_id', ClinicPermission::PatientView)
            ->where('status', PatientFollowUp::DUE)->whereDate('due_on', '<=', $this->today()->toDateString())->count();
        $cutoff = $this->today()->subDays(self::INACTIVE_DAYS)->toDateString();
        // Came before, and not once in the last six months.
        $inactive = $this->table('patient_visits', ClinicPermission::PatientView)->groupBy('patient_id')
            ->havingRaw('max(visit_date) < ?', [$cutoff])->select('patient_id');
        $inactiveCount = DB::query()->fromSub($inactive, 'inactive')->count();

        return Block::list('follow_through', 'Patient follow-through', 'phone', 'amber', [
            ['id' => 'follow_ups', 'primary' => 'Follow-ups pending', 'secondary' => 'Due today or earlier', 'badge' => (string) $due, 'tone' => $due > 0 ? 'amber' : 'green', 'href' => $this->link('clinic.follow-ups.index')],
            ['id' => 'inactive', 'primary' => 'Inactive patients', 'secondary' => 'No visit in the last 6 months', 'badge' => (string) $inactiveCount, 'tone' => 'slate', 'href' => $this->link('clinic.patients.index')],
        ], 'Nothing pending.');
    }

    public function callbacks(): ?array
    {
        $callbacks = $this->section('callbacks');

        return $callbacks && $callbacks['rows'] !== [] ? ['type' => 'callbacks', 'title' => 'Patients to call', 'icon' => 'phone', 'tone' => 'blue', 'callbacks' => $callbacks] : null;
    }

    public function setupSteps(): ?array
    {
        $steps = $this->section('setup')['steps'] ?? null;

        return $steps ? ['type' => 'setup', 'title' => 'Clinic setup steps', 'steps' => $steps] : null;
    }

    public function needsAttention(): ?array
    {
        $setup = $this->section('setup');
        $decisions = $this->section('decisions');
        if (! $setup && ! $decisions) {
            return null;
        }
        $rows = [];
        foreach ($setup['items'] ?? [] as $item) {
            $rows[] = ['id' => 'setup-'.$item['id'], 'primary' => $item['title'], 'secondary' => $item['detail'], 'badge' => 'Set up', 'tone' => 'rose', 'href' => $item['href']];
        }
        foreach ($decisions['items'] ?? [] as $item) {
            $rows[] = ['id' => $item['id'], 'primary' => $item['primary'], 'secondary' => $item['secondary'] ?? null, 'badge' => (string) $item['count'], 'tone' => ($item['status'] ?? '') === 'pending' ? 'amber' : 'rose', 'href' => $item['href'] ?? null];
        }

        return Block::list('needs_attention', 'Needs your attention', 'bell', 'rose', $rows, 'All clear. Nothing is waiting on you.');
    }

    /** Discounts and deletions only the owner decides. */
    public function approvals(): ?array
    {
        if (! ($this->access->isOwner() && $this->access->ownerModeActive())) {
            return null;
        }
        $rows = [];
        $add = function (string $id, string $label, int $count, ?string $href) use (&$rows): void {
            if ($count > 0) {
                $rows[] = ['id' => $id, 'primary' => $label, 'badge' => (string) $count, 'tone' => 'amber', 'href' => $href];
            }
        };
        $add('discounts', 'Discounts asked for', DB::table('discount_requests')->where('clinic_id', $this->clinic()->id)->where('status', DiscountRequest::PENDING)->count(), $this->link('clinic.billing.index'));
        $add('deletions', 'Deletion requests', DB::table('deletion_requests')->where('clinic_id', $this->clinic()->id)->where('status', DeletionRequest::PENDING)->count(), $this->link('clinic.approvals.index'));

        return Block::list('approvals', 'Waiting for your approval', 'check', 'amber', $rows, 'Nothing is waiting for approval.');
    }

    public function upcomingAppointments(): array
    {
        $rows = $this->scoped(Appointment::withoutGlobalScopes()->where('clinic_id', $this->clinic()->id), 'branch_id', ClinicPermission::AppointmentView)
            ->where('scheduled_at', '>', ClinicClock::now()->toDateTimeString())
            ->whereIn('status', [AppointmentStatus::Scheduled->value, AppointmentStatus::Confirmed->value])
            ->orderBy('scheduled_at')->limit(6)->get();
        $names = $this->patientNames($rows->pluck('patient_id')->all());

        return Block::list('upcoming_appointments', 'Upcoming appointments', 'calendar', 'blue', $rows->map(fn (Appointment $appointment) => [
            'id' => $appointment->id,
            'primary' => $names[$appointment->patient_id] ?? $appointment->prospect_name ?? 'Patient',
            'secondary' => CarbonImmutable::parse($appointment->scheduled_at)->format('D j M · g:i A'),
            'href' => $this->patientLink($appointment->patient_id),
        ])->all(), 'No upcoming appointments.', $this->link('clinic.appointments.index'));
    }

    public function recentActivity(): ?array
    {
        $activity = $this->section('activity');
        if (! $activity) {
            return null;
        }

        return Block::list('recent_activity', 'Recent activity', 'history', 'slate', collect($activity['items'] ?? [])->map(fn (array $item, int $index) => [
            'id' => $item['id'] ?? $index,
            'primary' => $item['primary'] ?? $item['title'] ?? 'Change',
            'secondary' => implode(' · ', array_filter([$item['secondary'] ?? null, $item['time'] ?? null])),
        ])->values()->all(), 'No sensitive changes lately.', $this->link('clinic.activity.index'));
    }

    private function patients(): EloquentBuilder
    {
        return app(PatientBranchAccess::class)->restrict(Patient::query()->where('patients.clinic_id', $this->clinic()->id));
    }

    private function queueToday(): Builder
    {
        $query = DB::table('clinic_queue_items')->join('clinic_queues', 'clinic_queues.id', '=', 'clinic_queue_items.clinic_queue_id')
            ->where('clinic_queues.clinic_id', $this->clinic()->id)->whereDate('clinic_queues.queue_date', $this->today()->toDateString());

        return $this->scoped($query, 'clinic_queues.branch_id', ClinicPermission::VisitView);
    }
}
