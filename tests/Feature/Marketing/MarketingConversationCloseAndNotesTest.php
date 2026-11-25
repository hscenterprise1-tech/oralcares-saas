<?php

use App\Models\MarketingContact;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->rep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($this->rep);

    $account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id, 'provider' => 'meta', 'phone_number_id' => '9990001111', 'status' => 'connected',
    ]);
    $contact = MarketingContact::create([
        'organization_id' => $this->org->id, 'name' => 'Dr. Rahul', 'phone' => '9876543210',
        'normalized_phone' => '9876543210', 'marketing_status' => 'active',
    ]);
    $this->conversation = MarketingWhatsAppConversation::create([
        'organization_id' => $this->org->id, 'whatsapp_account_id' => $account->id, 'contact_id' => $contact->id,
        'phone' => '9876543210', 'normalized_phone' => '9876543210', 'assigned_user_id' => $this->rep->id,
    ]);
});

it('closes a conversation and hides it from the working lists until the Closed tab', function () {
    $this->actingAs($this->rep)->post(route('company.marketing.conversations.status', [$this->conversation->id, 'closed']))
        ->assertSessionHas('success');

    expect($this->conversation->fresh()->status)->toBe('closed');

    $this->actingAs($this->rep)->get(route('company.marketing.conversations.index'))
        ->assertInertia(fn ($page) => $page->where('stats.total', 0)->where('stats.closed', 1));
    $this->actingAs($this->rep)->get(route('company.marketing.conversations.index', ['filter' => 'closed']))
        ->assertInertia(fn ($page) => $page->has('conversations.data', 1));
});

it('reopens a closed conversation', function () {
    $this->conversation->update(['status' => 'closed']);

    $this->actingAs($this->rep)->post(route('company.marketing.conversations.status', [$this->conversation->id, 'open']));

    expect($this->conversation->fresh()->status)->toBe('open');
});

it('refuses a status that is not open or closed', function () {
    $this->actingAs($this->rep)->post(route('company.marketing.conversations.status', [$this->conversation->id, 'archived']))
        ->assertNotFound();
});

it('keeps another organisation from closing or noting this conversation', function () {
    $other = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => Organization::factory()->create()->id]);
    grantMarketingPermissions($other);

    $this->actingAs($other)->post(route('company.marketing.conversations.status', [$this->conversation->id, 'closed']))->assertNotFound();
    $this->actingAs($other)->post(route('company.marketing.conversations.notes.store', $this->conversation->id), ['body' => 'x'])->assertNotFound();
});

it('saves a private note and lists it back with its author', function () {
    $this->actingAs($this->rep)->post(route('company.marketing.conversations.notes.store', $this->conversation->id), ['body' => 'Call back Monday'])
        ->assertSessionHas('success');

    $this->actingAs($this->rep)->getJson(route('company.marketing.conversations.notes', $this->conversation->id))
        ->assertOk()->assertJsonPath('0.body', 'Call back Monday')->assertJsonPath('0.author', $this->rep->name);
});

it('rejects an empty note', function () {
    $this->actingAs($this->rep)->post(route('company.marketing.conversations.notes.store', $this->conversation->id), ['body' => ' '])
        ->assertSessionHasErrors('body');
});

it('reopens a closed conversation when the customer writes again', function () {
    $this->conversation->update(['status' => 'closed']);

    $this->postJson(route('webhooks.whatsapp.handle'), ['entry' => [['changes' => [['value' => [
        'metadata' => ['phone_number_id' => '9990001111'],
        'messages' => [['from' => '919876543210', 'id' => 'wamid.Again1', 'timestamp' => time(), 'type' => 'text', 'text' => ['body' => 'Hello']]],
    ]]]]]])->assertOk();

    expect($this->conversation->fresh()->status)->toBe('open');
});
