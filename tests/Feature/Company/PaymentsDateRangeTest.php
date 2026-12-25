<?php

declare(strict_types=1);

use App\Models\Clinic;
use App\Models\CommercialPayment;
use App\Models\User;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * The CEO dashboard's "Collected" figure is for a period, so the page it opens must be able to show the same period. The
 * payments page takes `from` and `to` (whole days, inclusive); anything that is not a real day is ignored.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $this->clinic = Clinic::factory()->create();
});

function paymentOn(string $day, float $amount = 100): void
{
    CommercialPayment::create(['clinic_id' => test()->clinic->id, 'amount' => $amount, 'payment_method' => 'upi', 'paid_at' => $day.' 15:30:00']);
}

function listedPayments(array $query): int
{
    return test()->actingAs(test()->admin)->get(route('company.finance.payments.index', ['view' => 'received'] + $query))
        ->assertOk()->original->getData()['page']['props']['payments']['total'];
}

it('lists only the payments received inside the days asked for, both ends included', function () {
    paymentOn('2026-12-01');
    paymentOn('2026-12-10');
    paymentOn('2026-12-20');
    paymentOn('2026-12-21');

    expect(listedPayments(['from' => '2026-12-10', 'to' => '2026-12-20']))->toBe(2)
        ->and(listedPayments(['from' => '2026-12-10']))->toBe(3)
        ->and(listedPayments(['to' => '2026-12-01']))->toBe(1)
        ->and(listedPayments([]))->toBe(4);
});

it('ignores a date that is not a real day', function () {
    paymentOn('2026-12-01');
    paymentOn('2026-12-10');

    expect(listedPayments(['from' => 'tomorrow']))->toBe(2)
        ->and(listedPayments(['from' => '2026-02-31', 'to' => '2026-13-01']))->toBe(2);
});
