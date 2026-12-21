<?php

use App\Models\Clinic;
use App\Models\CommercialPayment;
use App\Models\CompanyExpense;
use App\Models\CustomerSuccessSnapshot;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\PayrollPeriodStatus;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
});

function dashboardFor(User $user, array $query = [])
{
    return test()->actingAs($user)->get(route('company.dashboard', $query));
}

function dashboardExpense(string $status, float $amount, array $extra = []): CompanyExpense
{
    return CompanyExpense::create(array_merge([
        'expense_number' => 'EXP-'.fake()->unique()->numerify('####'), 'description' => 'Hosting', 'category' => 'infrastructure',
        'amount' => $amount, 'expense_date' => now()->toDateString(), 'status' => $status,
        'submitted_by' => User::factory()->create(['user_type' => UserType::CompanyUser])->id,
    ], $extra));
}

it('shows a master admin every block of the dashboard', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    dashboardFor($admin)->assertOk()->assertInertia(fn ($page) => $page
        ->component('Company/Dashboard')
        ->where('dashboard.period.key', 'month')
        ->has('dashboard.kpis', 5)
        ->has('dashboard.queue')
        ->has('dashboard.funnel')
        ->whereNot('dashboard.finance', null)
        ->whereNot('dashboard.growth', null)
        ->whereNot('dashboard.operations', null)
        ->whereNot('dashboard.targets', null)
        ->whereNot('dashboard.customers', null)
        ->whereNot('dashboard.marketing', null));
});

it('sends a sales rep only the blocks they may open', function () {
    $rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id,
    ]), ['view executive dashboard', 'view-crm', 'view-leads', 'edit own leads']);

    dashboardFor($rep)->assertOk()->assertInertia(fn ($page) => $page
        ->where('dashboard.finance', null)
        ->where('dashboard.growth', null)
        ->where('dashboard.customers', null)
        ->where('dashboard.marketing', null)
        ->has('dashboard.kpis', 3));
});

it('counts money collected net of refunds, against the period before', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $now = now();

    $clinic = Clinic::factory()->create();
    foreach ([['charge', 100000, $now], ['refund', 20000, $now], ['charge', 50000, $now->copy()->startOfMonth()->subSecond()]] as [$type, $amount, $paidAt]) {
        CommercialPayment::create(['clinic_id' => $clinic->id, 'payment_type' => $type, 'amount' => $amount, 'paid_at' => $paidAt, 'payment_method' => 'bank_transfer']);
    }

    dashboardFor($admin)->assertInertia(fn ($page) => $page
        ->where('dashboard.kpis.0.key', 'collected')
        ->where('dashboard.kpis.0.value', 80000)
        ->where('dashboard.kpis.0.change', 60));
});

it('falls back to this month for a period it does not know', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    dashboardFor($admin, ['period' => 'forever'])->assertInertia(fn ($page) => $page->where('dashboard.period.key', 'month'));
});

it('puts a queue item for each thing that needs a person, most urgent first', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    Lead::factory()->count(2)->create(['organization_id' => $this->org->id, 'stage_entered_at' => now()->subDays(30)]);

    dashboardFor($admin)->assertInertia(fn ($page) => $page
        ->where('dashboard.queue', fn ($queue) => collect($queue)->contains(fn ($item) => $item['key'] === 'stale_leads' && $item['count'] === 2 && $item['href'] !== null)));
});

it('works out profit, and how long what is owed has been owed', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $clinic = Clinic::factory()->create();
    CommercialPayment::create(['clinic_id' => $clinic->id, 'payment_type' => 'charge', 'amount' => 100000, 'paid_at' => now(), 'payment_method' => 'bank_transfer']);
    dashboardExpense('paid', 30000, ['paid_at' => now()]);

    dashboardFor($admin)->assertInertia(fn ($page) => $page
        ->where('dashboard.finance.collected', 100000)
        ->where('dashboard.finance.spent', 30000)
        ->where('dashboard.finance.net', 70000)
        ->has('dashboard.finance.ageing', 3));
});

it('tells the person who can sign expenses and answer leave that they are waiting', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    dashboardExpense('submitted', 5000);

    dashboardFor($admin)->assertInertia(fn ($page) => $page
        ->where('dashboard.queue', fn ($queue) => collect($queue)->contains(fn ($item) => $item['key'] === 'expenses_waiting' && $item['count'] === 1)));
});

it('sums the whole company up in one verdict, with a standing for each department the reader may open', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    dashboardFor($admin)->assertInertia(fn ($page) => $page
        ->has('dashboard.pulse.verdict')
        ->whereType('dashboard.pulse.tone', 'string')
        ->where('dashboard.pulse.departments', fn ($departments) => collect($departments)->pluck('key')->contains('sales')
            && collect($departments)->every(fn ($d) => in_array($d['tone'], ['good', 'watch', 'bad'], true))));

    $rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id,
    ]), ['view executive dashboard', 'view-crm', 'view-leads', 'edit own leads']);

    dashboardFor($rep)->assertInertia(fn ($page) => $page
        ->where('dashboard.pulse.departments', fn ($departments) => collect($departments)->pluck('key')->all() === ['sales']));
});

