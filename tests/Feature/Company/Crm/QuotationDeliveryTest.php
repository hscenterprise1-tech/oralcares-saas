<?php

use App\Mail\QuotationShared;
use App\Models\CompanyEmployee;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppMessage;
use App\Models\MarketingWhatsAppTemplate;
use App\Models\Organization;
use App\Models\User;
use App\QuotationStatus;
use App\Services\LeadWorkspaceService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seller = Organization::factory()->provider()->create(['state' => 'Maharashtra']);

    $this->rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->seller->id,
        'email' => 'rep@oralcares.test',
    ]), ['view-crm', 'view-quotations', 'view-leads', 'edit own leads', 'manage-quotations']);

    CompanyEmployee::create([
        'organization_id' => $this->seller->id,
        'user_id' => $this->rep->id,
        'employee_code' => 'EMP-DLV01',
        'employment_status' => 'active',
    ]);

    $this->lead = Lead::factory()->create([
        'organization_id' => $this->seller->id,
        'assigned_user_id' => $this->rep->id,
        'state' => 'Maharashtra',
        'company_name' => 'Apex Dental',
        'contact_name' => 'Dr. Sharma',
        'phone' => '+919876543210',
        'email' => 'owner@apex.test',
    ]);

    $this->quotation = app(LeadWorkspaceService::class)->createQuotation($this->lead, [], [
        ['title' => 'Plan', 'quantity' => 1, 'unit_price' => 10000, 'discount' => 0],
    ], $this->rep);

    Mail::fake();
});

/** A sandbox WhatsApp number with the `quotation_shared` template approved on it. */
function approveQuotationTemplate(): void
{
    $account = MarketingWhatsAppAccount::create([
        'organization_id' => test()->seller->id,
        'provider' => 'meta',
        'business_account_id' => '1029384756',
        'phone_number_id' => '9876543210123',
        'display_phone_number' => '+91 9876543210',
        'access_token_encrypted' => Crypt::encryptString('test_token_sandbox'),
        'webhook_verify_token_encrypted' => Crypt::encryptString('verify'),
        'status' => 'connected',
    ]);

    MarketingWhatsAppTemplate::create([
        'organization_id' => test()->seller->id,
        'whatsapp_account_id' => $account->id,
        'name' => 'quotation_shared',
        'language' => 'en',
        'category' => 'UTILITY',
        'status' => 'approved',
        'body' => 'Hello {{1}}, your quotation {{2}} is ready: {{3}} .',
        'variables' => ['1', '2', '3'],
    ]);
}

function sendQuotationAs(User $user, CompanyQuotation $quotation)
{
    return test()->actingAs($user)->post(route('company.crm.quotations.send', $quotation));
}

/* ═════════════════════════ sending ═══════════════════════════════════ */

it('sends the client the quotation by WhatsApp and email and records both', function () {
    approveQuotationTemplate();

    sendQuotationAs($this->rep, $this->quotation)->assertSessionHas('success');

    $quotation = $this->quotation->fresh();

    expect($quotation->status)->toBe(QuotationStatus::Sent)
        ->and($quotation->delivery['whatsapp']['status'])->toBe('sent')
        ->and($quotation->delivery['email']['status'])->toBe('sent')
        ->and(MarketingWhatsAppMessage::count())->toBe(1);

    Mail::assertSent(QuotationShared::class, fn (QuotationShared $mail) => $mail->hasTo('owner@apex.test')
        && $mail->clientName === 'Dr. Sharma'
        && $mail->quotationNumber === $this->quotation->quotation_number
        && str_contains($mail->url, 'signature='));

    expect($this->lead->activities()->where('description', 'like', 'Quotation sent.%')->count())->toBe(1);
});

it('says plainly when the WhatsApp template is missing instead of pretending', function () {
    sendQuotationAs($this->rep, $this->quotation)->assertSessionHas('success');

    $delivery = $this->quotation->fresh()->delivery;

    expect($delivery['whatsapp']['status'])->toBe('failed')
        ->and($delivery['whatsapp']['detail'])->toContain('quotation_shared')
        ->and($delivery['email']['status'])->toBe('sent');
});

it('skips a channel the client has no number or address for, and still sends the other', function () {
    approveQuotationTemplate();
    $this->lead->update(['phone' => null]);

    sendQuotationAs($this->rep, $this->quotation);

    $delivery = $this->quotation->fresh()->delivery;
    expect($delivery['whatsapp'])->toBe(['status' => 'skipped', 'detail' => 'no phone number on file'])
        ->and($delivery['email']['status'])->toBe('sent');

    $second = app(LeadWorkspaceService::class)->createQuotation(
        Lead::factory()->create(['organization_id' => $this->seller->id, 'assigned_user_id' => $this->rep->id, 'phone' => '+919000000000', 'email' => null]),
        [], [['title' => 'Plan', 'quantity' => 1, 'unit_price' => 100, 'discount' => 0]], $this->rep,
    );

    sendQuotationAs($this->rep, $second);

    expect($second->fresh()->delivery['email'])->toBe(['status' => 'skipped', 'detail' => 'no email address on file'])
        ->and($second->fresh()->delivery['whatsapp']['status'])->toBe('sent');
});

