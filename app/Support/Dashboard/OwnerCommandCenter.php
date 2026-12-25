<?php

namespace App\Support\Dashboard;

use App\AppointmentStatus;
use App\BillingStatus;
use App\BranchStatus;
use App\ClinicPermission;
use App\EmploymentStatus;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\CatalogPriceVersion;
use App\Models\Clinic;
use App\Models\ClinicalProcedure;
use App\Models\Patient;
use App\Models\PatientFollowUp;
use App\Models\PatientTreatment;
use App\PaymentMethod;
use App\Services\Appointments\AppointmentAvailabilityService;
use App\Services\Appointments\AppointmentSettingsService;
use App\Services\Appointments\ClinicHolidays;
use App\Services\Billing\BillingRegister;
use App\Services\Business\ClinicExpenses;
use App\Services\Business\CollectionHealth;
use App\Services\ClinicContext;
use App\Services\Inventory\ClinicInventory;
use App\Services\PaymentService;
use App\Services\ResourceLimitService;
use App\Services\WhatsApp\ClinicWhatsApp;
use App\Support\ClinicAccess\BranchReach;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\ClinicClock;
use App\Support\ClinicFrontend;
use App\Support\ClinicOwnerSubscription;
use App\Support\Specialty\SpecialtyRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The Owner Command Center: the home page of whoever runs the clinic (the
 * owner, or an administrator who manages staff: the `command_center`
 * workspace).
 *
 * It is built in sections:
 *  - today: the day's operations;
 *  - schedule: today's patients, by time;
 *  - dues: who still owes money (owner only);
 *  - callbacks: follow-ups due and missed visits to ring;
 *  - money: billing for today and this month;
 *  - spending: expenses waiting on someone;
 *  - decisions;
 *  - branches;
 *  - people: people and plan;
 *  - security;
 *  - activity: sensitive actions.
 *
 * Each section is sent only when this member may see it, so data they may not
 * see never reaches the browser. The owner-only sections go to the owner with
 * the owner's privileges (`OwnerMode::authorized()`): from sign-in for an owner
 * who does not treat patients. A doctor-owner works in Doctor Mode and reaches
 * the Command Center only by entering Owner Mode. An administrator never
 * receives the owner-only sections.
 *
 * Every figure here is the count or total of the list it links to: money comes
 * from `BillingRegister`, the same read model the Billing pages use, with the
 * same branch reach and clinic-time day boundaries. A figure links only to a
 * page that exists (`ClinicFrontend`), and otherwise is not a link.
 */
class OwnerCommandCenter
{
    /** Sections only the owner sees, with the owner's privileges in effect. */
    public const OWNER_SECTIONS = ['setup', 'money', 'dues', 'people', 'security', 'activity'];

    /** How many clinic days the money trend covers, today included. */
    public const TREND_DAYS = 30;

    /** How long after it joins a clinic is shown its first steps. */
    public const NEW_CLINIC_DAYS = 60;

    /** @var array<string, string> */
    private array $routeParameters = [];

    public function __construct(
        protected ClinicAccess $access,
        protected ClinicContext $context,
        protected DashboardData $data,
        protected BillingRegister $register,
        protected ResourceLimitService $limits,
        protected DashboardVisibility $visibility,
        protected SpecialtyRegistry $specialties,
        protected PaymentService $payments,
    ) {}

    /** Whether this member's home is the Command Center. */
    public function appliesTo(): bool
    {
        return in_array('command_center', $this->access->workspaces(), true);
    }

    /**
     * Every section this member may see, in reading order. A section that fails
     * to load reports `error` without taking the page down.
     *
     * @param  array<string, string>  $routeParameters
     * @param  list<string>|null  $only  read just these sections
     * @return array<string, array<string, mixed>>
     */
    public function sections(array $routeParameters = [], ?array $only = null): array
    {
        $this->routeParameters = $routeParameters;
        $sections = [];

        foreach (['mine', 'setup', 'today', 'schedule', 'money', 'dues', 'callbacks', 'spending', 'decisions', 'branches', 'stock', 'practice', 'dental', 'doctors', 'closures', 'people', 'security', 'activity'] as $name) {
            if ($only !== null && ! in_array($name, $only, true)) {
                continue;
            }
            if (in_array($name, self::OWNER_SECTIONS, true) && ! ($this->access->isOwner() && $this->access->ownerModeActive())) {
                continue;
            }

            try {
                $section = $this->{$name}();
            } catch (Throwable $exception) {
                report($exception);
                $section = ['state' => 'error'];
            }

            if ($section !== null) {
                $sections[$name] = $section;
            }
        }

        return $sections;
    }

    /**
     * This month's money, for a member the dashboard has already allowed to see it (the section itself is the owner's).
     *
     * @param  array<string, string>  $routeParameters
     * @return array<string, mixed>|null
     */
    public function monthMoney(array $routeParameters = []): ?array
    {
        $this->routeParameters = $routeParameters;

        return $this->money();
    }

    /* ------------------------------------------------------- their own day */

    /**
     * For an owner or administrator who also treats patients (a solo dentist,
     * say): their own patients waiting, seen and notes to finish, with the
     * queue that waits for them. The same read as the practitioner's Today.
     *
     * @return array<string, mixed>|null
     */
    protected function mine(): ?array
    {
        if (! $this->may('my_queue')) {
            return null;
        }
        $queue = $this->data->source('myQueue');

        return [
            'state' => 'ready',
            'figures' => [
                ['key' => 'my_waiting', 'label' => 'Waiting for you', 'value' => $queue['total'], 'href' => null],
                ['key' => 'my_seen', 'label' => 'Seen today', 'value' => $this->data->source('mySeen')['value'], 'href' => null],
                ['key' => 'my_notes', 'label' => 'Notes to finish', 'value' => $this->data->source('myNotes')['value'], 'href' => null],
            ],
            'queue' => $queue['items'],
            'today_href' => $this->link('clinic.consultations.index'),
        ];
    }

