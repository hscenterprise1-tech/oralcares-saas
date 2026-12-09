<?php

declare(strict_types=1);

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyEmployee;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\QuotationStatus;
use App\Services\CompanyRoleService;
use App\Services\Finance\CommercialReversalService;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/*
 * Controlled money scenarios. After each, the ledger, the invoice, Payments,
 * Finance, the Dashboard and Reports have to say the same thing.
 */
beforeEach(function () {
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create(['state' => 'Gujarat']);
    $this->admin = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::MasterAdmin]);
    $this->lead = Lead::factory()->create(['organization_id' => $this->provider->id, 'state' => 'Gujarat']);
});

/** A bill of ₹11,800 that has been agreed. */
function integrityBill(array $overrides = []): CompanyQuotation
{
    return CompanyQuotation::factory()->create([
        'organization_id' => test()->provider->id,
        'lead_id' => test()->lead->id,
        'status' => QuotationStatus::Approved,
        'subtotal' => 10000,
        'discount' => 0,
        'tax' => 1800,
        'grand_total' => 11800,
        'valid_until' => now()->addDays(10),
        ...$overrides,
    ]);
}

function receiveMoney(CompanyQuotation $bill, float $amount, array $data = [])
{
    return test()->actingAs(test()->admin)->post(route('company.finance.payments.store', $bill), [
        'amount' => $amount, 'gateway' => 'bank_transfer', ...$data,
    ]);
}

function voidMoney(Payment $payment, string $reason = 'Entered against the wrong customer', ?User $as = null)
{
    return test()->actingAs($as ?? test()->admin)->post(route('company.finance.payments.void', $payment), ['reason' => $reason]);
}

function refundMoney(CommercialInvoice $invoice, float $amount)
{
    return test()->actingAs(test()->admin)->post(route('company.finance.invoices.refund', $invoice), [
        'amount' => $amount, 'method' => 'bank_transfer', 'reason' => 'Customer cancelled the plan',
    ]);
}

/** What every screen shows must equal what was expected. */
function expectBooks(float $collected, float $outstanding): void
{
    $page = fn (string $route) => test()->actingAs(test()->admin)->get(route($route))->assertOk()->viewData('page')['props'];

    expect(round((float) CommercialPayment::sum(CommercialPayment::netExpression()), 2))->toBe($collected, 'ledger');

    $payments = $page('company.finance.payments.index');
    expect((float) $payments['kpi']['total_collected'])->toBe($collected, 'payments collected')
        ->and((float) $payments['due']['totals']['amount'])->toBe($outstanding, 'payments outstanding');

    expect((float) $page('company.finance.overview')['receivables']['total_outstanding'])->toBe($outstanding, 'finance outstanding');

    $dashboard = $page('company.dashboard')['dashboard']['finance'];
    expect((float) $dashboard['outstanding'])->toBe($outstanding, 'dashboard outstanding')
        ->and((float) collect($dashboard['ageing'])->sum('value'))->toBe($outstanding, 'dashboard ageing');

    expect((float) $page('company.reports.index')['report']['revenue']['outstanding'])->toBe($outstanding, 'reports outstanding');
}

/** Every ledger row of a settled bill sits on its invoice, and adds up to it. */
function expectInvoicePaid(CompanyQuotation $bill, int $parts): CommercialInvoice
{
    $invoice = CommercialInvoice::where('company_quotation_id', $bill->id)->sole();

    expect($invoice->status)->toBe('paid')
        ->and($invoice->payments()->count())->toBe($parts)
        ->and(app(CommercialReversalService::class)->netPaid($invoice))->toBe(11800.0);

    return $invoice;
}

it('keeps every screen in step across one, two and three part payments', function (array $parts) {
    $bill = integrityBill();
    $paid = 0;

    foreach ($parts as $index => $amount) {
        receiveMoney($bill, $amount, ['transaction_id' => "UTR-{$index}"])->assertSessionHasNoErrors();
        $paid += $amount;
        expectBooks((float) $paid, (float) (11800 - $paid));
    }

    expectInvoicePaid($bill, count($parts));
    expect(SecurityAuditLog::where('event', 'finance.payment_recorded')->where('actor_user_id', $this->admin->id)->count())->toBe(count($parts));
})->with([
    'in full' => [[11800]],
    'two parts' => [[7000, 4800]],
    'three parts' => [[3000, 4000, 4800]],
]);

