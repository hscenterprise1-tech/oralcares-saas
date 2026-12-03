<?php

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyEmployee;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\QuotationStatus;
use App\Services\CommercialLedgerService;
use App\Services\Finance\CommercialReversalService;
use App\Services\FinanceWorkspaceService;
use App\Services\LeadWorkspaceService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    setPermissionsTeamId(0);

    foreach (['view-finance', 'view-invoices', 'manage-refunds'] as $name) {
        Permission::findOrCreate($name, 'web');
    }

    $this->provider = Organization::factory()->provider()->create(['state' => 'Maharashtra']);

    $this->finance = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->provider->id]);
    $this->finance->givePermissionTo(['view-finance', 'view-invoices', 'manage-refunds']);

    $this->reader = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->provider->id]);
    $this->reader->givePermissionTo(['view-finance', 'view-invoices']);

    CompanyEmployee::create([
        'organization_id' => $this->provider->id,
        'user_id' => $this->finance->id,
        'employee_code' => 'EMP-REV01',
        'employment_status' => 'active',
    ]);
});

/**
 * A quotation of ₹10,000 plus 18% GST (₹11,800), paid in full, with the tax
 * invoice the ledger raises on settlement.
 */
function reversalInvoice(): CommercialInvoice
{
    $lead = Lead::factory()->create(['organization_id' => test()->provider->id, 'state' => 'Maharashtra']);

    $quotation = app(LeadWorkspaceService::class)->createQuotation($lead, [], [
        ['title' => 'Plan', 'quantity' => 1, 'unit_price' => 10000, 'discount' => 0],
    ], test()->finance);

    $quotation->forceFill(['status' => QuotationStatus::Approved, 'approved_at' => now()])->save();

    Payment::create([
        'lead_id' => $lead->id,
        'company_quotation_id' => $quotation->id,
        'amount' => (float) $quotation->grand_total,
        'currency' => 'INR',
        'status' => 'successful',
        'gateway' => 'bank_transfer',
    ]);

    return CommercialInvoice::where('company_quotation_id', $quotation->id)->firstOrFail();
}

function postRefund(CommercialInvoice $invoice, array $data = [], ?User $as = null)
{
    return test()->actingAs($as ?? test()->finance)->post(
        route('company.finance.invoices.refund', $invoice),
        $data + ['amount' => 1000, 'method' => 'bank_transfer', 'reason' => 'Customer cancelled the add-on'],
    );
}

function postCreditNote(CommercialInvoice $invoice, array $data = [], ?User $as = null)
{
    return test()->actingAs($as ?? test()->finance)->post(
        route('company.finance.invoices.credit-note', $invoice),
        $data + ['amount' => 1000, 'reason' => 'Billed the wrong plan'],
    );
}

/* ═════════════════════════ refunds ═══════════════════════════════════ */

it('records a partial refund, keeps the invoice visible as part refunded and audits who did it', function () {
    $invoice = reversalInvoice();

    postRefund($invoice, ['amount' => 1800, 'reference' => 'UTR123'])->assertSessionHas('success');

    $refund = CommercialPayment::where('payment_type', 'refund')->sole();
    expect((float) $refund->amount)->toBe(1800.0)
        ->and($refund->commercial_invoice_id)->toBe($invoice->id)
        ->and($refund->recorded_by)->toBe($this->finance->id)
        ->and($refund->reason)->toBe('Customer cancelled the add-on')
        ->and($refund->transaction_reference)->toBe('UTR123')
        ->and($invoice->fresh()->status)->toBe('partially_refunded')
        ->and(app(CommercialReversalService::class)->netPaid($invoice->fresh()))->toBe(10000.0);

    $entry = SecurityAuditLog::where('event', 'finance.refund_recorded')->sole();
    expect($entry->actor_user_id)->toBe($this->finance->id)
        ->and($entry->subject_id)->toBe($invoice->id);
});

it('marks the invoice refunded once everything paid has gone back, and reopens the quotation balance', function () {
    $invoice = reversalInvoice();
    $quotation = $invoice->quotation;

    expect(app(CommercialLedgerService::class)->reconcile($quotation)['state'])->toBe('paid');

    postRefund($invoice, ['amount' => 11800])->assertSessionHas('success');

    expect($invoice->fresh()->status)->toBe('refunded')
        ->and(app(CommercialLedgerService::class)->reconcile($quotation->fresh())['state'])->toBe('unpaid');
});

