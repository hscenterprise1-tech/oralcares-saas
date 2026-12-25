<?php

namespace App\Support\Dashboard;

use App\AppointmentStatus;
use App\BillingStatus;
use App\ClinicPermission;
use App\LabCaseStatus;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\Patient;
use App\Models\PatientTreatment;
use App\Services\Billing\BillingRegister;
use App\Services\ClinicContext;
use App\Support\ClinicAccess\BranchReach;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\ClinicClock;
use App\Support\ClinicFrontend;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The Command Center's "look at any dates, any doctor" card: visits, money and
 * treatment work for a period, optionally for one doctor.
 *
 * Each group is sent only to someone who may see it (appointments, billing for
 * the owner with the owner's privileges, patients for treatment work), at the
 * branches that permission reaches.
 */
class ClinicNumbers
{
    /** @var array<string, string> */
    public const PERIODS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'week' => 'Last 7 days',
        'month' => 'This month',
        'last_month' => 'Last month',
        'custom' => 'Choose dates',
    ];

    /** The longest range chosen by hand. */
    private const MAX_DAYS = 366;

    /** @var array<string, string> */
    private array $routeParameters = [];

    public function __construct(
        protected ClinicAccess $access,
        protected ClinicContext $context,
        protected BillingRegister $register,
    ) {}

    /**
     * @param  array<string, mixed>  $input  `period`, `doctor`, and `from`/`to` for chosen dates
     * @param  array<string, string>  $routeParameters
     * @return array<string, mixed>|null
     */
    public function build(array $input, array $routeParameters = []): ?array
    {
        $this->routeParameters = $routeParameters;
        $clinic = $this->context->clinic();
        $seesVisits = $this->access->allows(['permissions' => ['appointment.view'], 'module' => 'appointments']);
        $seesPatients = $this->access->allows(['permissions' => ['patient.view'], 'module' => 'patients']);
        // Bills and money received are separate permissions; either brings its own figures.
        $seesMoney = $this->access->allows(['permissions' => ['billing.view'], 'module' => 'billing']);

        if ($clinic === null || $this->context->membership() === null || (! $seesVisits && ! $seesPatients && ! $seesMoney)) {
            return null;
        }

        $period = is_string($input['period'] ?? null) && isset(self::PERIODS[$input['period']]) ? $input['period'] : 'today';
        [$from, $to] = $this->range($period, $input);

        $doctors = ClinicEmployee::withoutGlobalScopes()->where('clinic_id', $clinic->id)->whereHas('practitionerProfile')
            ->orderBy('name')->limit(100)->get(['id', 'name']);
        $doctor = $doctors->firstWhere('id', (int) (is_scalar($input['doctor'] ?? null) ? $input['doctor'] : 0))?->id;

        $groups = array_values(array_filter([
            $seesVisits ? $this->visits($clinic, $from, $to, $doctor, $seesPatients) : null,
            $seesMoney ? $this->money($clinic, $from, $to, $doctor) : null,
            $seesPatients ? $this->work($clinic, $from, $to, $doctor) : null,
        ]));

        return [
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'doctor' => $doctor,
            'periods' => collect(self::PERIODS)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all(),
            'doctors' => $doctors->map(fn (ClinicEmployee $employee) => ['id' => $employee->id, 'name' => $employee->name])->values()->all(),
            'currency' => (string) config('reception.currency', 'INR'),
            'groups' => $groups,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(string $period, array $input): array
    {
        $today = CarbonImmutable::parse(ClinicClock::today()->toDateString());

        if ($period === 'custom') {
            $date = fn (string $key) => is_string($input[$key] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input[$key])
                ? CarbonImmutable::parse($input[$key]) : null;
            $from = $date('from') ?? $today;
            $to = $date('to') ?? $today;
            if ($from->greaterThan($to)) {
                [$from, $to] = [$to, $from];
            }

            return [$from->lessThan($to->subDays(self::MAX_DAYS)) ? $to->subDays(self::MAX_DAYS) : $from, $to];
        }

        return match ($period) {
            'yesterday' => [$today->subDay(), $today->subDay()],
            'week' => [$today->subDays(6), $today],
            'month' => [$today->startOfMonth(), $today],
            'last_month' => [$today->startOfMonth()->subMonth(), $today->startOfMonth()->subDay()],
            default => [$today, $today],
        };
    }

    /** @return array<string, mixed> */
    private function visits(Clinic $clinic, CarbonImmutable $from, CarbonImmutable $to, ?int $doctor, bool $seesPatients): array
    {
        // Appointment times are the clinic's own clock, so they are compared as dates.
        $query = Appointment::withoutGlobalScopes()->where('appointments.clinic_id', $clinic->id)
            ->where('scheduled_at', '>=', $from->toDateString())->where('scheduled_at', '<', $to->addDay()->toDateString())
            ->when($doctor, fn ($q) => $q->where('practitioner_id', $doctor));
        $this->reach(ClinicPermission::AppointmentView)->apply($query, 'appointments.branch_id', $this->context->branch()?->id);
        $byStatus = $query->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $of = fn (AppointmentStatus $status) => (int) ($byStatus[$status->value] ?? 0);

        $reports = $this->link('clinic.reports.index', ['report' => 'operations_appointments', 'from' => $from->toDateString(), 'to' => $to->toDateString()] + ($doctor ? ['practitioner_id' => $doctor] : []));

        $figures = [
            $this->figure('appointments', 'Appointments', (int) $byStatus->sum() - $of(AppointmentStatus::Cancelled), $reports),
            $this->figure('completed', 'Patients seen', $of(AppointmentStatus::Completed), $reports),
            $this->figure('missed', 'Did not come', $of(AppointmentStatus::NoShow), $reports),
            $this->figure('cancelled', 'Cancelled', $of(AppointmentStatus::Cancelled), $reports),
        ];

        // A patient is registered with the clinic, not with a doctor.
        if ($seesPatients && $doctor === null) {
            $figures[] = $this->figure('new_patients', 'New patients', $this->between(
                Patient::withoutGlobalScopes()->where('clinic_id', $clinic->id)->toBase(), 'created_at', $from, $to
            )->count(), $this->link('clinic.patients.index'));
        }

        return ['key' => 'visits', 'title' => 'Visits', 'figures' => $figures];
    }

    /** @return array<string, mixed> */
    private function money(Clinic $clinic, CarbonImmutable $from, CarbonImmutable $to, ?int $doctor): array
    {
        $reach = $this->register->reach(ClinicPermission::BillingView);
        $filters = ['q' => '', 'status' => null, 'branch' => $this->context->branch()?->id, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'method' => null, 'type' => null];

        $billed = $this->register->bills($clinic->id, $reach, $filters)
            ->where('patient_billings.status', '!=', BillingStatus::Cancelled->value)
            ->when($doctor, fn (Builder $q) => $q->where('patient_billings.doctor_id', $doctor));
        $collected = $this->register->collections($clinic->id, $reach, $filters)
            ->when($doctor, fn (Builder $q) => $q->where('patient_billings.doctor_id', $doctor));
        $range = array_filter(['from' => $filters['from'], 'to' => $filters['to'], 'branch' => $filters['branch']]);

        return ['key' => 'money', 'title' => 'Money', 'figures' => array_values(array_filter([
            $this->figure('billed', 'Bills made', round((float) (clone $billed)->sum('patient_billings.final_amount'), 2), $doctor ? null : $this->link('clinic.billing.index', $range), money: true),
            $this->access->allows(['permissions' => ['collections.view']]) ? $this->figure('collected', 'Money received', round((float) $collected->sum('patient_billing_payments.amount'), 2), $doctor ? null : $this->link('clinic.billing.index', ['view' => 'collections'] + $range), money: true) : null,
            $this->figure('unpaid', 'Still unpaid on these bills', round((float) $billed->sum('patient_billings.outstanding_balance'), 2), null, money: true),
        ]))];
    }

    /**
     * Treatment work: what was started and finished in the period, and what is
     * still open now.
     *
     * @return array<string, mixed>
     */
    private function work(Clinic $clinic, CarbonImmutable $from, CarbonImmutable $to, ?int $doctor): array
    {
        $reach = $this->reach(ClinicPermission::PatientView);
        $branch = $this->context->branch()?->id;

        $treatments = function () use ($clinic, $reach, $branch, $doctor): Builder {
            $query = DB::table('patient_treatments')->where('clinic_id', $clinic->id)
                ->when($doctor, fn (Builder $q) => $q->where('practitioner_id', $doctor));
            $reach->apply($query, 'branch_id', $branch);

            return $query;
        };

        // A procedure belongs to a branch and a doctor through its consultation.
        $procedures = DB::table('patient_procedures as p')->join('clinical_encounters as e', 'e.id', '=', 'p.encounter_id')
            ->where('p.clinic_id', $clinic->id)->whereNull('e.voided_at')->where('p.status', 'completed')
            ->when($doctor, fn (Builder $q) => $q->where('e.doctor_id', $doctor));
        $reach->apply($procedures, 'e.branch_id', $branch);

        $xrays = DB::table('xray_records')->where('clinic_id', $clinic->id)
            ->when($doctor, fn (Builder $q) => $q->where('requesting_doctor_id', $doctor));

        $lab = function () use ($clinic, $reach, $branch, $doctor): Builder {
            $query = DB::table('lab_orders')->where('clinic_id', $clinic->id)
                ->whereNotIn('status', [LabCaseStatus::Draft->value, LabCaseStatus::Delivered->value, LabCaseStatus::Trial->value, LabCaseStatus::TrialAccepted->value, LabCaseStatus::Fitted->value, LabCaseStatus::Completed->value, LabCaseStatus::Cancelled->value])
                ->when($doctor, fn (Builder $q) => $q->where('requesting_doctor_id', $doctor));
            $reach->apply($query, 'branch_id', $branch);

            return $query;
        };

        $plans = $this->link('clinic.treatment-plans.index');
        $labPage = $this->link('clinic.lab.index');

        return ['key' => 'work', 'title' => 'Treatment work', 'figures' => [
            $this->figure('started', 'Treatments started', $this->between($treatments(), 'created_at', $from, $to)->count(), $plans),
            $this->figure('finished', 'Treatments finished', $this->between($treatments()->where('status', PatientTreatment::COMPLETED), 'completed_at', $from, $to)->count(), $plans),
            $this->figure('procedures', 'Procedures done', $this->between($procedures, 'p.performed_at', $from, $to)->count(), null),
            $this->figure('xrays', 'X-rays added', $this->between($xrays, 'created_at', $from, $to)->count(), $this->link('clinic.imaging.index')),
            $this->figure('under_way', 'Treatments running now', $treatments()->whereIn('status', [PatientTreatment::PLANNED, PatientTreatment::IN_PROGRESS, PatientTreatment::PAUSED])->count(), $plans),
            $this->figure('lab_waiting', 'Lab work awaited now', $lab()->count(), $labPage),
            $this->figure('lab_late', 'Lab work late', $lab()->where('delivery_due_date', '<', ClinicClock::today()->toDateString())->count(), $labPage),
        ]];
    }

    /** Narrows a stored instant (UTC) to the clinic's calendar days. */
    private function between(Builder $query, string $column, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $start = fn (CarbonImmutable $day) => CarbonImmutable::parse($day->toDateString(), ClinicClock::timezone())->startOfDay()->setTimezone(config('app.timezone'))->toDateTimeString();

        return $query->where($column, '>=', $start($from))->where($column, '<', $start($to->addDay()));
    }

    /** @return array{key: string, label: string, value: int|float, money: bool, href: string|null} */
    private function figure(string $key, string $label, int|float $value, ?string $href, bool $money = false): array
    {
        return compact('key', 'label', 'value', 'money', 'href');
    }

    private function reach(ClinicPermission $permission): BranchReach
    {
        return BranchReach::for($this->context->membership(), auth()->user(), $permission);
    }

    /** @param  array<string, mixed>  $query */
    private function link(string $route, array $query = []): ?string
    {
        return ClinicFrontend::available($route) && $this->access->allows(['route' => $route])
            ? route($route, $this->routeParameters + $query, false)
            : null;
    }
}
