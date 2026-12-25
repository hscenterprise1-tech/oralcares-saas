<?php

declare(strict_types=1);

use App\Models\Lead;
use App\Models\User;
use App\UserType;
use Carbon\CarbonImmutable;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * The CEO dashboard follows a chosen period. Besides This month, This quarter and This year it takes a date range, which
 * the server validates: a range that cannot be used gives the usual month and says why, never figures for a window nobody
 * chose.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
});

function rangeDashboard(array $query): array
{
    return test()->actingAs(test()->admin)->get(route('company.dashboard', $query))->assertOk()
        ->original->getData()['page']['props']['dashboard'];
}

function leadOn(string $date): Lead
{
    $lead = Lead::factory()->create();
    /* A lead made "today" must not be stamped later than now, or a range ending now rightly leaves it out. */
    $stamp = $date === CarbonImmutable::now()->toDateString() ? $lead->created_at : $date.' 10:00:00';
    $lead->forceFill(['created_at' => $stamp, 'updated_at' => $stamp])->saveQuietly();

    return $lead;
}

it('totals only the days of a custom range and says which days they are', function () {
    $day = fn (int $ago) => CarbonImmutable::now()->subDays($ago)->toDateString();

    leadOn($day(2));
    leadOn($day(3));
    leadOn($day(12));

    $dashboard = rangeDashboard(['period' => 'custom', 'from' => $day(5), 'to' => $day(1)]);

    expect($dashboard['period']['key'])->toBe('custom')
        ->and($dashboard['period']['from'])->toBe($day(5))
        ->and($dashboard['period']['to'])->toBe($day(1))
        ->and($dashboard['period']['notice'])->toBeNull()
        ->and($dashboard['sales']['new_leads'])->toBe(2)
        ->and($dashboard['period']['options'][3])->toBe(['value' => 'custom', 'label' => 'Custom range']);
});

it('compares a custom range with the same number of days just before it', function () {
    $day = fn (int $ago) => CarbonImmutable::now()->subDays($ago)->toDateString();

    leadOn($day(2));
    leadOn($day(6));
    leadOn($day(8));
    leadOn($day(9));

    /* Days 4 to 1 are four days; the four days before them are days 8 to 5. */
    $dashboard = rangeDashboard(['period' => 'custom', 'from' => $day(4), 'to' => $day(1)]);

    expect($dashboard['sales']['new_leads'])->toBe(1)
        ->and($dashboard['previous']['new_leads'])->toBe(2);
});

it('includes today in a range that ends today', function () {
    leadOn(CarbonImmutable::now()->toDateString());
    $today = CarbonImmutable::now()->toDateString();

    expect(rangeDashboard(['period' => 'custom', 'from' => $today, 'to' => $today])['sales']['new_leads'])->toBe(1);
});

it('falls back to this month with a reason when the range cannot be used', function (array $query, string $reason) {
    $dashboard = rangeDashboard(['period' => 'custom'] + $query);

    expect($dashboard['period']['key'])->toBe('month')
        ->and($dashboard['period']['notice'])->toBe($reason);
})->with([
    'no dates' => [[], 'Choose both dates.'],
    'only one date' => [['from' => '2026-12-01'], 'Choose both dates.'],
    'not a date' => [['from' => 'yesterday', 'to' => 'today'], 'Choose both dates.'],
    'an impossible day' => [['from' => '2026-02-31', 'to' => '2026-03-05'], 'Choose both dates.'],
    'backwards' => [['from' => '2026-12-10', 'to' => '2026-12-01'], 'The first date is after the last.'],
    'ending in the future' => [['from' => '2026-12-01', 'to' => '2099-01-01'], 'A range cannot end after today.'],
    'longer than a year' => [['from' => '2020-01-01', 'to' => '2026-12-01'], 'A range can be at most a year long.'],
]);

it('ignores dates sent with a fixed period and shows no notice', function () {
    $dashboard = rangeDashboard(['period' => 'quarter', 'from' => '2026-01-01', 'to' => '2026-01-02']);

    expect($dashboard['period']['key'])->toBe('quarter')->and($dashboard['period']['notice'])->toBeNull();
});

it('reads array input as no input rather than failing', function () {
    $response = $this->actingAs($this->admin)->get(route('company.dashboard').'?period=custom&from[]=2026-12-01&to[]=2026-12-02')->assertOk();

    expect($response->original->getData()['page']['props']['dashboard']['period']['key'])->toBe('month');
});
