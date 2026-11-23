<?php

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyEmployee;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\QuotationStatus;
use App\Services\Payments\Gateways\RazorpayGateway;
use App\Services\LeadWorkspaceService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const WEBHOOK_SECRET = 'whsec_test_secret';

beforeEach(function () {
    $this->seller = Organization::factory()->provider()->create(['state' => 'Maharashtra', 'gst' => '27AAAAA0000A1Z5']);

    $this->rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->seller->id,
    ]), ['view-crm', 'view-quotations', 'view-leads', 'edit own leads', 'manage-quotations', 'record-payment']);

    CompanyEmployee::create([
        'organization_id' => $this->seller->id,
        'user_id' => $this->rep->id,
        'employee_code' => 'EMP-GW01',
        'employment_status' => 'active',
    ]);

    $lead = Lead::factory()->create([
        'organization_id' => $this->seller->id,
        'state' => 'Maharashtra',
        'assigned_user_id' => $this->rep->id,
        'company_name' => 'Apex Dental',
        'email' => 'owner@apex.test',
    ]);

    /* ₹10,000 plus 18% GST: ₹11,800. */
    $this->quotation = app(LeadWorkspaceService::class)->createQuotation($lead, [], [
        ['title' => 'Plan', 'quantity' => 1, 'unit_price' => 10000, 'discount' => 0],
    ], $this->rep);
    $this->quotation->forceFill(['status' => QuotationStatus::Approved, 'approved_at' => now()])->save();

    config([
        'payment_gateway.driver' => 'razorpay',
        'payment_gateway.razorpay.key_id' => 'rzp_test_key',
        'payment_gateway.razorpay.key_secret' => 'rzp_test_secret',
        'payment_gateway.razorpay.webhook_secret' => WEBHOOK_SECRET,
    ]);
});

function fakeRazorpay(string $id = 'plink_ABC123'): void
{
    Http::fake(['api.razorpay.com/*' => Http::response(['id' => $id, 'short_url' => "https://rzp.io/i/{$id}"], 200)]);
}

function askForLink(?User $as = null)
{
    return test()->actingAs($as ?? test()->rep)->post(route('company.crm.quotations.payment-link', test()->quotation));
}

function paidWebhook(string $linkId = 'plink_ABC123', int $paise = 1180000, string $paymentId = 'pay_XYZ789', ?string $secret = WEBHOOK_SECRET)
{
    $body = json_encode([
        'event' => 'payment_link.paid',
        'payload' => [
            'payment_link' => ['entity' => ['id' => $linkId]],
            'payment' => ['entity' => ['id' => $paymentId, 'amount' => $paise, 'method' => 'upi']],
        ],
    ]);

    return test()->call('POST', route('webhooks.payments.razorpay'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X-Razorpay-Signature' => $secret === null ? '' : hash_hmac('sha256', $body, $secret),
    ], $body);
}

/* ═════════════════════════ raising a link ════════════════════════════ */

it('raises a payment link for what is owed and keeps it as a pending payment', function () {
    fakeRazorpay();

    askForLink()->assertSessionHas('success');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.razorpay.com/v1/payment_links'
        && $request['amount'] === 1180000
        && $request['reference_id'] === $this->quotation->quotation_number
        && $request['accept_partial'] === false
        && $request->hasHeader('Authorization'));

    $payment = Payment::sole();
    expect($payment->status)->toBe('pending')
        ->and((float) $payment->amount)->toBe(11800.0)
        ->and($payment->gateway)->toBe('razorpay')
        ->and($payment->metadata['link_url'])->toBe('https://rzp.io/i/plink_ABC123')
        ->and($payment->recorded_by)->toBe($this->rep->id)
        ->and(CommercialPayment::count())->toBe(0);
});

it('hands back the link that already exists instead of making a second', function () {
    fakeRazorpay();

    askForLink();
    askForLink();

    Http::assertSentCount(1);
    expect(Payment::count())->toBe(1);
});

it('raises the link only for the balance when part has been paid', function () {
    fakeRazorpay();
    Payment::create([
        'lead_id' => $this->quotation->lead_id, 'company_quotation_id' => $this->quotation->id,
        'amount' => 3800, 'currency' => 'INR', 'status' => 'successful', 'gateway' => 'bank_transfer',
    ]);

    askForLink();

    Http::assertSent(fn ($request) => $request['amount'] === 800000);
});

it('refuses when the gateway is not set up, the quotation is not approved or nothing is owed', function () {
    config(['payment_gateway.razorpay.key_secret' => null]);
    askForLink()->assertSessionHasErrors('payment');

    config(['payment_gateway.razorpay.key_secret' => 'rzp_test_secret']);
    $this->quotation->forceFill(['status' => QuotationStatus::Draft])->save();
    askForLink()->assertSessionHasErrors('payment');

    $this->quotation->forceFill(['status' => QuotationStatus::Approved])->save();
    Payment::create([
        'lead_id' => $this->quotation->lead_id, 'company_quotation_id' => $this->quotation->id,
        'amount' => 11800, 'currency' => 'INR', 'status' => 'successful', 'gateway' => 'bank_transfer',
    ]);
    askForLink()->assertSessionHasErrors('payment');

    expect(Payment::where('gateway', 'razorpay')->count())->toBe(0);
});

