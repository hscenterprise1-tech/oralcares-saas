<?php

use App\Models\MarketingAudience;
use App\Models\MarketingCampaign;
use App\Models\MarketingCampaignRecipient;
use App\Models\MarketingContact;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppTemplate;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->create();
    $this->user = User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->org->id,
    ]);
    grantMarketingPermissions($this->user);

    $this->contact = MarketingContact::create([
        'organization_id' => $this->org->id,
        'name' => 'Dr. Asha Verma',
        'phone' => '9876501234',
        'normalized_phone' => '9876501234',
        'marketing_status' => 'active',
    ]);

    $account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id,
        'provider' => 'meta',
        'phone_number_id' => '8880001',
        'status' => 'connected',
    ]);
    $audience = MarketingAudience::create([
        'organization_id' => $this->org->id,
        'name' => 'Everyone',
        'rules' => ['match' => 'all', 'rules' => []],
    ]);
    $template = MarketingWhatsAppTemplate::create([
        'organization_id' => $this->org->id,
        'whatsapp_account_id' => $account->id,
        'name' => 'history_template',
        'language' => 'en',
        'category' => 'MARKETING',
        'status' => 'approved',
        'body' => 'Hello {{1}}',
        'components' => [],
    ]);

    $this->makeCampaign = fn (string $name) => MarketingCampaign::create([
        'organization_id' => $this->org->id,
        'whatsapp_account_id' => $account->id,
        'audience_id' => $audience->id,
        'template_id' => $template->id,
        'name' => $name,
        'status' => 'completed',
    ]);
});

it('shows the campaigns a contact received, with how each one went', function () {
    $diwali = ($this->makeCampaign)('Diwali Outreach');
    $monsoon = ($this->makeCampaign)('Monsoon Checkup');

    MarketingCampaignRecipient::create([
        'campaign_id' => $diwali->id,
        'contact_id' => $this->contact->id,
        'phone' => '9876501234',
        'normalized_phone' => '9876501234',
        'status' => 'replied',
        'sent_at' => now()->subDays(3),
        'replied_at' => now()->subDays(2),
    ]);
    MarketingCampaignRecipient::create([
        'campaign_id' => $monsoon->id,
        'contact_id' => $this->contact->id,
        'phone' => '9876501234',
        'normalized_phone' => '9876501234',
        'status' => 'sent',
        'sent_at' => now()->subDay(),
    ]);

    $this->actingAs($this->user)
        ->get(route('company.marketing.contacts.show', $this->contact->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.campaigns', 2)
            ->where('stats.replies', 1)
            ->where('activities', fn ($activities) => collect($activities)->pluck('title')->contains('Diwali Outreach')
                && collect($activities)->pluck('title')->contains('Monsoon Checkup')
                && collect($activities)->firstWhere('title', 'Diwali Outreach')['description'] === 'Replied'));
});

it('puts an opt-out in the history with who did it', function () {
    DB::table('marketing_contact_suppression_logs')->insert([
        'organization_id' => $this->org->id,
        'contact_id' => $this->contact->id,
        'old_status' => 'active',
        'new_status' => 'opted_out',
        'reason' => 'keyword_opt_out',
        'source' => 'webhook',
        'changed_by_user_id' => $this->user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($this->user)
        ->get(route('company.marketing.contacts.show', $this->contact->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activities', fn ($activities) => collect($activities)->contains(
                fn ($a) => $a['title'] === 'Opted out' && $a['description'] === 'keyword opt out' && $a['user'] === $this->user->name
            )));
});

it('never shows another organisation\'s campaign history', function () {
    $other = Organization::factory()->create();
    $foreign = MarketingContact::create([
        'organization_id' => $other->id,
        'name' => 'Someone Else',
        'phone' => '9811100000',
        'normalized_phone' => '9811100000',
        'marketing_status' => 'active',
    ]);

    $this->actingAs($this->user)
        ->get(route('company.marketing.contacts.show', $foreign->id))
        ->assertNotFound();
});

it('reports zero rather than failing for a contact nothing was ever sent to', function () {
    $this->actingAs($this->user)
        ->get(route('company.marketing.contacts.show', $this->contact->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.campaigns', 0)
            ->where('stats.last_contacted_at', null)
            ->has('activities', 1));
});
