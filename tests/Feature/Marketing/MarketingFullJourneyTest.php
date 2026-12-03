<?php

use App\Models\Lead;
use App\Models\MarketingAudience;
use App\Models\MarketingCampaign;
use App\Models\MarketingContact;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\MarketingWhatsAppMessage;
use App\Models\MarketingWhatsAppTemplate;
use App\Models\Organization;
use App\Models\User;
use App\Services\Marketing\MarketingAutomationRecipes;
use App\Services\Marketing\MarketingSettingsService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Spatie\Permission\Models\Role;

/**
 * The whole "5 January" journey on fake data, no Meta connection: a clinic
 * list is uploaded, a Segment picks the people, a campaign sends (the Meta
 * provider's own sandbox mode answers instead of Meta), delivery and replies
 * come back as webhooks, and the replies turn into leads, suppressions and a
 * readable Message Log.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->rep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($this->rep);

    $this->account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id, 'provider' => 'meta', 'business_account_id' => '1',
        'phone_number_id' => '5550001111', 'display_phone_number' => '+91 98765 43210',
        'access_token_encrypted' => Crypt::encryptString('test_token'), 'status' => 'connected',
    ]);
    $this->template = MarketingWhatsAppTemplate::create([
        'organization_id' => $this->org->id, 'whatsapp_account_id' => $this->account->id, 'name' => 'oralcares_intro',
        'language' => 'en', 'category' => 'MARKETING', 'status' => 'approved',
        'body' => 'Hello {{1}}, OralCares can run {{2}} in one place. Want a demo?', 'variables' => ['1', '2'],
        'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Interested'], ['type' => 'QUICK_REPLY', 'text' => 'Not interested']],
    ]);
});

function whatsAppEvent(string $key, array $value): void
{
    test()->postJson(route('webhooks.whatsapp.handle'), ['entry' => [['changes' => [['value' => [
        'metadata' => ['phone_number_id' => '5550001111'],
    ] + $value]]]]])->assertOk();
}

it('takes a clinic list from upload to lead without touching Meta', function () {
    // 1. Upload: one row has only a clinic name and number, one is for another state.
    $csv = "clinic name,mobile no,email,city,state,remarks\n"
        ."Patel Dental Clinic,919825000001,patel@x.in,Vadodara,Gujarat,\n"
        ."Shah Physio Care,919825000002,,Ahmedabad,Gujarat,Wants a demo\n"
        ."Rao Smile Hub,919825000003,,Pune,Maharashtra,\n";

    $preview = $this->actingAs($this->rep)->postJson(route('company.marketing.contacts.import.preview'), [
        'file' => UploadedFile::fake()->createWithContent('list.csv', $csv),
    ])->assertOk()->assertJsonPath('valid_rows', 3);

    $this->actingAs($this->rep)->postJson(route('company.marketing.contacts.import.process'), [
        'rows' => $preview->json('rows'), 'batch_name' => 'Jan list', 'consent_confirmed' => true,
    ])->assertOk();

    expect(MarketingContact::count())->toBe(3);

    // 2. A Segment picks Gujarat only.
    $audience = MarketingAudience::create([
        'organization_id' => $this->org->id, 'name' => 'Gujarat', 'rules' => ['state' => 'Gujarat'], 'status' => 'active',
    ]);

    // The campaign form counts only people who can actually be messaged.
    MarketingContact::where('normalized_phone', 'like', '%9825000002')->update(['marketing_status' => 'opted_out']);
    $this->actingAs($this->rep)->get(route('company.marketing.campaigns.create'))
        ->assertInertia(fn ($page) => $page->where('audiences.0.eligible_contacts_count', 1));
    MarketingContact::where('normalized_phone', 'like', '%9825000002')->update(['marketing_status' => 'active']);

    // 3. Campaign is created and sent now.
    $this->actingAs($this->rep)->post(route('company.marketing.campaigns.store'), [
        'name' => 'January push', 'whatsapp_account_id' => $this->account->id, 'audience_id' => $audience->id,
        'template_id' => $this->template->id, 'variable_mapping' => ['1' => 'name', '2' => 'organization'],
        'action' => 'save_draft',
    ])->assertSessionHasNoErrors();

    $campaign = MarketingCampaign::where('name', 'January push')->firstOrFail();
    $this->actingAs($this->rep)->post(route('company.marketing.campaigns.launch', $campaign->id));

    // Only the two Gujarat contacts got a message, with the real text filled in.
    $sent = MarketingWhatsAppMessage::where('direction', 'outbound')->get();
    expect($sent)->toHaveCount(2)
        ->and($sent->pluck('template_name')->unique()->all())->toBe(['oralcares_intro'])
        ->and($sent->pluck('body')->join(' '))->toContain('Hello Patel Dental Clinic, OralCares can run Patel Dental Clinic');

    // The Overview counts each campaign send once, not once as a recipient and again as a message.
    $this->actingAs($this->rep)->get(route('company.marketing.overview'))
        ->assertInertia(fn ($page) => $page->where('operationalMetrics.messages_today.sent', 2));

    $patel = MarketingContact::where('normalized_phone', 'like', '%9825000001')->firstOrFail();
    $shah = MarketingContact::where('normalized_phone', 'like', '%9825000002')->firstOrFail();
    $pune = MarketingContact::where('normalized_phone', 'like', '%9825000003')->firstOrFail();

    expect($patel->fresh()->interest_status)->toBe('contacted')
        ->and($pune->fresh()->interest_status)->toBe('new');

    // 4. Meta reports delivery and read for Patel.
    $patelMessage = $sent->firstWhere('contact_id', $patel->id);
    whatsAppEvent('status', ['statuses' => [['id' => $patelMessage->provider_message_id, 'status' => 'delivered', 'timestamp' => time(), 'recipient_id' => '919825000001']]]);
    whatsAppEvent('status', ['statuses' => [['id' => $patelMessage->provider_message_id, 'status' => 'read', 'timestamp' => time() + 1, 'recipient_id' => '919825000001']]]);
    expect($patelMessage->fresh()->status)->toBe('read');

    $patelRecipient = $campaign->recipients()->where('contact_id', $patel->id)->firstOrFail();
    expect($patelRecipient->status)->toBe('read')
        ->and($patelRecipient->delivered_at)->not->toBeNull()
        ->and($patelRecipient->read_at)->not->toBeNull();

    // 5. Replies: Patel taps Interested, Shah taps Not interested.
    $recipes = app(MarketingAutomationRecipes::class);
    $recipes->install($this->org->id, 'interested_creates_lead', $this->rep->id);
    $recipes->install($this->org->id, 'not_interested_suppresses', $this->rep->id);

    whatsAppEvent('messages', ['messages' => [['from' => '919825000001', 'id' => 'wamid.in1', 'timestamp' => time(), 'type' => 'button', 'button' => ['text' => 'Interested']]]]);
    whatsAppEvent('messages', ['messages' => [['from' => '919825000002', 'id' => 'wamid.in2', 'timestamp' => time(), 'type' => 'button', 'button' => ['text' => 'Not interested']]]]);

    expect($patel->fresh()->interest_status)->toBe('converted')
        ->and(Lead::where('marketing_contact_id', $patel->id)->count())->toBe(1)
        ->and($shah->fresh()->interest_status)->toBe('not_interested')
        ->and($shah->fresh()->marketing_status)->toBe('suppressed')
        ->and(Lead::where('marketing_contact_id', $shah->id)->count())->toBe(0);

    expect($patelRecipient->fresh()->status)->toBe('replied')
        ->and($patelRecipient->fresh()->replied_at)->not->toBeNull();

    // 6. The owner's Message Log shows who got what, plus what they wrote back.
    $owner = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($owner);

    $this->actingAs($owner)->get(route('company.marketing.messages.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Company/Marketing/Messages/Index')->has('messages.data', 4));

    // 7. A second campaign to the same list skips the suppressed contact.
    $second = MarketingCampaign::create([
        'organization_id' => $this->org->id, 'whatsapp_account_id' => $this->account->id, 'audience_id' => $audience->id,
        'template_id' => $this->template->id, 'name' => 'Follow-up', 'status' => 'draft',
        'variable_mapping' => ['1' => 'name', '2' => 'organization'],
    ]);
    $this->actingAs($this->rep)->post(route('company.marketing.campaigns.launch', $second->id));

    expect($second->recipients()->pluck('contact_id')->all())->not->toContain($shah->id);
});

it('turns an Interested tap into a lead when the automation was set up by a head-office login with no organisation', function () {
    $hq = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => null]);
    grantMarketingPermissions($hq);

    $contact = MarketingContact::create([
        'organization_id' => $this->org->id, 'name' => 'Dr. Rahul Patel', 'phone' => '9876543210',
        'normalized_phone' => '9876543210', 'organization' => 'Patel Dental Clinic', 'marketing_status' => 'active',
    ]);

    app(MarketingAutomationRecipes::class)->install($this->org->id, 'interested_creates_lead', $hq->id);

    whatsAppEvent('messages', ['messages' => [['from' => '919876543210', 'id' => 'wamid.hq1', 'timestamp' => time(), 'type' => 'button', 'button' => ['text' => 'Interested']]]]);

    $lead = Lead::where('marketing_contact_id', $contact->id)->firstOrFail();

    // The lead sits in the provider organisation, so CRM lists and Analytics both find it.
    expect($lead->organization_id)->toBe($this->org->id)
        ->and($contact->fresh()->interest_status)->toBe('converted');
});

it('hands an Interested lead to the person chosen in Marketing settings when nobody has the chat', function () {
    $owner = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);

    $this->actingAs($this->rep)->put(route('company.marketing.settings.update'), [
        'lead_owner_user_id' => $owner->id, 'max_daily_messages' => 5000, 'hourly_dispatch_rate' => 500,
        'quiet_hours_enabled' => false, 'quiet_hours_start' => '21:00', 'quiet_hours_end' => '09:00',
        'auto_suppress_on_failures' => true, 'max_consecutive_failures' => 3,
    ])->assertSessionHasNoErrors();

    $contact = MarketingContact::create([
        'organization_id' => $this->org->id, 'name' => 'Dr. Rahul Patel', 'phone' => '9876543210',
        'normalized_phone' => '9876543210', 'organization' => 'Patel Dental Clinic', 'marketing_status' => 'active',
    ]);
    app(MarketingAutomationRecipes::class)->install($this->org->id, 'interested_creates_lead', $this->rep->id);

    whatsAppEvent('messages', ['messages' => [['from' => '919876543210', 'id' => 'wamid.own1', 'timestamp' => time(), 'type' => 'button', 'button' => ['text' => 'Interested']]]]);

    expect(Lead::where('marketing_contact_id', $contact->id)->value('assigned_user_id'))->toBe($owner->id);
});

it('gives a brand-new chat to the person chosen in Marketing settings', function () {
    $owner = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    app(MarketingSettingsService::class)->updateSettings($this->org->id, ['new_chat_owner_user_id' => $owner->id]);

    whatsAppEvent('messages', ['messages' => [['from' => '919000000001', 'id' => 'wamid.new1', 'timestamp' => time(), 'type' => 'text', 'text' => ['body' => 'Hello']]]]);

    expect(MarketingWhatsAppConversation::where('normalized_phone', '9000000001')->value('assigned_user_id'))->toBe($owner->id);
});

it('sends a marketing lead straight to the CEO until someone is chosen to own them', function () {
    Role::findOrCreate('CEO', 'web');
    $ceo = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    $ceo->assignRole('CEO');

    $contact = MarketingContact::create([
        'organization_id' => $this->org->id, 'name' => 'Dr. Rahul Patel', 'phone' => '9876543210',
        'normalized_phone' => '9876543210', 'organization' => 'Patel Dental Clinic', 'marketing_status' => 'active',
    ]);
    app(MarketingAutomationRecipes::class)->install($this->org->id, 'interested_creates_lead', $this->rep->id);

    whatsAppEvent('messages', ['messages' => [['from' => '919876543210', 'id' => 'wamid.ceo1', 'timestamp' => time(), 'type' => 'button', 'button' => ['text' => 'Interested']]]]);

    expect(Lead::where('marketing_contact_id', $contact->id)->value('assigned_user_id'))->toBe($ceo->id);
});

function textFrom(string $phone, string $id, string $body): void
{
    whatsAppEvent('messages', ['messages' => [['from' => $phone, 'id' => $id, 'timestamp' => time(), 'type' => 'text', 'text' => ['body' => $body]]]]);
}

it('sends the away note once when someone writes outside business hours, and not inside them', function () {
    app(MarketingSettingsService::class)->updateSettings($this->org->id, [
        'away_reply_enabled' => true, 'away_reply_message' => 'We are away, back at 10.',
        'business_hours_start' => '10:00', 'business_hours_end' => '19:00', 'business_days' => [1, 2, 3, 4, 5, 6],
    ]);
    $tz = app(MarketingSettingsService::class)->businessTimezone($this->org->id);

    // Sunday 11:00 — closed all day.
    $this->travelTo(now($tz)->next('Sunday')->setTime(11, 0));
    textFrom('919000000010', 'wamid.away1', 'Hello');
    textFrom('919000000010', 'wamid.away2', 'Anyone there?');

    expect(MarketingWhatsAppMessage::where('direction', 'outbound')->where('body', 'We are away, back at 10.')->count())->toBe(1);

    // Monday 11:00 — open, so a new chat gets no away note.
    $this->travelTo(now($tz)->next('Monday')->setTime(11, 0));
    textFrom('919000000011', 'wamid.open1', 'Hello');

    expect(MarketingWhatsAppMessage::where('direction', 'outbound')->count())->toBe(1);
});

it('sends no away note unless the organisation switched it on', function () {
    $tz = app(MarketingSettingsService::class)->businessTimezone($this->org->id);
    $this->travelTo(now($tz)->next('Sunday')->setTime(11, 0));

    textFrom('919000000012', 'wamid.off1', 'Hello');

    expect(MarketingWhatsAppMessage::where('direction', 'outbound')->count())->toBe(0);
});

it('confirms an opt-out when the organisation asks for a confirmation', function () {
    app(MarketingSettingsService::class)->updateSettings($this->org->id, ['opt_out_reply_enabled' => true]);
    $contact = MarketingContact::create([
        'organization_id' => $this->org->id, 'name' => 'Dr. Asha', 'phone' => '9000000013',
        'normalized_phone' => '9000000013', 'marketing_status' => 'active',
    ]);

    textFrom('919000000013', 'wamid.stop1', 'STOP');

    expect($contact->fresh()->marketing_status)->not->toBe('active')
        ->and(MarketingWhatsAppMessage::where('direction', 'outbound')->value('body'))->toContain('unsubscribed');
});

it('reads the organisation\'s own words as interested and not interested', function () {
    app(MarketingSettingsService::class)->updateSettings($this->org->id, [
        'interested_keywords' => 'chalega, rate batao', 'not_interested_keywords' => 'mat bhejo',
    ]);
    $yes = MarketingContact::create(['organization_id' => $this->org->id, 'name' => 'A', 'phone' => '9000000014', 'normalized_phone' => '9000000014', 'marketing_status' => 'active']);
    $no = MarketingContact::create(['organization_id' => $this->org->id, 'name' => 'B', 'phone' => '9000000015', 'normalized_phone' => '9000000015', 'marketing_status' => 'active']);

    textFrom('919000000014', 'wamid.kw1', 'Rate batao');
    textFrom('919000000015', 'wamid.kw2', 'mat bhejo');

    expect($yes->fresh()->interest_status)->toBe('interested')
        ->and($no->fresh()->interest_status)->toBe('not_interested');
});

it('saves business hours, keywords and the opt-out reply from the settings form', function () {
    $this->actingAs($this->rep)->put('/company/marketing/settings', [
        'max_daily_messages' => 100, 'hourly_dispatch_rate' => 50, 'quiet_hours_enabled' => false,
        'quiet_hours_start' => '21:00', 'quiet_hours_end' => '09:00', 'auto_suppress_on_failures' => true,
        'max_consecutive_failures' => 3, 'away_reply_enabled' => true, 'business_hours_start' => '09:30',
        'business_hours_end' => '18:00', 'business_days' => [1, 2, 3], 'interested_keywords' => 'Chalega, chalega, bhejo',
        'opt_out_reply_enabled' => true,
    ])->assertSessionHasNoErrors();

    $settings = app(MarketingSettingsService::class)->getSettings($this->org->id);

    expect($settings->business_days)->toBe([1, 2, 3])
        ->and($settings->interested_keywords)->toBe(['Chalega', 'chalega', 'bhejo'])
        ->and($settings->opt_out_reply_enabled)->toBeTrue();

    $this->actingAs($this->rep)->put('/company/marketing/settings', [
        'max_daily_messages' => 100, 'hourly_dispatch_rate' => 50, 'quiet_hours_enabled' => false,
        'quiet_hours_start' => '21:00', 'quiet_hours_end' => '09:00', 'auto_suppress_on_failures' => true,
        'max_consecutive_failures' => 3, 'business_hours_start' => '9am',
    ])->assertSessionHasErrors('business_hours_start');
});
