<?php

use App\ClinicRole;
use App\Models\Lead;
use App\Models\PatientBilling;
use App\Models\PatientBillingPayment;
use App\Models\PatientBillingRefund;
use App\Models\PatientTimelineEvent;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\PaymentMethod;
use App\Services\Billing\DayClosing;
use App\Services\BillingService;
use App\Services\PaymentService;
use App\Support\ClinicClock;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Support\ConcurrencyDatabase;
use Tests\Concurrency\Support\Race;
use Tests\Support\BillingReconciliation;
use Tests\Support\ReceptionFixture;
use Tests\TestCase;

/**
 * Clinic refunds and payments raced on MySQL: separate worker processes, each
 * on its own connection, each sending the real request through the HTTP
 * kernel (`Race`).
 *
 * Where two requests meet on the bill's row lock, the parent holds that row
 * until the server shows every worker blocked on it inside its own open
 * transaction, so the transactions provably overlap. Where a repeated request
 * key turns the second request away before any lock, only the first request
 * reaches the lock; the test says so (`expectBlocked`) and the second must
 * have been answered while the first still held its transaction open.
 *
 * Every test ends by checking the books agree: the bill, its payments and
 * refunds, the numbering, the audit and timeline records, and the day's cash
 * figures (`DayClosing`), which are read from the payment and refund rows.
 */
uses(TestCase::class)->group('mysql-concurrency');

beforeEach(function () {
    ConcurrencyDatabase::truncateAll();
    Lead::forgetOrganizationRoles();

    $this->f = ReceptionFixture::make('money-race-clinic');
    $this->ownerSession = withOwnerMode($this->f->session);
    $this->bill = function (float $price, float $collected = 0, string $first = 'Race'): PatientBilling {
        $bill = app(BillingService::class)->createBill($this->f->clinic, $this->f->patient($first, 'Money'.random_int(100, 999)), $this->f->branch, [['description' => 'Treatment', 'quantity' => 1, 'unit_price' => $price]]);
        if ($collected > 0) {
            app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, $collected);
        }

        return $bill->fresh();
    };
    $this->refundRequest = fn (PatientBilling $bill, float $amount, ?string $key = null, ?User $by = null, ?array $session = null) => moneyRacer(
        $by ?? $this->f->owner, $session ?? $this->ownerSession, "/clinic/billing/bills/{$bill->id}/refunds",
        ['amount' => $amount, 'reason' => 'Treatment not done', ...($key ? ['idempotency_key' => $key] : [])],
    );
    $this->payRequest = function (PatientBilling $bill, float $amount, ?string $key, User $by, array $session, bool $json = false) {
        return moneyRacer($by, $session, "/clinic/billing/bills/{$bill->id}/payments", ['method' => 'cash', 'amount' => $amount, ...($key ? ['idempotency_key' => $key] : [])], $json);
    };
    // Money belongs to the roles that hold it: Billing Staff at the billing desk, Reception at the front desk. A Clinic
    // Admin holds no money permission until the owner gives it.
    $this->cashier = fn () => $this->f->memberWithRole(ClinicRole::BillingStaff);
    $this->desk = fn () => $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->payments = fn (PatientBilling $bill) => PatientBillingPayment::query()->withoutGlobalScopes()->where('patient_billing_id', $bill->id);
    $this->refunds = fn (PatientBilling $bill) => PatientBillingRefund::query()->withoutGlobalScopes()->where('patient_billing_id', $bill->id);
});

/** One worker's request. */
function moneyRacer(User $user, array $session, string $uri, array $data = [], bool $json = false): array
{
    return ['user_id' => $user->id, 'session' => $session, 'method' => 'POST', 'uri' => $uri, 'data' => $data, 'json' => $json];
}

/** Each worker on the isolated database, on its own connection; with a held lock, `$blocked` of them were blocked on it at once. */
function moneyExpectGenuineRace(array $race, int $blocked): void
{
    $results = collect($race['results']);
    $ids = $results->pluck('connection.id')->map(fn ($id) => (int) $id)->all();

    expect($results->pluck('connection.db')->unique()->values()->all())->toBe([ConcurrencyDatabase::DATABASE])
        ->and($results->pluck('connection.account')->unique()->values()->all())->toBe([ConcurrencyDatabase::ACCOUNT])
        ->and(array_unique($ids))->toHaveCount(count($ids))
        ->and($race['blocked'])->toHaveCount($blocked);

    foreach ($race['blocked'] as $connection) {
        expect($ids)->toContain($connection);
    }
}

