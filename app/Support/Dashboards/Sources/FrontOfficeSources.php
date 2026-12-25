<?php

namespace App\Support\Dashboards\Sources;

use App\AppointmentStatus;
use App\BillingStatus;
use App\ClinicPermission;
use App\Models\Patient;
use App\QueueItemStatus;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Patient\PatientDirectory;
use App\Services\Patient\PatientReach;
use App\Services\Reception\FrontDesk;
use App\Support\ClinicClock;
use App\Support\Dashboards\Block;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The day at the desk: who came, who waits, and the queue at the branch being worked. */
class FrontOfficeSources extends Source
{
    /** @var array{new: int, repeat: int, all: int}|null */
    private ?array $visits = null;

    public function visitsToday(): array
    {
        return Block::kpi('visits_today', "Today's patients", $this->visits()['all'], 'users', 'blue', $this->link('clinic.reception'));
    }

    public function newToday(): array
    {
        return Block::kpi('new_today', 'New patients', $this->visits()['new'], 'user-plus', 'teal');
    }

    public function repeatToday(): array
    {
        return Block::kpi('repeat_today', 'Repeat patients', $this->visits()['repeat'], 'repeat', 'slate');
    }

    public function appointmentsToday(): array
    {
        $byStatus = $this->table('appointments', ClinicPermission::AppointmentView)
            ->whereDate('scheduled_at', $this->today()->toDateString())
            ->where('appointments.status', '!=', AppointmentStatus::Cancelled->value)
            ->groupBy('appointments.status')->selectRaw('appointments.status, count(*) as total')->pluck('total', 'status');
        $toArrive = (int) (($byStatus[AppointmentStatus::Scheduled->value] ?? 0) + ($byStatus[AppointmentStatus::Confirmed->value] ?? 0));

        return Block::kpi('appointments_today', "Today's appointments", (int) $byStatus->sum(), 'calendar', 'amber', $this->link('clinic.appointments.index', ['view' => 'day']), $toArrive > 0 ? "{$toArrive} still to arrive" : null);
    }

    public function waiting(): array
    {
        $now = ClinicClock::now();
        // Queue times are the clinic's wall clock, as the desk reads them.
        $waits = $this->queueToday()->whereIn('clinic_queue_items.status', $this->waitingStatuses())->whereNotNull('clinic_queue_items.checked_in_at')
            ->pluck('clinic_queue_items.checked_in_at')
            ->map(fn ($at) => max(0, (int) CarbonImmutable::parse($at, $now->getTimezone())->diffInMinutes($now)));

        return Block::kpi('waiting', 'Waiting patients', $this->queueToday()->whereIn('clinic_queue_items.status', $this->waitingStatuses())->count(), 'clock', 'rose', $this->link('clinic.reception'), $waits->isEmpty() ? null : 'Avg. wait '.(int) round($waits->avg()).' min');
    }

    public function withDoctor(): array
    {
        return Block::kpi('with_doctor', 'With a doctor', $this->queueToday()->where('clinic_queue_items.status', QueueItemStatus::InConsultation->value)->count(), 'stethoscope', 'violet', $this->link('clinic.reception'));
    }

    public function completedVisits(): array
    {
        return Block::kpi('completed_visits', 'Completed visits', $this->queueToday()->where('clinic_queue_items.status', QueueItemStatus::Completed->value)->count(), 'check', 'green', $this->link('clinic.reception'));
    }

    public function patientsTotal(): array
    {
        $access = app(PatientBranchAccess::class);
        $patients = $access->restrict(Patient::query()->where('patients.clinic_id', $this->clinic()->id));
        // A doctor's figure is their own patients, as their patient list opens on.
        $doctor = app(PatientReach::class)->isNarrowed() ? $this->context->currentEmployee() : null;
        if ($doctor) {
            $patients->whereIn('patients.id', app(PatientDirectory::class)->ownPatientIds($this->clinic()->id, $doctor->id, $access->branchIds()));

            return Block::kpi('patients_total', 'My patients', $patients->count(), 'users', 'blue', $this->link('clinic.patients.index', ['view' => 'mine']));
        }

        return Block::kpi('patients_total', 'Total patients', $patients->count(), 'users', 'blue', $this->link('clinic.patients.index'));
    }

    public function pendingBills(): array
    {
        $count = $this->table('patient_billings', ClinicPermission::BillingView)
            ->whereIn('status', [BillingStatus::Pending->value, BillingStatus::PartiallyPaid->value])
            ->where('outstanding_balance', '>', 0)->where('issued_at', '>=', $this->dayStart($this->today()))->count();

        return Block::kpi('pending_bills', 'Bills pending today', $count, 'receipt', 'amber', $this->link('clinic.billing.index'));
    }