    /* ----------------------------------------------------------- operations */

    /** @return array<string, mixed>|null */
    protected function today(): ?array
    {
        $figures = [];
        $add = function (string $widget, string $label, ?string $href = null) use (&$figures): void {
            if ($this->may($widget)) {
                $figures[] = ['key' => $widget, 'label' => $label, ...$this->data->source(DashboardWidgets::definition($widget)['source']), 'href' => $href];
            }
        };

        $add('patients_today', 'Patients today');
        $add('appointments_today', 'Appointments', $this->link('clinic.appointments.index', ['view' => 'day']));
        $add('waiting_now', 'Waiting now');
        $add('with_doctor_now', 'With a doctor');

        return $figures === [] ? null : ['state' => 'ready', 'figures' => $figures];
    }

    /* ------------------------------------------------------------- schedule */

    /**
     * Today's patients in time order, with their doctor and where they are. Cancelled bookings are left out.
     *
     * @return array<string, mixed>|null
     */
    protected function schedule(): ?array
    {
        if (! $this->access->allows(['permissions' => ['appointment.view'], 'module' => 'appointments'])) {
            return null;
        }

        $today = ClinicClock::today();
        $query = Appointment::withoutGlobalScopes()->where('appointments.clinic_id', $this->clinic()->id)
            ->whereBetween('scheduled_at', [$today->startOfDay(), $today->endOfDay()])
            ->where('status', '!=', AppointmentStatus::Cancelled->value);
        $this->reach(ClinicPermission::AppointmentView)->apply($query, 'appointments.branch_id', $this->context->branch()?->id);
        $total = (clone $query)->count();
        $rows = $query->with(['patient' => fn ($patient) => $patient->withoutGlobalScopes(), 'practitioner' => fn ($doctor) => $doctor->withoutGlobalScopes()])
            ->orderBy('scheduled_at')->limit(50)->get();

        return [
            'state' => 'ready',
            'total' => $total,
            'rows' => $rows->map(fn (Appointment $appointment) => [
                'id' => $appointment->id,
                'time' => $appointment->scheduled_at->format('g:i A'),
                // A booking made online or by phone has a name but no patient record yet.
                'patient' => $appointment->patient?->name ?? $appointment->prospect_name ?? 'Patient',
                'doctor' => $appointment->practitioner?->name,
                'status' => $appointment->status->value,
                'href' => $appointment->patient_id ? $this->link('clinic.patients.show', ['patient' => $appointment->patient_id]) : null,
            ])->values()->all(),
            'href' => $this->link('clinic.appointments.index', ['view' => 'day']),
            // The list above matters more than this: a doctor's hours that cannot be read leave only this part out.
            'free' => rescue(fn () => $this->freeToday()),
        ];
    }

    /**
     * Time still open with each doctor for the rest of today, as appointments
     * of the clinic's usual length that fit one after another.
     *
     * @return array{total: int, doctors: list<array{id: int, name: string, free: int, next: string|null}>}|null
     */
    private function freeToday(): ?array
    {
        $clinic = $this->clinic();
        $availability = app(AppointmentAvailabilityService::class);
        $minutes = app(AppointmentSettingsService::class)->resolve($clinic)['default_duration_minutes'];
        $branches = $this->context->branch()
            ? collect([$this->context->branch()])
            : ($this->context->membership()?->accessibleActiveBranches()->limit(10)->get() ?? collect());

        $doctors = [];
        $open = [];
        foreach ($branches as $branch) {
            $providers = $availability->providers($clinic, $branch);
            foreach ($providers as $provider) {
                $doctors[$provider->id] = $provider->name;
            }
            foreach ($availability->freeSlots($clinic, $branch, $providers->pluck('id')->all(), ClinicClock::today(), 1, $minutes, 1000) as $slot) {
                $open[$slot['provider_id']][$slot['start']] = $slot['end'];
            }
        }

        if ($doctors === []) {
            return null;
        }

        $rows = [];
        foreach ($doctors as $id => $name) {
            $starts = $open[$id] ?? [];
            ksort($starts);
            $free = 0;
            $busyUntil = '';
            foreach ($starts as $start => $end) {
                if ($start >= $busyUntil) {
                    $free++;
                    $busyUntil = $end;
                }
            }
            $first = array_key_first($starts);
            $rows[] = ['id' => $id, 'name' => $name, 'free' => $free, 'next' => $first ? CarbonImmutable::parse($first)->format('g:i A') : null];
        }

        return ['total' => array_sum(array_column($rows, 'free')), 'doctors' => collect($rows)->sortByDesc('free')->values()->all()];
    }

    /* ----------------------------------------------------------------- dues */