it('refunds part and then all of a bill that was paid in parts', function () {
    $bill = integrityBill();
    receiveMoney($bill, 7000);
    receiveMoney($bill, 4800);
    $invoice = expectInvoicePaid($bill, 2);

    refundMoney($invoice, 1800)->assertSessionHasNoErrors();
    expect($invoice->fresh()->status)->toBe('partially_refunded');
    expectBooks(10000.0, 0.0);

    refundMoney($invoice, 10000)->assertSessionHasNoErrors();
    expect($invoice->fresh()->status)->toBe('refunded');
    expectBooks(0.0, 0.0);
});

it('refuses a bank reference that has already been recorded, on any bill', function () {
    receiveMoney(integrityBill(), 5000, ['transaction_id' => 'UTR-77']);
    $second = integrityBill();

    receiveMoney($second, 5000, ['transaction_id' => ' utr-77 '])->assertSessionHasErrors('amount');

    expect(Payment::count())->toBe(1);
    expectBooks(5000.0, 18600.0);
});

it('refuses more than is owed', function () {
    $bill = integrityBill();
    receiveMoney($bill, 7000);

    receiveMoney($bill, 4800.02)->assertSessionHasErrors('amount');
    receiveMoney($bill, 100000)->assertSessionHasErrors('amount');

    expect(Payment::count())->toBe(1);
    expectBooks(7000.0, 4800.0);
});

it('records a repeated send of the same form once', function (float $amount) {
    $bill = integrityBill();

    receiveMoney($bill, $amount, ['idempotency_key' => 'form-1'])->assertSessionHasNoErrors();
    receiveMoney($bill, $amount, ['idempotency_key' => 'form-1'])->assertSessionHasNoErrors();

    expect(Payment::count())->toBe(1)->and(CommercialPayment::count())->toBe(1);
})->with(['part' => [500], 'full' => [11800]]);

it('voids a payment without removing anything, and the money is owed again', function () {
    $bill = integrityBill();
    receiveMoney($bill, 7000, ['transaction_id' => 'UTR-A']);
    receiveMoney($bill, 4800, ['transaction_id' => 'UTR-B']);
    $number = CommercialInvoice::sole()->invoice_number;
    $wrong = Payment::where('transaction_id', 'UTR-B')->sole();

    voidMoney($wrong)->assertSessionHasNoErrors();

    $invoice = CommercialInvoice::sole();
    expect($wrong->fresh()->only(['status', 'amount', 'voided_by', 'void_reason']))->toEqual([
        'status' => 'voided', 'amount' => '4800.00', 'voided_by' => $this->admin->id, 'void_reason' => 'Entered against the wrong customer',
    ])
        ->and($invoice->status)->toBe('issued')
        ->and(CommercialPayment::count())->toBe(3)
        ->and(SecurityAuditLog::where('event', 'finance.payment_voided')->sole()->actor_user_id)->toBe($this->admin->id);
    expectBooks(7000.0, 4800.0);

    /* The freed reference can be used for the correct entry, and the invoice keeps its number. */
    receiveMoney($bill, 4800, ['transaction_id' => 'UTR-B'])->assertSessionHasNoErrors();

    expect(CommercialInvoice::sole()->only(['status', 'invoice_number']))->toBe(['status' => 'paid', 'invoice_number' => $number]);
    expectBooks(11800.0, 0.0);
});

it('will not void twice, without a reason, or once money has been refunded', function () {
    $bill = integrityBill();
    receiveMoney($bill, 11800);
    $payment = Payment::sole();

    voidMoney($payment, 'no')->assertSessionHasErrors('reason');
    refundMoney(CommercialInvoice::sole(), 100);
    voidMoney($payment)->assertSessionHasErrors('reason');

    expect($payment->fresh()->status)->toBe('successful');

    $other = integrityBill();
    receiveMoney($other, 500);
    $second = Payment::where('company_quotation_id', $other->id)->sole();
    voidMoney($second)->assertSessionHasNoErrors();
    voidMoney($second)->assertSessionHasErrors('reason');

    expect(CommercialPayment::where('payment_type', CommercialPayment::TYPE_VOID)->count())->toBe(1);
});