/** The workers that succeeded (a redirect or a 2xx with no errors) and the rest. */
function moneyPartition(array $race): array
{
    return collect($race['results'])->partition(fn (array $r) => in_array($r['status'], [302, 200, 201], true) && $r['errors'] === [])->map->values()->all();
}

/** The first message a refused request put on screen. */
function moneyRefusal(array $result): string
{
    return (string) collect($result['errors'])->flatten()->first();
}

/**
 * The books agree after a race: the bill's figures are the sum of its rows,
 * numbers are never reused, nothing was recorded twice or half recorded, and
 * the day's cash figures match the rows.
 */
function moneyBooksAgree(PatientBilling $bill): void
{
    $bill = $bill->fresh();
    $payments = PatientBillingPayment::query()->withoutGlobalScopes()->where('patient_billing_id', $bill->id)->get();
    $refunds = PatientBillingRefund::query()->withoutGlobalScopes()->where('patient_billing_id', $bill->id)->get();
    $paid = (int) round($payments->sum(fn ($p) => (float) $p->amount) * 100);
    $refunded = (int) round($refunds->sum(fn ($r) => (float) $r->amount) * 100);
    $cents = fn ($value) => (int) round((float) $value * 100);

    expect($cents($bill->paid_amount))->toBe($paid)
        ->and($cents($bill->refunded_amount))->toBe($refunded)
        ->and($refunded)->toBeLessThanOrEqual($paid)
        ->and($cents($bill->outstanding_balance))->toBe($cents($bill->final_amount) - $cents($bill->adjusted_amount) - $paid)
        ->and($cents($bill->outstanding_balance))->toBeGreaterThanOrEqual(0)
        ->and($payments->pluck('receipt_number')->unique())->toHaveCount($payments->count())
        ->and($refunds->pluck('refund_number')->unique())->toHaveCount($refunds->count());

    // One audit entry and one timeline entry for every refund, one timeline entry for every payment.
    $audit = SecurityAuditLog::query()->where('event', 'billing.refunded')->where('subject_id', $bill->id)->count();
    $timeline = fn (string $event) => PatientTimelineEvent::query()->where('event_type', $event)->where('context->billing_id', $bill->id)->count();
    expect($audit)->toBe($refunds->count())
        ->and($timeline('refund_recorded'))->toBe($refunds->count())
        ->and($timeline('payment_recorded'))->toBe($payments->count());

    // Branch-wide: no receipt or refund number issued twice, and the day's figures are the rows.
    $branch = $bill->branch_id;
    expect(DB::table('patient_billing_payments')->where('branch_id', $branch)->count())->toBe(DB::table('patient_billing_payments')->where('branch_id', $branch)->distinct()->count('receipt_number'))
        ->and(DB::table('patient_billing_refunds')->where('branch_id', $branch)->count())->toBe(DB::table('patient_billing_refunds')->where('branch_id', $branch)->distinct()->count('refund_number'));

    $day = app(DayClosing::class)->summary($bill->clinic, $bill->branch)['totals'];
    $allPaid = (int) round((float) DB::table('patient_billing_payments')->where('branch_id', $branch)->where('status', 'successful')->sum('amount') * 100);
    $allRefunded = (int) round((float) DB::table('patient_billing_refunds')->where('branch_id', $branch)->sum('amount') * 100);
    expect((int) round($day['collected'] * 100))->toBe($allPaid)->and((int) round($day['returned'] * 100))->toBe($allRefunded);
}

// ---------------------------------------------------------------------
// Scope 1: refunds
// ---------------------------------------------------------------------

test('two refunds at once that are each fine but together exceed what was collected refund once', function () {
    $bill = ($this->bill)(1000, 1000);

    $race = Race::run([($this->refundRequest)($bill, 600), ($this->refundRequest)($bill, 600)], holdingLock: ['patient_billings', $bill->id]);

    moneyExpectGenuineRace($race, 2);
    [$won, $lost] = moneyPartition($race);
    expect($won)->toHaveCount(1)->and($lost)->toHaveCount(1)
        ->and(moneyRefusal($lost[0]))->toBe('The refund is more than the amount collected on this bill.')
        ->and(($this->refunds)($bill)->count())->toBe(1)
        ->and((float) $bill->fresh()->refunded_amount)->toEqual(600.0)
        ->and((float) $bill->fresh()->paid_amount)->toEqual(1000.0);
    moneyBooksAgree($bill);
});