    /** Waiting first, then with a doctor, then done; each row opens its details popup. */
    public function patientQueue(): ?array
    {
        $branch = $this->context->branch();
        if (! $branch) {
            return null;
        }
        $desk = app(FrontDesk::class)->desk($this->clinic(), $branch, auth()->user());
        $rows = collect($desk['waiting'])->concat($desk['with_doctor'])->concat($desk['done'])->values();
        $booked = $rows->isEmpty() ? collect() : DB::table('clinic_queue_items')
            ->join('appointments', 'appointments.id', '=', 'clinic_queue_items.appointment_id')
            ->whereIn('clinic_queue_items.id', $rows->pluck('id'))->pluck('appointments.scheduled_at', 'clinic_queue_items.id');

        return Block::table('patient_queue', 'Patient queue', 'clock', 'amber', [
            ['key' => 'patient', 'label' => 'Patient'],
            ['key' => 'uhid', 'label' => 'Patient ID'],
            ['key' => 'doctor', 'label' => 'Doctor'],
            ['key' => 'time', 'label' => 'Appointment'],
            ['key' => 'wait', 'label' => 'Waiting'],
            ['key' => 'status', 'label' => 'Status'],
        ], $rows->map(function (array $row) use ($booked) {
            $time = $booked[$row['id']] ?? null;
            $status = Str::headline($row['status']);
            $cells = [
                'patient' => $row['patient']['name'] ?? 'Patient',
                'uhid' => $row['patient']['uhid'] ?? '—',
                'doctor' => $row['doctor']['name'] ?? 'Not assigned',
                'time' => $time ? date('g:i A', strtotime((string) $time)) : 'Walk-in',
                'wait' => $row['wait_minutes'] !== null ? $row['wait_minutes'].' min' : '—',
                'status' => $status,
            ];

            return [
                'id' => $row['id'],
                'cells' => $cells,
                'popup' => [
                    'kind' => 'queue',
                    'title' => $cells['patient'],
                    'facts' => [
                        ['label' => 'Token', 'value' => (string) $row['token']],
                        ['label' => 'Patient ID', 'value' => $cells['uhid']],
                        ['label' => 'Doctor', 'value' => $cells['doctor']],
                        ['label' => 'Floor', 'value' => $row['floor'] !== null && $row['floor'] !== '' ? (string) $row['floor'] : 'Not set'],
                        ['label' => 'Appointment', 'value' => $cells['time']],
                        ['label' => 'Waiting', 'value' => $cells['wait']],
                        ['label' => 'Status', 'value' => $status],
                    ],
                    'alerts' => array_column($row['safety'], 'label'),
                    'patient_href' => $row['links']['patient'],
                    'desk_href' => $this->link('clinic.reception'),
                    'status_url' => in_array($row['status'], ['waiting', 'called'], true) ? $row['links']['status'] : null,
                    'called' => $row['status'] === 'called',
                ],
            ];
        })->all(), 'Nobody has checked in yet today.', $this->link('clinic.reception'));
    }

    /** The queue for a member who works it without the front desk (a nurse, a manager): names and where each stands. */
    public function waitingQueue(): array
    {
        $rows = $this->queueToday()->join('patient_visits', 'patient_visits.id', '=', 'clinic_queue_items.patient_visit_id')
            ->whereIn('clinic_queue_items.status', [...$this->waitingStatuses(), QueueItemStatus::InConsultation->value])
            ->orderBy('clinic_queue_items.checked_in_at')->limit(12)
            ->get(['clinic_queue_items.id', 'clinic_queue_items.status', 'patient_visits.patient_id']);
        $names = $this->patientNames($rows->pluck('patient_id')->all());

        return Block::list('waiting_queue', 'Waiting queue', 'clock', 'blue', $rows->map(fn (object $row) => [
            'id' => $row->id,
            'primary' => $names[$row->patient_id] ?? 'Patient',
            'badge' => Str::headline($row->status),
            'tone' => $row->status === QueueItemStatus::InConsultation->value ? 'violet' : 'amber',
            'href' => $this->patientLink($row->patient_id),
        ])->all(), 'The queue is empty.');
    }

    /** @return array{new: int, repeat: int, all: int} */
    private function visits(): array
    {
        if ($this->visits === null) {
            $counts = $this->table('patient_visits', ClinicPermission::VisitView)
                ->whereDate('visit_date', $this->today()->toDateString())
                ->where(fn (Builder $q) => $q->whereNull('visit_status')->orWhere('visit_status', '!=', 'cancelled'))
                ->groupBy('registration_type')->selectRaw('registration_type, count(*) as total')->pluck('total', 'registration_type');
            $this->visits = ['new' => (int) ($counts['new'] ?? 0), 'repeat' => (int) ($counts['repeat'] ?? 0), 'all' => (int) $counts->sum()];
        }

        return $this->visits;
    }

    private function queueToday(): Builder
    {
        $query = DB::table('clinic_queue_items')->join('clinic_queues', 'clinic_queues.id', '=', 'clinic_queue_items.clinic_queue_id')
            ->where('clinic_queues.clinic_id', $this->clinic()->id)->whereDate('clinic_queues.queue_date', $this->today()->toDateString());

        return $this->scoped($query, 'clinic_queues.branch_id', ClinicPermission::QueueManage);
    }

    /** @return list<string> */
    private function waitingStatuses(): array
    {
        return [QueueItemStatus::Waiting->value, QueueItemStatus::Called->value];
    }
}