    /**
     * Who still owes money: open balances added up per patient, the largest first. The total is the
     * Outstanding figure of the Billing list.
     *
     * @return array<string, mixed>|null
     */
    protected function dues(): ?array
    {
        if (! $this->access->allows(['permissions' => ['billing.view'], 'module' => 'billing'])) {
            return null;
        }

        $branch = $this->context->branch()?->id;
        $open = DB::table('patient_billings')->where('clinic_id', $this->clinic()->id)
            ->whereIn('status', [BillingStatus::Pending->value, BillingStatus::PartiallyPaid->value])->where('outstanding_balance', '>', 0);
        $this->register->reach(ClinicPermission::BillingView)->apply($open, 'branch_id', $branch);

        $rows = (clone $open)->groupBy('patient_id')
            ->selectRaw('patient_id, sum(outstanding_balance) as due, min(issued_at) as oldest, count(*) as bills')
            ->orderByDesc('due')->limit(8)->get();
        $patients = DB::table('patients')->where('clinic_id', $this->clinic()->id)->whereIn('id', $rows->pluck('patient_id'))->get(['id', 'name', 'phone'])->keyBy('id');
        $today = ClinicClock::today();

        return [
            'state' => 'ready',
            'currency' => (string) config('reception.currency', 'INR'),
            'total' => round((float) (clone $open)->sum('outstanding_balance'), 2),
            'patients' => (clone $open)->distinct()->count('patient_id'),
            'rows' => $rows->map(fn (object $row) => [
                'id' => (int) $row->patient_id,
                'patient' => $patients[$row->patient_id]->name ?? 'Patient',
                'phone' => $patients[$row->patient_id]->phone ?? null,
                'due' => round((float) $row->due, 2),
                'bills' => (int) $row->bills,
                'days' => $row->oldest === null ? null : (int) CarbonImmutable::parse($row->oldest)->startOfDay()->diffInDays($today->startOfDay()),
                'href' => $this->link('clinic.patients.show', ['patient' => $row->patient_id]),
            ])->values()->all(),
            'href' => $this->link('clinic.billing.index', array_filter(['branch' => $branch])),
        ];
    }

    /* ------------------------------------------------------------ callbacks */

    /**
     * Whom to ring: follow-ups due by today and not yet booked, then the patients who did not turn up in the
     * last 7 days. Phone numbers go to the owner only.
     *
     * @return array<string, mixed>|null
     */
    protected function callbacks(): ?array
    {
        // The follow-up widget's rule without its need for one active branch: the owner reads every branch at once.
        $clinic = $this->clinic();
        if (! $this->access->allows(['permissions' => DashboardWidgets::FOLLOW_UPS['permissions'], 'module' => DashboardWidgets::FOLLOW_UPS['module']])
            || (! $this->access->isOwner() && $this->visibility->hides($clinic, $this->access->roles(), 'follow_ups_due'))) {
            return null;
        }

        $branch = $this->context->branch()?->id;
        $today = ClinicClock::today();
        $reach = $this->reach(ClinicPermission::PatientView);

        $due = PatientFollowUp::query()->where('clinic_id', $clinic->id)->where('status', PatientFollowUp::DUE)
            ->whereDate('due_on', '<=', $today->toDateString());
        $reach->apply($due, 'branch_id', $branch);
        $missed = Appointment::withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('status', AppointmentStatus::NoShow->value)
            ->whereBetween('scheduled_at', [$today->subDays(6)->startOfDay(), $today->endOfDay()]);
        $reach->apply($missed, 'branch_id', $branch);

        $rows = (clone $due)->orderBy('due_on')->limit(6)->get()
            ->map(fn (PatientFollowUp $followUp) => ['key' => "follow-up-{$followUp->id}", 'patient_id' => $followUp->patient_id, 'kind' => 'follow_up', 'on' => $followUp->due_on->toDateString(), 'reason' => $followUp->reason])
            ->toBase()
            ->concat((clone $missed)->orderByDesc('scheduled_at')->limit(4)->get()
                ->map(fn (Appointment $appointment) => ['key' => "missed-{$appointment->id}", 'patient_id' => $appointment->patient_id, 'kind' => 'missed', 'on' => $appointment->scheduled_at->toDateString(), 'reason' => null])
                ->toBase());
        $patients = DB::table('patients')->where('clinic_id', $clinic->id)->whereIn('id', $rows->pluck('patient_id'))->get(['id', 'name', 'phone'])->keyBy('id');
        $withPhone = $this->access->isOwner() && $this->access->ownerModeActive();

        return [
            'state' => 'ready',
            'follow_ups' => (clone $due)->count(),
            'missed' => (clone $missed)->count(),
            'rows' => $rows->map(fn (array $row) => [
                ...$row,
                'patient' => $patients[$row['patient_id']]->name ?? 'Patient',
                'phone' => $withPhone ? ($patients[$row['patient_id']]->phone ?? null) : null,
                'href' => $this->link('clinic.patients.show', ['patient' => $row['patient_id']]),
            ])->values()->all(),
            'href' => $this->link('clinic.follow-ups.index', ['tab' => 'overdue', 'mine' => '0']),
        ];
    }

    /* ---------------------------------------------------------------- money */

