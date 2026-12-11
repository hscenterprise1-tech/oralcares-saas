<?php

use App\ClinicRole;
use App\PaymentMethod;
use App\Services\BillingService;
use App\Services\Business\ClinicOwnerAlerts;
use App\Services\PaymentService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/** The owner's Home: the month's money target, time still free today, and a sudden fall in collections. */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-22 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('owner-month-target');
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $this->sections = function (): array {
        $sections = [];
        ($this->asOwner)()->get('/clinic/dashboard')->assertOk()->assertInertia(function (Assert $page) use (&$sections) {
            $sections = $page->toArray()['props']['sections'];
        });

        return $sections;
    };
    $this->paidOn = function (string $date, int $amount): void {
        $this->travelTo(CarbonImmutable::parse("{$date} 12:00", 'Asia/Kolkata'));
        $bill = app(BillingService::class)->createBill($this->f->clinic, $this->f->patient('Paid', "On {$date} {$amount}"), $this->f->branch, [['description' => 'Crown', 'quantity' => 1, 'unit_price' => $amount]]);
        app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, $amount);
        $this->travelTo(CarbonImmutable::parse('2026-10-22 10:00', 'Asia/Kolkata'));
    };
});

test('the owner sets, sees and removes the monthly target, beside this month and last month by the same date', function () {
    ($this->paidOn)('2026-10-05', 3000);
    ($this->paidOn)('2026-09-20', 1000);
    // After the 22nd: not part of "last month by this date".
    ($this->paidOn)('2026-09-28', 9000);

    ($this->asOwner)()->put('/clinic/dashboard/target', ['amount' => 50000])->assertSessionHasNoErrors()->assertRedirect();

    expect(($this->sections)()['money']['target'])->toMatchArray(['target' => 50000, 'collected' => 3000, 'last_month' => 1000, 'days_left' => 10]);

    ($this->asOwner)()->put('/clinic/dashboard/target', ['amount' => null])->assertSessionHasNoErrors();

    expect(($this->sections)()['money']['target']['target'])->toBeNull();
});

test('only the owner may set the target, and it must be a real amount', function () {
    ($this->asOwner)()->put('/clinic/dashboard/target', ['amount' => 0])->assertSessionHasErrors('amount');

    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    $this->actingAs($admin)->withSession($session)->put('/clinic/dashboard/target', ['amount' => 1000])->assertForbidden();

    expect($this->f->clinic->fresh()->dashboard_config['monthly_target'] ?? null)->toBeNull();
});

test('a week far below the one before is shown on Home and told to the owner once', function () {
    ($this->paidOn)('2026-10-10', 8000);
    ($this->paidOn)('2026-10-18', 1000);

    expect(($this->sections)()['money']['drop'])->toEqual(['recent' => 1000, 'before' => 8000])
        ->and(app(ClinicOwnerAlerts::class)->collectionDrop($this->f->clinic))->toBe(1)
        ->and(app(ClinicOwnerAlerts::class)->collectionDrop($this->f->clinic))->toBe(0);
});

test('a steady week, or too little money before to compare, raises nothing', function (int $before, int $recent) {
    ($this->paidOn)('2026-10-10', $before);
    ($this->paidOn)('2026-10-18', $recent);

    expect(($this->sections)()['money']['drop'])->toBeNull()
        ->and(app(ClinicOwnerAlerts::class)->collectionDrop($this->f->clinic))->toBe(0);
})->with([
    'a little lower' => [10000, 7000],
    'a small week before' => [4000, 100],
]);

test("a booking takes one of the doctor's free times for today", function () {
    $free = fn () => collect(($this->sections)()['schedule']['free']['doctors'])->keyBy('id')[$this->f->doctorA->id]['free'];
    $before = $free();

    $this->f->appointment($this->f->patient('Takes', 'Slot'), $this->f->doctorA, CarbonImmutable::parse('2026-10-22 11:00', 'Asia/Kolkata'));

    expect($before)->toBeGreaterThan(0)->and($free())->toBe($before - 1);
});