it('does not let staff without refund authority void a payment', function () {
    receiveMoney(integrityBill(), 500);
    $sales = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $sales->id]);
    app(CompanyRoleService::class)->assign($sales, Role::findByName('Sales Executive', 'web'));

    voidMoney(Payment::sole(), as: $sales)->assertForbidden();

    expect(Payment::sole()->status)->toBe('successful');
});

it('never lets a settled payment be rewritten or deleted', function (Closure $tamper) {
    receiveMoney(integrityBill(), 500);

    expect(fn () => $tamper(Payment::sole()))->toThrow(LogicException::class);

    expect((float) Payment::sole()->amount)->toBe(500.0);
})->with([
    'new amount' => [fn (Payment $payment) => $payment->update(['amount' => 1])],
    'deleted' => [fn (Payment $payment) => $payment->delete()],
]);

it('books a backdated payment in the month the money came in', function () {
    $this->travelTo(now()->startOfMonth()->addDays(10));
    $bill = integrityBill();
    $received = now()->subMonth()->toDateString();

    $this->actingAs($this->admin)->post(route('company.crm.quotations.payments.store', $bill), [
        'amount' => 11800, 'gateway' => 'bank_transfer', 'payment_date' => $received, 'status' => 'successful',
    ])->assertSessionHasNoErrors();

    expect(CommercialPayment::sole()->paid_at->toDateString())->toBe($received);
    expectBooks(11800.0, 0.0);
});

it('refuses a payment dated in the future', function () {
    $this->actingAs($this->admin)->post(route('company.crm.quotations.payments.store', integrityBill()), [
        'amount' => 100, 'gateway' => 'cash', 'payment_date' => now()->addDay()->toDateString(), 'status' => 'successful',
    ])->assertSessionHasErrors('payment_date');
});

it('owes nothing on a cancelled quotation', function (QuotationStatus $status) {
    $bill = integrityBill();
    expectBooks(0.0, 11800.0);

    $bill->forceFill(['status' => $status])->save();

    receiveMoney($bill, 100)->assertSessionHasErrors('amount');
    expectBooks(0.0, 0.0);
})->with([QuotationStatus::Rejected, QuotationStatus::Superseded, QuotationStatus::Expired]);

it('does not let an overpayment recorded before this check hide what others owe', function () {
    $overpaid = integrityBill();
    Payment::create(['lead_id' => $this->lead->id, 'company_quotation_id' => $overpaid->id, 'amount' => 100000, 'currency' => 'INR', 'gateway' => 'cash', 'status' => 'successful']);
    integrityBill();

    expectBooks(100000.0, 11800.0);
});

it('previews, applies and rolls back the linking of old part payments', function () {
    Storage::fake('local');
    $bill = integrityBill();
    receiveMoney($bill, 7000);
    receiveMoney($bill, 4800);
    /* As the books looked before the fix: only the last part on the invoice. */
    $first = CommercialPayment::orderBy('id')->first();
    $first->update(['commercial_invoice_id' => null]);

    $this->artisan('finance:attribute-payments')->expectsOutputToContain('Proposed to link: 1 rows, 7,000.00')->assertSuccessful();
    expect($first->fresh()->commercial_invoice_id)->toBeNull();

    $this->artisan('finance:attribute-payments', ['--apply' => true])->assertSuccessful();
    expectInvoicePaid($bill, 2);

    $this->artisan('finance:attribute-payments', ['--rollback' => Storage::disk('local')->files('finance-repairs')[0]])->assertSuccessful();
    expect($first->fresh()->commercial_invoice_id)->toBeNull();
});

it('does not list a voided payment as a collection, and still names who the void entry was for', function () {
    receiveMoney(integrityBill(), 500);
    voidMoney(Payment::sole());

    $overview = $this->get(route('company.finance.overview'))->viewData('page')['props'];
    $payments = $this->get(route('company.finance.payments.index', ['view' => 'received']))->viewData('page')['props']['payments']['data'];

    expect($overview['collections'])->toBe([])
        ->and(collect($payments)->pluck('payer')->unique()->all())->toBe([$this->lead->company_name]);
});