    /**
     * Billed, collected, refunded and net, today and this month, plus the
     * balances still due now. Every figure is the total of a Billing list,
     * taken from that list's own filters.
     *
     * @return array<string, mixed>|null
     */
    protected function money(): ?array
    {
        if (! $this->access->allows(['permissions_all' => ['billing.view', 'collections.view'], 'module' => 'billing'])) {
            return null;
        }

        $clinic = $this->clinic();
        $reach = $this->register->reach(ClinicPermission::BillingView);
        $branch = $this->context->branch()?->id;
        $today = ClinicClock::today();
        // The clinic's desk methods (every method when it has not narrowed them), for saying which took nothing.
        $deskMethods = $this->payments->acceptedMethods($clinic, atDesk: true);
        $period = function (CarbonImmutable $from) use ($clinic, $reach, $branch, $today, $deskMethods): array {
            $filters = ['q' => '', 'status' => null, 'branch' => $branch, 'from' => $from->toDateString(), 'to' => $today->toDateString(), 'method' => null, 'type' => null];
            $summary = $this->register->summary($clinic->id, $reach, null, $filters);
            $figures = $summary['figures'];
            $range = array_filter(['from' => $filters['from'], 'to' => $filters['to'], 'branch' => $branch]);
            $used = collect($summary['by_method'])->pluck('method')->all();

            return [
                // Payments received by method: the same rows as `collected`, which is their sum (refunds are not
                // taken off here; they are their own figure). Each opens the Collections list for that method.
                'methods' => collect($summary['by_method'])->map(fn (array $row) => [
                    'key' => $row['method'],
                    'label' => PaymentMethod::tryFrom($row['method'])?->label() ?? Str::headline($row['method']),
                    'amount' => $row['total'],
                    'count' => $row['count'],
                    'href' => $this->link('clinic.billing.index', ['view' => 'collections', 'method' => $row['method']] + $range),
                ])->values()->all(),
                'unused_methods' => collect($deskMethods)->reject(fn (PaymentMethod $method) => in_array($method->value, $used, true))->map(fn (PaymentMethod $method) => $method->label())->values()->all(),
                'billed' => ['value' => $figures['billed'], 'count' => $figures['bills'], 'href' => $this->link('clinic.billing.index', $range)],
                'collected' => ['value' => $figures['collected'], 'href' => $this->link('clinic.billing.index', ['view' => 'collections'] + $range)],
                'refunded' => ['value' => $figures['refunded'], 'href' => $this->link('clinic.billing.reversals', ['type' => 'refund'] + $range)],
                'adjusted' => ['value' => $figures['adjusted'], 'href' => $this->link('clinic.billing.reversals', ['type' => 'adjustment'] + $range)],
                'net_collected' => ['value' => $figures['net_collected']],
                'discounts' => ['value' => $figures['discounts']],
            ];
        };
        $month = $period($today->startOfMonth());
        // The period before, over the same number of days, so the owner can tell up from down.
        $totals = function (CarbonImmutable $from, CarbonImmutable $to) use ($clinic, $reach, $branch): array {
            $figures = $this->register->summary($clinic->id, $reach, null, ['q' => '', 'status' => null, 'branch' => $branch, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'method' => null, 'type' => null])['figures'];

            return ['billed' => $figures['billed'], 'collected' => $figures['collected']];
        };
        $lastStart = $today->startOfMonth()->subMonth();
        $lastEnd = $lastStart->addDays(min($today->day, $lastStart->daysInMonth) - 1);

        return [
            'state' => 'ready',
            'currency' => (string) config('reception.currency', 'INR'),
            'today' => $period($today),
            'month' => $month,
            'compare' => ['today' => $totals($today->subDay(), $today->subDay()), 'month' => $totals($lastStart, $lastEnd)],
            // A balance as of now, over every open bill however old.
            'outstanding' => [
                'value' => $this->register->summary($clinic->id, $reach, null, ['q' => '', 'status' => null, 'branch' => $branch, 'from' => null, 'to' => null, 'method' => null, 'type' => null])['figures']['outstanding'],
                'href' => $this->link('clinic.billing.index', array_filter(['branch' => $branch])),
            ],
            'summary_href' => $this->link('clinic.billing.summary', array_filter(['branch' => $branch])),
            'target' => [
                ...app(CollectionHealth::class)->month($clinic, $reach),
                'save_href' => route('clinic.dashboard.target', $this->routeParameters, false),
            ],
            'drop' => app(CollectionHealth::class)->drop($clinic, $reach, $branch),
            // Billed and collected per clinic day for the last 30 days, on the summary's own basis.
            'trend' => $this->register->daily($clinic->id, $reach, $branch, $today->subDays(self::TREND_DAYS - 1)->toDateString(), $today->toDateString()),
        ];
    }

    /* ------------------------------------------------------------- spending */

    /**
     * Expenses waiting on someone, however old: to decide, and approved but
     * unpaid. Counted with the Expenses list's own reach, so each opens to
     * exactly these.
     *
     * @return array<string, mixed>|null
     */
    protected function spending(): ?array
    {
        if (! $this->access->allows(['permissions' => ['expense.view']])) {
            return null;
        }

        $membership = $this->context->membership();
        $user = auth()->user();
        if ($membership === null || $user === null) {
            return null;
        }
        $reach = BranchReach::for($membership, $user, ClinicPermission::ExpenseView);
        $byStatus = function (string $status) use ($reach): array {
            $query = DB::table('clinic_expenses')->where('clinic_id', $this->clinic()->id)->where('status', $status);
            $reach->apply($query, 'clinic_expenses.branch_id');
            $row = $query->selectRaw('count(*) as n, sum(amount) as total')->first();

            return [
                'count' => (int) $row->n,
                'amount' => round((float) $row->total, 2),
                'href' => $this->link('clinic.expenses.index', ['status' => $status, 'period' => 'all']),
            ];
        };

        // This month as the Expenses list counts it by default (`ExpenseController::index`): dated from the 1st to
        // today, at the same branches; spent is approved plus paid, never what still waits on a decision.
        $today = ClinicClock::today();
        $month = DB::table('clinic_expenses')->where('clinic_id', $this->clinic()->id)
            ->where('spent_on', '>=', $today->startOfMonth()->toDateString())->where('spent_on', '<', $today->addDay()->toDateString());
        $reach->apply($month, 'clinic_expenses.branch_id');
        $monthBy = (clone $month)->selectRaw('status, sum(amount) as total')->groupBy('status')->pluck('total', 'status');
        $spentToday = DB::table('clinic_expenses')->where('clinic_id', $this->clinic()->id)->whereIn('status', ['approved', 'paid'])
            ->where('spent_on', '>=', $today->toDateString())->where('spent_on', '<', $today->addDay()->toDateString());
        $reach->apply($spentToday, 'clinic_expenses.branch_id');
        $categories = app(ClinicExpenses::class)->categories($this->clinic());
        $topCategories = (clone $month)->whereIn('status', ['approved', 'paid'])->selectRaw('category_id, sum(amount) as total')
            ->groupBy('category_id')->orderByDesc('total')->limit(3)->pluck('total', 'category_id');

        return [
            'state' => 'ready',
            'currency' => (string) config('reception.currency', 'INR'),
            'today' => ['spent' => round((float) $spentToday->sum('amount'), 2)],
            'month' => [
                'spent' => round((float) ($monthBy['approved'] ?? 0) + (float) ($monthBy['paid'] ?? 0), 2),
                'paid' => round((float) ($monthBy['paid'] ?? 0), 2),
                'href' => $this->link('clinic.expenses.index'),
                'categories' => $topCategories->map(fn ($total, $id) => ['name' => $categories->firstWhere('id', $id)?->name ?? 'Other', 'total' => round((float) $total, 2)])->values()->all(),
            ],
            'to_decide' => $byStatus('pending'),
            'to_pay' => $byStatus('approved'),
        ];
    }

