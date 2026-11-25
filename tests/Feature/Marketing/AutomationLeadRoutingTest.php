<?php

use App\Models\Lead;
use App\Models\MarketingAutomation;
use App\Models\MarketingContact;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\Organization;
use App\Models\User;
use App\Services\Marketing\MarketingAutomationEventService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * A lead an automation creates used to be handed to whoever the automation was
 * attributed to — its author or a master admin — which skipped the CRM's own
 * routing. A chat nobody owns now goes through that routing instead.
 */
beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();

    setPermissionsTeamId(0);
    Role::firstOrCreate(['name' => 'Sales Representative', 'guard_name' => 'web']);

    $this->author = User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->org->id,
    ]);

    $this->salesRep = User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->org->id,
    ]);
    $this->salesRep->assignRole('Sales Representative');

    $account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id,
        'provider' => 'meta',
        'phone_number_id' => '9990002222',
        'status' => 'connected',
    ]);

    $this->contact = MarketingContact::create([
        'organization_id' => $this->org->id,
        'name' => 'Dr. Meera Shah',
        'phone' => '9876500011',
        'normalized_phone' => '9876500011',
        'organization' => 'Shah Dental',
        'marketing_status' => 'active',
    ]);

    $this->conversation = MarketingWhatsAppConversation::create([
        'organization_id' => $this->org->id,
        'whatsapp_account_id' => $account->id,
        'contact_id' => $this->contact->id,
        'phone' => '9876500011',
        'normalized_phone' => '9876500011',
    ]);

    MarketingAutomation::create([
        'organization_id' => $this->org->id,
        'name' => 'Interested -> Lead',
        'status' => 'active',
        'trigger_type' => 'whatsapp.button_reply',
        'created_by_user_id' => $this->author->id,
        'definition' => [
            'version' => 1,
            'trigger' => ['type' => 'whatsapp.button_reply'],
            'steps' => [['id' => 's1', 'type' => 'create_lead']],
        ],
    ]);
});

function tapInterested(): void
{
    app(MarketingAutomationEventService::class)->dispatchTriggerEvent(
        organizationId: test()->org->id,
        eventType: 'whatsapp.button_reply',
        eventKey: 'whatsapp:wamid.Route1:button',
        payload: ['button_id' => 'interested', 'button_title' => 'Interested'],
        contact: test()->contact,
        conversation: test()->conversation
    );
}

it('routes a lead from an unowned chat through the CRM rather than to the automation author', function () {
    tapInterested();

    $lead = Lead::where('marketing_contact_id', $this->contact->id)->firstOrFail();

    expect($lead->assigned_user_id)->toBe($this->salesRep->id)
        ->and($lead->assigned_user_id)->not->toBe($this->author->id);
});

it('gives the chat to the rep who received the lead', function () {
    tapInterested();

    expect($this->conversation->fresh()->assigned_user_id)->toBe($this->salesRep->id);
});

it('leaves the lead with the rep who already owns the chat', function () {
    $owner = User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->org->id,
    ]);
    $this->conversation->forceFill(['assigned_user_id' => $owner->id])->save();

    tapInterested();

    expect(Lead::where('marketing_contact_id', $this->contact->id)->firstOrFail()->assigned_user_id)->toBe($owner->id);
});
