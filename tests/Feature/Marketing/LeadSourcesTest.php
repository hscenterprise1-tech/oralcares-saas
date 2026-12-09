<?php

use App\Models\Lead;
use App\Models\MarketingContact;
use App\Models\MarketingLeadSource;
use App\Models\MarketingSettings;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\Organization;
use App\Models\User;
use App\Services\Marketing\LeadSourceTracker;
use App\Services\Marketing\WhatsAppLeadService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->user = User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->org->id,
    ]);
    grantMarketingPermissions($this->user);

    $this->account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id,
        'provider' => 'meta',
        'phone_number_id' => '4440001',
        'display_phone_number' => '+91 98765 43210',
        'status' => 'connected',
    ]);
});

function conversationFor(string $phone = '919811100001'): MarketingWhatsAppConversation
{
    return MarketingWhatsAppConversation::create([
        'organization_id' => test()->org->id,
        'whatsapp_account_id' => test()->account->id,
        'phone' => $phone,
        'normalized_phone' => $phone,
    ]);
}

/** A source of this organisation's whose link sends the given sentence. */
function sourceSaying(string $message, array $overrides = []): MarketingLeadSource
{
    return MarketingLeadSource::factory()->create(array_merge(
        ['organization_id' => test()->org->id, 'prefilled_message' => $message],
        $overrides,
    ));
}

it('tags a chat with the source whose sentence it opens with, however it is punctuated', function (string $sent) {
    $source = sourceSaying('Hi, I saw OralCares at the dental expo.');
    sourceSaying('Hi, I read your doctor brochure.');
    $conversation = conversationFor();

    app(LeadSourceTracker::class)->attribute($conversation, $sent);

    expect($conversation->fresh()->lead_source_id)->toBe($source->id);
})->with([
    'as sent' => 'Hi, I saw OralCares at the dental expo.',
    'no punctuation, other capitals' => 'hi i saw oralcares at the DENTAL expo',
    'with words added after' => "Hi, I saw OralCares at the dental expo. 👋 I'm Dr. Rao from Surat.",
]);

it('reads a sentence written in Devanagari', function () {
    $source = sourceSaying('नमस्ते, मैंने आपका ब्रोशर देखा।');
    $conversation = conversationFor();

    app(LeadSourceTracker::class)->attribute($conversation, 'नमस्ते मैंने आपका ब्रोशर देखा');

    expect($conversation->fresh()->lead_source_id)->toBe($source->id);
});

it('leaves a chat untagged when the sentence was changed, cut short or only resembled', function (string $sent) {
    sourceSaying('Hi, I saw your brochure');
    $conversation = conversationFor();

    app(LeadSourceTracker::class)->attribute($conversation, $sent);

    expect($conversation->fresh()->lead_source_id)->toBeNull();
})->with([
    'rewritten' => 'Hello, someone gave me your leaflet',
    'cut short' => 'Hi, I saw',
    'part of a longer word' => 'Hi, I saw your brochures',
]);

it('means the longer sentence when one source\'s sits inside another\'s', function () {
    sourceSaying('I saw you at the expo');
    $surat = sourceSaying('I saw you at the expo in Surat');
    $conversation = conversationFor();

    app(LeadSourceTracker::class)->attribute($conversation, 'Hi, I saw you at the expo in Surat');

    expect($conversation->fresh()->lead_source_id)->toBe($surat->id);
});

it('never rewrites how a chat began when a later message matches another source', function () {
    $first = sourceSaying('I saw your doctor brochure');
    sourceSaying('I found you on Instagram');
    $conversation = conversationFor();

    $tracker = app(LeadSourceTracker::class);
    $tracker->attribute($conversation, 'I saw your doctor brochure');
    $tracker->attribute($conversation->fresh(), 'Also, I found you on Instagram');

    expect($conversation->fresh()->lead_source_id)->toBe($first->id);
});

it('ignores an inactive source and another organisation\'s sentence', function () {
    sourceSaying('I saw the old banner', ['is_active' => false]);
    sourceSaying('I saw their stall today', ['organization_id' => Organization::factory()->create()->id]);
    $conversation = conversationFor();

    app(LeadSourceTracker::class)->attribute($conversation, 'I saw the old banner. I saw their stall today.');

    expect($conversation->fresh()->lead_source_id)->toBeNull();
});

it('keeps what Meta says about a click-to-WhatsApp ad, and nothing else', function () {
    $conversation = conversationFor();

    app(LeadSourceTracker::class)->attribute($conversation, 'Hi', [
        'source_type' => 'ad',
        'source_id' => '120200',
        'headline' => 'Free dental checkup',
        'ctwa_clid' => 'click-abc',
        'injected' => '<script>x</script>',
    ]);

    expect($conversation->fresh()->referral)->toBe([
        'source_type' => 'ad',
        'source_id' => '120200',
        'headline' => 'Free dental checkup',
        'ctwa_clid' => 'click-abc',
    ]);
});