    /* ---------------------------------------------------------------- setup */

    /**
     * What is still missing before the clinic works fully: services nobody can
     * bill, branches patients cannot find, and WhatsApp not sending. Nothing
     * missing, no section.
     *
     * @return array<string, mixed>|null
     */
    protected function setup(): ?array
    {
        $clinic = $this->clinic();
        $items = [];
        $now = now();

        $unpriced = ClinicalProcedure::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->where('is_active', true)->where('is_billable', true)
            ->whereNotIn('id', CatalogPriceVersion::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
                ->whereNull('branch_id')->whereNotNull('clinical_procedure_id')->where('effective_from', '<=', $now)
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>', $now))
                ->select('clinical_procedure_id'))
            ->count();
        if ($unpriced > 0) {
            $items[] = ['id' => 'prices', 'title' => $unpriced === 1 ? '1 service has no price' : "{$unpriced} services have no price", 'detail' => 'Reception cannot bill them', 'href' => $this->link('admin.catalog.index', ['fill' => 'prices'])];
        }

        $branches = Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('status', BranchStatus::Active)
            ->withCount('operatingHours')->get();
        $noContact = $branches->filter(fn (Branch $branch) => blank($branch->address_line1) || blank($branch->phone));
        if ($noContact->isNotEmpty()) {
            $items[] = ['id' => 'branch_contact', 'title' => 'Address or phone missing', 'detail' => $noContact->pluck('name')->join(', '), 'href' => $this->link('admin.branches.index')];
        }
        $noHours = $branches->where('operating_hours_count', 0);
        if ($noHours->isNotEmpty()) {
            $items[] = ['id' => 'branch_hours', 'title' => 'Opening hours not set', 'detail' => $noHours->pluck('name')->join(', '), 'href' => $this->link('admin.branches.index')];
        }

        $whatsApp = app(ClinicWhatsApp::class);
        if ($whatsApp->inPlan($clinic)) {
            $settings = $whatsApp->settings($clinic);
            $connected = $whatsApp->status($clinic, $settings)['state'] === 'connected';
            if (! $settings->enabled || ! $connected) {
                $items[] = ['id' => 'whatsapp', 'title' => 'WhatsApp is not sending', 'detail' => $connected ? 'Patient messages are switched off' : 'No WhatsApp number is connected yet', 'href' => $this->link('clinic.whatsapp.index')];
            }
        }

        $steps = $this->firstSteps($clinic, $branches, array_column($items, 'id'));

        return $items === [] && $steps === null ? null : ['state' => 'ready', 'items' => $items, 'steps' => $steps];
    }

    /**
     * A new clinic's way to its first patient, each step ticked once it is true
     * of the clinic. Null for a clinic past its first weeks, or with every step
     * done: what is missing then stays among the things that need attention.
     *
     * @param  Collection<int, Branch>  $branches
     * @param  list<string>  $missing  ids of what `setup` found missing
     * @return list<array{id: string, title: string, detail: string, done: bool, href: string|null}>|null
     */
    private function firstSteps(Clinic $clinic, Collection $branches, array $missing): ?array
    {
        if ($clinic->created_at === null || $clinic->created_at->lt(now()->subDays(self::NEW_CLINIC_DAYS))) {
            return null;
        }

        $availability = app(AppointmentAvailabilityService::class);
        $hasServices = ClinicalProcedure::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('is_active', true)->where('is_billable', true)->exists();
        $step = fn (string $id, string $title, string $detail, bool $done, ?string $href) => compact('id', 'title', 'detail', 'done', 'href');

        $steps = [
            $step('branch', 'Add your address, phone and opening hours', 'Shown on bills and used for booking times', array_intersect(['branch_contact', 'branch_hours'], $missing) === [], $this->link('admin.branches.index')),
            $step('doctor', 'Add your doctors', 'Appointments are booked with a doctor', $branches->contains(fn (Branch $branch) => $availability->providers($clinic, $branch)->isNotEmpty()), $this->link('admin.employees.index')),
            $step('prices', 'Set your services and prices', 'So that reception can make bills', $hasServices && ! in_array('prices', $missing, true), $this->link('admin.catalog.index', ['fill' => 'prices'])),
        ];
        if (app(ClinicWhatsApp::class)->inPlan($clinic)) {
            $steps[] = $step('whatsapp', 'Connect WhatsApp', 'Reminders and receipts go to patients by themselves', ! in_array('whatsapp', $missing, true), $this->link('clinic.whatsapp.index'));
        }
        $steps[] = $step('patient', 'Add your first patient', 'You are ready to start work', Patient::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->exists(), $this->link('clinic.patients.index'));

        return collect($steps)->every('done') ? null : $steps;
    }

