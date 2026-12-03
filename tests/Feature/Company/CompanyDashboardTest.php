<?php

use App\Models\Clinic;
use App\Models\CommercialPayment;
use App\Models\CompanyExpense;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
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