it('attributes an inbound webhook message to its source', function () {
    $source = sourceSaying('Hi, I saw your expo poster');

    $this->postJson(route('webhooks.whatsapp.handle'), [
        'entry' => [[
            'changes' => [[
                'value' => [
                    'metadata' => ['phone_number_id' => '4440001'],
                    'messages' => [[
                        'from' => '919822200002',
                        'id' => 'wamid.Src1',
                        'timestamp' => time(),
                        'type' => 'text',
                        'text' => ['body' => 'Hi, I saw your expo poster. Can I book a demo?'],
                    ]],
                ],
            ]],
        ]],
    ])->assertOk();

    expect(MarketingWhatsAppConversation::where('normalized_phone', 'like', '%9822200002')->first()->lead_source_id)->toBe($source->id);
});

it('still takes in a message on a number tied to no organisation', function () {
    $this->account->forceFill(['organization_id' => null])->save();

    $this->postJson(route('webhooks.whatsapp.handle'), [
        'entry' => [[
            'changes' => [[
                'value' => [
                    'metadata' => ['phone_number_id' => '4440001'],
                    'messages' => [[
                        'from' => '919822200004',
                        'id' => 'wamid.NoOrg',
                        'timestamp' => time(),
                        'type' => 'text',
                        'text' => ['body' => 'Hello there'],
                    ]],
                ],
            ]],
        ]],
    ])->assertOk()->assertJson(['processed' => 1]);
});

it('stores the ad referral from an inbound webhook message', function () {
    $this->postJson(route('webhooks.whatsapp.handle'), [
        'entry' => [[
            'changes' => [[
                'value' => [
                    'metadata' => ['phone_number_id' => '4440001'],
                    'messages' => [[
                        'from' => '919822200003',
                        'id' => 'wamid.Ad1',
                        'timestamp' => time(),
                        'type' => 'text',
                        'text' => ['body' => 'Hello'],
                        'referral' => ['source_type' => 'ad', 'source_id' => '777', 'headline' => 'Whitening offer'],
                    ]],
                ],
            ]],
        ]],
    ])->assertOk();

    expect(MarketingWhatsAppConversation::where('normalized_phone', 'like', '%9822200003')->first()->referral['headline'])->toBe('Whitening offer');
});

it('gives a lead made from a tagged chat that source', function () {
    $source = MarketingLeadSource::factory()->create(['organization_id' => $this->org->id, 'channel' => 'poster']);
    $conversation = conversationFor('919833300001');
    $conversation->forceFill(['lead_source_id' => $source->id])->save();

    $lead = app(WhatsAppLeadService::class)->createLeadFromConversation($conversation->fresh(), ['assigned_user_id' => $this->user->id], $this->user);

    expect($lead->source)->toBe('poster')->and($lead->marketing_lead_source_id)->toBe($source->id);
});

it('marks a lead from a Meta ad as a WhatsApp ad lead and notes the headline', function () {
    $conversation = conversationFor('919833300002');
    $conversation->forceFill(['referral' => ['source_type' => 'ad', 'headline' => 'Free checkup']])->save();

    $lead = app(WhatsAppLeadService::class)->createLeadFromConversation($conversation->fresh(), ['assigned_user_id' => $this->user->id], $this->user);

    expect($lead->source)->toBe('whatsapp_ad')->and($lead->followup_notes)->toContain('Free checkup');
});

