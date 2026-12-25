<?php

use App\Models\Lead;
use App\Models\MarketingContact;
use App\Models\MarketingSettings;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\Organization;
use App\Models\User;
use App\Services\Marketing\InterestedReplyHandoff;
use App\Services\Marketing\MarketingInterestService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->owner = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    MarketingSettings::create(['organization_id' => $this->org->id, 'lead_owner_user_id' => $this->owner->id]);

    $account = MarketingWhatsAppAccount::create(['organization_id' => $this->org->id, 'provider' => 'meta', 'phone_number_id' => '5550001', 'display_phone_number' => '+91 98765 43210', 'status' => 'connected']);
    $contact = MarketingContact::create(['organization_id' => $this->org->id, 'name' => 'Dr Interested', 'phone' => '+91 9811100002', 'normalized_phone' => '9811100002', 'marketing_status' => 'active']);

    $this->conversation = MarketingWhatsAppConversation::create(['organization_id' => $this->org->id, 'whatsapp_account_id' => $account->id, 'contact_id' => $contact->id, 'phone' => '919811100002', 'normalized_phone' => '9811100002']);
});

it('opens a CRM deal when somebody replies that they are interested', function () {
    $lead = app(InterestedReplyHandoff::class)->handle($this->conversation, MarketingInterestService::INTERESTED);

    expect($lead)->toBeInstanceOf(Lead::class)
        ->and($this->conversation->fresh()->crm_lead_id)->toBe($lead->id)
        ->and(Lead::count())->toBe(1);
});

it('opens only one deal however many times they say yes', function () {
    $handoff = app(InterestedReplyHandoff::class);

    $handoff->handle($this->conversation, MarketingInterestService::INTERESTED);
    $second = $handoff->handle($this->conversation->fresh(), MarketingInterestService::INTERESTED);

    expect($second)->toBeNull()->and(Lead::count())->toBe(1);
});

it('does nothing for a no, for a reply that is not a plain answer, or when switched off', function () {
    $handoff = app(InterestedReplyHandoff::class);

    expect($handoff->handle($this->conversation, MarketingInterestService::NOT_INTERESTED))->toBeNull()
        ->and($handoff->handle($this->conversation, null))->toBeNull();

    config(['crm.auto_deal_on_interest' => false]);

    expect($handoff->handle($this->conversation, MarketingInterestService::INTERESTED))->toBeNull()
        ->and(Lead::count())->toBe(0);
});