    /* ------------------------------------------------------------ decisions */

    /**
     * What waits on someone here: the dashboard's shared attention rules, and
     * the follow-ups due at this branch (their own rule, counted once).
     *
     * @return array<string, mixed>|null
     */
    protected function decisions(): ?array
    {
        $attention = $this->may('needs_attention') ? $this->data->source('needsAttention') : ['total' => 0, 'items' => []];
        $items = $attention['items'];

        if ($this->may('follow_ups_due')) {
            $due = (int) $this->data->source('followUpsDue')['total'];
            if ($due > 0) {
                $items[] = ['id' => 'follow_ups_due', 'primary' => 'Follow-ups due', 'secondary' => 'Due today or earlier, not booked', 'count' => $due, 'status' => 'pending', 'href' => $this->link('clinic.follow-ups.index', ['tab' => 'overdue', 'mine' => '0'])];
            }
        } elseif (! $this->may('needs_attention')) {
            return null;
        }

        return ['state' => 'ready', 'total' => (int) array_sum(array_column($items, 'count')), 'items' => $items];
    }

    /* ------------------------------------------------------------- branches */

    /** Each branch's day, for a clinic with several. @return array<string, mixed>|null */
    protected function branches(): ?array
    {
        if (! $this->may('branch_activity')) {
            return null;
        }

        return ['state' => 'ready', ...$this->data->source('branchActivity')];
    }

    /* ---------------------------------------------------------------- stock */

    /**
     * What has run out, runs low or is close to expiry, at the branch being worked or at every branch when the
     * owner looks at all of them. Only where the plan carries stock and the member may see it.
     *
     * @return array<string, mixed>|null
     */
    protected function stock(): ?array
    {
        if (! $this->access->allows(['permissions' => ['inventory.view'], 'capabilities' => ['inventory'], 'module' => 'inventory'])) {
            return null;
        }

        $clinic = $this->clinic();
        $branches = $this->context->branch() ? collect([$this->context->branch()]) : Branch::query()->where('clinic_id', $clinic->id)->orderBy('name')->limit(20)->get();
        $service = app(ClinicInventory::class);
        $totals = ['out' => 0, 'low' => 0, 'expiring_soon' => 0, 'expired' => 0, 'items' => 0];
        $worst = collect();

        foreach ($branches as $branch) {
            $items = $service->items($clinic, $branch);
            $report = $service->report($clinic, $branch, $items);
            foreach (array_keys($totals) as $key) {
                $totals[$key] += $report[$key];
            }
            $worst = $worst->merge(collect($items)->filter(fn (array $row) => in_array($row['status'], ['out', 'low'], true) || $row['expiring_soon'] > 0 || $row['expired_quantity'] > 0)
                ->map(fn (array $row) => ['name' => $row['name'], 'unit' => $row['unit'], 'on_hand' => $row['on_hand'], 'status' => $row['status'], 'expiring' => $row['expiring_soon'] > 0, 'expired' => $row['expired_quantity'] > 0, 'branch' => $branches->count() > 1 ? $branch->name : null]));
        }

        $rank = ['out' => 0, 'low' => 1, 'ok' => 2, 'inactive' => 3];

        return [
            'state' => 'ready',
            ...$totals,
            'attention' => $worst->sortBy(fn (array $row) => ($rank[$row['status']] ?? 2) * 10 + ($row['expired'] ? 0 : 1))->take(5)->values()->all(),
            'href' => $this->link('clinic.inventory.index'),
        ];
    }

    /* ------------------------------------------------------------- practice */

    /**
     * How many root canal, implant and braces cases are still running, for a dental clinic that has some.
     *
     * @return array<string, mixed>|null
     */
    protected function dental(): ?array
    {
        $clinic = $this->clinic();
        if (! $this->access->allows(['permissions' => ['patient.view'], 'module' => 'patients']) || ! in_array('dental', $this->specialties->forClinic($clinic), true)) {
            return null;
        }

        $branch = $this->context->branch()?->id;
        // Cases still running, by the name of the treatment.
        $running = fn (array $words): int => PatientTreatment::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->whereIn('status', PatientTreatment::OPEN)
            ->when($branch, fn ($query) => $query->where('branch_id', $branch))
            ->where(function ($query) use ($words) {
                foreach ($words as $word) {
                    $query->orWhereRaw('lower(title) like ?', ["%{$word}%"]);
                }
            })->count();

        $cases = [
            ['key' => 'root_canal', 'label' => 'Root canal', 'count' => $running(['root canal', 'rct'])],
            ['key' => 'implant', 'label' => 'Implant', 'count' => $running(['implant'])],
            ['key' => 'braces', 'label' => 'Braces & aligners', 'count' => $running(['brace', 'aligner', 'orthodon'])],
        ];

        return array_sum(array_column($cases, 'count')) === 0 ? null : [
            'state' => 'ready',
            'cases' => $cases,
            'href' => $this->link('clinic.treatment-plans.index'),
        ];
    }