it('shows the provider refusal and leaves nothing behind', function () {
    Http::fake(['api.razorpay.com/*' => Http::response(['error' => ['description' => 'Amount exceeds the limit']], 400)]);

    askForLink()->assertSessionHasErrors('payment');

    expect(session('errors')->first('payment'))->toContain('Amount exceeds the limit')
        ->and(Payment::count())->toBe(0);
});

it('is refused to someone who may not record payments', function () {
    $outsider = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->seller->id]);

    askForLink($outsider)->assertForbidden();
});

it('tells the quotation page whether online collection is on and whether a link is waiting', function () {
    fakeRazorpay();

    $this->actingAs($this->rep)->get(route('company.crm.quotations.show', $this->quotation))
        ->assertInertia(fn ($page) => $page->where('quotation.online.enabled', true)->where('quotation.online.pendingLink', null));

    askForLink();

    $this->actingAs($this->rep)->get(route('company.crm.quotations.show', $this->quotation))
        ->assertInertia(fn ($page) => $page->where('quotation.online.pendingLink', 'https://rzp.io/i/plink_ABC123'));

    config(['payment_gateway.driver' => null]);
    $this->actingAs($this->rep)->get(route('company.crm.quotations.show', $this->quotation))
        ->assertInertia(fn ($page) => $page->where('quotation.online.enabled', false));
});

/* ═════════════════════════ the callback ══════════════════════════════ */

it('settles the pending payment on a correctly signed callback and raises the invoice', function () {
    fakeRazorpay();
    askForLink();

    paidWebhook()->assertOk()->assertJson(['status' => 'settled']);

    $payment = Payment::sole();
    expect($payment->status)->toBe('successful')
        ->and($payment->transaction_id)->toBe('pay_XYZ789')
        ->and($payment->payment_method)->toBe('upi')
        ->and((float) $payment->amount)->toBe(11800.0);

    $invoice = CommercialInvoice::where('company_quotation_id', $this->quotation->id)->sole();
    expect($invoice->status)->toBe('paid')
        ->and(CommercialPayment::sole()->commercial_invoice_id)->toBe($invoice->id);
});

it('does not book the money twice when the provider repeats the callback', function () {
    fakeRazorpay();
    askForLink();

    paidWebhook()->assertJson(['status' => 'settled']);
    paidWebhook()->assertOk()->assertJson(['status' => 'duplicate']);

    expect(CommercialPayment::count())->toBe(1)
        ->and(CommercialInvoice::count())->toBe(1);
});

it('refuses a callback with a wrong, missing or unconfigured signature and changes nothing', function () {
    fakeRazorpay();
    askForLink();

    paidWebhook(secret: 'wrong-secret')->assertForbidden();
    paidWebhook(secret: null)->assertForbidden();

    config(['payment_gateway.razorpay.webhook_secret' => null]);
    paidWebhook()->assertForbidden();

    expect(Payment::sole()->status)->toBe('pending')
        ->and(CommercialPayment::count())->toBe(0);
});

it('acknowledges a callback for a link it never made, and ignores events it does not act on', function () {
    paidWebhook('plink_UNKNOWN')->assertOk()->assertJson(['status' => 'unknown']);

    $body = json_encode(['event' => 'payment.failed', 'payload' => []]);
    $this->call('POST', route('webhooks.payments.razorpay'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X-Razorpay-Signature' => hash_hmac('sha256', $body, WEBHOOK_SECRET),
    ], $body)->assertOk()->assertJson(['status' => 'ignored']);

    expect(Payment::count())->toBe(0);
});

it('books what was actually paid and keeps what was asked for', function () {
    fakeRazorpay();
    askForLink();

    paidWebhook(paise: 1000000)->assertJson(['status' => 'settled']);

    $payment = Payment::sole();
    expect((float) $payment->amount)->toBe(10000.0)
        ->and((float) $payment->metadata['amount_requested'])->toBe(11800.0)
        ->and(CommercialInvoice::count())->toBe(0);
});

it('does not exist when no gateway is enabled', function () {
    config(['payment_gateway.driver' => null]);

    paidWebhook()->assertNotFound();
});

it('verifies signatures over the exact bytes received', function () {
    $gateway = new RazorpayGateway;
    $body = '{"event":"payment_link.paid"}';

    expect($gateway->verifyWebhook($body, hash_hmac('sha256', $body, WEBHOOK_SECRET)))->toBeTrue()
        ->and($gateway->verifyWebhook($body.' ', hash_hmac('sha256', $body, WEBHOOK_SECRET)))->toBeFalse()
        ->and($gateway->verifyWebhook($body, null))->toBeFalse()
        ->and($gateway->verifyWebhook($body, ''))->toBeFalse();
});
