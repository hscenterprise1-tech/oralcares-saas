<?php

use App\ClinicRole;
use App\Models\ClinicEmployee;
use App\Models\CompanySubscription;
use App\Models\Lead;
use App\Services\ResourceLimitService;
use Illuminate\Support\Str;
use Tests\Concurrency\Support\ConcurrencyDatabase;
use Tests\Concurrency\Support\Race;
use Tests\Support\ReceptionFixture;
use Tests\TestCase;

/**
 * Login seats taken at the same moment, on MySQL: several switched-off logins
 * are reactivated together while the plan has room for fewer. The clinic's row
 * is held until every worker is blocked on it, so the requests provably
 * overlap; the plan's seats must still hold.
 */
uses(TestCase::class)->group('mysql-concurrency');

beforeEach(function () {
    ConcurrencyDatabase::truncateAll();
    Lead::forgetOrganizationRoles();
    $this->f = ReceptionFixture::make('seat-race');

    /** @return list<ClinicEmployee> switched-off logins that each hold the role once back on */
    $this->switchedOff = function (ClinicRole $role, int $count): array {
        return array_map(function (int $i) use ($role) {
            [$user] = $this->f->memberWithRole($role);

            return ClinicEmployee::create([
                'clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'name' => "{$role->value} {$i}",
                'email' => Str::slug("{$role->value} {$i}").'@clinic.test', 'status' => 'inactive',
            ]);
        }, range(1, $count));
    };

    $this->reactivateAll = fn (array $people) => Race::run(array_map(fn (ClinicEmployee $person) => [
        'user_id' => $this->f->owner->id, 'session' => withOwnerMode($this->f->session), 'method' => 'PATCH',
        'uri' => "/clinic/admin/employees/{$person->id}/status", 'data' => ['status' => 'active'],
    ], $people), holdingLock: ['clinics', $this->f->clinic->id]);
});

test('doctor logins reactivated at once never exceed the plan', function (int $inUse, int $requests) {
    // Plan: 2 doctor seats, `$inUse` of them already taken by working doctors.
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'max_users' => 8, 'max_doctors' => 2, 'max_staff' => 5, 'max_branches' => 1]);
    foreach (range(1, $inUse) as $i) {
        [$user] = $this->f->memberWithRole(ClinicRole::Doctor);
        ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'name' => "Working Doctor {$i}", 'email' => "working-{$i}@clinic.test", 'status' => 'active']);
    }

    $race = ($this->reactivateAll)(($this->switchedOff)(ClinicRole::Doctor, $requests));

    $limits = app(ResourceLimitService::class);
    expect($race['blocked'])->toHaveCount($requests)
        ->and($limits->getCurrentDoctorCount($this->f->clinic))->toBe(2)
        ->and(collect($race['results'])->filter(fn ($r) => $r['errors'] === [])->count())->toBe(2 - $inUse);
})->with([
    'one seat free, three requests' => [1, 3],
    'no seat free, two requests' => [2, 2],
]);

test('staff logins reactivated at once never exceed the staff or the total seats', function () {
    // Plan: 3 staff seats (the owner holds one) and 5 in all: two staff seats are free.
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'max_users' => 5, 'max_doctors' => 2, 'max_staff' => 3, 'max_branches' => 1]);

    $race = ($this->reactivateAll)(($this->switchedOff)(ClinicRole::Receptionist, 5));

    $limits = app(ResourceLimitService::class);
    expect($race['blocked'])->toHaveCount(5)
        ->and($limits->getCurrentStaffCount($this->f->clinic))->toBe(3)
        ->and($limits->getCurrentUserCount($this->f->clinic))->toBe(3)
        ->and(collect($race['results'])->filter(fn ($r) => $r['errors'] === [])->count())->toBe(2);
});
