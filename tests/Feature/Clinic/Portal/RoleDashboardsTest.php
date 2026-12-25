<?php

use App\BranchStatus;
use App\ClinicMembershipStatus;
use App\ClinicPermission;
use App\ClinicRole;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClinicalEncounter;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\User;
use App\Services\BillingService;
use App\Services\ClinicalOrderService;
use App\Services\ClinicContext;
use App\Services\Reception\FrontDesk;
use App\Services\Reception\ReceptionCheckIn;
use App\Services\Staff\ClinicCustomAccess;
use App\Services\Staff\ClinicRolePermissions;
use App\Support\Dashboards\WidgetRegistry;
use App\UserType;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * The one Dashboard: one page for every member, its widgets following what they may do.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('dashboards');
    $this->patient = $this->f->patient('Ravi', 'Kumar');
    // A plan with every part of the clinic: stock and X-ray cards follow the plan as well as the permission.
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect(['patients', 'appointments', 'billing', 'inventory', 'xray'])->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'company_plan_id' => $plan->id]);

    // Something in every list, so each widget builds its rows and not just its empty state.
    app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $this->patient, doctor: $this->f->doctorA);
    $this->f->appointment($this->f->patient('Sita', 'Devi'), $this->f->doctorA, CarbonImmutable::parse('2026-10-15 12:00', 'Asia/Kolkata'));
    $this->bill = app(BillingService::class)->createBill($this->f->clinic, $this->patient, $this->f->branch, [['description' => 'Filling', 'quantity' => 1, 'unit_price' => 1200]]);

    /** A login holding only one custom role: a template's permissions, or exactly those given. */
    $this->custom = function (?string $template, array $permissions = []): array {
        $user = User::factory()->create(['user_type' => UserType::ClinicUser]);
        $membership = ClinicMembership::factory()->create([
            'clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'is_primary_owner' => false,
            'has_all_branches_access' => true, 'status' => ClinicMembershipStatus::Active,
        ]);
        ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'name' => 'Custom', 'email' => $user->email, 'status' => 'active']);
        $access = app(ClinicCustomAccess::class);
        $role = $access->create($this->f->clinic, 'Custom '.$user->id, $template, $this->f->owner);
        foreach ($permissions as $permission) {
            $access->setPermission($role, ClinicPermission::from($permission), true, $this->f->owner);
        }
        $access->assign($membership, [$role->id], $this->f->owner);

        return [$user, [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $this->f->branch->id]];
    };
    $this->member = fn (string $job): array => match ($job) {
        'owner' => [$this->f->owner, $this->f->session],
        'admin' => $this->f->memberWithRole(ClinicRole::ClinicAdmin),
        'reception' => $this->f->memberWithRole(ClinicRole::Receptionist),
        'billing' => $this->f->memberWithRole(ClinicRole::BillingStaff),
        'doctor' => tap($this->f->memberWithRole(ClinicRole::Doctor), fn (array $member) => $this->f->doctor('Dr. Dash', $member[0])),
        default => ($this->custom)($job),
    };
    /** The owner's default-layout page for one target. */
    $this->defaults = function (array $owner, string $for): array {
        $result = [];
        ($this->as)($owner)->get('/clinic/dashboard/defaults?for='.urlencode($for))->assertOk()
            ->assertInertia(function (Assert $page) use (&$result) {
                $result = $page->toArray()['props'];
            });

        return $result;
    };
    $this->revoke = fn (ClinicRole $role, ClinicPermission $permission) => app(ClinicRolePermissions::class)->set($this->f->clinic, $role, $permission, false, $this->f->owner);
    $this->grant = fn (ClinicRole $role, ClinicPermission $permission) => app(ClinicRolePermissions::class)->set($this->f->clinic, $role, $permission, true, $this->f->owner);

    /** Signs in as the member, reading the user afresh so nothing about their access is remembered. */
    $this->as = function (array $member) {
        app()->forgetScopedInstances();
        // One test app keeps each route's controller; a new request must not reuse another member's.
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }

        return $this->actingAs($member[0]->fresh())->withSession($member[1]);
    };
    /** The dashboard as the browser ends up with it: the first response, then the widgets that follow it. */
    $this->open = function (array $member, string $query = ''): array {
        $result = [];
        ($this->as)($member)->get('/clinic/dashboard'.$query)->assertOk()
            ->assertInertia(function (Assert $page) use (&$result) {
                $first = $page->toArray();
                $result = $first['props'] + ['component' => $first['component']];
                $page->loadDeferredProps(function (Assert $reload) use (&$result) {
                    $result['widgets'] = $reload->toArray()['props']['widgets'];
                });
            });
        $result['ids'] = [...array_keys($result['actions']), ...array_keys($result['widgets'])];

        return $result;
    };
});