it('adds a source whose link sends exactly its sentence, with no code', function () {
    $this->actingAs($this->user)
        ->post(route('company.marketing.lead-sources.store'), ['name' => 'Instagram bio', 'channel' => 'instagram', 'prefilled_message' => 'Hi, I saw your page'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->user)
        ->get(route('company.marketing.lead-sources.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sources.0.link', 'https://wa.me/919876543210?text='.rawurlencode('Hi, I saw your page')));
});

it('refuses a message that could not say which source a chat came from', function (?string $message) {
    sourceSaying('Hi, I saw your doctor brochure', ['name' => 'Brochure']);

    $this->actingAs($this->user)
        ->post(route('company.marketing.lead-sources.store'), ['name' => 'Stall', 'channel' => 'poster', 'prefilled_message' => $message])
        ->assertSessionHasErrors('prefilled_message');

    expect(MarketingLeadSource::count())->toBe(1);
})->with([
    'blank' => '',
    'a greeting anyone might type' => 'Hi there!',
    'another source\'s sentence, repunctuated' => 'hi i saw your doctor brochure',
]);

it('lets a source be saved again with its own sentence, and another organisation use it too', function () {
    $source = sourceSaying('Hi, I saw your doctor brochure');
    sourceSaying('Hi, I met your team yesterday', ['organization_id' => Organization::factory()->create()->id]);

    $this->actingAs($this->user)
        ->put(route('company.marketing.lead-sources.update', $source->id), ['name' => 'Brochure', 'channel' => 'poster', 'prefilled_message' => 'Hi, I saw your doctor brochure'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->user)
        ->put(route('company.marketing.lead-sources.update', $source->id), ['name' => 'Brochure', 'channel' => 'poster', 'prefilled_message' => 'Hi, I met your team yesterday'])
        ->assertSessionHasNoErrors();

    expect($source->fresh()->message_key)->toBe('hi i met your team yesterday');
});

it('needs the settings permission to change sources, and refuses another organisation\'s number', function () {
    $rep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($rep, ['view-marketing']);

    $this->actingAs($rep)->post(route('company.marketing.lead-sources.store'), ['name' => 'X', 'channel' => 'other'])->assertForbidden();

    $otherOrg = Organization::factory()->create();
    $foreign = MarketingWhatsAppAccount::create(['organization_id' => $otherOrg->id, 'provider' => 'meta', 'phone_number_id' => '9990', 'status' => 'connected']);

    $this->actingAs($this->user)
        ->post(route('company.marketing.lead-sources.store'), ['name' => 'X', 'channel' => 'other', 'whatsapp_account_id' => $foreign->id])
        ->assertSessionHasErrors('whatsapp_account_id');
});

it('counts the chats and leads a source has brought', function () {
    $source = MarketingLeadSource::factory()->create(['organization_id' => $this->org->id]);
    conversationFor('919844400001')->forceFill(['lead_source_id' => $source->id])->save();
    conversationFor('919844400002')->forceFill(['lead_source_id' => $source->id])->save();
    Lead::factory()->create(['organization_id' => $this->org->id, 'marketing_lead_source_id' => $source->id, 'status' => 'won', 'assigned_user_id' => null]);

    $this->actingAs($this->user)
        ->get(route('company.marketing.lead-sources.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sources.0.conversations', 2)
            ->where('sources.0.leads', 1)
            ->where('sources.0.won', 1));
});

it('takes a lead posted to the capture address and puts the person in the contact list', function () {
    MarketingSettings::create(['organization_id' => $this->org->id, 'lead_capture_token' => 'tok-abc']);

    $this->postJson(route('webhooks.lead-capture', 'tok-abc'), [
        'name' => 'Dr. Priya Nair',
        'company' => 'Smile Studio',
        'phone' => '+91 98111 22233',
        'email' => 'priya@smile.test',
        'city' => 'Pune',
        'message' => 'Interested in the demo',
        'source' => 'facebook',
    ])->assertCreated()->assertJson(['status' => 'received']);

    $lead = Lead::where('company_name', 'Smile Studio')->firstOrFail();
    $contact = MarketingContact::where('organization_id', $this->org->id)->firstOrFail();

    expect($lead->source)->toBe('facebook')
        ->and($lead->organization_id)->toBe($this->org->id)
        ->and($lead->marketing_contact_id)->toBe($contact->id)
        ->and($contact->consent_source)->toBe('Lead capture form');
});

it('treats an unknown source as a website enquiry and refuses a post with no way to reach the person', function () {
    MarketingSettings::create(['organization_id' => $this->org->id, 'lead_capture_token' => 'tok-abc']);

    $this->postJson(route('webhooks.lead-capture', 'tok-abc'), ['name' => 'Someone', 'phone' => '9811122244', 'source' => 'made_up'])->assertCreated();
    expect(Lead::where('contact_name', 'Someone')->firstOrFail()->source)->toBe('website');

    $this->postJson(route('webhooks.lead-capture', 'tok-abc'), ['name' => 'Nobody'])->assertStatus(422);
});

it('answers an unknown capture token with a plain 404', function () {
    $this->postJson(route('webhooks.lead-capture', 'not-a-token'), ['name' => 'x', 'phone' => '9811122255'])->assertNotFound();
});

it('shuts the old capture address when a new one is minted', function () {
    MarketingSettings::create(['organization_id' => $this->org->id, 'lead_capture_token' => 'old-token']);

    $this->postJson(route('webhooks.lead-capture', 'old-token'), ['name' => 'Before', 'phone' => '9811122200'])->assertCreated();

    $this->actingAs($this->user)->post(route('company.marketing.lead-sources.capture-token'))->assertSessionHas('success');

    $new = MarketingSettings::where('organization_id', $this->org->id)->value('lead_capture_token');

    expect($new)->not->toBe('old-token')->and(strlen($new))->toBe(40);

    $this->postJson(route('webhooks.lead-capture', 'old-token'), ['name' => 'x', 'phone' => '9811122266'])->assertNotFound();
});

it('keeps the address a form or ad posts to the capture address', function () {
    MarketingSettings::create(['organization_id' => $this->org->id, 'lead_capture_token' => 'tok-addr']);

    $this->postJson(route('webhooks.lead-capture', 'tok-addr'), [
        'name' => 'Dr. Mehta',
        'company' => 'Mehta Dental',
        'phone' => '9811122277',
        'address' => '4 MG Road',
        'city' => 'Pune',
        'state' => 'Maharashtra',
        'postal_code' => '411001',
    ])->assertCreated();

    $lead = Lead::where('company_name', 'Mehta Dental')->firstOrFail();

    expect($lead->address)->toBe('4 MG Road')
        ->and($lead->state)->toBe('Maharashtra')
        ->and($lead->has_complete_address)->toBeTrue();
});

it('takes an IndiaMART push in its own format, once however often it is retried', function () {
    MarketingSettings::create(['organization_id' => $this->org->id, 'lead_capture_token' => 'tok-abc']);

    $push = ['CODE' => 200, 'STATUS' => 'SUCCESS', 'RESPONSE' => [
        'UNIQUE_QUERY_ID' => 'IM-1001',
        'SENDER_NAME' => 'Dr. Rao',
        'SENDER_COMPANY' => 'Rao Dental Care',
        'SENDER_MOBILE' => '+91-9811133344',
        'SENDER_EMAIL' => 'rao@dental.test',
        'SENDER_CITY' => 'Hyderabad',
        'QUERY_PRODUCT_NAME' => 'Clinic software',
        'QUERY_MESSAGE' => 'Need pricing',
    ]];

    $this->postJson(route('webhooks.lead-capture.channel', ['token' => 'tok-abc', 'channel' => 'indiamart']), $push)->assertCreated();
    $this->postJson(route('webhooks.lead-capture.channel', ['token' => 'tok-abc', 'channel' => 'indiamart']), $push)->assertOk()->assertJson(['duplicate' => true]);

    $lead = Lead::where('company_name', 'Rao Dental Care')->firstOrFail();

    expect(Lead::where('company_name', 'Rao Dental Care')->count())->toBe(1)
        ->and($lead->source)->toBe('indiamart')
        ->and($lead->contact_name)->toBe('Dr. Rao')
        ->and($lead->followup_notes)->toContain('Clinic software');
});

it('takes a JustDial lead, a Meta lead-ad form and a forwarded enquiry email', function () {
    MarketingSettings::create(['organization_id' => $this->org->id, 'lead_capture_token' => 'tok-abc']);
    $post = fn (string $channel, array $body) => $this->postJson(route('webhooks.lead-capture.channel', ['token' => 'tok-abc', 'channel' => $channel]), $body);

    $post('justdial', ['leadid' => 'JD-9', 'prefix' => 'Dr.', 'name' => 'Mehta', 'mobile' => '9811144455', 'category' => 'Dental software', 'city' => 'Surat'])->assertCreated();
    $post('meta', ['field_data' => [
        ['name' => 'full_name', 'values' => ['Anita Shah']],
        ['name' => 'phone_number', 'values' => ['+919811166677']],
        ['name' => 'email', 'values' => ['anita@shah.test']],
    ], 'leadgen_id' => 'FB-5'])->assertCreated();
    $post('email', ['from' => 'Kiran Joshi <kiran@joshi.test>', 'subject' => 'Demo please', 'text' => 'Call me on 98111 88899 about your software.'])->assertCreated();

    expect(Lead::where('contact_name', 'Dr. Mehta')->value('source'))->toBe('justdial')
        ->and(Lead::where('contact_name', 'Anita Shah')->value('source'))->toBe('facebook')
        ->and(Lead::where('contact_name', 'Kiran Joshi')->first())
        ->source->toBe('email')
        ->phone->not->toBeNull();
});

it('refuses an unknown channel or token, and a provider lead with no way to reach the person', function () {
    MarketingSettings::create(['organization_id' => $this->org->id, 'lead_capture_token' => 'tok-abc']);

    $this->postJson('/webhooks/lead-capture/tok-abc/unknown', ['name' => 'X'])->assertNotFound();
    $this->postJson(route('webhooks.lead-capture.channel', ['token' => 'wrong', 'channel' => 'indiamart']), ['SENDER_MOBILE' => '9811100000'])->assertNotFound();
    $this->postJson(route('webhooks.lead-capture.channel', ['token' => 'tok-abc', 'channel' => 'indiamart']), ['SENDER_NAME' => 'No contact'])->assertStatus(422);
});