test('two full refunds at once refund the bill once and mark it refunded once', function () {
    $bill = ($this->bill)(1000, 1000);

    $race = Race::run([($this->refundRequest)($bill, 1000), ($this->refundRequest)($bill, 1000)], holdingLock: ['patient_billings', $bill->id]);

    moneyExpectGenuineRace($race, 2);
    [$won, $lost] = moneyPartition($race);
    expect($won)->toHaveCount(1)->and($lost)->toHaveCount(1)
        ->and(moneyRefusal($lost[0]))->toBe('The refund is more than the amount collected on this bill.')
        ->and($bill->fresh()->status->value)->toBe('refunded')
        ->and((float) $bill->fresh()->refunded_amount)->toEqual(1000.0);
    moneyBooksAgree($bill);
});

test('two valid partial refunds at once are both recorded, with their own numbers', function () {
    $bill = ($this->bill)(1000, 1000);

    $race = Race::run([($this->refundRequest)($bill, 300, 'refund-part-0001'), ($this->refundRequest)($bill, 400, 'refund-part-0002')], holdingLock: ['patient_billings', $bill->id]);

    moneyExpectGenuineRace($race, 2);
    [$won, $lost] = moneyPartition($race);
    expect($won)->toHaveCount(2)->and($lost)->toHaveCount(0)
        ->and(($this->refunds)($bill)->orderBy('amount')->pluck('amount')->map(fn ($a) => (float) $a)->all())->toBe([300.0, 400.0])
        ->and((float) $bill->fresh()->refunded_amount)->toEqual(700.0)
        ->and($bill->fresh()->status->value)->not->toBe('refunded');
    moneyBooksAgree($bill);
});

test('the same refund request sent twice at once with one key refunds once, and the second is turned away while the first is still saving', function () {
    $bill = ($this->bill)(1000, 1000);

    // Both would fit in the balance, so only the key can stop the second.
    $race = Race::run([($this->refundRequest)($bill, 300, 'refund-dupe-0001'), ($this->refundRequest)($bill, 300, 'refund-dupe-0001')], holdingLock: ['patient_billings', $bill->id], expectBlocked: 1);

    moneyExpectGenuineRace($race, 1);
    [$won, $lost] = moneyPartition($race);
    expect($won)->toHaveCount(1)->and($lost)->toHaveCount(1)
        ->and(moneyRefusal($lost[0]))->toBe('This is still being saved. Wait a moment.')
        ->and(($this->refunds)($bill)->count())->toBe(1)
        ->and((float) $bill->fresh()->refunded_amount)->toEqual(300.0)
        ->and(DB::table('intake_submissions')->where('idempotency_key', 'refund-dupe-0001')->whereNotNull('status')->count())->toBe(1);
    moneyBooksAgree($bill);
});

test('a refund retried after its answer was lost gets the first result, not a second refund', function () {
    $bill = ($this->bill)(1000, 1000);

    $first = Race::run([($this->refundRequest)($bill, 300, 'refund-retry-0001')]);
    // The client never saw the answer and sends the same request again.
    $retry = Race::run([($this->refundRequest)($bill, 300, 'refund-retry-0001')]);

    expect($first['results'][0]['success'])->toStartWith('Refund ')
        ->and($retry['results'][0]['errors'])->toBe([])
        ->and($retry['results'][0]['success'])->toBe('This refund was already recorded; it was not recorded twice.')
        ->and(($this->refunds)($bill)->count())->toBe(1)
        ->and((float) $bill->fresh()->refunded_amount)->toEqual(300.0);
    moneyBooksAgree($bill);
});

test('a refund key is bound to its bill: reused on another bill it is refused, and a new key refunds normally', function () {
    $billA = ($this->bill)(1000, 1000, 'Alpha');
    $billB = ($this->bill)(1000, 1000, 'Bravo');

    Race::run([($this->refundRequest)($billA, 200, 'refund-bound-0001')]);
    $reused = Race::run([($this->refundRequest)($billB, 200, 'refund-bound-0001')]);
    $fresh = Race::run([($this->refundRequest)($billB, 200, 'refund-bound-0002')]);

    expect(moneyRefusal($reused['results'][0]))->toBe('This form was already submitted. Reload the page and start again.')
        ->and($fresh['results'][0]['errors'])->toBe([])
        ->and(($this->refunds)($billA)->count())->toBe(1)
        ->and(($this->refunds)($billB)->count())->toBe(1);
    moneyBooksAgree($billA);
    moneyBooksAgree($billB);
});

