<?php

use App\BillingStatus;
use App\ClinicRole;
use App\Models\InsuranceClaim;
use App\Services\BillingService;
use Tests\Support\ReceptionFixture;

/**
 * An insurance claim from sent to money received.
 */
beforeEach(function () {
    $this->f = ReceptionFixture::make('claim');
    $this->bill = app(BillingService::class)->createBill($this->f->clinic, $this->f->patient(), $this->f->branch, [['description' => 'Implant', 'quantity' => 1, 'unit_price' => 10000]]);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $this->send = fn (float $amount) => ($this->asOwner)()->post('/clinic/billing/claims', ['bill_id' => $this->bill->id, 'insurer' => 'Star Health', 'claimed_amount' => $amount]);
});

test('a passed claim puts the insurer money on the bill once', function () {
    ($this->send)(8000)->assertSessionHasNoErrors();
    $claim = InsuranceClaim::query()->withoutGlobalScopes()->sole();
    $url = "/clinic/billing/claims/{$claim->id}";

    ($this->asOwner)()->post($url, ['action' => 'approve', 'amount' => 6000])->assertSessionHasNoErrors();
    ($this->asOwner)()->post($url, ['action' => 'paid'])->assertSessionHasNoErrors();
    // A second press changes nothing.
    ($this->asOwner)()->post($url, ['action' => 'paid'])->assertSessionHasErrors('claim');

    expect($claim->fresh()->status)->toBe(InsuranceClaim::PAID)
        ->and((float) $this->bill->fresh()->paid_amount)->toBe(6000.0)
        ->and($this->bill->fresh()->status)->toBe(BillingStatus::PartiallyPaid);
});

test('a claim cannot exceed what is due, and one bill has one waiting claim', function () {
    ($this->send)(10001)->assertSessionHasErrors('claim');
    ($this->send)(5000)->assertSessionHasNoErrors();
    ($this->send)(5000)->assertSessionHasErrors('claim');

    expect(InsuranceClaim::query()->withoutGlobalScopes()->count())->toBe(1);
});

test('a doctor cannot open the claims page', function () {
    [$doctor, $session] = $this->f->memberWithRole(ClinicRole::Doctor);

    $this->actingAs($doctor)->withSession($session)->get('/clinic/billing/claims')->assertForbidden();
});
