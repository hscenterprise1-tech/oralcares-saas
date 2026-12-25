<?php

use App\ClinicPermission;
use App\ClinicRole;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;
use App\Models\ClinicalProcedurePrice;
use App\Models\ClinicEmployee;
use App\Models\DailyCashClosing;
use App\Models\DiscountRequest;
use App\Models\PatientBilling;
use App\Models\PatientBillingPayment;
use App\PaymentMethod;
use App\Services\PaymentService;
use App\Services\Reception\ReceptionCheckIn;
use App\Services\Staff\ClinicRolePermissions;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

/*
 * Closing the day at the desk: the ledger's figures by method (received less returned), the cash counted against what it
 * expects, and the reason when they differ. One closing per branch per day; it records, it never moves money.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make();
    [$this->doctorUser, $this->doctorSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->me = $this->f->doctor('Dr. Me', $this->doctorUser);
    [$this->deskUser, $this->deskSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $this->deskUser->id, 'name' => 'Front Desk', 'email' => 'desk@example.com', 'status' => 'active']);
    [$this->billerUser, $this->billerSession] = $this->f->memberWithRole(ClinicRole::BillingStaff);
    ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $this->billerUser->id, 'name' => 'Biller', 'email' => 'biller@example.com', 'status' => 'active']);
    $scaling = ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'code' => 'SCL', 'name' => 'Scaling', 'category' => 'Preventive', 'is_active' => true]);
    ClinicalProcedurePrice::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => null, 'clinical_procedure_id' => $scaling->id, 'price' => 1200, 'is_available' => true]);
    $patient = $this->f->patient('Rahul', 'Sharma');
    $asDoctor = fn () => $this->actingAs($this->doctorUser)->withSession($this->doctorSession);
    $this->asDesk = fn () => $this->actingAs($this->deskUser)->withSession($this->deskSession);
    $this->asBiller = fn () => $this->actingAs($this->billerUser)->withSession($this->billerSession);

    // A signed consultation, billed to pay later: a bill of 1200 owed.
    app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $patient, doctor: $this->me);
    $asDoctor()->post(route('clinic.consultations.start-for-patient', $patient))->assertSessionHasNoErrors();
    $this->encounter = ClinicalEncounter::withoutGlobalScopes()->where('patient_id', $patient->id)->latest('id')->first();
    $asDoctor()->patchJson("/clinic/consultations/{$this->encounter->id}/draft", ['lock_version' => 0, 'chief_complaint' => 'Bleeding gums'])->assertOk();
    $asDoctor()->post("/clinic/consultations/{$this->encounter->id}/procedures", ['clinical_procedure_id' => $scaling->id])->assertSessionHasNoErrors();
    $asDoctor()->post("/clinic/consultations/{$this->encounter->id}/finalize")->assertSessionHasNoErrors();
    $lines = [];
    ($this->asDesk)()->get(route('clinic.billing.checkout', $this->encounter))->assertInertia(function ($page) use (&$lines) {
        $lines = $page->toArray()['props']['lines'];
    });
    ($this->asDesk)()->post(route('clinic.billing.checkout.store', $this->encounter), ['prices' => collect($lines)->mapWithKeys(fn (array $line) => [$line['key'] => $line['unit_price']])->all()])->assertSessionHasNoErrors();
    $this->bill = PatientBilling::withoutGlobalScopes()->sole();
});

beforeEach(function () {
    $this->pay = fn (string $method, float $amount) => ($this->asDesk)()->post(route('clinic.billing.payments.store', $this->bill), ['method' => $method, 'amount' => $amount])->assertSessionHasNoErrors();
    $this->day = fn () => ($this->asDesk)()->getJson(route('clinic.reception.day-closing', ['date' => '2026-10-15']))->assertOk();
    $this->close = fn (array $data) => ($this->asDesk)()->postJson(route('clinic.reception.day-closing.store'), ['date' => '2026-10-15', ...$data]);
});

test('the day\x27s figures are the ledger\x27s: received by method, less what was returned', function () {
    ($this->pay)('cash', 500);
    ($this->pay)('upi', 300);
    $payment = PatientBillingPayment::withoutGlobalScopes()->where('payment_method', 'cash')->sole();
    app(PaymentService::class)->recordRefund($this->bill->fresh(), 100, 'Returned', null, $payment);

    $summary = ($this->day)()->json();

    expect(collect($summary['methods'])->pluck('net', 'method')->all())->toEqual(['cash' => 400, 'upi' => 300])
        ->and($summary['expected_cash'])->toEqual(400)
        ->and($summary['totals']['collected'])->toEqual(800)
        ->and($summary['totals']['returned'])->toEqual(100)
        ->and($summary['closing'])->toBeNull();
});

test('a matching count closes the day once, and a second close is refused', function () {
    ($this->pay)('cash', 500);

    ($this->close)(['counted_cash' => 500])->assertCreated()->assertJsonPath('closing.difference', 0)->assertJsonPath('summary.closing.counted_cash', 500);
    ($this->close)(['counted_cash' => 500])->assertStatus(422)->assertJsonPath('message', 'This day is already closed.');

    expect(DailyCashClosing::withoutGlobalScopes()->count())->toBe(1);
});

test('a difference needs a reason, and is recorded with it', function () {
    ($this->pay)('cash', 500);

    ($this->close)(['counted_cash' => 450])->assertStatus(422)->assertJsonPath('message', 'Say why the cash counted does not match.');
    expect(DailyCashClosing::withoutGlobalScopes()->count())->toBe(0);

    ($this->close)(['counted_cash' => 450, 'notes' => 'Change given from the drawer'])->assertCreated();
    $closing = DailyCashClosing::withoutGlobalScopes()->sole();
    expect((float) $closing->difference)->toBe(-50.0)->and((float) $closing->expected_cash)->toBe(500.0)->and($closing->notes)->toBe('Change given from the drawer');
});

test('a payment recorded after the close is flagged, and a future or too-old day cannot be closed', function () {
    ($this->pay)('cash', 500);
    ($this->close)(['counted_cash' => 500])->assertCreated();
    $this->travelTo(CarbonImmutable::parse('2026-10-15 18:00', 'Asia/Kolkata'));
    ($this->pay)('cash', 100);

    expect(($this->day)()->json('after_closing'))->toBe(1);

    ($this->close)(['date' => '2026-10-16', 'counted_cash' => 0])->assertStatus(422);
    ($this->close)(['date' => '2026-10-01', 'counted_cash' => 0])->assertStatus(422);
});

test('a refund that names no method on a bill paid one way is returned by that way, and comes out of the day\'s cash', function () {
    ($this->pay)('cash', 500);
    ($this->pay)('cash', 300);

    // The Refund dialog's default, "As it was paid": no method and no payment.
    $refund = app(PaymentService::class)->recordRefund($this->bill->fresh(), 100, 'Returned');
    $summary = ($this->day)()->json();

    expect($refund->payment_method->value)->toBe('cash')
        ->and(collect($summary['methods'])->pluck('net', 'method')->all())->toEqual(['cash' => 700])
        ->and($summary['totals']['returned'])->toEqual(100);
});

test('a bill paid two ways cannot be refunded without saying how: nothing is assumed', function () {
    ($this->pay)('cash', 500);
    ($this->pay)('upi', 300);
    $payments = app(PaymentService::class);

    expect($payments->refundMethodRequired($this->bill->fresh()))->toBeTrue()
        ->and(fn () => $payments->recordRefund($this->bill->fresh(), 100, 'Returned'))->toThrow(DomainException::class, 'paid in more than one way');
    expect(DB::table('patient_billing_refunds')->count())->toBe(0)
        ->and((float) $this->bill->fresh()->refunded_amount)->toEqual(0.0);

    // Saying how, or naming the payment being returned, is enough.
    $byUpi = $payments->recordRefund($this->bill->fresh(), 100, 'Returned', null, null, PaymentMethod::Upi);
    $byPayment = $payments->recordRefund($this->bill->fresh(), 50, 'Returned', null, PatientBillingPayment::withoutGlobalScopes()->where('payment_method', 'cash')->sole());
    $summary = ($this->day)()->json();

    expect([$byUpi->payment_method->value, $byPayment->payment_method->value])->toBe(['upi', 'cash'])
        ->and(collect($summary['methods'])->pluck('net', 'method')->all())->toEqual(['cash' => 450, 'upi' => 200]);
});

test('the refund route needs a method only when the bill was paid more than one way', function () {
    ($this->pay)('cash', 500);
    $owner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $refund = fn (array $data) => $owner()->post(route('clinic.billing.refunds.store', $this->bill), ['amount' => 50, 'reason' => 'Returned', ...$data]);

    $refund([])->assertSessionHasNoErrors();
    expect(app(PaymentService::class)->refundMethodRequired($this->bill->fresh()))->toBeFalse();

    ($this->pay)('upi', 300);
    $refund([])->assertSessionHasErrors('checkout');
    $refund(['method' => 'upi'])->assertSessionHasNoErrors();
    expect(DB::table('patient_billing_refunds')->count())->toBe(2);
});

test('a refund recorded before methods were kept is counted by the one way the bill was paid, or listed apart when it was paid several ways', function () {
    ($this->pay)('cash', 500);
    $refund = app(PaymentService::class)->recordRefund($this->bill->fresh(), 100, 'Returned');
    DB::table('patient_billing_refunds')->where('id', $refund->id)->update(['payment_method' => null]);

    $single = ($this->day)()->json();
    expect($single['totals']['returned'])->toEqual(100)->and($single['expected_cash'])->toEqual(400);

    ($this->pay)('upi', 300);
    $mixed = ($this->day)()->json();
    $rows = collect($mixed['methods'])->keyBy('method');

    // Nothing is guessed: the 100 stays in the day's returned total, on its own line, and cash is not reduced by it.
    expect($mixed['totals']['returned'])->toEqual(100)
        ->and($rows['unrecorded']['label'])->toBe('Method not recorded')
        ->and($rows['unrecorded']['returned'])->toEqual(100)
        ->and($mixed['expected_cash'])->toEqual(500);
});

test('cash already in the drawer when the day started is expected on top of the day\x27s cash', function () {
    ($this->pay)('cash', 500);

    ($this->close)(['counted_cash' => 1500, 'opening_cash' => 1000])->assertCreated()
        ->assertJsonPath('closing.opening_cash', 1000)
        ->assertJsonPath('closing.difference', 0);
});

test('a discount over the staff limit at checkout bills in full and waits for the owner', function () {
    $this->f->clinic->update(['billing_config' => ['discount_limit_percent' => 10]]);
    // The desk discounts only where the owner has allowed it.
    app(ClinicRolePermissions::class)->set($this->f->clinic, ClinicRole::Receptionist, ClinicPermission::DiscountApply, true, $this->f->owner);
    $patient = $this->f->patient('Meera', 'Iyer');
    $this->travel(5)->minutes();
    app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $patient, doctor: $this->me);
    $asDoctor = fn () => $this->actingAs($this->doctorUser)->withSession($this->doctorSession);
    $asDoctor()->post(route('clinic.consultations.start-for-patient', $patient))->assertSessionHasNoErrors();
    $encounter = ClinicalEncounter::withoutGlobalScopes()->where('patient_id', $patient->id)->latest('id')->first();
    $asDoctor()->patchJson("/clinic/consultations/{$encounter->id}/draft", ['lock_version' => 0, 'chief_complaint' => 'Pain'])->assertOk();
    $asDoctor()->post("/clinic/consultations/{$encounter->id}/procedures", ['clinical_procedure_id' => ClinicalProcedure::withoutGlobalScopes()->where('code', 'SCL')->value('id')])->assertSessionHasNoErrors();
    $asDoctor()->post("/clinic/consultations/{$encounter->id}/finalize")->assertSessionHasNoErrors();
    $lines = [];
    ($this->asDesk)()->get(route('clinic.billing.checkout', $encounter))->assertInertia(function ($page) use (&$lines) {
        $lines = $page->toArray()['props']['lines'];
    });

    ($this->asDesk)()->post(route('clinic.billing.checkout.store', $encounter), [
        'prices' => collect($lines)->mapWithKeys(fn (array $line) => [$line['key'] => $line['unit_price']])->all(),
        'discount' => 600,
    ])->assertSessionHasNoErrors();

    $bill = PatientBilling::withoutGlobalScopes()->where('patient_id', $patient->id)->sole();
    expect((float) $bill->discount_amount)->toEqual(0)
        ->and((float) $bill->outstanding_balance)->toEqual((float) $bill->total_amount)
        ->and((float) DiscountRequest::query()->withoutGlobalScopes()->where('patient_billing_id', $bill->id)->sole()->amount)->toEqual(600);
});