    /**
     * How the practice is doing this month: patients registered against last month, how many booked visits were
     * kept or missed, and how many follow-ups are overdue. Clinic-wide records (patients) are counted for the clinic;
     * bookings follow the branch being worked.
     *
     * @return array<string, mixed>|null
     */
    protected function practice(): ?array
    {
        if (! $this->access->allows(['permissions' => ['patient.view'], 'module' => 'patients'])) {
            return null;
        }

        $clinic = $this->clinic();
        $branch = $this->context->branch()?->id;
        $today = ClinicClock::today();
        $monthStart = $today->startOfMonth();
        $lastStart = $monthStart->subMonth();
        $lastSameDay = $lastStart->addDays(min($today->day, $lastStart->daysInMonth) - 1)->endOfDay();

        $newThis = Patient::query()->where('clinic_id', $clinic->id)->where('created_at', '>=', $monthStart)->count();
        $newLast = Patient::query()->where('clinic_id', $clinic->id)->whereBetween('created_at', [$lastStart, $lastSameDay])->count();

        $bookings = Appointment::withoutGlobalScopes()->where('clinic_id', $clinic->id)->when($branch, fn ($query) => $query->where('branch_id', $branch))
            ->whereBetween('scheduled_at', [$monthStart, $today->endOfDay()])
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $kept = (int) collect(['completed', 'arrived', 'checked_in', 'in_consultation'])->sum(fn (string $status) => $bookings[$status] ?? 0);
        $missed = (int) ($bookings['no_show'] ?? 0);
        $cancelled = (int) ($bookings['cancelled'] ?? 0);

        $overdue = PatientFollowUp::query()->where('clinic_id', $clinic->id)->whereIn('status', [PatientFollowUp::DUE, PatientFollowUp::BOOKED])
            ->whereDate('due_on', '<', $today->toDateString())->count();

        return [
            'state' => 'ready',
            'new_patients' => ['this_month' => $newThis, 'last_month' => $newLast, 'href' => $this->link('clinic.patients.index')],
            'visits' => [
                'kept' => $kept,
                'missed' => $missed,
                'cancelled' => $cancelled,
                'missed_rate' => $kept + $missed > 0 ? round($missed / ($kept + $missed) * 100) : null,
                'href' => $this->link('clinic.appointments.index', ['view' => 'month']),
            ],
            'follow_ups_overdue' => ['value' => $overdue, 'href' => $this->link('clinic.follow-ups.index')],
        ];
    }

    /* -------------------------------------------------------------- doctors */

    /**
     * Each practitioner's day and month: visits completed, and for the owner the value of the bills raised in
     * their name. Most billed, then most visits, this month first.
     *
     * @return array<string, mixed>|null
     */
    protected function doctors(): ?array
    {
        if (! $this->access->allows(['permissions' => ['appointment.view'], 'module' => 'appointments'])) {
            return null;
        }

        $clinic = $this->clinic();
        $branch = $this->context->branch()?->id;
        $today = ClinicClock::today();
        $visits = fn (CarbonImmutable $from) => Appointment::withoutGlobalScopes()->where('clinic_id', $clinic->id)->when($branch, fn ($query) => $query->where('branch_id', $branch))
            ->where('status', AppointmentStatus::Completed->value)->whereBetween('scheduled_at', [$from->startOfDay(), $today->endOfDay()])
            ->whereNotNull('practitioner_id')->selectRaw('practitioner_id, count(*) as n')->groupBy('practitioner_id')->pluck('n', 'practitioner_id');
        $seesMoney = $this->access->allows(['permissions' => ['billing.view'], 'module' => 'billing']);
        $billed = fn (CarbonImmutable $from) => ! $seesMoney ? collect() : $this->register
            ->bills($clinic->id, $this->register->reach(ClinicPermission::BillingView), ['q' => '', 'status' => null, 'branch' => $branch, 'from' => $from->toDateString(), 'to' => $today->toDateString(), 'method' => null, 'type' => null])
            ->where('patient_billings.status', '!=', BillingStatus::Cancelled->value)->whereNotNull('patient_billings.doctor_id')
            ->selectRaw('patient_billings.doctor_id, sum(final_amount) as total')->groupBy('patient_billings.doctor_id')->pluck('total', 'doctor_id');

        $monthVisits = $visits($today->startOfMonth());
        $todayVisits = $visits($today);
        $monthBilled = $billed($today->startOfMonth());
        $todayBilled = $billed($today);
        $ids = $monthVisits->keys()->merge($monthBilled->keys())->unique();
        $names = DB::table('clinic_employees')->where('clinic_id', $clinic->id)->whereIn('id', $ids)->pluck('name', 'id');

        return [
            'state' => 'ready',
            'currency' => (string) config('reception.currency', 'INR'),
            'rows' => $ids->map(fn ($id) => [
                'id' => (int) $id,
                'name' => (string) ($names[$id] ?? 'Practitioner'),
                'visits' => (int) ($monthVisits[$id] ?? 0),
                'today_visits' => (int) ($todayVisits[$id] ?? 0),
                'billed' => $seesMoney ? round((float) ($monthBilled[$id] ?? 0), 2) : null,
                'today_billed' => $seesMoney ? round((float) ($todayBilled[$id] ?? 0), 2) : null,
            ])->sortByDesc(fn (array $row) => [$row['billed'], $row['visits']])->take(6)->values()->all(),
            'href' => $this->link('clinic.reports.index'),
        ];
    }

    /* ------------------------------------------------------------- closures */

    /** The clinic's closed days in the next 30 days: holidays, for this branch or all. @return array<string, mixed>|null */
    protected function closures(): ?array
    {
        $clinic = $this->clinic();
        $branch = $this->context->branch() ?? Branch::query()->where('clinic_id', $clinic->id)->orderBy('id')->first();
        if ($branch === null) {
            return null;
        }
        $today = ClinicClock::today();
        $days = app(ClinicHolidays::class)->between($clinic, $branch, $today, $today->addDays(30));
        ksort($days);

        return [
            'state' => 'ready',
            'items' => collect($days)->map(fn (string $name, string $date) => ['date' => $date, 'name' => $name])->take(5)->values()->all(),
            'total' => count($days),
            'href' => $this->access->allows(['permissions' => ['branch.manage']]) ? $this->link('admin.holidays.index') : null,
        ];
    }

