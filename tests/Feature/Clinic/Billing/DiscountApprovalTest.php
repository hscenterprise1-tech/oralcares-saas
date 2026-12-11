<?php

use App\ClinicRole;
use App\Models\ClinicEmployee;
use App\Models\DiscountRequest;
use App\Services\BillingService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * The owner sets the most discount staff may give on their own. Above it the bill is not changed: the discount waits
 * for the owner, whose yes takes it off what is still due.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('discount-limit');
    $this->f->clinic->update(['billing_config' => ['discount_limit_percent' => 10]]);
    [$this->biller, $this->billerSession] = $this->f->memberWithRole(ClinicRole::BillingStaff);
    ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $this->biller->id, 'name' => 'Biller', 'email' => 'biller@example.com', 'status' => 'active']);
    $this->asBiller = fn () => $this->actingAs($this->biller)->withSession($this->billerSession);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $this->bill = app(BillingService::class)->createBill($this->f->clinic, $this->f->patient('Disc', 'Ount'), $this->f->branch, [['description' => 'Crown', 'quantity' => 1, 'unit_price' => 2000]]);
    $this->adjust = fn (float $amount) => ($this->asBiller)()->post("/clinic/billing/bills/{$this->bill->id}/adjustments", ['amount' => $amount, 'reason' => 'Asked for less']);
});

test('staff give a discount inside the limit, but a bigger total waits for the owner', function () {
    ($this->adjust)(200)->assertSessionHasNoErrors();
    expect((float) $this->bill->fresh()->outstanding_balance)->toEqual(1800)->and(DiscountRequest::query()->withoutGlobalScopes()->count())->toBe(0);

    // A second small piece takes the total over 10%.
    ($this->adjust)(100)->assertSessionHasNoErrors();
    ($this->adjust)(100)->assertSessionHasErrors('billing');

    expect((float) $this->bill->fresh()->outstanding_balance)->toEqual(1800)
        ->and(DiscountRequest::query()->withoutGlobalScopes()->sole()->status)->toBe('pending');
});

test('the owner sees it in Approvals and their yes takes it off the bill, once', function () {
    ($this->adjust)(500);
    $request = DiscountRequest::query()->withoutGlobalScopes()->sole();

    ($this->asOwner)()->get(route('clinic.approvals.index'))->assertInertia(fn (Assert $page) => $page
        ->where('waiting.discounts.total', 1)->where('waiting.discounts.rows.0.amount', 500));
    ($this->asBiller)()->post(route('clinic.billing.discounts.approve', $request->id))->assertSessionHasErrors('discount');
    expect((float) $this->bill->fresh()->outstanding_balance)->toEqual(2000);

    ($this->asOwner)()->post(route('clinic.billing.discounts.approve', $request->id))->assertSessionHasNoErrors();
    ($this->asOwner)()->post(route('clinic.billing.discounts.approve', $request->id))->assertSessionHasErrors('discount');

    expect((float) $this->bill->fresh()->outstanding_balance)->toEqual(1500)->and($request->fresh()->status)->toBe('approved');
});

test('a refused discount leaves the bill as it was', function () {
    ($this->adjust)(500);
    $request = DiscountRequest::query()->withoutGlobalScopes()->sole();

    ($this->asOwner)()->post(route('clinic.billing.discounts.reject', $request->id))->assertSessionHasNoErrors();

    expect((float) $this->bill->fresh()->outstanding_balance)->toEqual(2000)->and($request->fresh()->status)->toBe('rejected');
});

test('with no limit set, staff discount as before; another clinic cannot decide this one', function () {
    ($this->adjust)(500);
    $request = DiscountRequest::query()->withoutGlobalScopes()->sole();
    $other = ReceptionFixture::make('discount-limit-other');
    $this->actingAs($other->owner)->withSession(withOwnerMode($other->session))->post(route('clinic.billing.discounts.approve', $request->id))->assertNotFound();

    $this->f->clinic->update(['billing_config' => []]);
    $free = app(BillingService::class)->createBill($this->f->clinic, $this->f->patient('No', 'Limit'), $this->f->branch, [['description' => 'Visit', 'quantity' => 1, 'unit_price' => 1000]]);
    ($this->asBiller)()->post("/clinic/billing/bills/{$free->id}/adjustments", ['amount' => 900, 'reason' => 'Friend'])->assertSessionHasNoErrors();

    expect((float) $free->fresh()->outstanding_balance)->toEqual(100);
});
