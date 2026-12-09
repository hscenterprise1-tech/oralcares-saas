<?php

use App\Models\Clinic;
use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyPlan;
use App\Models\CompanyQuotation;
use App\Models\CompanySubscription;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\SubscriptionOrder;
use App\Models\User;
use App\QuotationStatus;
use App\Services\CommercialLedgerService;
use App\SubscriptionOrderStatus;
use App\SubscriptionOrderType;
use App\UserType;
use Tests\ConcurrencyCompany\Support\Race;
use Tests\ConcurrencyCompany\Support\RaceDatabase;
use Tests\TestCase;

/**
 * Company money written by several requests at the same moment, on MySQL, in an isolated
 * database of its own. Each worker is a separate process and connection; the bill's row is held
 * until every worker is blocked on it, so the transactions provably overlap.
 */
uses(TestCase::class)->group('company-mysql-race');

beforeEach(function () {
    RaceDatabase::truncateAll();
    Lead::forgetOrganizationRoles();

    $this->provider = Organization::factory()->provider()->create();
    $this->admin = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::MasterAdmin]);
    $this->bill = approvedBill($this->provider);
});

function approvedBill(Organization $provider, array $overrides = []): CompanyQuotation
{
    return CompanyQuotation::factory()->create([
        'organization_id' => $provider->id,
        'lead_id' => Lead::factory()->create(['organization_id' => $provider->id])->id,
        'status' => QuotationStatus::Approved,
        'subtotal' => 10000, 'discount' => 0, 'tax' => 1800, 'grand_total' => 11800,
        ...$overrides,
    ]);
}

/** @param array<string, mixed> $data */
function quotationPayment(User $admin, CompanyQuotation $bill, array $data): array
{
    return ['user_id' => $admin->id, 'method' => 'POST', 'uri' => "/company/crm/quotations/{$bill->id}/payments", 'data' => ['gateway' => 'bank_transfer', 'status' => 'successful', ...$data]];
}

/** @param array<string, mixed> $data */
function financePayment(User $admin, CompanyQuotation $bill, array $data): array
{
    return ['user_id' => $admin->id, 'method' => 'POST', 'uri' => "/company/finance/payments/{$bill->id}", 'data' => ['gateway' => 'bank_transfer', ...$data]];
}

/** @param array<string, mixed> $data */
function orderPayment(User $admin, SubscriptionOrder $order, array $data): array
{
    return ['user_id' => $admin->id, 'method' => 'POST', 'uri' => "/company/customer-success/orders/{$order->id}/payments", 'data' => ['gateway' => 'bank_transfer', ...$data]];
}

/**
 * Whatever order the requests ran in, the books must agree with each other: the live ledger nets
 * to the settled payments, never exceeds the bill, and no reference is recorded twice.
 */
function expectBooksToAgree(CompanyQuotation $bill): void
{
    $settled = (float) Payment::where('company_quotation_id', $bill->id)->where('status', 'successful')->sum('amount');
    $ledger = (float) CommercialPayment::query()->sum('amount');
    $reconciled = app(CommercialLedgerService::class)->reconcile($bill->fresh());

    expect($reconciled['settled'])->toBe(round($settled, 2))
        ->and($settled)->toBeLessThanOrEqual(11800.0)
        ->and(Payment::whereNotNull('reference_key')->where('status', 'successful')->count())
        ->toBe(Payment::whereNotNull('reference_key')->where('status', 'successful')->distinct('reference_key')->count('reference_key'));

    if (CommercialInvoice::count() > 0) {
        expect($ledger)->toBe($settled);
    }
}

test('the race database is the isolated one and can see no other', function () {
    RaceDatabase::assertIsolated();

    expect(DB::selectOne('SELECT DATABASE() AS db')->db)->toBe('oralcares_company_finance_race')
        ->and(collect(DB::select('SHOW DATABASES'))->pluck('Database')->diff(['information_schema', 'performance_schema'])->values()->all())
        ->toBe(['oralcares_company_finance_race']);
});

test('the CRM quotation payment route records one bill\'s money once however many requests race', function (array $data) {
    $race = Race::run(array_map(fn () => quotationPayment($this->admin, $this->bill, ['amount' => 11800, ...$data]), range(1, 3)), ['company_quotations', $this->bill->id]);

    expect($race['blocked'])->toHaveCount(3)
        ->and(Payment::count())->toBe(1)
        ->and((float) CommercialPayment::sum('amount'))->toBe(11800.0)
        ->and(CommercialInvoice::count())->toBe(1);
    expectBooksToAgree($this->bill);
})->with([
    'one form sent three times' => [['idempotency_key' => 'race-form']],
    'one bank reference entered three times' => [['transaction_id' => 'UTR-RACE']],
    'no reference at all' => [[]],
]);

test('the Finance receive route keeps the same guarantees', function () {
    $race = Race::run(array_map(fn () => financePayment($this->admin, $this->bill, ['amount' => 11800, 'transaction_id' => 'UTR-FIN']), range(1, 3)), ['company_quotations', $this->bill->id]);

    expect($race['blocked'])->toHaveCount(3)
        ->and(Payment::count())->toBe(1)
        ->and(CommercialInvoice::count())->toBe(1);
    expectBooksToAgree($this->bill);
});

test('two different payments that together exceed the balance cannot both be taken', function () {
    $race = Race::run([
        quotationPayment($this->admin, $this->bill, ['amount' => 7000, 'transaction_id' => 'UTR-A', 'idempotency_key' => 'form-a']),
        financePayment($this->admin, $this->bill, ['amount' => 7000, 'transaction_id' => 'UTR-B', 'idempotency_key' => 'form-b']),
    ], ['company_quotations', $this->bill->id]);

    expect($race['blocked'])->toHaveCount(2)
        ->and(Payment::count())->toBe(1)
        ->and((float) Payment::sum('amount'))->toBe(7000.0)
        ->and(CommercialInvoice::count())->toBe(0);
    expectBooksToAgree($this->bill);
});

