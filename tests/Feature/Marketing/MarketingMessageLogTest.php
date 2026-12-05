<?php

use App\Models\MarketingContact;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\MarketingWhatsAppMessage;
use App\Models\Organization;
use App\Models\User;
use App\Services\Marketing\MarketingInterestService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->account = MarketingWhatsAppAccount::create(['organization_id' => $this->org->id, 'provider' => 'meta', 'status' => 'connected']);

    $this->rep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($this->rep);
    $this->otherRep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($this->otherRep);

    $this->makeMessage = function (string $name, int $assignedTo, string $direction = 'outbound', string $body = 'Hello', ?string $key = null) {
        $contact = MarketingContact::create([
            'organization_id' => $this->org->id,
            'name' => $name,
            'phone' => '9'.random_int(100000000, 999999999),
            'normalized_phone' => '9'.random_int(100000000, 999999999),
        ]);
        $conversation = MarketingWhatsAppConversation::create([
            'organization_id' => $this->org->id,
            'whatsapp_account_id' => $this->account->id,
            'contact_id' => $contact->id,
            'phone' => $contact->phone,
            'normalized_phone' => $contact->normalized_phone,
            'assigned_user_id' => $assignedTo,
            'status' => 'open',
        ]);

        return MarketingWhatsAppMessage::create([
            'organization_id' => $this->org->id,
            'whatsapp_account_id' => $this->account->id,
            'conversation_id' => $conversation->id,
            'contact_id' => $contact->id,
            'provider_message_id' => 'wamid.'.str()->random(12),
            'direction' => $direction,
            'message_type' => 'template',
            'body' => $body,
            'status' => $direction === 'inbound' ? 'received' : 'sent',
            'payload' => $key ? ['idempotency_key' => $key] : [],
        ]);
    };
});

test('the message log shows who got what, and only what this person may see', function () {
    ($this->makeMessage)('Dr Mine', $this->rep->id, 'outbound', 'Book a demo this week', 'campaign:7:recipient:1');
    ($this->makeMessage)('Dr Theirs', $this->otherRep->id, 'outbound', 'Secret pricing');

    $response = $this->actingAs($this->rep)->get(route('company.marketing.messages.index'));

    $response->assertOk()->assertInertia(fn ($page) => $page
        ->component('Company/Marketing/Messages/Index')
        ->has('messages.data', 1)
        ->where('messages.data.0.contact.name', 'Dr Mine')
        ->where('messages.data.0.body', 'Book a demo this week')
        ->where('messages.data.0.origin', 'campaign')
        ->where('messages.data.0.campaign_id', 7));
});

test('the message log filters by direction and source', function () {
    ($this->makeMessage)('Sent One', $this->rep->id, 'outbound', 'Offer', 'automation:3:step:1');
    ($this->makeMessage)('Replied One', $this->rep->id, 'inbound', 'Yes');

    $this->actingAs($this->rep)->get(route('company.marketing.messages.index', ['direction' => 'inbound']))
        ->assertInertia(fn ($page) => $page->has('messages.data', 1)->where('messages.data.0.origin', 'reply'));

    $this->actingAs($this->rep)->get(route('company.marketing.messages.index', ['origin' => 'automation']))
        ->assertInertia(fn ($page) => $page->has('messages.data', 1)->where('messages.data.0.contact.name', 'Sent One'));
});

test('a plain yes or no moves the contact\'s interest and a long message does not', function () {
    $contact = MarketingContact::create(['organization_id' => $this->org->id, 'name' => 'A', 'phone' => '9111111111', 'normalized_phone' => '9111111111']);
    $service = app(MarketingInterestService::class);

    $service->markContacted($contact);
    expect($contact->fresh()->interest_status)->toBe('contacted');

    $service->recordReply($contact, 'Interested', null);
    expect($contact->fresh()->interest_status)->toBe('interested');

    $service->recordReply($contact, null, 'Not interested, thanks');
    expect($contact->fresh()->interest_status)->toBe('not_interested');

    $service->recordReply($contact, null, 'Can you tell me whether the software works for a clinic that also runs a pharmacy and a lab, and what happens to our old data?');
    expect($contact->fresh()->interest_status)->toBe('not_interested');
});

test('a contact who became a deal is never pulled back by a later reply', function () {
    $contact = MarketingContact::create(['organization_id' => $this->org->id, 'name' => 'B', 'phone' => '9222222222', 'normalized_phone' => '9222222222']);
    $service = app(MarketingInterestService::class);

    $service->markConverted($contact);
    $service->recordReply($contact, null, 'no');

    expect($contact->fresh()->interest_status)->toBe('converted');
});

test('contacts can be filtered by interest', function () {
    MarketingContact::create(['organization_id' => $this->org->id, 'name' => 'Yes One', 'phone' => '9333333331', 'normalized_phone' => '9333333331', 'interest_status' => 'interested']);
    MarketingContact::create(['organization_id' => $this->org->id, 'name' => 'New One', 'phone' => '9333333332', 'normalized_phone' => '9333333332']);

    $this->actingAs($this->rep)->get(route('company.marketing.contacts.index', ['interest' => 'interested']))
        ->assertInertia(fn ($page) => $page->has('contacts.data', 1)->where('contacts.data.0.name', 'Yes One'));
});

test('a contact can be saved with only a clinic name and a number, and with every detail', function () {
    $this->actingAs($this->rep)->post(route('company.marketing.contacts.store'), [
        'phone' => '+91 98250 12345',
        'organization' => 'Shah Physio Care',
        'email' => 'shah@care.in',
        'contact_type' => 'Physiotherapy',
        'pincode' => '380009',
        'state' => 'Gujarat',
        'notes' => 'Wants a demo',
    ])->assertSessionHasNoErrors();

    $contact = MarketingContact::where('organization', 'Shah Physio Care')->first();

    expect($contact->name)->toBe('Shah Physio Care')
        ->and($contact->email)->toBe('shah@care.in')
        ->and($contact->interest_status)->toBe('new');
});

it('names a message the system sent as automatic, not sent by hand', function () {
    ($this->makeMessage)('Dr Mine', $this->rep->id)->update(['payload' => ['automated' => true]]);

    $this->actingAs($this->rep)->get(route('company.marketing.messages.index', ['origin' => 'system']))
        ->assertInertia(fn ($page) => $page->has('messages.data', 1)->where('messages.data.0.origin', 'system'));

    $this->actingAs($this->rep)->get(route('company.marketing.messages.index', ['origin' => 'manual']))
        ->assertInertia(fn ($page) => $page->has('messages.data', 0));
});