dataset('members', ['owner', 'admin', 'reception', 'billing', 'doctor', 'Accountant', 'X-Ray Operator', 'Inventory Manager', 'HR & Payroll', 'Nurse']);

const MONEY_WIDGETS = ['revenue_today', 'collection_today', 'outstanding', 'revenue_chart', 'month_money', 'pending_invoices', 'recent_transactions', 'financial_summary', 'payment_methods', 'receive_payment', 'create_invoice', 'patient_outstanding'];

test('every member gets the same one dashboard, with no role tabs and nothing that fails to load', function (string $job) {
    $props = ($this->open)(($this->member)($job));

    expect($props['component'])->toBe('ClinicPortal/Dashboard/Index')
        ->and($props['title'])->toBe('Dashboard')
        ->and($props)->not->toHaveKeys(['dashboards', 'kind'])
        ->and($props['layout'])->not->toBeEmpty()
        // No widget twice, and nothing sent that is not on this member's layout.
        ->and(array_column($props['layout'], 'id'))->toBe(array_values(array_unique(array_column($props['layout'], 'id'))))
        ->and(array_diff($props['ids'], array_column($props['layout'], 'id')))->toBe([])
        ->and(collect($props['widgets'])->where('type', 'error')->pluck('title')->all())->toBe([]);
})->with('members');

test('every widget in the registry is defined once, in a known section, with a source that exists', function () {
    $ids = array_column(WidgetRegistry::all(), 'id');

    expect($ids)->toBe(array_values(array_unique($ids)));
    foreach (WidgetRegistry::all() as $widget) {
        expect(WidgetRegistry::SECTIONS)->toHaveKey($widget->section)
            ->and(method_exists($widget->source[0], $widget->source[1]))->toBeTrue("No source for {$widget->id}");
    }
});

test('the owner starts with eight figures and the eight sections in order, the rest one switch away', function () {
    $props = ($this->open)(($this->member)('owner'));
    $shown = collect($props['layout'])->where('hidden', false);

    expect($shown->where('section', 'kpi')->pluck('id')->values()->all())->toBe(['revenue_today', 'collection_today', 'patients_total', 'new_today', 'repeat_today', 'appointments_today', 'waiting', 'outstanding'])
        // The figures and the money first, then the work, the people, what needs them; the buttons last and hidden.
        ->and(array_keys($props['section_labels']))->toBe(['kpi', 'analytics', 'operations', 'staff', 'clinical', 'finance', 'alerts', 'inventory', 'quick_actions'])
        ->and($shown->where('section', 'quick_actions')->all())->toBe([])
        ->and($shown->pluck('id')->all())->toContain('numbers', 'outstanding_patients', 'team_stats')
        // Nothing is taken away: the detail and the buttons are still listed for Customize.
        ->and(collect($props['layout'])->where('hidden', true)->pluck('id')->all())->toContain('visits_today', 'with_doctor', 'completed_visits', 'stock_stats', 'new_case', 'reports')
        ->and($shown)->not->toBeEmpty();
});

test('reception without billing rights has the desk and no money, and billing refuses them', function () {
    $reception = ($this->member)('reception');
    ($this->revoke)(ClinicRole::Receptionist, ClinicPermission::BillingView);
    $props = ($this->open)($reception);

    expect($props['ids'])->toContain('new_case', 'repeat_case', 'find_patient', 'book_appointment', 'visits_today', 'new_today', 'repeat_today', 'waiting', 'with_doctor', 'completed_visits', 'patient_queue', 'todays_appointments', 'doctor_availability')
        ->and(array_intersect($props['ids'], MONEY_WIDGETS))->toBe([])
        ->and($props['popups']['bill_url'])->toBeNull();

    ($this->as)($reception)->get('/clinic/billing')->assertForbidden();
    ($this->as)($reception)->getJson("/clinic/billing/bills/{$this->bill->id}")->assertForbidden();
});

