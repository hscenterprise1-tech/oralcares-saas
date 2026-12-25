<?php

use App\ClinicRole;
use App\Models\ClinicReportExport;
use App\Services\BillingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BillingReconciliation;
use Tests\Support\ReceptionFixture;

/**
 * One money story (two bills, part payments, repeated requests, a partial
 * refund by default method, one by chosen method, a refused over-refund, a
 * full refund) read back after every step from the bills list, the Billing
 * summary, the collection report, the day's cash closing and the raw rows.
 * `tests/Concurrency/ClinicMoneyRaceTest.php` tells the same story on MySQL.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('reconciliation');
    giveAdminMoney($this->f->clinic, $this->f->owner);
    [$this->cashier, $this->cashierSession] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
});

test('every place the clinic reads its money from agrees after every payment and refund, and nothing is counted twice', function () {
    $bills = [];
    $make = fn (string $name, int $price) => app(BillingService::class)->createBill($this->f->clinic, $this->f->patient($name, 'Books'), $this->f->branch, [['description' => 'Treatment', 'quantity' => 1, 'unit_price' => $price]]);

    foreach (BillingReconciliation::steps() as $step) {
        if ($step['do'] === 'bills') {
            $bills = ['main' => $make('Main', 1000), 'other' => $make('Other', 600)];
        } elseif ($step['do'] === 'pay') {
            $this->actingAs($this->cashier)->withSession($this->cashierSession)
                ->post("/clinic/billing/bills/{$bills[$step['bill']]->id}/payments", ['method' => $step['method'], 'amount' => $step['amount'], 'idempotency_key' => $step['key']])
                ->assertSessionHasNoErrors();
        } else {
            $response = $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session))
                ->post("/clinic/billing/bills/{$bills[$step['bill']]->id}/refunds", ['amount' => $step['amount'], 'reason' => 'Treatment not done', 'idempotency_key' => $step['key'], ...($step['method'] ? ['method' => $step['method']] : [])]);
            ($step['refused'] ?? false) ? $response->assertSessionHasErrors('checkout') : $response->assertSessionHasNoErrors();
        }

        BillingReconciliation::assertAgrees($step, BillingReconciliation::read($this, $this->f, '2026-10-15'), $bills['main']);
    }

    // By method, after the whole story.
    $methods = collect(BillingReconciliation::read($this, $this->f, '2026-10-15')['day']['methods'])->keyBy('method');
    foreach (BillingReconciliation::FINAL_METHODS as $method => $expected) {
        expect($methods[$method]['collected'])->toEqual($expected['collected'])->and($methods[$method]['returned'])->toEqual($expected['returned']);
    }

    // The rows themselves: one receipt per payment, one refund number per refund, none reused.
    expect(DB::table('patient_billing_payments')->count())->toBe(5)
        ->and(DB::table('patient_billing_payments')->distinct()->count('receipt_number'))->toBe(5)
        ->and(DB::table('patient_billing_refunds')->count())->toBe(4)
        ->and(DB::table('patient_billing_refunds')->distinct()->count('refund_number'))->toBe(4)
        ->and(DB::table('patient_billing_refunds')->whereNull('payment_method')->count())->toBe(0);
});

test('a patient\'s own billing section, the printed bill and receipt, and the exported report read back the stored payments and refunds', function () {
    Storage::fake('private');
    $patient = $this->f->patient('Print', 'Books');
    $bill = app(BillingService::class)->createBill($this->f->clinic, $patient, $this->f->branch, [['description' => 'Treatment', 'quantity' => 1, 'unit_price' => 1000]]);
    $cashier = fn () => $this->actingAs($this->cashier)->withSession($this->cashierSession);
    $owner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $cashier()->post("/clinic/billing/bills/{$bill->id}/payments", ['method' => 'cash', 'amount' => 400, 'idempotency_key' => 'readback-pay-1'])->assertSessionHasNoErrors();
    $cashier()->post("/clinic/billing/bills/{$bill->id}/payments", ['method' => 'upi', 'amount' => 300, 'idempotency_key' => 'readback-pay-2'])->assertSessionHasNoErrors();
    $owner()->post("/clinic/billing/bills/{$bill->id}/refunds", ['amount' => 100, 'reason' => 'Part not done', 'method' => 'upi', 'idempotency_key' => 'readback-ref-1'])->assertSessionHasNoErrors();

    $payments = DB::table('patient_billing_payments')->orderBy('id')->get();
    $refund = DB::table('patient_billing_refunds')->sole();

    // Patient 360 billing section: the totals, the lists and the bill's own detail.
    $section = $owner()->getJson("/clinic/patients/{$patient->id}/360/billing")->assertOk()->json();
    expect($section['summary'])->toEqual(['billed' => 1000, 'paid' => 700, 'refunded' => 100, 'outstanding' => 300])
        ->and(collect($section['payments'])->pluck('amount', 'receipt')->all())->toEqual($payments->pluck('amount', 'receipt_number')->map(fn ($a) => (float) $a)->all())
        ->and($section['refunds'])->toHaveCount(1)->and($section['refunds'][0]['number'])->toBe($refund->refund_number)->and($section['refunds'][0]['amount'])->toEqual(100);
    $detail = $owner()->getJson("/clinic/patients/{$patient->id}/360/bills/{$bill->id}")->assertOk()->json();
    expect($detail['refund_method_required'])->toBeTrue()
        ->and($detail['paid'])->toEqual(600)->and($detail['total'])->toEqual(1000)->and($detail['outstanding'])->toEqual(300);   // a bill row's "paid" is net of refunds; the section's summary shows paid and refunded apart

    // The printed bill and the thermal receipt carry the stored figures and numbers.
    $printed = $cashier()->get("/clinic/billing/bills/{$bill->id}/print")->assertOk()->getContent();
    expect($printed)->toContain($refund->refund_number)->toContain('700.00')->toContain('100.00')->toContain('300.00');
    foreach ($payments as $payment) {
        expect($printed)->toContain($payment->receipt_number);
        $receipt = $cashier()->get("/clinic/billing/bills/{$bill->id}/print?layout=receipt&payment={$payment->id}")->assertOk()->getContent();
        expect($receipt)->toContain($payment->receipt_number)->toContain(number_format((float) $payment->amount, 2));
    }

    // The exported collection report lists exactly the method rows the screen shows.
    $owner()->post('/clinic/reports/exports', ['report' => 'finance_revenue', 'from' => '2026-10-15', 'to' => '2026-10-15'])->assertSessionHasNoErrors();
    $export = ClinicReportExport::query()->withoutGlobalScopes()->sole();
    $lines = collect(preg_split('/\r?\n/', trim(Storage::disk('private')->get($export->path))))->map(fn ($line) => str_getcsv($line));
    expect($export->status)->toBe('ready')
        ->and($lines->slice(1)->mapWithKeys(fn ($row) => [strtolower($row[0]) => (float) $row[2]])->all())->toEqual(['cash' => 400.0, 'upi' => 300.0]);
});