test('a refused refund frees its key, so the same form can be sent again with a smaller amount', function () {
    $bill = ($this->bill)(1000, 500);

    $refused = Race::run([($this->refundRequest)($bill, 800, 'refund-free-0001')]);
    $again = Race::run([($this->refundRequest)($bill, 500, 'refund-free-0001')]);

    expect(moneyRefusal($refused['results'][0]))->toBe('The refund is more than the amount collected on this bill.')
        ->and($again['results'][0]['errors'])->toBe([])
        ->and(($this->refunds)($bill)->count())->toBe(1)
        ->and($bill->fresh()->status->value)->toBe('refunded');
    moneyBooksAgree($bill);
});

test('refunds on two different bills at once get different refund numbers', function () {
    $billA = ($this->bill)(1000, 1000, 'Alpha');
    $billB = ($this->bill)(1000, 1000, 'Bravo');

    $race = Race::run([($this->refundRequest)($billA, 250), ($this->refundRequest)($billB, 250)], holdingLock: ['patient_billings', [$billA->id, $billB->id]]);

    moneyExpectGenuineRace($race, 2);
    expect(moneyPartition($race)[0])->toHaveCount(2)
        ->and(DB::table('patient_billing_refunds')->pluck('refund_number')->unique())->toHaveCount(2);
    moneyBooksAgree($billA);
    moneyBooksAgree($billB);
});

test('a refund and a collection on one bill at once leave the bill, its rows and the day\'s cash in agreement', function () {
    $bill = ($this->bill)(1000, 500);
    [$cashier, $cashierSession] = ($this->cashier)();

    $race = Race::run([
        ($this->refundRequest)($bill, 500),
        ($this->payRequest)($bill, 500, null, $cashier, $cashierSession),
    ], holdingLock: ['patient_billings', $bill->id]);

    moneyExpectGenuineRace($race, 2);
    expect(moneyPartition($race)[0])->toHaveCount(2)
        ->and((float) $bill->fresh()->paid_amount)->toEqual(1000.0)
        ->and((float) $bill->fresh()->refunded_amount)->toEqual(500.0)
        ->and((float) $bill->fresh()->outstanding_balance)->toEqual(0.0);
    moneyBooksAgree($bill);
});

// ---------------------------------------------------------------------
// Scope 2: duplicate payment submissions
// ---------------------------------------------------------------------

test('the same payment form sent twice at once with one key takes one payment, and the second is turned away while the first is still saving', function () {
    $bill = ($this->bill)(1000);
    [$cashier, $session] = ($this->cashier)();

    $race = Race::run([
        ($this->payRequest)($bill, 400, 'pay-dupe-form-01', $cashier, $session),
        ($this->payRequest)($bill, 400, 'pay-dupe-form-01', $cashier, $session),
    ], holdingLock: ['patient_billings', $bill->id], expectBlocked: 1);

    moneyExpectGenuineRace($race, 1);
    [$won, $lost] = moneyPartition($race);
    expect($won)->toHaveCount(1)->and($lost)->toHaveCount(1)
        ->and(moneyRefusal($lost[0]))->toBe('This is still being saved. Wait a moment.')
        ->and(($this->payments)($bill)->count())->toBe(1)
        ->and((float) $bill->fresh()->paid_amount)->toEqual(400.0)
        ->and((float) $bill->fresh()->outstanding_balance)->toEqual(600.0);
    moneyBooksAgree($bill);
});

test('the desk\'s Collect Payment request sent twice at once with one key takes one payment', function () {
    $bill = ($this->bill)(1000);
    [$cashier, $session] = ($this->desk)();

    $race = Race::run([
        ($this->payRequest)($bill, 400, 'pay-dupe-json-01', $cashier, $session, json: true),
        ($this->payRequest)($bill, 400, 'pay-dupe-json-01', $cashier, $session, json: true),
    ], holdingLock: ['patient_billings', $bill->id], expectBlocked: 1);

    moneyExpectGenuineRace($race, 1);
    expect(collect($race['results'])->pluck('status')->sort()->values()->all())->toBe([201, 409])
        ->and(($this->payments)($bill)->count())->toBe(1)
        ->and((float) $bill->fresh()->paid_amount)->toEqual(400.0);
    moneyBooksAgree($bill);
});