it('counts a deal as won in the month it was won, not the month it was last edited', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $old = Lead::factory()->create(['organization_id' => $this->org->id, 'status' => 'won']);
    Lead::query()->whereKey($old->id)->update(['stage_entered_at' => now()->subMonths(3), 'updated_at' => now()]);
    Lead::factory()->create(['organization_id' => $this->org->id, 'status' => 'won', 'stage_entered_at' => now()]);

    $this->actingAs($admin)->get(route('company.reports.index'))
        ->assertInertia(fn ($page) => $page->where('report.pipeline.deals_won', 1));
});

it('says why the Customers tile is amber when the only flag is accounts still being set up', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $customer = Organization::factory()->create();
    CustomerSuccessSnapshot::updateOrCreate(['organization_id' => $customer->id], [
        'has_subscription' => true, 'stage' => 'onboarding', 'onboarding_status' => 'in_progress', 'computed_at' => now(),
    ]);

    dashboardFor($admin)->assertInertia(fn ($page) => $page
        ->where('dashboard.pulse.departments', function ($departments) {
            $customers = collect($departments)->firstWhere('key', 'customers');

            return $customers['tone'] === 'watch' && $customers['note'] === '1 still being set up';
        }));
});

it('sends the period before, so each headline figure can say up or down', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $clinic = Clinic::factory()->create();
    CommercialPayment::create(['clinic_id' => $clinic->id, 'payment_type' => 'charge', 'amount' => 50000, 'paid_at' => now()->startOfMonth()->subSecond(), 'payment_method' => 'bank_transfer']);
    Lead::factory()->count(2)->create(['organization_id' => $this->org->id, 'created_at' => now()->startOfMonth()->subDay()]);

    dashboardFor($admin)->assertInertia(fn ($page) => $page
        ->where('dashboard.previous.collected', 50000)
        ->where('dashboard.previous.new_leads', 2)
        ->has('dashboard.previous.net'));
});

it('works out the usual monthly spend from the last three full months', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    dashboardExpense('paid', 30000, ['paid_at' => now()->startOfMonth()->subMonth()->addDay()]);
    dashboardExpense('paid', 60000, ['paid_at' => now()->startOfMonth()->subMonths(2)->addDay()]);

    dashboardFor($admin)->assertInertia(fn ($page) => $page->where('dashboard.finance.burn', 30000));
});

it('names who closed the most this month and keeps the target block even when none is set', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $rep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id, 'name' => 'Asha Rep']);
    Lead::factory()->create(['organization_id' => $this->org->id, 'status' => 'won', 'assigned_user_id' => $rep->id, 'stage_entered_at' => now()]);

    dashboardFor($admin)->assertInertia(fn ($page) => $page
        ->where('dashboard.targets.has_targets', false)
        ->where('dashboard.targets.top', fn ($top) => collect($top)->pluck('name')->contains('Asha Rep')));
});

it('shortens an amount the same way in every department line as on the cards', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $clinic = Clinic::factory()->create();
    CommercialPayment::create(['clinic_id' => $clinic->id, 'payment_type' => 'charge', 'amount' => 20650, 'paid_at' => now(), 'payment_method' => 'bank_transfer']);

    dashboardFor($admin)->assertInertia(fn ($page) => $page
        ->where('dashboard.pulse.departments', fn ($departments) => collect($departments)->firstWhere('key', 'money')['figure'] === '₹20.7K'));
});

it('takes a paid payroll run out of profit, the same way Finance counts it as money out', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $clinic = Clinic::factory()->create();
    CommercialPayment::create(['clinic_id' => $clinic->id, 'payment_type' => 'charge', 'amount' => 100000, 'paid_at' => now(), 'payment_method' => 'bank_transfer']);
    dashboardExpense('paid', 30000, ['paid_at' => now()]);
    PayrollPeriod::create([
        'code' => 'PR-TEST-PAID', 'label' => 'This month', 'period_start' => now()->startOfMonth()->toDateString(), 'period_end' => now()->endOfMonth()->toDateString(),
        'status' => PayrollPeriodStatus::Paid, 'total_net' => 40000, 'paid_at' => now(),
    ]);
    PayrollPeriod::create([
        'code' => 'PR-TEST-LOCKED', 'label' => 'Not yet paid', 'period_start' => now()->subMonth()->startOfMonth()->toDateString(), 'period_end' => now()->subMonth()->endOfMonth()->toDateString(),
        'status' => PayrollPeriodStatus::Locked, 'total_net' => 999999,
    ]);

    dashboardFor($admin)->assertInertia(fn ($page) => $page
        ->where('dashboard.finance.spent', 70000)
        ->where('dashboard.finance.net', 30000));
});

it('ranks the sales people over the period it is showing, so it agrees with the deals won tile', function () {
    $this->travelTo('2026-12-16 10:00:00');

    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $rep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id, 'name' => 'Asha Rep']);
    Lead::factory()->create(['organization_id' => $this->org->id, 'status' => 'won', 'assigned_user_id' => $rep->id, 'stage_entered_at' => '2026-10-20 10:00:00']);

    dashboardFor($admin, ['period' => 'month'])->assertInertia(fn ($page) => $page
        ->where('dashboard.sales.won', 0)
        ->where('dashboard.targets.top', []));

    dashboardFor($admin, ['period' => 'quarter'])->assertInertia(fn ($page) => $page
        ->where('dashboard.sales.won', 1)
        ->where('dashboard.targets.top', fn ($top) => collect($top)->pluck('name')->all() === ['Asha Rep']));
});
