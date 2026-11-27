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

it('tags a chat with the source whose code is in the first message', function () {
    $source = MarketingLeadSource::factory()->create(['organization_id' => $this->org->id, 'code' => 'IG24AB', 'channel' => 'instagram']);
    $conversation = conversationFor();

    app(LeadSourceTracker::class)->attribute($conversation, 'Hi, I would like a demo #ig24ab');

    expect($conversation->fresh()->lead_source_id)->toBe($source->id);
});

it('never rewrites how a chat began when a later message carries another code', function () {
    $first = MarketingLeadSource::factory()->create(['organization_id' => $this->org->id, 'code' => 'FIRST1']);
    MarketingLeadSource::factory()->create(['organization_id' => $this->org->id, 'code' => 'SECND2']);
    $conversation = conversationFor();

    $tracker = app(LeadSourceTracker::class);
    $tracker->attribute($conversation, 'Hello #FIRST1');
    $tracker->attribute($conversation->fresh(), 'Actually #SECND2');

    expect($conversation->fresh()->lead_source_id)->toBe($first->id);
});

it('ignores an inactive source and another organisation\'s code', function () {
    MarketingLeadSource::factory()->create(['organization_id' => $this->org->id, 'code' => 'OFF123', 'is_active' => false]);
    $other = Organization::factory()->create();
    MarketingLeadSource::factory()->create(['organization_id' => $other->id, 'code' => 'THEIRS']);
    $conversation = conversationFor();

    app(LeadSourceTracker::class)->attribute($conversation, 'Hi #OFF123 and #THEIRS');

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
    $source = MarketingLeadSource::factory()->create(['organization_id' => $this->org->id, 'code' => 'POSTR9']);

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
                        'text' => ['body' => 'Hi, can I book? #POSTR9'],
                    ]],
                ],
            ]],
        ]],
    ])->assertOk();

    expect(MarketingWhatsAppConversation::where('normalized_phone', 'like', '%9822200002')->first()->lead_source_id)->toBe($source->id);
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
    $source = MarketingLeadSource::factory()->create(['organization_id' => $this->org->id, 'code' => 'LEAD11', 'channel' => 'poster']);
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

it('adds a source with a short code and a link that carries it', function () {
    $this->actingAs($this->user)
        ->post(route('company.marketing.lead-sources.store'), ['name' => 'Instagram bio', 'channel' => 'instagram', 'prefilled_message' => 'Hi, I saw your page'])
        ->assertSessionHasNoErrors();

    $source = MarketingLeadSource::firstOrFail();

    expect($source->code)->toMatch('/^[A-HJ-NP-Z2-9]{6}$/');

    $this->actingAs($this->user)
        ->get(route('company.marketing.lead-sources.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sources.0.link', 'https://wa.me/919876543210?text='.rawurlencode("Hi, I saw your page #{$source->code}")));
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
