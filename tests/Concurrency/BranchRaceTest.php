<?php

use App\Models\Branch;
use App\Models\CompanySubscription;
use App\Models\Lead;
use Tests\Concurrency\Support\ConcurrencyDatabase;
use Tests\Concurrency\Support\Race;
use Tests\Support\ReceptionFixture;
use Tests\TestCase;

/**
 * Branches added at the same moment, on MySQL: the clinic's row is held until
 * every worker is blocked on it, so the requests provably overlap.
 */
uses(TestCase::class)->group('mysql-concurrency');

beforeEach(function () {
    ConcurrencyDatabase::truncateAll();
    Lead::forgetOrganizationRoles();
    $this->f = ReceptionFixture::make('branch-race');
});

test('branches added at once never exceed the plan limit', function (int $limit, int $requests) {
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'max_branches' => $limit]);
    $session = withOwnerMode($this->f->session);

    $race = Race::run(array_map(fn (int $i) => [
        'user_id' => $this->f->owner->id, 'session' => $session, 'method' => 'POST', 'uri' => '/clinic/admin/branches',
        'data' => ['name' => "Race {$i}", 'slug' => "race-{$i}", 'status' => 'active'],
    ], range(1, $requests)), holdingLock: ['clinics', $this->f->clinic->id]);

    $created = Branch::query()->withoutGlobalScopes()->where('clinic_id', $this->f->clinic->id)->count();
    expect($race['blocked'])->toHaveCount($requests)
        ->and(collect($race['results'])->where('success', 'Branch created successfully.'))->toHaveCount($limit - 1)
        ->and($created)->toBe($limit);
})->with([
    'one place left, two requests' => [2, 2],
    'two places left, four requests' => [3, 4],
]);
