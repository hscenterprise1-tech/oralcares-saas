<?php

use App\Models\MarketingAudience;
use App\Models\MarketingCampaign;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppTemplate;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->create();
    $this->user = User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->org->id,
    ]);
    grantMarketingPermissions($this->user);

    $account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id,
        'provider' => 'meta',
        'phone_number_id' => '7770001',
        'status' => 'connected',
    ]);
    $this->audience = MarketingAudience::create([
        'organization_id' => $this->org->id,
        'name' => 'Everyone',
        'rules' => ['match' => 'all', 'rules' => []],
    ]);
    $this->template = MarketingWhatsAppTemplate::create([
        'organization_id' => $this->org->id,
        'whatsapp_account_id' => $account->id,
        'name' => 'cards_template',
        'language' => 'en',
        'category' => 'MARKETING',
        'status' => 'approved',
        'body' => 'Hello {{1}}',
        'components' => [],
    ]);
    $this->account = $account;
});

function campaignInStatus(string $status): MarketingCampaign
{
    return MarketingCampaign::create([
        'organization_id' => test()->org->id,
        'whatsapp_account_id' => test()->account->id,
        'audience_id' => test()->audience->id,
        'template_id' => test()->template->id,
        'name' => 'Campaign '.$status.uniqid(),
        'status' => $status,
    ]);
}

it('counts every campaign in exactly one card, so the cards add up to the total', function () {
    foreach (['draft', 'scheduled', 'sending', 'preparing', 'completed', 'cancelled', 'failed', 'paused'] as $status) {
        campaignInStatus($status);
    }

    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('metrics.total', 8)
            ->where('metrics.drafts', 1)
            ->where('metrics.scheduled', 1)
            ->where('metrics.sending', 2)
            ->where('metrics.completed', 1)
            ->where('metrics.stopped', 3));
});

it('lists exactly what a card counts when it is clicked', function () {
    campaignInStatus('sending');
    campaignInStatus('preparing');
    campaignInStatus('completed');
    campaignInStatus('cancelled');
    campaignInStatus('failed');

    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.index', ['status' => 'sending']))
        ->assertInertia(fn (Assert $page) => $page->has('campaigns.data', 2));

    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.index', ['status' => 'stopped']))
        ->assertInertia(fn (Assert $page) => $page->has('campaigns.data', 2));
});

it('does not count another organisation\'s campaigns', function () {
    campaignInStatus('draft');

    $other = Organization::factory()->create();
    $foreignAccount = MarketingWhatsAppAccount::create([
        'organization_id' => $other->id,
        'provider' => 'meta',
        'phone_number_id' => '7770002',
        'status' => 'connected',
    ]);
    $foreignAudience = MarketingAudience::create([
        'organization_id' => $other->id,
        'name' => 'Theirs',
        'rules' => ['match' => 'all', 'rules' => []],
    ]);
    MarketingCampaign::create([
        'organization_id' => $other->id,
        'whatsapp_account_id' => $foreignAccount->id,
        'audience_id' => $foreignAudience->id,
        'template_id' => $this->template->id,
        'name' => 'Theirs',
        'status' => 'draft',
    ]);

    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.index'))
        ->assertInertia(fn (Assert $page) => $page->where('metrics.total', 1));
});