test('billing given to reception appears at once, and goes when it is taken back', function () {
    $reception = ($this->member)('reception');
    $money = ['collection_today', 'outstanding', 'pending_invoices', 'receive_payment'];

    ($this->revoke)(ClinicRole::Receptionist, ClinicPermission::BillingView);
    expect(array_intersect(($this->open)($reception)['ids'], $money))->toBe([]);

    ($this->grant)(ClinicRole::Receptionist, ClinicPermission::BillingView);
    $with = ($this->open)($reception);
    expect($with['ids'])->toContain(...$money)
        // Reading the ledger is not analysing it: that needs the reports permission.
        ->not->toContain('revenue_chart', 'financial_summary', 'month_money')
        ->and($with['popups']['bill_url'])->not->toBeNull();
    ($this->as)($reception)->getJson("/clinic/billing/bills/{$this->bill->id}")->assertOk();

    ($this->revoke)(ClinicRole::Receptionist, ClinicPermission::BillingView);
    $after = ($this->open)($reception);
    expect(array_intersect($after['ids'], MONEY_WIDGETS))->toBe([])
        ->and($after['popups']['bill_url'])->toBeNull();
    ($this->as)($reception)->getJson("/clinic/billing/bills/{$this->bill->id}")->assertForbidden();
});

test('a doctor has their own day and patients, and appointments only with the appointment permission', function () {
    $doctor = ($this->member)('doctor');
    $appointmentWidgets = ['my_upcoming', 'my_schedule'];

    $with = ($this->open)($doctor);
    expect($with['ids'])->toContain('my_waiting', 'my_patients_today', 'my_patients', 'patient_alerts', 'clinical_work', ...$appointmentWidgets)
        // Open slots are for whoever may book into them.
        ->not->toContain('free_slots')
        // Their day, not the desk's: no clinic-wide queue figures and no money.
        ->not->toContain('waiting', 'visits_today', 'todays_appointments', 'patient_queue')
        ->and(array_intersect($with['ids'], MONEY_WIDGETS))->toBe([]);

    ($this->revoke)(ClinicRole::Doctor, ClinicPermission::AppointmentView);
    $without = ($this->open)($doctor);
    expect(array_intersect($without['ids'], [...$appointmentWidgets, 'upcoming_appointments']))->toBe([])
        ->and($without['ids'])->toContain('my_waiting', 'my_patients', 'patient_alerts');
});

test('each job sees what its permissions cover and nothing else', function (string $job, array $has, array $never) {
    $ids = ($this->open)(($this->member)($job))['ids'];

    expect($ids)->toContain(...$has)
        ->and(array_values(array_intersect($ids, $never)))->toBe([]);
})->with([
    'billing only' => ['billing', ['collection_today', 'outstanding', 'pending_invoices', 'recent_transactions', 'refunds', 'receive_payment'], ['reconciliation', 'day_closing', 'patient_queue', 'my_patients', 'stock_stats', 'team_stats', 'imaging_queue', 'payroll_stats']],
    'accountant' => ['Accountant', ['revenue_today', 'financial_summary', 'expense_categories', 'payroll_stats', 'add_expense'], ['patient_queue', 'my_patients', 'patient_alerts', 'stock_stats', 'team_stats', 'imaging_queue']],
    'x-ray operator' => ['X-Ray Operator', ['imaging_pending', 'imaging_queue', 'imaging_completed', 'upload_imaging', 'find_patient'], [...MONEY_WIDGETS, 'patients_total', 'patient_queue', 'my_patients', 'stock_stats', 'team_stats', 'payroll_stats', 'my_attendance', 'request_leave']],
    'inventory manager' => ['Inventory Manager', ['stock_stats', 'stock_short', 'stock_orders', 'stock'], [...MONEY_WIDGETS, 'patients_total', 'find_patient', 'patient_queue', 'team_stats', 'imaging_queue']],
    'hr and payroll' => ['HR & Payroll', ['team_stats', 'attendance', 'leave_requests', 'payroll_stats', 'salaries'], [...array_diff(MONEY_WIDGETS, []), 'patients_total', 'find_patient', 'patient_queue', 'stock_stats', 'imaging_queue', 'my_attendance', 'request_leave']],
    'nurse' => ['Nurse', ['waiting_queue', 'patients_total', 'visits_today'], [...MONEY_WIDGETS, 'patient_queue', 'team_stats', 'payroll_stats', 'imaging_queue']],
]);

