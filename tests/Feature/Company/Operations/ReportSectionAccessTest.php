<?php

use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Database\Seeders\CrmRolePermissionSeeder;

beforeEach(function () {
    $this->provider = Organization::factory()->provider()->create();
    $this->seed([CrmRolePermissionSeeder::class, CompanyRoleCatalogueSeeder::class]);
    setPermissionsTeamId(0);
});

function companyStaff(string $role): User
{
    $user = User::factory()->create(['organization_id' => test()->provider->id, 'user_type' => UserType::CompanyUser]);
    $user->assignRole($role);

    return $user;
}

test('a role without finance rights gets no revenue, spend or recurring value from the page or the export', function (string $role) {
    $user = companyStaff($role);

    $this->actingAs($user)->get(route('company.reports.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->missing('report.revenue')
            ->missing('report.spend')
            ->missing('report.renewals.mrr_due_60_days')
            ->missing('report.add_ons.active_value'));

    $csv = $this->actingAs($user)->get(route('company.reports.export'))->assertOk()->streamedContent();

    expect($csv)->not->toContain('revenue,')
        ->not->toContain('spend,')
        ->not->toContain('mrr_due_60_days')
        ->not->toContain('active_value');
})->with(['Sales Manager', 'Marketing Manager', 'Customer Success Manager', 'Support Manager', 'HR Manager', 'System Administrator']);

test('each role sees the sections of its own work and not another module’s', function (string $role, array $sees, array $not) {
    $this->actingAs(companyStaff($role))->get(route('company.reports.index'))
        ->assertInertia(function ($page) use ($sees, $not) {
            foreach ($sees as $section) {
                $page->has("report.{$section}");
            }
            foreach ($not as $section) {
                $page->missing("report.{$section}");
            }
        });
})->with([
    'sales' => ['Sales Manager', ['pipeline', 'sales_team'], ['people', 'audit', 'messaging']],
    'marketing' => ['Marketing Manager', ['messaging'], ['pipeline', 'people', 'support', 'audit']],
    'support' => ['Support Manager', ['support', 'customers'], ['pipeline', 'people', 'audit']],
    'people' => ['HR Manager', ['people'], ['pipeline', 'customers', 'audit']],
    'finance' => ['Finance Manager', ['revenue', 'spend', 'renewals'], ['pipeline', 'people', 'audit']],
    'administrator' => ['System Administrator', ['people', 'audit'], ['pipeline', 'revenue']],
]);

test('a role without finance rights is refused the finance pages and exports by address', function (string $role, string $route) {
    $this->actingAs(companyStaff($role))->get(route($route))->assertForbidden();
})->with(['Sales Manager', 'Marketing Manager', 'Customer Success Manager', 'Support Manager', 'HR Manager'])
    ->with([
        'company.finance.overview', 'company.finance.payments.index', 'company.finance.revenue.index',
        'company.finance.expenses.index', 'company.finance.invoices.index',
    ]);

test('a role without payroll or tax rights cannot open payroll, incentives or the GST export', function (string $role, string $route) {
    $this->actingAs(companyStaff($role))->get(route($route))->assertForbidden();
})->with(['Sales Manager', 'Marketing Manager', 'Customer Success Manager', 'Support Manager'])
    ->with(['company.people.payroll.index', 'company.people.incentives.index', 'company.finance.gst.index', 'company.finance.gst.export', 'company.finance.vendors.index']);