    /* --------------------------------------------------------------- people */
    /**
     * Logins in use against the plan's limits, counted as `ResourceLimitService`
     * enforces them; branches; profiles without a login (never a seat); and who
     * is on approved leave today.
     *
     * @return array<string, mixed>
     */
    protected function people(): array
    {
        $clinic = $this->clinic();
        $subscription = $this->limits->getActiveSubscription($clinic);
        $doctors = $this->limits->getCurrentDoctorCount($clinic);
        $logins = $this->limits->getCurrentUserCount($clinic);
        $staffAllowed = $subscription ? $this->limits->getAllowedStaff($subscription) : null;
        $today = ClinicClock::today()->toDateString();

        return [
            'state' => 'ready',
            'plan' => $subscription === null ? null : [
                'name' => $subscription->plan?->name,
                'status' => $subscription->status?->value,
                'ends_at' => $subscription->ends_at?->toDateString(),
                'grace_ends_at' => $subscription->grace_ends_at?->toDateString(),
            ],
            'seats' => array_values(array_filter([
                ['key' => 'doctors', 'label' => 'Doctor logins', 'used' => $doctors, 'allowed' => $subscription ? $this->limits->getAllowedDoctors($subscription) : null],
                $staffAllowed === null ? null : ['key' => 'staff', 'label' => 'Staff logins', 'used' => $logins - $doctors, 'allowed' => $staffAllowed],
                ['key' => 'logins', 'label' => 'All logins', 'used' => $logins, 'allowed' => $subscription ? $this->limits->getAllowedUsers($subscription) : null],
                ['key' => 'branches', 'label' => 'Branches', 'used' => $this->limits->getCurrentBranchCount($clinic), 'allowed' => $subscription ? $this->limits->getAllowedBranches($subscription) : null],
            ])),
            'without_login' => DB::table('clinic_employees')->where('clinic_id', $clinic->id)->whereNull('user_id')
                ->whereNotIn('status', EmploymentStatus::accessEnding())->count(),
            'on_leave_today' => DB::table('leaves')->where('clinic_id', $clinic->id)->where('status', 'approved')
                ->where('start_date', '<=', $today)->where('end_date', '>=', $today)->distinct()->count('employee_id'),
            // The access window as the platform enforces it (Company-managed): `state` is `none` with no subscription.
            'subscription' => ClinicOwnerSubscription::for($this->access, $clinic),
            'workforce' => $this->workforce($clinic),
            // What the clinic may use: separately sold modules that are on, and the specialties it practises.
            'modules' => collect($this->access->clinicModules())->filter()->keys()
                ->map(fn (string $key) => ['key' => $key, 'label' => (string) (config("clinic_modules.{$key}.label") ?? $key)])->values()->all(),
            'specialties' => collect($this->access->specialties())
                ->map(fn (string $key) => ['key' => $key, 'label' => (string) ($this->specialties->get($key)['label'] ?? $key)])->values()->all(),
        ];
    }

    /**
     * Who works here: active staff profiles, the active practitioners among
     * them, and how the active logins reach branches (every branch, or some).
     *
     * @return array{staff: int, practitioners: int, all_branches: int, some_branches: int}
     */
    private function workforce(Clinic $clinic): array
    {
        $staff = DB::table('clinic_employees')->where('clinic_id', $clinic->id)->where('status', EmploymentStatus::Active->value);
        $access = DB::table('clinic_memberships')->where('clinic_id', $clinic->id)->where('status', 'active')
            ->selectRaw('sum(case when has_all_branches_access then 1 else 0 end) as all_branches, sum(case when has_all_branches_access then 0 else 1 end) as some_branches')->first();

        return [
            'staff' => (clone $staff)->count(),
            'practitioners' => DB::table('doctor_profiles')->where('clinic_id', $clinic->id)->where('is_active', true)
                ->whereIn('clinic_employee_id', (clone $staff)->select('id'))->count(),
            'all_branches' => (int) ($access->all_branches ?? 0),
            'some_branches' => (int) ($access->some_branches ?? 0),
        ];
    }

    /* ------------------------------------------------------------- security */

    /** Sign-in and Owner Mode checks, last 7 days. @return array<string, mixed> */
    protected function security(): array
    {
        return ['state' => 'ready', ...$this->data->source('ownerSecurity')];
    }

    /** Money, access and governance changes, last 7 days. @return array<string, mixed> */
    protected function activity(): array
    {
        return ['state' => 'ready', ...$this->data->source('ownerActivity')];
    }

    /* -------------------------------------------------------------- helpers */

    /**
     * A registry widget's own requirements hold, and the owner has not hidden
     * it for this member's roles. The owner's own view is never narrowed.
     */
    private function may(string $widget): bool
    {
        if (! $this->access->allows(DashboardWidgets::definition($widget)['requires'])) {
            return false;
        }
        $clinic = $this->access->clinic();

        return $this->access->isOwner() || $clinic === null || ! $this->visibility->hides($clinic, $this->access->roles(), $widget);
    }

    private function reach(ClinicPermission $permission): BranchReach
    {
        return BranchReach::for($this->context->membership() ?? abort(403), auth()->user() ?? abort(403), $permission);
    }

    /** @param  array<string, mixed>  $query */
    private function link(string $route, array $query = []): ?string
    {
        return ClinicFrontend::available($route) && $this->access->allows(['route' => $route])
            ? route($route, $this->routeParameters + $query, false)
            : null;
    }

    private function clinic(): Clinic
    {
        return $this->context->clinic() ?? abort(403);
    }
}
