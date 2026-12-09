<?php

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\QuotationStatus;
use App\UserType;
use Tests\Concurrency\Support\ConcurrencyDatabase;
use Tests\Concurrency\Support\Race;
use Tests\TestCase;

/**
 * The same money sent to a bill at the same moment, on MySQL: the bill's row is
 * held until every worker is blocked on it, so the requests provably overlap.
 */
uses(TestCase::class)->group('mysql-concurrency');

beforeEach(function () {
    ConcurrencyDatabase::truncateAll();
    Lead::forgetOrganizationRoles();

    $provider = Organization::factory()->provider()->create();
    $this->admin = User::factory()->create(['organization_id' => $provider->id, 'user_type' => UserType::MasterAdmin]);
    $this->bill = CompanyQuotation::factory()->create([
        'organization_id' => $provider->id,
        'lead_id' => Lead::factory()->create(['organization_id' => $provider->id])->id,
        'status' => QuotationStatus::Approved,
        'subtotal' => 10000, 'discount' => 0, 'tax' => 1800, 'grand_total' => 11800,
    ]);
});

test('simultaneous attempts to pay one bill record the money once', function (array $data) {
    $race = Race::run(array_map(fn (int $i) => [
        'user_id' => $this->admin->id, 'session' => [], 'method' => 'POST', 'uri' => "/company/finance/payments/{$this->bill->id}",
        'data' => ['amount' => 11800, 'gateway' => 'bank_transfer', ...$data],
    ], range(1, 3)), holdingLock: ['company_quotations', $this->bill->id]);

    expect($race['blocked'])->toHaveCount(3)
        ->and(Payment::count())->toBe(1)
        ->and((float) CommercialPayment::sum('amount'))->toBe(11800.0)
        ->and(CommercialInvoice::count())->toBe(1);
})->with([
    'one form sent three times' => [['idempotency_key' => 'race-form']],
    'one bank reference entered three times' => [['transaction_id' => 'UTR-RACE']],
    'no reference at all' => [[]],
]);

function payBill(User $admin, CompanyQuotation $bill, array $data): array
{
    return ['user_id' => $admin->id, 'session' => [], 'method' => 'POST', 'uri' => "/company/finance/payments/{$bill->id}", 'data' => ['gateway' => 'bank_transfer', ...$data]];
}

test('two different payments that together exceed the balance cannot both be taken', function () {
    $race = Race::run([
        payBill($this->admin, $this->bill, ['amount' => 7000, 'transaction_id' => 'UTR-A', 'idempotency_key' => 'form-a']),
        payBill($this->admin, $this->bill, ['amount' => 7000, 'transaction_id' => 'UTR-B', 'idempotency_key' => 'form-b']),
    ], holdingLock: ['company_quotations', $this->bill->id]);

    $refusals = collect($race['results'])->pluck('errors.amount.0')->filter()->values()->all();

    expect($race['blocked'])->toHaveCount(2)
        ->and($refusals)->toBe(['Only ₹4,800.00 is still owed on this bill.'])
        ->and(Payment::count())->toBe(1)
        ->and((float) CommercialPayment::sum('amount'))->toBe(7000.0)
        ->and(CommercialInvoice::count())->toBe(0);
});

test('two part payments that fit the balance are both taken and raise one invoice', function () {
    $race = Race::run([
        payBill($this->admin, $this->bill, ['amount' => 5000, 'transaction_id' => 'UTR-A']),
        payBill($this->admin, $this->bill, ['amount' => 6800, 'transaction_id' => 'UTR-B']),
    ], holdingLock: ['company_quotations', $this->bill->id]);

    expect($race['blocked'])->toHaveCount(2)
        ->and(Payment::count())->toBe(2)
        ->and((float) CommercialPayment::sum('amount'))->toBe(11800.0)
        ->and(CommercialInvoice::count())->toBe(1);
});

test('one bank reference sent to two bills at once is recorded once', function () {
    $other = CompanyQuotation::factory()->create([
        ...$this->bill->only(['organization_id', 'status', 'subtotal', 'discount', 'tax', 'grand_total']),
        'lead_id' => Lead::factory()->create(['organization_id' => $this->bill->organization_id])->id,
    ]);

    $race = Race::run([
        payBill($this->admin, $this->bill, ['amount' => 11800, 'transaction_id' => 'UTR-SHARED']),
        payBill($this->admin, $other, ['amount' => 11800, 'transaction_id' => 'utr-shared']),
    ], holdingLock: ['company_quotations', [$this->bill->id, $other->id]]);

    $refusals = collect($race['results'])->pluck('errors.amount.0')->filter()->values()->all();

    expect($race['blocked'])->toHaveCount(2)
        ->and($refusals)->toBe(['That payment reference has already been recorded.'])
        ->and(Payment::count())->toBe(1)
        ->and((float) CommercialPayment::sum('amount'))->toBe(11800.0)
        ->and(CommercialInvoice::count())->toBe(1);
});
