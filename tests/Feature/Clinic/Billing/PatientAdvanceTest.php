<?php

use App\BillingStatus;
use App\Models\PatientAdvance;
use App\Models\PatientBilling;
use App\PaymentMethod;
use App\Services\Billing\DayClosing;
use App\Services\Billing\PatientAdvances;
use App\Services\PaymentService;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

/**
 * Money taken in advance: counted once in the drawer, spent once on bills.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('advance');
    $this->patient = $this->f->patient();
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $this->bill = fn (float $amount) => PatientBilling::query()->create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $this->patient->id,
        'billing_number' => 'INV-ADV-'.fake()->unique()->numberBetween(1000, 9999), 'issued_at' => now(),
        'total_amount' => $amount, 'final_amount' => $amount, 'paid_amount' => 0, 'outstanding_balance' => $amount, 'status' => BillingStatus::Pending,
    ]);
    $this->take = fn (float $amount, string $key = 'advance-key-1') => ($this->asOwner)()
        ->post("/clinic/patients/{$this->patient->id}/advance", ['amount' => $amount, 'method' => 'cash', 'idempotency_key' => $key]);
    $this->balance = fn () => app(PatientAdvances::class)->balance($this->f->clinic->id, $this->patient->id);
});

test('an advance pays a bill later and the cash is counted only once', function () {
    ($this->take)(1000)->assertSessionHasNoErrors()->assertRedirect();
    // The same form sent twice records once.
    ($this->take)(1000)->assertRedirect();
    expect(($this->balance)())->toBe(1000.0);

    $bill = ($this->bill)(600);
    ($this->asOwner)()->post("/clinic/patients/{$this->patient->id}/advance/use", ['bill_id' => $bill->id, 'amount' => 600])
        ->assertSessionHasNoErrors();

    expect($bill->fresh()->status)->toBe(BillingStatus::Paid)
        ->and(($this->balance)())->toBe(400.0)
        ->and(app(DayClosing::class)->summary($this->f->clinic, $this->f->branch)['expected_cash'])->toBe(1000.0)
        ->and(app(DayClosing::class)->summary($this->f->clinic, $this->f->branch)['totals']['collected'])->toBe(1000.0);
});

test('no more than the advance left can be used or given back', function () {
    ($this->take)(500);
    $bill = ($this->bill)(900);

    ($this->asOwner)()->post("/clinic/patients/{$this->patient->id}/advance/use", ['bill_id' => $bill->id, 'amount' => 900])
        ->assertSessionHasErrors('amount');
    ($this->asOwner)()->post("/clinic/patients/{$this->patient->id}/advance/return", ['amount' => 501, 'method' => 'cash', 'idempotency_key' => 'return-key-1'])
        ->assertSessionHasErrors('amount');
    ($this->asOwner)()->post("/clinic/patients/{$this->patient->id}/advance/return", ['amount' => 200, 'method' => 'cash', 'idempotency_key' => 'return-key-2'])
        ->assertSessionHasNoErrors();

    expect((float) $bill->fresh()->paid_amount)->toBe(0.0)
        ->and(($this->balance)())->toBe(300.0)
        ->and(app(DayClosing::class)->summary($this->f->clinic, $this->f->branch)['expected_cash'])->toBe(300.0);
});

test('a refund on a bill paid from the advance goes back into the advance', function () {
    ($this->take)(800);
    $bill = ($this->bill)(800);
    app(PatientAdvances::class)->useOn($bill, 800, null);

    app(PaymentService::class)->recordRefund($bill->fresh(), 300, 'Sitting not done');

    expect(($this->balance)())->toBe(300.0)
        ->and(app(DayClosing::class)->summary($this->f->clinic, $this->f->branch)['expected_cash'])->toBe(800.0);
});

test('"from advance" cannot be typed in as an ordinary payment', function () {
    $bill = ($this->bill)(100);

    ($this->asOwner)()->post(route('clinic.billing.payments.store', $bill, false), ['method' => PaymentMethod::Advance->value, 'amount' => 100])
        ->assertSessionHasErrors('method');

    expect((float) $bill->fresh()->paid_amount)->toBe(0.0)
        ->and(PatientAdvance::query()->withoutGlobalScopes()->count())->toBe(0);
});