it('keeps the quotation sent when the mail server is down, and records the failure', function () {
    approveQuotationTemplate();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));

    sendQuotationAs($this->rep, $this->quotation)->assertSessionHas('success');

    $quotation = $this->quotation->fresh();
    expect($quotation->status)->toBe(QuotationStatus::Sent)
        ->and($quotation->delivery['email'])->toBe(['status' => 'failed', 'detail' => 'the email could not be sent'])
        ->and($quotation->delivery['whatsapp']['status'])->toBe('sent');
});

/* ═════════════════════════ sending again ═════════════════════════════ */

it('sends again on request while the quotation is with the client, and not otherwise', function () {
    approveQuotationTemplate();

    $this->actingAs($this->rep)->post(route('company.crm.quotations.resend', $this->quotation))->assertSessionHasErrors('quotation');
    Mail::assertNothingSent();

    sendQuotationAs($this->rep, $this->quotation);
    $this->actingAs($this->rep)->post(route('company.crm.quotations.resend', $this->quotation))->assertSessionHas('success');

    Mail::assertSent(QuotationShared::class, 2);
    expect(MarketingWhatsAppMessage::count())->toBe(2);

    $this->quotation->forceFill(['status' => QuotationStatus::Approved])->save();
    $this->actingAs($this->rep)->post(route('company.crm.quotations.resend', $this->quotation))->assertSessionHasErrors('quotation');
    Mail::assertSent(QuotationShared::class, 2);
});

/* ═════════════════════════ the client's link ═════════════════════════ */

function clientLink(CompanyQuotation $quotation, ?DateTimeInterface $expires = null): string
{
    return URL::temporarySignedRoute('quotations.shared', $expires ?? now()->addDays(30), ['quotation' => $quotation->id]);
}

it('opens the quotation as a pdf for the client with no login, and tells the rep once', function () {
    sendQuotationAs($this->rep, $this->quotation);
    $link = clientLink($this->quotation);

    auth()->logout();
    $this->get($link)->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get($link)->assertOk();

    expect($this->quotation->fresh()->client_opened_at)->not->toBeNull()
        ->and($this->lead->activities()->where('description', 'like', 'The client opened%')->count())->toBe(1);
});

it('refuses a link that was edited, expired or has no signature', function () {
    sendQuotationAs($this->rep, $this->quotation);

    $this->get(route('quotations.shared', $this->quotation))->assertForbidden();
    $this->get(clientLink($this->quotation, now()->subMinute()))->assertForbidden();

    $other = app(LeadWorkspaceService::class)->createQuotation($this->lead, [], [['title' => 'Other', 'quantity' => 1, 'unit_price' => 1, 'discount' => 0]], $this->rep);
    $swapped = str_replace("q/{$this->quotation->id}?", "q/{$other->id}?", clientLink($this->quotation));

    $this->get($swapped)->assertForbidden();
    expect($this->quotation->fresh()->client_opened_at)->toBeNull();
});

it('does not show a draft, rejected or expired quotation even to a valid link', function () {
    foreach ([QuotationStatus::Draft, QuotationStatus::Rejected, QuotationStatus::Expired] as $status) {
        $this->quotation->forceFill(['status' => $status])->save();

        $this->get(clientLink($this->quotation))->assertNotFound();
    }

    expect($this->quotation->fresh()->client_opened_at)->toBeNull();
});

it('shows the rep how it was delivered and whether the client has looked', function () {
    approveQuotationTemplate();
    sendQuotationAs($this->rep, $this->quotation);

    $this->actingAs($this->rep)
        ->get(route('company.crm.quotations.show', $this->quotation))
        ->assertInertia(fn ($page) => $page
            ->where('delivery.whatsapp.status', 'sent')
            ->where('delivery.email.status', 'sent')
            ->where('clientOpenedAt', null));
});

it('raises a quotation for someone who is not on the people list without adding them to it', function () {
    $newcomer = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->seller->id,
    ]), ['view-crm', 'manage-quotations']);

    $quotation = app(LeadWorkspaceService::class)->createQuotation($this->lead, [], [['title' => 'Plan', 'quantity' => 1, 'unit_price' => 100, 'discount' => 0]], $newcomer);

    expect($quotation->prepared_by_id)->toBeNull()
        ->and(CompanyEmployee::where('user_id', $newcomer->id)->exists())->toBeFalse();
});

it('gives the quotation to the deal owner, not to whoever typed it', function () {
    [$owner, $preparer] = User::factory()->count(2)->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->seller->id,
    ]);
    $ownerEmployee = CompanyEmployee::factory()->create(['user_id' => $owner->id]);
    $preparerEmployee = CompanyEmployee::factory()->create(['user_id' => $preparer->id]);
    $this->lead->update(['assigned_user_id' => $owner->id]);

    $quotation = app(LeadWorkspaceService::class)->createQuotation($this->lead, [], [['title' => 'Plan', 'quantity' => 1, 'unit_price' => 100, 'discount' => 0]], $preparer);

    expect($quotation->assigned_id)->toBe($ownerEmployee->id)
        ->and($quotation->prepared_by_id)->toBe($preparerEmployee->id);
});