test('custom permission combinations each get exactly their widgets', function (array $permissions, array $has, array $never) {
    $ids = ($this->open)(($this->custom)(null, $permissions))['ids'];

    if ($has !== []) {
        expect($ids)->toContain(...$has);
    }
    expect(array_values(array_intersect($ids, $never)))->toBe([]);
})->with([
    'patients and appointments' => [['patient.view', 'appointment.view'], ['patients_total', 'appointments_today', 'todays_appointments'], [...MONEY_WIDGETS, 'waiting', 'find_patient', 'book_appointment', 'new_case']],
    'the ledger and taking money' => [['billing.view', 'payment.collect'], ['outstanding', 'receive_payment'], ['collection_today', 'recent_transactions', 'patients_total', 'financial_summary', 'create_invoice', 'waiting']],
    'with money received' => [['billing.view', 'payment.collect', 'collections.view'], ['collection_today', 'recent_transactions'], ['financial_summary', 'month_money']],
    'expenses seen, not recorded' => [['expense.view'], ['expense_categories', 'expenses'], [...MONEY_WIDGETS, 'add_expense']],
    'leave only' => [['leave.approve'], ['team_stats', 'leave_requests', 'mark_attendance'], [...MONEY_WIDGETS, 'payroll_stats', 'patients_total']],
    'stock reading only' => [['inventory.view'], [], [...MONEY_WIDGETS, 'stock_stats', 'patients_total', 'my_attendance']],
    'expenses only' => [['expense.manage'], ['add_expense', 'expense_categories'], [...MONEY_WIDGETS, 'patients_total']],
]);

test('the endpoints behind the widgets refuse whoever does not have them', function () {
    $stock = ($this->member)('Inventory Manager');

    ($this->as)($stock)->getJson('/clinic/dashboard/patients?q=Ravi')->assertForbidden();
    ($this->as)($stock)->get('/clinic/billing')->assertForbidden();
    ($this->as)($stock)->getJson("/clinic/billing/bills/{$this->bill->id}")->assertForbidden();
    ($this->as)($stock)->postJson('/clinic/expenses', ['title' => 'Gloves', 'amount' => 10])->assertForbidden();
    ($this->as)($stock)->postJson("/clinic/patients/{$this->patient->id}/documents", [])->assertForbidden();
    ($this->as)($stock)->get('/clinic/reception')->assertForbidden();

    $desk = ($this->member)('reception');
    ($this->as)($desk)->getJson('/clinic/dashboard/patients?q=Ravi')->assertOk()->assertJsonPath('patients.0.name', 'Ravi Kumar');
});

test('another clinic\'s records never reach the dashboard', function () {
    $other = ReceptionFixture::make('other-dashboards');
    $stranger = $other->patient('Zubin', 'Elsewhere');
    app(ReceptionCheckIn::class)->checkIn($other->clinic, $other->branch, $stranger, doctor: $other->doctorA);
    $other->appointment($stranger, $other->doctorA, CarbonImmutable::parse('2026-10-15 13:00', 'Asia/Kolkata'));
    app(BillingService::class)->createBill($other->clinic, $stranger, $other->branch, [['description' => 'Crown', 'quantity' => 1, 'unit_price' => 9000]]);

    $props = ($this->open)(($this->member)('owner'));

    expect(json_encode($props['widgets']))->not->toContain('Zubin')
        ->and($props['widgets']['patients_total']['value'])->toBe(2)
        ->and($props['widgets']['revenue_today']['value'])->toEqual(1200);
});