test('a payment retried after its answer was lost gets the first result, not a second payment or receipt', function () {
    $bill = ($this->bill)(1000);
    [$cashier, $session] = ($this->cashier)();

    $first = Race::run([($this->payRequest)($bill, 400, 'pay-retry-form-1', $cashier, $session)]);
    $retry = Race::run([($this->payRequest)($bill, 400, 'pay-retry-form-1', $cashier, $session)]);
    $desk = Race::run([($this->payRequest)($bill, 100, 'pay-retry-json-1', $cashier, $session, json: true)]);
    $deskRetry = Race::run([($this->payRequest)($bill, 100, 'pay-retry-json-1', $cashier, $session, json: true)]);

    expect($first['results'][0]['success'])->toStartWith('Payment received')
        ->and($retry['results'][0]['errors'])->toBe([])
        ->and($retry['results'][0]['success'])->toBe('This payment was already recorded; it was not taken twice.')
        ->and([$desk['results'][0]['status'], $deskRetry['results'][0]['status']])->toBe([201, 201])
        ->and(($this->payments)($bill)->count())->toBe(2)
        ->and((float) $bill->fresh()->paid_amount)->toEqual(500.0);
    moneyBooksAgree($bill);
});

test('a request whose worker died after claiming its key is refused on retry rather than charged again (fail-safe, not self-healing)', function () {
    $bill = ($this->bill)(1000);
    [$cashier, $session] = ($this->cashier)();
    // What a killed process leaves behind: the claim, committed, with no result and no payment.
    DB::table('intake_submissions')->insert([
        'clinic_id' => $this->f->clinic->id, 'user_id' => $cashier->id, 'idempotency_key' => 'pay-orphan-key-1', 'action' => "payform:{$bill->id}",
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $retry = Race::run([($this->payRequest)($bill, 400, 'pay-orphan-key-1', $cashier, $session)]);
    $newKey = Race::run([($this->payRequest)($bill, 400, 'pay-orphan-key-2', $cashier, $session)]);

    expect(moneyRefusal($retry['results'][0]))->toBe('This is still being saved. Wait a moment.')
        ->and($newKey['results'][0]['errors'])->toBe([])
        ->and(($this->payments)($bill)->count())->toBe(1);
    moneyBooksAgree($bill);
});

test('two legitimate payments on one bill at once, each with its own key, are both taken with their own receipts', function () {
    $bill = ($this->bill)(1000);
    [$first, $firstSession] = ($this->cashier)();
    [$second, $secondSession] = ($this->cashier)();

    $race = Race::run([
        ($this->payRequest)($bill, 400, 'pay-legit-key-01', $first, $firstSession),
        ($this->payRequest)($bill, 400, 'pay-legit-key-02', $second, $secondSession),
    ], holdingLock: ['patient_billings', $bill->id]);

    moneyExpectGenuineRace($race, 2);
    [$won, $lost] = moneyPartition($race);
    expect($won)->toHaveCount(2)->and($lost)->toHaveCount(0)
        ->and(($this->payments)($bill)->pluck('receipt_number')->unique())->toHaveCount(2)
        ->and((float) $bill->fresh()->paid_amount)->toEqual(800.0)
        ->and((float) $bill->fresh()->outstanding_balance)->toEqual(200.0);
    moneyBooksAgree($bill);
});

test('two different keyed payments that together exceed the amount due take one, and the refused one\'s key can be used again', function () {
    $bill = ($this->bill)(1000);
    [$first, $firstSession] = ($this->cashier)();
    [$second, $secondSession] = ($this->cashier)();

    $race = Race::run([
        ($this->payRequest)($bill, 700, 'pay-over-key-001', $first, $firstSession),
        ($this->payRequest)($bill, 700, 'pay-over-key-002', $second, $secondSession),
    ], holdingLock: ['patient_billings', $bill->id]);

    moneyExpectGenuineRace($race, 2);
    [$won, $lost] = moneyPartition($race);
    expect($won)->toHaveCount(1)->and($lost)->toHaveCount(1)
        ->and(moneyRefusal($lost[0]))->toBe('The payment is more than the amount due.')
        ->and(($this->payments)($bill)->count())->toBe(1)
        // Only the winner's key is kept.
        ->and(DB::table('intake_submissions')->whereIn('idempotency_key', ['pay-over-key-001', 'pay-over-key-002'])->count())->toBe(1);

    // The refused form is sent again, smaller, with the same key.
    [$loserUser, $loserSession, $loserKey] = $lost[0]['worker'] === 0 ? [$first, $firstSession, 'pay-over-key-001'] : [$second, $secondSession, 'pay-over-key-002'];
    $again = Race::run([($this->payRequest)($bill, 300, $loserKey, $loserUser, $loserSession)]);

    expect($again['results'][0]['errors'])->toBe([])
        ->and((float) $bill->fresh()->paid_amount)->toEqual(1000.0)
        ->and((float) $bill->fresh()->outstanding_balance)->toEqual(0.0);
    moneyBooksAgree($bill);
});

test('payments on two different bills at once get different receipt numbers', function () {
    $billA = ($this->bill)(1000, 0, 'Alpha');
    $billB = ($this->bill)(1000, 0, 'Bravo');
    [$first, $firstSession] = ($this->cashier)();
    [$second, $secondSession] = ($this->cashier)();

    $race = Race::run([
        ($this->payRequest)($billA, 300, 'pay-two-bills-01', $first, $firstSession),
        ($this->payRequest)($billB, 300, 'pay-two-bills-02', $second, $secondSession),
    ], holdingLock: ['patient_billings', [$billA->id, $billB->id]]);

    moneyExpectGenuineRace($race, 2);
    expect(moneyPartition($race)[0])->toHaveCount(2)
        ->and(DB::table('patient_billing_payments')->pluck('receipt_number')->unique())->toHaveCount(2);
    moneyBooksAgree($billA);
    moneyBooksAgree($billB);
});

// ---------------------------------------------------------------------
// Reconciliation on MySQL: the story of `FinancialReconciliationTest`, every action a real request in its own worker
// ---------------------------------------------------------------------

test('every place the clinic reads its money from agrees after every payment and refund, and nothing is counted twice', function () {
    [$cashier, $cashierSession] = ($this->cashier)();
    $date = ClinicClock::today()->toDateString();
    $bills = [];

    foreach (BillingReconciliation::steps() as $step) {
        if ($step['do'] === 'bills') {
            $bills = ['main' => ($this->bill)(1000, 0, 'Main'), 'other' => ($this->bill)(600, 0, 'Other')];
        } elseif ($step['do'] === 'pay') {
            $request = moneyRacer($cashier, $cashierSession, "/clinic/billing/bills/{$bills[$step['bill']]->id}/payments", ['method' => $step['method'], 'amount' => $step['amount'], 'idempotency_key' => $step['key']]);
            $result = Race::run([$request])['results'][0];
            expect($result['errors'])->toBe([]);
        } else {
            $request = moneyRacer($this->f->owner, $this->ownerSession, "/clinic/billing/bills/{$bills[$step['bill']]->id}/refunds", [
                'amount' => $step['amount'], 'reason' => 'Treatment not done', 'idempotency_key' => $step['key'], ...($step['method'] ? ['method' => $step['method']] : []),
            ]);
            $result = Race::run([$request])['results'][0];
            ($step['refused'] ?? false) ? expect($result['errors'])->not->toBe([]) : expect($result['errors'])->toBe([]);
        }

        BillingReconciliation::assertAgrees($step, BillingReconciliation::read($this, $this->f, $date), $bills['main']);
        moneyBooksAgree($bills['main']);
        moneyBooksAgree($bills['other']);
    }

    $methods = collect(BillingReconciliation::read($this, $this->f, $date)['day']['methods'])->keyBy('method');
    foreach (BillingReconciliation::FINAL_METHODS as $method => $expected) {
        expect($methods[$method]['collected'])->toEqual($expected['collected'])->and($methods[$method]['returned'])->toEqual($expected['returned']);
    }
    expect(DB::table('patient_billing_refunds')->whereNull('payment_method')->count())->toBe(0);
});

// ---------------------------------------------------------------------
// Orphaned request keys: a worker killed while its money transaction is open
// ---------------------------------------------------------------------

/** What a stale claim looks like: the same row, claimed ten minutes ago, still with no result. */
function moneyAgeClaim(string $key, int $minutes = 10): void
{
    // On its own connection: the race holds the parent's transaction open, and the workers must see this at once.
    DB::connectUsing('claim-aging', config('database.connections.'.config('database.default')), force: true)
        ->table('intake_submissions')->where('idempotency_key', $key)->whereNull('status')->update(['updated_at' => now()->subMinutes($minutes)]);
}

test('a payment whose worker is killed mid-transaction leaves a claim that is refused while fresh, taken over once stale, and never charged twice', function () {
    $bill = ($this->bill)(1000);
    [$cashier, $session] = ($this->cashier)();
    $request = fn () => ($this->payRequest)($bill, 400, 'pay-crash-key-01', $cashier, $session);

    // The worker claims its key, opens its transaction and waits on the bill's lock; then it is killed.
    $crash = Race::run([$request()], holdingLock: ['patient_billings', $bill->id], between: fn () => [0]);
    $claim = DB::table('intake_submissions')->where('idempotency_key', 'pay-crash-key-01')->sole();

    expect($crash['results'][0])->toBe(['worker' => 0, 'killed' => true])
        ->and($crash['blocked'])->toHaveCount(1)
        ->and($claim->status)->toBeNull()
        ->and(($this->payments)($bill)->count())->toBe(0)
        ->and((float) $bill->fresh()->paid_amount)->toEqual(0.0);

    // Right away: refused, and the claim is left exactly as it was.
    $early = Race::run([$request()])['results'][0];
    expect(moneyRefusal($early))->toBe('This is still being saved. Wait a moment.')
        ->and(($this->payments)($bill)->count())->toBe(0)
        ->and(DB::table('intake_submissions')->where('idempotency_key', 'pay-crash-key-01')->sole())->toEqual($claim);

    // Long enough: the retry takes the same claim over (it is never deleted) and pays once.
    moneyAgeClaim('pay-crash-key-01');
    $retry = Race::run([$request()])['results'][0];
    $kept = DB::table('intake_submissions')->where('idempotency_key', 'pay-crash-key-01')->sole();

    expect($retry['errors'])->toBe([])
        ->and($retry['success'])->toStartWith('Payment received')
        ->and($kept->id)->toBe($claim->id)
        ->and($kept->status)->not->toBeNull()
        ->and(($this->payments)($bill)->count())->toBe(1)
        ->and((float) $bill->fresh()->paid_amount)->toEqual(400.0);

    // And a further retry gets that result back.
    $again = Race::run([$request()])['results'][0];
    expect($again['success'])->toBe('This payment was already recorded; it was not taken twice.')
        ->and(($this->payments)($bill)->count())->toBe(1);
    moneyBooksAgree($bill);
});

test('a refund whose worker is killed mid-transaction is recovered the same way and refunds once', function () {
    $bill = ($this->bill)(1000, 1000);
    $request = fn () => ($this->refundRequest)($bill, 300, 'ref-crash-key-01');

    $crash = Race::run([$request()], holdingLock: ['patient_billings', $bill->id], between: fn () => [0]);
    expect($crash['results'][0])->toBe(['worker' => 0, 'killed' => true])
        ->and(($this->refunds)($bill)->count())->toBe(0);

    expect(moneyRefusal(Race::run([$request()])['results'][0]))->toBe('This is still being saved. Wait a moment.')
        ->and(($this->refunds)($bill)->count())->toBe(0);

    moneyAgeClaim('ref-crash-key-01');
    $retry = Race::run([$request()])['results'][0];
    $again = Race::run([$request()])['results'][0];

    expect($retry['errors'])->toBe([])
        ->and($retry['success'])->toStartWith('Refund ')
        ->and($again['success'])->toBe('This refund was already recorded; it was not recorded twice.')
        ->and(($this->refunds)($bill)->count())->toBe(1)
        ->and((float) $bill->fresh()->refunded_amount)->toEqual(300.0);
    moneyBooksAgree($bill);
});

test('a worker thought dead that is in fact alive cannot add a second payment once its claim was taken over', function () {
    $bill = ($this->bill)(1000);
    [$cashier, $session] = ($this->cashier)();
    $original = ($this->payRequest)($bill, 400, 'pay-alive-key-01', $cashier, $session);
    $retry = [...($this->payRequest)($bill, 400, 'pay-alive-key-01', $cashier, $session), 'gate' => 'late'];

    // The original is in its transaction, waiting on the bill; its claim then goes stale, and the retry arrives and takes it over.
    $race = Race::run([$original, $retry], holdingLock: ['patient_billings', $bill->id], between: function () {
        moneyAgeClaim('pay-alive-key-01');

        return [];
    });

    moneyExpectGenuineRace($race, 2);
    $received = collect($race['results'])->filter(fn (array $r) => is_string($r['success']) && str_starts_with($r['success'], 'Payment received'));

    // Both reached the bill; whichever the server let in first, exactly one payment stands, saved under the key once.
    expect($received)->toHaveCount(1)
        ->and(($this->payments)($bill)->count())->toBe(1)
        ->and(DB::table('intake_submissions')->where('idempotency_key', 'pay-alive-key-01')->whereNotNull('status')->count())->toBe(1)
        ->and((float) $bill->fresh()->paid_amount)->toEqual(400.0)
        ->and((float) $bill->fresh()->outstanding_balance)->toEqual(600.0);
    moneyBooksAgree($bill);
});

// ---------------------------------------------------------------------
// Phase 2: Patient 360 collection, package sales, Day Closing during a payment
// ---------------------------------------------------------------------

test('collecting from the patient\'s billing section at once, through its own pay link, takes both payments and the section reads back the rows', function () {
    $bill = ($this->bill)(1000);
    [$first, $firstSession] = ($this->cashier)();
    [$second, $secondSession] = ($this->cashier)();
    $props = fn () => test()->actingAs($first)->withSession($firstSession)->getJson("/clinic/patients/{$bill->patient_id}/360/bills/{$bill->id}")->assertOk()->json();

    // The section's own link is the route the race uses, and it is offered only while something is due.
    expect($props()['actions']['pay_url'])->toEndWith("/clinic/billing/bills/{$bill->id}/payments");

    $race = Race::run([
        ($this->payRequest)($bill, 600, 'p360-pay-key-01', $first, $firstSession, true),
        ($this->payRequest)($bill, 600, 'p360-pay-key-02', $second, $secondSession, true),
    ], holdingLock: ['patient_billings', $bill->id]);

    // Together they exceed what is due: one is taken, the other is refused.
    moneyExpectGenuineRace($race, 2);
    expect(collect($race['results'])->pluck('status')->sort()->values()->all())->toBe([201, 422]);

    $section = test()->actingAs($first)->withSession($firstSession)->getJson("/clinic/patients/{$bill->patient_id}/360/billing")->assertOk()->json();
    $detail = $props();
    expect($section['summary'])->toEqual(['billed' => 1000, 'paid' => 600, 'refunded' => 0, 'outstanding' => 400])
        ->and(collect($section['payments'])->pluck('receipt')->all())->toBe(($this->payments)($bill)->pluck('receipt_number')->all())
        ->and($detail['paid'])->toEqual(600)->and($detail['outstanding'])->toEqual(400);
    moneyBooksAgree($bill);
});

test('day closing recorded while a payment is still saving counts only what was committed, and the late payment is in the figures of the day', function () {
    $bill = ($this->bill)(1000, 300);
    // The desk counts the drawer: Reception holds day closing, Billing Staff do not until the owner gives it.
    [$cashier, $session] = ($this->desk)();
    $date = ClinicClock::today()->toDateString();

    $race = Race::run([
        ($this->payRequest)($bill, 200, 'dc-pay-key-0001', $cashier, $session, true),
        moneyRacer($cashier, $session, route('clinic.reception.day-closing.store', absolute: false), ['date' => $date, 'counted_cash' => 300], true),
    ], holdingLock: ['patient_billings', $bill->id], expectBlocked: 1);

    expect(collect($race['results'])->pluck('status')->sort()->values()->all())->toBe([201, 201]);
    $closing = DB::table('daily_cash_closings')->sole();
    $day = app(DayClosing::class)->summary($bill->clinic, $bill->branch, $date);

    // The closing saw the 300 that was committed; the 200 landed after it, so the day moved on and the closing did not.
    expect((float) $closing->expected_cash)->toEqual(300.0)->and((float) $closing->difference)->toEqual(0.0)
        ->and($day['after_closing'])->toBeIn([0, 1])   // the flag compares whole seconds: see the audit report
        ->and($day['expected_cash'])->toEqual(500)
        ->and($day['totals']['collected'])->toEqual(500)
        ->and((float) $bill->fresh()->outstanding_balance)->toEqual(500.0);
    moneyBooksAgree($bill);
});
