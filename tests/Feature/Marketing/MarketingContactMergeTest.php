<?php

use App\Models\MarketingContact;
use App\Models\MarketingTag;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->user = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($this->user);

    $this->keep = mergeContact($this->org, 'Dr. Rahul', '9876500001', ['city' => null]);
    $this->dupe = mergeContact($this->org, 'Rahul Patel', '9876500002', ['city' => 'Pune', 'organization' => 'Patel Dental']);
});

function mergeContact(Organization $org, string $name, string $phone, array $extra = []): MarketingContact
{
    return MarketingContact::create(array_merge([
        'organization_id' => $org->id, 'name' => $name, 'phone' => $phone,
        'normalized_phone' => $phone, 'marketing_status' => 'active',
    ], $extra));
}

function mergeInto($test, MarketingContact $keep, MarketingContact $dupe)
{
    return $test->actingAs($test->user)->post(route('company.marketing.contacts.merge', $keep->id), ['merge_contact_id' => $dupe->id]);
}

it('moves conversations across, fills blanks and removes the duplicate', function () {
    $account = MarketingWhatsAppAccount::create(['organization_id' => $this->org->id, 'provider' => 'meta', 'phone_number_id' => '111', 'status' => 'connected']);
    $conversation = MarketingWhatsAppConversation::create([
        'organization_id' => $this->org->id, 'whatsapp_account_id' => $account->id, 'contact_id' => $this->dupe->id,
        'phone' => '9876500002', 'normalized_phone' => '9876500002',
    ]);

    mergeInto($this, $this->keep, $this->dupe)->assertSessionHas('success');

    expect($conversation->fresh()->contact_id)->toBe($this->keep->id)
        ->and(MarketingContact::find($this->dupe->id))->toBeNull()
        ->and($this->keep->fresh()->city)->toBe('Pune')
        ->and($this->keep->fresh()->organization)->toBe('Patel Dental')
        ->and($this->keep->fresh()->phone)->toBe('9876500001');
});

it('unions the tags of both contacts', function () {
    $a = MarketingTag::create(['organization_id' => $this->org->id, 'name' => 'North', 'slug' => 'north']);
    $b = MarketingTag::create(['organization_id' => $this->org->id, 'name' => 'Hot', 'slug' => 'hot']);
    $this->keep->tags()->attach($a->id);
    $this->dupe->tags()->attach([$a->id, $b->id]);

    mergeInto($this, $this->keep, $this->dupe);

    expect($this->keep->fresh()->tags->pluck('name')->sort()->values()->all())->toBe(['Hot', 'North']);
});

it('never loosens compliance: a suppressed duplicate makes the survivor suppressed', function () {
    $this->dupe->update(['marketing_status' => 'suppressed', 'suppression_reason' => 'Asked to stop']);

    mergeInto($this, $this->keep, $this->dupe);

    expect($this->keep->fresh()->marketing_status)->toBe('suppressed')
        ->and($this->keep->fresh()->suppression_reason)->toBe('Asked to stop');
});

it('keeps an opted-out survivor opted out when the duplicate is active', function () {
    $this->keep->update(['marketing_status' => 'opted_out']);

    mergeInto($this, $this->keep, $this->dupe);

    expect($this->keep->fresh()->marketing_status)->toBe('opted_out');
});

it('refuses to merge a contact into itself', function () {
    mergeInto($this, $this->keep, $this->keep)->assertSessionHas('error');

    expect(MarketingContact::find($this->keep->id))->not->toBeNull();
});

it('refuses a contact from another organisation', function () {
    $stranger = mergeContact(Organization::factory()->create(), 'Stranger', '9876500009');

    mergeInto($this, $this->keep, $stranger)->assertNotFound();

    expect(MarketingContact::find($stranger->id))->not->toBeNull();
});

it('records the merge in the audit trail', function () {
    mergeInto($this, $this->keep, $this->dupe);

    $this->assertDatabaseHas('security_audit_logs', ['event' => 'marketing.contacts_merged']);
});

it('only offers contacts from the same organisation as merge candidates', function () {
    mergeContact(Organization::factory()->create(), 'Rahul Elsewhere', '9876500008');

    $this->actingAs($this->user)->getJson(route('company.marketing.contacts.merge-candidates', [$this->keep->id, 'q' => 'Rahul']))
        ->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Rahul Patel');
});

it('keeps a read-only user from merging', function () {
    $reader = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($reader, ['view-marketing']);

    $this->actingAs($reader)->post(route('company.marketing.contacts.merge', $this->keep->id), ['merge_contact_id' => $this->dupe->id])->assertForbidden();
});