test('one bank reference sent to two bills at once is recorded once', function () {
    $other = approvedBill($this->provider);

    $race = Race::run([
        quotationPayment($this->admin, $this->bill, ['amount' => 11800, 'transaction_id' => 'UTR-SHARED']),
        financePayment($this->admin, $other, ['amount' => 11800, 'transaction_id' => 'utr-shared']),
    ], ['company_quotations', [$this->bill->id, $other->id]]);

    expect($race['blocked'])->toHaveCount(2)
        ->and(Payment::count())->toBe(1)
        ->and((float) Payment::sum('amount'))->toBe(11800.0);
});

describe('a subscription bill', function () {
    beforeEach(function () {
        $customer = Organization::factory()->customer()->create(['assigned_user_id' => $this->admin->id]);
        $subscription = CompanySubscription::factory()->create([
            'organization_id' => $customer->id,
            'company_plan_id' => CompanyPlan::factory()->create(['price' => 10000])->id,
            'clinic_id' => Clinic::factory()->create(['organization_id' => $customer->id])->id,
        ]);
        $this->renewalBill = approvedBill($this->provider);
        $this->order = SubscriptionOrder::factory()->create([
            'company_subscription_id' => $subscription->id,
            'organization_id' => $customer->id,
            'type' => SubscriptionOrderType::Renewal,
            'status' => SubscriptionOrderStatus::AwaitingPayment,
            'company_quotation_id' => $this->renewalBill->id,
            'amount' => 10000,
        ]);
    });

    test('is paid once when the same form or reference is sent several times', function (array $data) {
        $race = Race::run(array_map(fn () => orderPayment($this->admin, $this->order, ['amount' => 11800, ...$data]), range(1, 3)), ['company_quotations', $this->renewalBill->id]);

        expect($race['blocked'])->toHaveCount(3)
            ->and(Payment::count())->toBe(1)
            ->and((float) Payment::sum('amount'))->toBe(11800.0)
            ->and($this->order->fresh()->status)->toBe(SubscriptionOrderStatus::Applied);
        expectBooksToAgree($this->renewalBill);
    })->with([
        'one form' => [['idempotency_key' => 'order-form']],
        'one reference' => [['transaction_id' => 'UTR-ORDER']],
    ]);

    test('cannot be over-paid by two different payers', function () {
        $race = Race::run([
            orderPayment($this->admin, $this->order, ['amount' => 8000, 'transaction_id' => 'UTR-O1']),
            orderPayment($this->admin, $this->order, ['amount' => 8000, 'transaction_id' => 'UTR-O2']),
        ], ['company_quotations', $this->renewalBill->id]);

        expect($race['blocked'])->toHaveCount(2)
            ->and(Payment::count())->toBe(1)
            ->and((float) Payment::sum('amount'))->toBe(8000.0)
            ->and($this->order->fresh()->status)->toBe(SubscriptionOrderStatus::AwaitingPayment);
        expectBooksToAgree($this->renewalBill);
    });

    test('is applied exactly once when two part payments settle it together', function () {
        $race = Race::run([
            orderPayment($this->admin, $this->order, ['amount' => 5000, 'transaction_id' => 'UTR-P1']),
            orderPayment($this->admin, $this->order, ['amount' => 6800, 'transaction_id' => 'UTR-P2']),
        ], ['company_quotations', $this->renewalBill->id]);

        expect($race['blocked'])->toHaveCount(2)
            ->and(Payment::count())->toBe(2)
            ->and($this->order->fresh()->status)->toBe(SubscriptionOrderStatus::Applied)
            ->and(CommercialInvoice::count())->toBe(1);
        expectBooksToAgree($this->renewalBill);
    });
});

describe('a payment racing its own correction', function () {
    beforeEach(function () {
        $this->first = Payment::factory()->create([
            'lead_id' => $this->bill->lead_id, 'company_quotation_id' => $this->bill->id,
            'amount' => 5000, 'status' => 'successful', 'gateway' => 'bank_transfer',
        ]);
    });

    function voidRequest(User $admin, Payment $payment): array
    {
        return ['user_id' => $admin->id, 'method' => 'POST', 'uri' => "/company/finance/payments/{$payment->id}/void", 'data' => ['reason' => 'Entered against the wrong bill']];
    }

    test('two voids of one payment cancel it once', function () {
        $race = Race::run([voidRequest($this->admin, $this->first), voidRequest($this->admin, $this->first)], ['company_quotations', $this->bill->id]);

        expect($race['blocked'])->toHaveCount(2)
            ->and(Payment::where('status', 'voided')->count())->toBe(1)
            ->and(collect($race['results'])->pluck('errors.reason.0')->filter()->values()->all())->toBe(['Only a settled payment that has not been voided can be voided.']);
    });

    test('a void and the payment that completes the bill leave books that agree whichever runs first', function () {
        $race = Race::run([
            voidRequest($this->admin, $this->first),
            financePayment($this->admin, $this->bill, ['amount' => 6800, 'transaction_id' => 'UTR-AFTER']),
        ], ['company_quotations', $this->bill->id]);

        expect($race['blocked'])->toHaveCount(2)
            ->and(Payment::where('status', 'voided')->count())->toBe(1)
            ->and((float) Payment::where('status', 'successful')->sum('amount'))->toBe(6800.0);
        expectBooksToAgree($this->bill);
    });
});