test('a member of one branch sees nothing of another', function () {
    $second = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Second Branch', 'status' => BranchStatus::Active]);
    $patient = $this->f->patient('Uma', 'Secondbranch');
    Appointment::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $second->id, 'patient_id' => $patient->id, 'practitioner_id' => $this->f->doctorA->id, 'scheduled_at' => CarbonImmutable::parse('2026-10-15 14:00', 'Asia/Kolkata'), 'duration_minutes' => 15, 'status' => 'scheduled']);
    app(BillingService::class)->createBill($this->f->clinic, $patient, $second, [['description' => 'Implant', 'quantity' => 1, 'unit_price' => 50000]]);

    $reception = ($this->member)('reception');
    $membership = ClinicMembership::query()->where('user_id', $reception[0]->id)->firstOrFail();
    $membership->update(['has_all_branches_access' => false]);
    $membership->assignedBranches()->attach($this->f->branch->id);
    $props = ($this->open)($reception);

    expect(json_encode($props['widgets']))->not->toContain('Secondbranch')
        ->and($props['widgets']['outstanding']['value'])->toEqual(1200)
        ->and($props['widgets']['todays_appointments']['rows'])->toHaveCount(1);
});

test('the figures arrive after the page, which holds their places', function () {
    ($this->as)(($this->member)('owner'))->get('/clinic/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->missing('widgets')->has('layout')
            ->loadDeferredProps(fn (Assert $reload) => $reload->has('widgets.revenue_today')));
});

test('a widget that fails says so and leaves the rest of the page working', function () {
    $this->mock(FrontDesk::class)->shouldReceive('desk')->andThrow(new RuntimeException('down'));
    $props = ($this->open)(($this->member)('reception'));

    expect($props['widgets']['patient_queue']['type'])->toBe('error')
        ->and($props['widgets']['waiting']['type'])->toBe('kpi');
});

test('a list with nothing in it carries its empty message', function () {
    $props = ($this->open)(($this->member)('Inventory Manager'));

    expect($props['widgets']['stock_short']['rows'])->toBe([])
        ->and($props['widgets']['stock_short']['empty'])->not->toBeEmpty();
});

test('a member arranges their own dashboard, and can never add what they may not have', function () {
    $reception = ($this->member)('reception');

    ($this->as)($reception)->put('/clinic/preferences/dashboard', [
        'order' => ['waiting', 'new_today', 'stock_stats'],
        'hidden' => ['patient_queue', 'revenue_chart'],
    ])->assertRedirect();
    $props = ($this->open)($reception);
    $kpis = array_values(array_column(array_filter($props['layout'], fn (array $widget) => $widget['section'] === 'kpi'), 'id'));

    ($this->as)($reception)->get('/clinic/preferences/dashboard')->assertInertia(fn (Assert $page) => $page->where('own', true));
    expect(array_slice($kpis, 0, 2))->toBe(['waiting', 'new_today'])
        ->and(collect($props['layout'])->firstWhere('id', 'patient_queue')['hidden'])->toBeTrue()
        // Hidden widgets are not read at all, unknown ones never appear, and one switched on stays on.
        ->and($props['ids'])->not->toContain('patient_queue', 'stock_stats', 'revenue_chart')
        ->and($props['ids'])->toContain('patients_total')
        ->and($props['ids'])->not->toBeEmpty();

    ($this->as)($reception)->put('/clinic/preferences/dashboard', ['order' => [], 'hidden' => [], 'reset' => true])->assertRedirect();
    expect(($this->open)($reception)['ids'])->toContain('patient_queue')->not->toContain('patients_total');
});

test('the owner\'s default for everyone carries what they changed, not their own starting arrangement', function () {
    $owner = ($this->member)('owner');
    $shown = collect(($this->defaults)($owner, 'default')['widgets'])->pluck('id');
    ($this->as)($owner)->put('/clinic/dashboard/defaults', ['for' => 'default', 'order' => $shown->all(), 'hidden' => ['waiting']])->assertSessionHasNoErrors();

    $reception = ($this->member)('reception');
    $ids = ($this->open)($reception)['ids'];
    expect($ids)->not->toContain('waiting')->toContain('visits_today', 'with_doctor', 'completed_visits');

    // The member's own choice wins over the default.
    ($this->as)($reception)->put('/clinic/preferences/dashboard', ['order' => [], 'hidden' => []])->assertRedirect();
    expect(($this->open)($reception)['ids'])->toContain('waiting');
});