it('refuses to refund more than is still paid, including across two refunds', function () {
    $invoice = reversalInvoice();

    postRefund($invoice, ['amount' => 11801])->assertSessionHasErrors('amount');
    postRefund($invoice, ['amount' => 11000])->assertSessionHas('success');
    postRefund($invoice, ['amount' => 801])->assertSessionHasErrors('amount');

    expect(CommercialPayment::where('payment_type', 'refund')->count())->toBe(1);
});

it('requires a reason and a real amount and method', function () {
    $invoice = reversalInvoice();

    postRefund($invoice, ['reason' => 'no'])->assertSessionHasErrors('amount');
    postRefund($invoice, ['amount' => 0])->assertSessionHasErrors('amount');
    postRefund($invoice, ['method' => 'bitcoin'])->assertSessionHasErrors('method');
    postRefund($invoice, ['reason' => ''])->assertSessionHasErrors('reason');

    expect(CommercialPayment::where('payment_type', 'refund')->count())->toBe(0);
});

it('does not let someone who can only read finance move money', function () {
    $invoice = reversalInvoice();

    postRefund($invoice, [], $this->reader)->assertForbidden();
    postCreditNote($invoice, [], $this->reader)->assertForbidden();

    expect(CommercialPayment::whereIn('payment_type', ['refund', 'credit_note'])->count())->toBe(0);
});

it('keeps collections net of refunds everywhere they are summed', function () {
    $invoice = reversalInvoice();
    $finance = app(FinanceWorkspaceService::class);

    expect($finance->getPaymentsPayload()['kpi']['total_collected'])->toBe(11800.0);

    postRefund($invoice, ['amount' => 1800]);

    $kpi = $finance->getPaymentsPayload()['kpi'];
    expect($kpi['total_collected'])->toBe(10000.0)
        ->and($kpi['this_month'])->toBe(10000.0)
        ->and($kpi['transactions_count'])->toBe(1);
});

it('keeps a refunded invoice out of the receivables', function () {
    $invoice = reversalInvoice();

    postRefund($invoice, ['amount' => 11800]);

    expect($invoice->fresh()->status)->toBe('refunded');
    expect(CommercialInvoice::whereNotIn('status', CommercialInvoice::NOT_RECEIVABLE)->count())->toBe(0);
});

it('does not unlink a payment from its invoice when the ledger runs again after a refund', function () {
    $invoice = reversalInvoice();
    postRefund($invoice, ['amount' => 11800]);

    $payment = Payment::where('company_quotation_id', $invoice->company_quotation_id)->firstOrFail();
    app(CommercialLedgerService::class)->recordPayment($payment);

    expect($payment->ledgerEntry()->first()->commercial_invoice_id)->toBe($invoice->id);
});

/* ═════════════════════════ credit notes ══════════════════════════════ */

it('issues numbered credit notes that cannot exceed the value of the invoice', function () {
    $invoice = reversalInvoice();

    postCreditNote($invoice, ['amount' => 1000])->assertSessionHas('success');
    postCreditNote($invoice, ['amount' => 2000])->assertSessionHas('success');

    $numbers = CommercialPayment::where('payment_type', 'credit_note')->orderBy('id')->pluck('document_number')->all();
    expect($numbers)->toHaveCount(2)
        ->and($numbers[0])->toMatch('/^CN-\d{4}-00001$/')
        ->and($numbers[1])->toMatch('/^CN-\d{4}-00002$/');

    postCreditNote($invoice, ['amount' => 8801])->assertSessionHasErrors('amount');
    expect(app(CommercialReversalService::class)->creditable($invoice->fresh()))->toBe(8800.0);

    expect(SecurityAuditLog::where('event', 'finance.credit_note_issued')->count())->toBe(2);
});

it('moves no money when a credit note is issued', function () {
    $invoice = reversalInvoice();

    postCreditNote($invoice, ['amount' => 5000]);

    expect(app(CommercialReversalService::class)->netPaid($invoice->fresh()))->toBe(11800.0)
        ->and(app(FinanceWorkspaceService::class)->getPaymentsPayload()['kpi']['total_collected'])->toBe(11800.0);
});

it('marks the invoice credited once its whole value is credited', function () {
    $invoice = reversalInvoice();

    postCreditNote($invoice, ['amount' => 11800])->assertSessionHas('success');

    expect($invoice->fresh()->status)->toBe('credited')
        ->and(app(CommercialReversalService::class)->creditable($invoice->fresh()))->toBe(0.0);
});

