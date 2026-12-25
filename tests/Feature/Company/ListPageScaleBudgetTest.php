<?php

declare(strict_types=1);

use App\Models\CompanyEmployee;
use App\Models\CompanyExpense;
use App\Models\CompanyLeaveType;
use App\Models\CompanyQuotation;
use App\Models\CompanySupportTicket;
use App\Models\Lead;
use App\Models\Trial;
use App\Models\User;
use App\Services\CRM\CommercialPageService;
use App\Services\CRM\TrialPageService;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * What a Company list page costs as its table grows.
 *
 * Each page is read with a small table and again with a much larger one, and the number of queries must not grow with
 * the rows: a query per row is the N+1 shape that holds at forty rows and not at forty thousand. A board that returns
 * every row it has is the other half of the same problem, so the two boards that keep every row for ever (trials and
 * quotations) are shown to stop at their limit and to say so.
 *
 * The row counts are small enough for the in-memory test database. This proves the *shape* of the cost, not a capacity;
 * capacity on the real stack is a separate measurement and is not claimed here.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
});

function budgetAdmin(): User
{
    return User::factory()->create(['user_type' => UserType::MasterAdmin]);
}

/**
 * One signed-in read of a page: how many queries it ran, and the Inertia props it answered with.
 *
 * @return array{queries: int, props: array<string, mixed>}
 */
function budgetRead(User $admin, string $routeName): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = test()->actingAs($admin)->get(route($routeName));
    $response->assertOk();

    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    return ['queries' => $queries, 'props' => $response->original->getData()['page']['props']];
}

/**
 * @return array<string, array{0: string, 1: Closure(int): void}>
 */
function budgetPages(): array
{
    return [
        'deals' => ['company.crm.deals.index', function (int $rows): void {
            Lead::factory()->count($rows)->create();
        }],
        'trials' => ['company.crm.trials.index', function (int $rows): void {
            Trial::factory()->count($rows)->create();
        }],
        'quotations' => ['company.crm.quotations.index', function (int $rows): void {
            foreach (range(1, $rows) as $ignored) {
                CompanyQuotation::factory()->create(['lead_id' => Lead::factory()->create()->id]);
            }
        }],
        'employees' => ['company.people.employees.index', function (int $rows): void {
            CompanyEmployee::factory()->count($rows)->create();
        }],
        'support' => ['company.support.index', function (int $rows): void {
            foreach (range(1, $rows) as $ignored) {
                CompanySupportTicket::create(['reference' => 'TKT-B'.fake()->unique()->numerify('######'), 'subject' => 'Cannot sign in', 'status' => 'open', 'priority' => 'normal', 'reporter_name' => 'Dr Rao', 'category' => 'access']);
            }
        }],
        /* Staff are what the expenses page weighs (who could approve), so it grows them as well as the claims. */
        'expenses' => ['company.finance.expenses.index', function (int $rows): void {
            CompanyEmployee::factory()->count($rows)->create();
            $by = User::factory()->create(['user_type' => UserType::CompanyUser])->id;

            foreach (range(1, $rows) as $ignored) {
                CompanyExpense::create(['expense_number' => 'EXP-B'.fake()->unique()->numerify('######'), 'description' => 'Hosting', 'category' => 'infrastructure', 'amount' => 100, 'expense_date' => now()->toDateString(), 'status' => 'submitted', 'submitted_by' => $by]);
            }
        }],
        'leave balances' => ['company.people.leave.balances', function (int $rows): void {
            CompanyLeaveType::query()->firstOrCreate(['code' => 'CL'], ['name' => 'Casual leave']);
            CompanyEmployee::factory()->count($rows)->create();
        }],
        'security review' => ['company.security.index', function (int $rows): void {
            CompanyEmployee::factory()->count($rows)->create();
        }],
    ];
}

it('does not run more queries as a list page gets longer', function (string $page) {
    [$route, $seed] = budgetPages()[$page];
    $admin = budgetAdmin();

    $seed(12);
    $small = budgetRead($admin, $route);

    $seed(60);
    $large = budgetRead($admin, $route);

    expect($large['queries'])->toBeLessThanOrEqual($small['queries'] + 3);
})->with(['deals', 'trials', 'quotations', 'employees', 'support', 'expenses', 'leave balances', 'security review']);

it('keeps the memory one request needs bounded on a full board', function () {
    /*
     * The suite's own memory limit is raised in phpunit.xml, which would hide a page that reads too much. This is the
     * other half: a request for the two heaviest boards, with a board's worth of rows, must fit inside a budget of its
     * own. 96 MB is generous for the rows below and far under what a page that loaded every row of a real book would use.
     */
    $admin = budgetAdmin();
    budgetPages()['trials'][1](120);
    budgetPages()['quotations'][1](120);

    foreach (['company.crm.trials.index', 'company.crm.quotations.index'] as $route) {
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();

        budgetRead($admin, $route);

        expect(memory_get_peak_usage() - $before)->toBeLessThan(96 * 1024 * 1024);
    }
});

it('stops the trials board at its limit and says how many it left out', function () {
    $admin = budgetAdmin();
    budgetPages()['trials'][1](TrialPageService::BOARD_ROW_LIMIT + 10);

    $props = budgetRead($admin, 'company.crm.trials.index')['props'];

    expect($props['rows'])->toHaveCount(TrialPageService::BOARD_ROW_LIMIT)
        ->and($props['truncated'])->toBe(['shown' => TrialPageService::BOARD_ROW_LIMIT, 'total' => TrialPageService::BOARD_ROW_LIMIT + 10]);
});

it('does not mention a limit on the trials board while everything fits', function () {
    $admin = budgetAdmin();
    budgetPages()['trials'][1](5);

    $props = budgetRead($admin, 'company.crm.trials.index')['props'];

    expect($props['rows'])->toHaveCount(5)->and($props['truncated'])->toBeNull();
});

it('stops the quotations list at its limit and says how many it left out', function () {
    $admin = budgetAdmin();
    budgetPages()['quotations'][1](CommercialPageService::LIST_ROW_LIMIT + 10);

    $props = budgetRead($admin, 'company.crm.quotations.index')['props'];

    expect($props['rows'])->toHaveCount(CommercialPageService::LIST_ROW_LIMIT)
        ->and($props['truncated'])->toBe(['shown' => CommercialPageService::LIST_ROW_LIMIT, 'total' => CommercialPageService::LIST_ROW_LIMIT + 10])
        ->and($props['counts']['total'])->toBe(CommercialPageService::LIST_ROW_LIMIT + 10);
});