test('only the owner may open or set the default layouts', function (string $job) {
    $who = ($this->member)($job);

    ($this->as)($who)->get('/clinic/dashboard/defaults')->assertForbidden();
    ($this->as)($who)->put('/clinic/dashboard/defaults', ['for' => 'default', 'order' => [], 'hidden' => ['patients_total']])->assertForbidden();
})->with(['admin', 'reception']);

test('each section keeps its own dates, and today\'s figures never move', function () {
    $owner = ($this->member)('owner');

    $props = ($this->open)($owner, '?range_analytics=today');
    expect($props['ranges']['analytics'])->toMatchArray(['preset' => 'today', 'from' => '2026-10-15'])
        ->and($props['ranges']['clinical']['preset'])->toBe('30d')
        ->and($props['ranges'])->not->toHaveKeys(['kpi', 'operations']);

    $custom = ($this->open)($owner, '?range_clinical=custom&from_clinical=2026-10-01&to_clinical=2026-10-05');
    expect($custom['ranges']['clinical'])->toMatchArray(['preset' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-05'])
        ->and($custom['ranges']['analytics']['preset'])->toBe('30d')
        ->and($custom['widgets']['revenue_today']['value'])->toEqual(1200)
        ->and(($this->open)($owner, '?range_analytics=custom&from_analytics=2026-10-09&to_analytics=2026-10-01')['ranges']['analytics']['preset'])->toBe('30d');
});

test('every button that opens a popup has that popup behind it', function (string $job) {
    $props = ($this->open)(($this->member)($job));

    $asked = collect($props['actions'])->pluck('popup')->filter();
    $sources = ['search' => 'patients', 'doctors' => 'doctors', 'expense' => 'expense', 'upload' => 'upload', 'closing' => 'closing_url'];

    expect($asked->reject(fn (string $popup) => $props['popups'][$sources[$popup]] !== null)->values()->all())->toBe([]);
})->with('members');

test('each job finds its own buttons first', function (string $job, array $first) {
    $layout = ($this->open)(($this->member)($job))['layout'];

    expect(array_slice(array_column(array_values(array_filter($layout, fn (array $widget) => $widget['section'] === 'quick_actions')), 'id'), 0, count($first)))->toBe($first);
})->with([
    'owner' => ['owner', ['new_case', 'reports', 'add_expense', 'settings']],
    'reception' => ['reception', ['new_case', 'repeat_case', 'find_patient', 'book_appointment']],
    'doctor' => ['doctor', ['find_patient', 'start_consultation']],
    'billing' => ['billing', ['receive_payment', 'create_invoice', 'patient_outstanding']],
    'accountant' => ['Accountant', ['receive_payment', 'add_expense', 'financial_summary_page']],
    'x-ray' => ['X-Ray Operator', ['find_patient', 'upload_imaging']],
    'inventory' => ['Inventory Manager', ['stock', 'purchase_orders']],
]);

test('an administrator runs the clinic and sees no money until the owner gives it, permission by permission', function () {
    $admin = ($this->member)('admin');
    $amounts = [...MONEY_WIDGETS, 'payroll_stats', 'salaries', 'expense_categories', 'refunds', 'reconciliation', 'recent_invoices', 'pending_bills', 'receive_payment', 'create_invoice', 'patient_outstanding', 'add_expense', 'expenses'];

    $props = ($this->open)($admin);
    expect(array_values(array_intersect($props['ids'], $amounts)))->toBe([])
        ->and(json_encode($props['widgets']))->not->toContain('"format":"money"', '"money":true')
        ->and($props['popups']['bill_url'])->toBeNull();
    foreach (['/clinic/billing', '/clinic/billing/outstanding', '/clinic/expenses', '/clinic/payroll', '/clinic/billing/summary'] as $url) {
        ($this->as)($admin)->get($url)->assertForbidden();
    }

    ($this->grant)(ClinicRole::ClinicAdmin, ClinicPermission::BillingView);
    $ids = ($this->open)($admin)['ids'];
    expect($ids)->toContain('outstanding', 'pending_invoices')->not->toContain('collection_today', 'payroll_stats', 'expense_categories');
    ($this->as)($admin)->get('/clinic/billing')->assertOk();
    ($this->as)($admin)->get('/clinic/billing?view=collections')->assertForbidden();

    ($this->grant)(ClinicRole::ClinicAdmin, ClinicPermission::CollectionsView);
    expect(($this->open)($admin)['ids'])->toContain('collection_today');
    ($this->as)($admin)->get('/clinic/billing?view=collections')->assertOk();

    ($this->revoke)(ClinicRole::ClinicAdmin, ClinicPermission::BillingView);
    expect(array_values(array_intersect(($this->open)($admin)['ids'], $amounts)))->toBe([]);
});

test('taking away one money action leaves the rest of billing', function () {
    $reception = ($this->member)('reception');
    ($this->revoke)(ClinicRole::Receptionist, ClinicPermission::PaymentCollect);
    $ids = ($this->open)($reception)['ids'];

    expect($ids)->toContain('pending_invoices', 'outstanding', 'create_invoice')
        ->not->toContain('receive_payment', 'day_closing', 'payment_methods');
});

test('the money on the dashboard agrees with the records, and billed is never counted as received', function () {
    $branch = $this->f->branch->id;
    $row = ['patient_billing_id' => $this->bill->id, 'clinic_id' => $this->f->clinic->id, 'branch_id' => $branch, 'created_at' => now(), 'updated_at' => now()];
    DB::table('patient_billing_payments')->insert($row + ['payment_method' => 'cash', 'amount' => 700, 'paid_at' => now()]);
    DB::table('patient_billing_refunds')->insert($row + ['amount' => 100]);
    DB::table('patient_billings')->where('id', $this->bill->id)->update(['status' => 'partially_paid', 'outstanding_balance' => 500]);
    $category = DB::table('clinic_expense_categories')->insertGetId(['clinic_id' => $this->f->clinic->id, 'name' => 'Supplies', 'created_at' => now(), 'updated_at' => now()]);
    foreach ([['approved', 150], ['paid', 50], ['pending', 999], ['rejected', 999]] as [$status, $amount]) {
        DB::table('clinic_expenses')->insert(['clinic_id' => $this->f->clinic->id, 'branch_id' => $branch, 'category_id' => $category, 'title' => $status, 'amount' => $amount, 'spent_on' => '2026-10-14', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    $widgets = ($this->open)(($this->member)('owner'))['widgets'];
    $tiles = collect($widgets['financial_summary']['items'])->pluck('value', 'key');

    expect($tiles['billed'])->toEqual(1200)
        ->and($tiles['collected'])->toEqual(700)
        ->and($tiles['refunded'])->toEqual(100)
        ->and($tiles['outstanding'])->toEqual(500)
        ->and($tiles['expenses'])->toEqual(200)
        // 700 received − 100 given back − 200 spent. The 1200 billed plays no part.
        ->and($tiles['net'])->toEqual(400)
        ->and($tiles['month_profit'])->toEqual(400)
        ->and($widgets['collection_today']['value'])->toEqual(700)
        ->and($widgets['outstanding']['value'])->toEqual(500);
});

test('a doctor sees only their own patients on the dashboard and in its search', function () {
    $doctor = ($this->member)('doctor');
    $me = ClinicEmployee::withoutGlobalScopes()->where('user_id', $doctor[0]->id)->firstOrFail();
    $mine = $this->f->patient('Meena', 'Mine', ['current_practitioner_id' => $me->id]);
    $this->f->patient('Ravina', 'Other');

    ($this->as)($doctor)->getJson('/clinic/dashboard/patients?q=Ravi')->assertOk()->assertJsonCount(0, 'patients');
    ($this->as)($doctor)->getJson('/clinic/dashboard/patients?q=Meena')->assertOk()->assertJsonPath('patients.0.name', 'Meena Mine');
});

test('someone who only takes images reaches the patients asked for, not the directory', function () {
    Storage::fake('local');
    $operator = ($this->member)('X-Ray Operator');
    $encounter = ClinicalEncounter::factory()->create(['organization_id' => $this->f->clinic->organization_id, 'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $this->patient->id, 'doctor_id' => $this->f->doctorA->id]);
    $order = app(ClinicalOrderService::class)->placeOrder($encounter, [], [['item_name' => 'OPG', 'category' => 'imaging']]);
    $stranger = $this->f->patient('Ravina', 'Noorder');
    $upload = fn (int $patient, string $type = 'intraoral_photo') => ($this->as)($operator)->post("/clinic/patients/{$patient}/documents", ['document' => UploadedFile::fake()->create('tooth.jpg', 40, 'image/jpeg'), 'document_type' => $type, 'clinical_order_item_id' => $order->items()->value('id')]);

    ($this->as)($operator)->getJson('/clinic/dashboard/patients?q=Rav')->assertOk()->assertJsonCount(1, 'patients')->assertJsonPath('patients.0.name', 'Ravi Kumar')->assertJsonPath('patients.0.href', null);
    ($this->as)($operator)->get("/clinic/patients/{$this->patient->id}")->assertForbidden();
    $upload($stranger->id)->assertForbidden();
    $upload($this->patient->id, 'id_proof')->assertForbidden();
    $upload($this->patient->id)->assertSessionHasNoErrors()->assertRedirect();
    expect(DB::table('attached_documents')->where('patient_id', $this->patient->id)->count())->toBe(1);
});

test('open slots appear once a doctor may book into them', function () {
    $doctor = ($this->member)('doctor');
    ($this->grant)(ClinicRole::Doctor, ClinicPermission::AppointmentCreate);

    expect(($this->open)($doctor)['ids'])->toContain('free_slots');
});

test('the Dashboard has no date or customize controls of its own; preferences live in the profile menu', function () {
    $owner = ($this->member)('owner');

    expect(($this->open)($owner))->not->toHaveKeys(['range', 'layout_url', 'may_set_default'])
        ->and(file_get_contents(resource_path('js/pages/ClinicPortal/Dashboard/DashboardView.tsx')))->not->toContain('Customize', 'CustomizeDialog')
        ->and(($this->open)($owner)['portalLinks']['preferences'])->toBe('/clinic/preferences/dashboard');

    ($this->as)($owner)->get('/clinic/preferences/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->component('ClinicPortal/Preferences/Dashboard')->has('widgets'));
});

test('preferences list only what the member may have, and remember width and the opening period', function () {
    $reception = ($this->member)('reception');
    ($this->revoke)(ClinicRole::Receptionist, ClinicPermission::BillingView);

    ($this->as)($reception)->get('/clinic/preferences/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('widgets', fn ($widgets) => collect($widgets)->pluck('id')->intersect(MONEY_WIDGETS)->isEmpty()));

    ($this->as)($reception)->put('/clinic/preferences/dashboard', ['order' => [], 'hidden' => [], 'wide' => ['doctor_availability', 'revenue_chart'], 'period' => '7d'])->assertSessionHasNoErrors();
    $props = ($this->open)($reception);

    expect(collect($props['layout'])->firstWhere('id', 'doctor_availability')['full'])->toBeTrue()
        ->and($props['ids'])->not->toContain('revenue_chart');
    ($this->as)($reception)->get('/clinic/preferences/dashboard')->assertInertia(fn (Assert $page) => $page->where('period', '7d'));
});

test('a role default applies to that role only and cannot give what the role may not see', function () {
    $owner = ($this->member)('owner');
    $desk = ($this->defaults)($owner, 'role:Receptionist');
    expect(collect($desk['widgets'])->pluck('id')->all())->toContain('patient_queue', 'collection_today')
        ->not->toContain('my_patients', 'stock_stats', 'financial_summary');

    ($this->as)($owner)->put('/clinic/dashboard/defaults', ['for' => 'role:Receptionist', 'order' => ['waiting'], 'hidden' => ['new_today'], 'period' => 'month'])->assertSessionHasNoErrors();
    ($this->as)($owner)->put('/clinic/dashboard/defaults', ['for' => 'role:Receptionist', 'order' => [], 'hidden' => ['new_today']])->assertSessionHasNoErrors();

    $reception = ($this->member)('reception');
    expect(($this->open)($reception)['ids'])->not->toContain('new_today')
        ->and(($this->open)(($this->member)('admin'))['ids'])->toContain('new_today');

    // Taking the permission away still wins over any default.
    ($this->revoke)(ClinicRole::Receptionist, ClinicPermission::BillingView);
    expect(($this->open)($reception)['ids'])->not->toContain('collection_today');
});