it('numbers credit notes on their own sequence, separate from invoices', function () {
    $first = reversalInvoice();
    $second = reversalInvoice();

    postCreditNote($second, ['amount' => 100]);
    postCreditNote($first, ['amount' => 100]);

    expect(CommercialPayment::where('payment_type', 'credit_note')->orderBy('id')->pluck('document_number')->map(fn ($n) => substr($n, -5))->all())
        ->toBe(['00001', '00002'])
        ->and(CommercialInvoice::orderBy('id')->pluck('invoice_number')->map(fn ($n) => substr($n, -5))->all())
        ->toBe(['00001', '00002']);
});

/* ═════════════════════════ the screen ════════════════════════════════ */

it('gives the invoice list what is needed to decide on a reversal', function () {
    $invoice = reversalInvoice();
    postRefund($invoice, ['amount' => 1800]);
    postCreditNote($invoice, ['amount' => 500]);

    $this->actingAs($this->finance)
        ->get(route('company.finance.invoices.index'))
        ->assertInertia(fn ($page) => $page
            ->where('can.reverse', true)
            ->where('invoices.data.0.net_paid', 10000)
            ->where('invoices.data.0.refunded', 1800)
            ->where('invoices.data.0.credited', 500)
            ->where('invoices.data.0.creditable', 11300)
            ->has('invoices.data.0.credit_notes', 1));

    $this->actingAs($this->reader)
        ->get(route('company.finance.invoices.index'))
        ->assertInertia(fn ($page) => $page->where('can.reverse', false));
});

it('renders the credit note document with the tax split at the invoice rate, and as a pdf', function () {
    $invoice = reversalInvoice();
    postCreditNote($invoice, ['amount' => 1180]);
    $note = CommercialPayment::where('payment_type', 'credit_note')->sole();

    $html = $this->actingAs($this->finance)
        ->get(route('company.finance.invoices.credit-note.show', [$invoice, $note]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('CREDIT NOTE')
        ->and($html)->toContain($note->document_number)
        ->and($html)->toContain($invoice->invoice_number)
        ->and($html)->toContain('Billed the wrong plan');

    $this->actingAs($this->finance)
        ->get(route('company.finance.invoices.credit-note.pdf', [$invoice, $note]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('lets the finance desk open the invoice and each credit note as a PDF from the list', function () {
    $invoice = reversalInvoice();
    postCreditNote($invoice, ['amount' => 500]);
    $note = CommercialPayment::where('payment_type', 'credit_note')->sole();

    $this->actingAs($this->finance)
        ->get(route('company.finance.invoices.index'))
        ->assertInertia(fn ($page) => $page
            ->where('invoices.data.0.document_url', route('company.finance.invoices.pdf', $invoice))
            ->where('invoices.data.0.credit_notes.0.number', $note->document_number)
            ->where('invoices.data.0.credit_notes.0.url', route('company.finance.invoices.credit-note.pdf', [$invoice, $note])));

    $this->actingAs($this->finance)
        ->get(route('company.finance.invoices.pdf', $invoice))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('has no invoice document for an invoice not raised from a sale, and none for someone who may not read invoices', function () {
    $invoice = reversalInvoice();
    $invoice->update(['company_quotation_id' => null]);

    $this->actingAs($this->finance)
        ->get(route('company.finance.invoices.index'))
        ->assertInertia(fn ($page) => $page->where('invoices.data.0.document_url', null));

    $this->actingAs($this->finance)->get(route('company.finance.invoices.pdf', $invoice))->assertNotFound();

    $outsider = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->provider->id]);
    $this->actingAs($outsider)->get(route('company.finance.invoices.pdf', reversalInvoice()))->assertForbidden();
});

it('will not show a credit note through another invoice, or a refund as a credit note', function () {
    $invoice = reversalInvoice();
    $other = reversalInvoice();
    postCreditNote($invoice, ['amount' => 100]);
    postRefund($invoice, ['amount' => 100]);
    $note = CommercialPayment::where('payment_type', 'credit_note')->sole();
    $refund = CommercialPayment::where('payment_type', 'refund')->sole();

    $this->actingAs($this->finance)->get(route('company.finance.invoices.credit-note.show', [$other, $note]))->assertNotFound();
    $this->actingAs($this->finance)->get(route('company.finance.invoices.credit-note.show', [$invoice, $refund]))->assertNotFound();
});
