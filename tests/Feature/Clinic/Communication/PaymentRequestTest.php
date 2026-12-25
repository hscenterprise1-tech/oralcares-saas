<?php

use App\Jobs\DispatchDuePatientMessages;
use App\Jobs\SendClinicWhatsAppMessage;
use App\Models\ClinicWhatsAppMessage;
use App\Models\ClinicWhatsAppSettings;
use App\Models\ConsentRecord;
use App\Models\Notification;
use App\Models\WhatsAppConnection;
use App\Models\WhatsAppTemplate;
use App\PaymentMethod;
use App\Services\Billing\PaymentRequestLink;
use App\Services\BillingService;
use App\Services\NotificationService;
use App\Services\Patient\PatientBranchActivityRecorder;
use App\Services\PaymentService;
use App\Services\WhatsApp\ClinicWhatsApp;
use App\Shared\Notification\Models\EnterpriseNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\ReceptionFixture;

/**
 * Asking a patient to pay a bill by UPI: the desk sends a WhatsApp message
 * with a signed link; the link opens a page with the amount, the clinic's UPI
 * ID and a QR; "I have paid" only tells the owner to check. No money is taken
 * and no bill is marked paid by the patient.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-26 10:00', 'Asia/Kolkata'));
    Http::preventStrayRequests();
    Queue::fake([SendClinicWhatsAppMessage::class]);
    $this->f = ReceptionFixture::make('pay-request-clinic');
    $connection = WhatsAppConnection::create(['mode' => WhatsAppConnection::SHARED, 'label' => 'OralCares common', 'display_phone_number' => '919000000001',
        'phone_number_id' => 'PN-SHARED', 'business_account_id' => 'WABA-1', 'access_token' => 'EAA-shared', 'status' => 'active']);
    WhatsAppTemplate::firstOrCreate(['whatsapp_connection_id' => $connection->id, 'automation_key' => 'payment_request'],
        ['name' => 'oc_payment_request', 'body' => ClinicWhatsApp::catalog()['payment_request']['body'], 'status' => 'approved']);
    ClinicWhatsAppSettings::query()->withoutGlobalScopes()->updateOrCreate(['clinic_id' => $this->f->clinic->id],
        ['enabled' => true, 'mode' => 'common', 'automations' => ['payment_request' => true], 'require_opt_in' => true]);
    $this->patient = $this->f->patient('Asha', 'Rao');
    app(PatientBranchActivityRecorder::class)->record($this->f->clinic->id, $this->patient->id, $this->f->branch->id, now(), 'registration');
    ConsentRecord::query()->withoutGlobalScopes()->create(['clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'consent_type' => 'communication',
        'status' => ConsentRecord::GRANTED, 'capture_method' => 'verbal', 'captured_at' => now(), 'signed_at' => now()]);
    $this->setUpi = fn (?string $id) => $this->f->clinic->update(['billing_config' => [...(array) $this->f->clinic->billing_config, 'upi_id' => $id]]);
    $this->bill = fn (int $amount = 1000) => app(BillingService::class)->createBill($this->f->clinic, $this->patient, $this->f->branch, [['description' => 'Filling', 'quantity' => 1, 'unit_price' => $amount]]);
    $this->send = fn (int $billId) => $this->actingAs($this->f->owner)->withSession($this->f->session)
        ->post(route('clinic.patients.messages.share', $this->patient), ['kind' => 'payment_request', 'id' => $billId]);
    Notification::query()->delete();
});

test('a bill with money due goes to the patient as a payment request carrying a signed link to that bill', function () {
    ($this->setUpi)('asharao@okaxis');
    $bill = ($this->bill)(1000);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, 400);

    Notification::query()->delete();

    ($this->send)($bill->id)->assertSessionHasNoErrors();
    expect(Notification::query()->sole())->channel->toBe('whatsapp');

    (new DispatchDuePatientMessages)->handle(app(NotificationService::class));
    $text = ClinicWhatsAppMessage::query()->withoutGlobalScopes()->sole()->preview;
    expect($text)->toContain('₹600')->toContain("/pay/{$bill->id}?")->toContain('signature=');
});

test('nothing is offered without a UPI ID, for a bill already paid, or for a cancelled one', function () {
    $bill = ($this->bill)(500);
    ($this->send)($bill->id)->assertSessionHasErrors(['share' => 'That cannot be sent to this patient.']);

    ($this->setUpi)('asharao@okaxis');
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, 500);
    ($this->send)($bill->id)->assertSessionHasErrors(['share' => 'That cannot be sent to this patient.']);
    expect(Notification::query()->where('event_key', 'like', 'manual:%')->count())->toBe(0);
});

test('the link opens a page with the amount still due and the clinic\'s UPI ID, and only through its signature', function () {
    ($this->setUpi)('asharao@okaxis');
    $bill = ($this->bill)(1000);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, 250);

    $this->get(route('public.pay', $bill->id))->assertForbidden();
    $this->get(PaymentRequestLink::for($bill->fresh()))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Public/Pay')
        ->where('bill.owed', 750)
        ->where('upi_id', 'asharao@okaxis')
        ->where('upi_link', fn ($link) => str_starts_with($link, 'upi://pay?pa=asharao@okaxis') && str_contains($link, 'am=750.00'))
        ->missing('patient'));

    $this->travel(8)->days();
    $this->get(PaymentRequestLink::for($bill->fresh()))->assertOk();
    $this->get(route('public.pay', $bill->id).'?expires=1&signature=x')->assertForbidden();
});

test('a paid bill shows that nothing is due, and a cancelled bill is not found', function () {
    ($this->setUpi)('asharao@okaxis');
    $paid = ($this->bill)(300);
    app(PaymentService::class)->recordPayment($paid->fresh(), PaymentMethod::Cash, 300);
    $this->get(PaymentRequestLink::for($paid->fresh()))->assertOk()->assertInertia(fn ($page) => $page->where('bill.owed', 0)->where('upi_link', null));

    $cancelled = ($this->bill)(300);
    $cancelled->forceFill(['status' => 'cancelled'])->save();
    $this->get(PaymentRequestLink::for($cancelled->fresh()))->assertNotFound();
});

test('"I have paid" tells the owner once a day and never marks the bill paid', function () {
    ($this->setUpi)('asharao@okaxis');
    $bill = ($this->bill)(1000);
    $confirm = PaymentRequestLink::confirmation($bill->fresh());

    $this->post(route('public.pay.paid', $bill->id))->assertForbidden();
    $this->post($confirm)->assertRedirect();
    $this->post($confirm)->assertRedirect();

    $notices = EnterpriseNotification::query()->where('notifiable_id', $this->f->owner->id)->get();
    expect($notices)->toHaveCount(1)
        ->and($notices->first()->data['title'] ?? $notices->first()->title ?? '')->toContain('Asha')
        ->and($bill->fresh()->outstanding_balance)->toEqual(1000.0);
});

test('an open bill offers "ask to pay" only when the clinic has a UPI ID, and not once it is paid', function () {
    $bill = ($this->bill)(800);
    $detail = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session)->getJson(route('clinic.billing.bills.show', $bill->id))->assertOk()->json('actions.ask_to_pay_url');

    expect($detail())->toBeNull();

    ($this->setUpi)('asharao@okaxis');
    expect($detail())->toBe(route('clinic.patients.messages.share', $this->patient->id));

    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, 800);
    expect($detail())->toBeNull();
});

/*
 * Phase 1 verification V1 (2026-12-15), as decided by the owner: a bill keeps the
 * UPI ID it was made with. Changing the clinic's UPI ID does not redirect an old
 * unpaid link or a reprinted bill; a new bill uses the new ID.
 */
test('V1: a link sent earlier keeps paying the UPI ID its bill was made with, and a new bill uses the new one', function () {
    ($this->setUpi)('old@okaxis');
    $bill = ($this->bill)(1000);
    $link = PaymentRequestLink::for($bill->fresh());

    $this->get($link)->assertOk()->assertInertia(fn ($page) => $page->where('upi_id', 'old@okaxis'));

    ($this->setUpi)('new@okaxis');

    $this->get($link)->assertOk()->assertInertia(fn ($page) => $page
        ->where('upi_id', 'old@okaxis')
        ->where('upi_link', fn ($pay) => str_starts_with($pay, 'upi://pay?pa=old@okaxis')));

    $newer = ($this->bill)(500);
    $this->get(PaymentRequestLink::for($newer->fresh()))->assertInertia(fn ($page) => $page->where('upi_id', 'new@okaxis'));
});

test('V1: a reprinted bill keeps its original QR destination, and a paid bill carries none', function () {
    ($this->setUpi)('old@okaxis');
    $bill = ($this->bill)(1000);
    $print = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session)->get(route('clinic.billing.bills.print', $bill->id));

    ($this->setUpi)('new@okaxis');
    $html = $print()->assertOk()->getContent();
    expect($html)->toContain('old@okaxis')->not->toContain('new@okaxis');

    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, 1000);
    expect($print()->assertOk()->getContent())->not->toContain('old@okaxis');
});

/*
 * Phase 1 verification V2 (2026-12-15): the system sends a message only through
 * a template row whose status is "approved". Provider approval itself happens
 * outside this code, so a template that is not approved (a new version with an
 * added variable, until approved) sends nothing.
 */
test('V2: a payment request is not sent while its template is not approved', function () {
    ($this->setUpi)('asharao@okaxis');
    $bill = ($this->bill)(1000);
    WhatsAppTemplate::query()->where('automation_key', 'payment_request')->update(['status' => 'pending']);
    Notification::query()->delete();

    ($this->send)($bill->id);

    Queue::assertNotPushed(SendClinicWhatsAppMessage::class);
    expect(Notification::query()->where('channel', 'whatsapp')->count())->toBe(0);
});
