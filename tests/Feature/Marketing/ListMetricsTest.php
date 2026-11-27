<?php

use App\Models\Lead;
use App\Models\MarketingAudience;
use App\Models\MarketingAutomation;
use App\Models\MarketingAutomationExecution;
use App\Models\MarketingCampaign;
use App\Models\MarketingCampaignRecipient;
use App\Models\MarketingContact;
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

    $this->account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id,
        'provider' => 'meta',
        'phone_number_id' => '6660001',
        'status' => 'connected',
    ]);
    $this->audience = MarketingAudience::create([
        'organization_id' => $this->org->id,
        'name' => 'Everyone',
        'rules' => ['match' => 'all', 'rules' => []],
    ]);
    $this->template = MarketingWhatsAppTemplate::create([
        'organization_id' => $this->org->id,
        'whatsapp_account_id' => $this->account->id,
        'name' => 'metrics_template',
        'language' => 'en',
        'category' => 'MARKETING',
        'status' => 'approved',
        'body' => 'Hello {{1}}',
        'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Interested'], ['type' => 'QUICK_REPLY', 'text' => 'Not interested']],
        'components' => [],
    ]);

    $this->campaign = MarketingCampaign::create([
        'organization_id' => $this->org->id,
        'whatsapp_account_id' => $this->account->id,
        'audience_id' => $this->audience->id,
        'template_id' => $this->template->id,
        'name' => 'Diwali Outreach',
        'status' => 'completed',
        'started_at' => now()->subDays(3),
    ]);
});

function recipient(int $campaignId, string $phone, array $attributes = []): MarketingCampaignRecipient
{
    $contact = MarketingContact::create([
        'organization_id' => test()->org->id,
        'name' => 'Contact '.$phone,
        'phone' => $phone,
        'normalized_phone' => $phone,
        'marketing_status' => 'active',
    ]);

    return MarketingCampaignRecipient::create(array_merge([
        'campaign_id' => $campaignId,
        'contact_id' => $contact->id,
        'phone' => $phone,
        'normalized_phone' => $phone,
        'status' => 'sent',
        'sent_at' => now()->subDays(2),
    ], $attributes));
}

it('gives every campaign in the list its own numbers', function () {
    recipient($this->campaign->id, '9000000001', ['status' => 'replied', 'delivered_at' => now(), 'read_at' => now(), 'replied_at' => now()]);
    recipient($this->campaign->id, '9000000002', ['status' => 'read', 'delivered_at' => now(), 'read_at' => now()]);
    recipient($this->campaign->id, '9000000003', ['status' => 'delivered', 'delivered_at' => now()]);
    recipient($this->campaign->id, '9000000004', ['status' => 'failed', 'sent_at' => null, 'failed_at' => now()]);

    Lead::factory()->create([
        'organization_id' => $this->org->id,
        'marketing_campaign_id' => $this->campaign->id,
        'status' => 'won',
        'expected_arr' => 150000,
        'expected_mrr' => 0,
        'assigned_user_id' => null,
    ]);

    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('campaigns.data.0.stats.recipients', 4)
            ->where('campaigns.data.0.stats.sent', 3)
            ->where('campaigns.data.0.stats.delivered', 3)
            ->where('campaigns.data.0.stats.read', 2)
            ->where('campaigns.data.0.stats.replied', 1)
            ->where('campaigns.data.0.stats.failed', 1)
            ->where('campaigns.data.0.stats.leads', 1)
            ->where('campaigns.data.0.stats.won', 1)
            ->where('campaigns.data.0.stats.won_value', 150000)
            ->where('last30.sent', 3)
            ->where('last30.replied', 1));
});

it('lists a campaign that was never sent with zeros, not nothing', function () {
    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('campaigns.data.0.stats.recipients', 0)
            ->where('campaigns.data.0.stats.won_value', 0));
});

it('treats status "all" as no filter', function () {
    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.index', ['status' => 'all']))
        ->assertInertia(fn (Assert $page) => $page->has('campaigns.data', 1));
});

it('counts templates by status across the whole library and filters the page by it', function () {
    MarketingWhatsAppTemplate::create([
        'organization_id' => $this->org->id,
        'whatsapp_account_id' => $this->account->id,
        'name' => 'pending_template',
        'language' => 'en',
        'category' => 'UTILITY',
        'status' => 'pending',
        'body' => 'Waiting',
        'components' => [],
    ]);

    $this->actingAs($this->user)
        ->get(route('company.marketing.templates.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('statusCounts.approved', 1)
            ->where('statusCounts.pending', 1)
            ->has('templates.data', 2));

    $this->actingAs($this->user)
        ->get(route('company.marketing.templates.index', ['status' => 'pending']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('templates.data', 1)
            ->where('templates.data.0.name', 'pending_template')
            ->where('statusCounts.approved', 1));
});

it('tells a template how many campaigns use it and what its buttons say', function () {
    $this->actingAs($this->user)
        ->get(route('company.marketing.templates.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('templates.data.0.campaigns_count', 1)
            ->where('templates.data.0.button_labels', ['Interested', 'Not interested']));
});

it('plots messages per day and fills the days nothing was sent with zeros', function () {
    recipient($this->campaign->id, '9000000011', ['delivered_at' => now()])
        ->forceFill(['created_at' => now()->subDays(3)])->save();
    recipient($this->campaign->id, '9000000012', ['delivered_at' => now(), 'read_at' => now()])
        ->forceFill(['created_at' => now()->subDay()])->save();

    $this->actingAs($this->user)
        ->get(route('company.marketing.analytics.index', ['period' => 'last_7_days']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('analytics.daily', function ($daily) {
                $daily = collect($daily);
                $byDate = $daily->keyBy('date');
                $busy = $daily->where('sent', '>', 0);

                return $busy->count() === 2
                    && $daily->count() >= 4
                    && $daily->where('sent', 0)->count() >= 1
                    && $daily->sum('sent') === 2
                    && $daily->sum('read') === 1
                    && $byDate->has(now()->subDays(3)->toDateString());
            }));
});

it('shows a sending campaign with its real progress on the overview, and leaves drafts off the active list', function () {
    $sending = MarketingCampaign::create([
        'organization_id' => $this->org->id,
        'whatsapp_account_id' => $this->account->id,
        'audience_id' => $this->audience->id,
        'template_id' => $this->template->id,
        'name' => 'Sending Now',
        'status' => 'sending',
    ]);

    MarketingCampaign::create([
        'organization_id' => $this->org->id,
        'whatsapp_account_id' => $this->account->id,
        'audience_id' => $this->audience->id,
        'template_id' => $this->template->id,
        'name' => 'Just A Draft',
        'status' => 'draft',
    ]);

    recipient($sending->id, '9000000021', ['status' => 'delivered', 'delivered_at' => now()]);
    recipient($sending->id, '9000000022', ['status' => 'queued', 'sent_at' => null]);

    $this->actingAs($this->user)
        ->get(route('company.marketing.overview'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('activeCampaigns', 1)
            ->where('activeCampaigns.0.name', 'Sending Now')
            ->where('activeCampaigns.0.recipients_count', 2)
            ->where('activeCampaigns.0.sent_count', 1)
            ->where('activeCampaigns.0.delivered_count', 1)
            ->where('activeCampaigns.0.progress_percent', 50));
});

it('tells a segment how many of its matches can actually be messaged', function () {
    MarketingContact::create([
        'organization_id' => $this->org->id, 'name' => 'Active One', 'phone' => '9100000001', 'normalized_phone' => '9100000001', 'marketing_status' => 'active',
    ]);
    MarketingContact::create([
        'organization_id' => $this->org->id, 'name' => 'Opted Out', 'phone' => '9100000002', 'normalized_phone' => '9100000002', 'marketing_status' => 'opted_out',
    ]);

    $this->actingAs($this->user)
        ->get(route('company.marketing.audiences.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('audiences.data.0.match_count', 2)
            ->where('audiences.data.0.eligible_count', 1)
            ->where('audiences.data.0.campaigns_count', 1));
});

it('gives each automation its runs, failures and last run, and groups "not live" so the tab agrees with its list', function () {
    $healthy = MarketingAutomation::create([
        'organization_id' => $this->org->id, 'name' => 'Healthy', 'status' => 'active', 'trigger_type' => 'whatsapp.reply_received',
        'definition' => ['version' => 1, 'trigger' => ['type' => 'whatsapp.reply_received'], 'steps' => [['id' => 's1', 'type' => 'create_task', 'title' => 'x'], ['id' => 's2', 'type' => 'delay', 'duration' => 1, 'unit' => 'hours']]],
    ]);
    MarketingAutomation::create([
        'organization_id' => $this->org->id, 'name' => 'Draft one', 'status' => 'draft', 'trigger_type' => 'whatsapp.reply_received',
        'definition' => ['version' => 1, 'trigger' => ['type' => 'whatsapp.reply_received'], 'steps' => []],
    ]);
    MarketingAutomation::create([
        'organization_id' => $this->org->id, 'name' => 'Paused one', 'status' => 'paused', 'trigger_type' => 'whatsapp.reply_received',
        'definition' => ['version' => 1, 'trigger' => ['type' => 'whatsapp.reply_received'], 'steps' => []],
    ]);

    foreach (['completed', 'completed', 'completed', 'failed'] as $status) {
        MarketingAutomationExecution::create([
            'organization_id' => $this->org->id, 'automation_id' => $healthy->id, 'status' => $status,
        ]);
    }

    $this->actingAs($this->user)
        ->get(route('company.marketing.automations.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('automations.data', fn ($rows) => collect($rows)->firstWhere('name', 'Healthy')['run_stats']['total'] === 4
                && collect($rows)->firstWhere('name', 'Healthy')['run_stats']['failed'] === 1
                && collect($rows)->firstWhere('name', 'Healthy')['steps_count'] === 2
                && collect($rows)->firstWhere('name', 'Healthy')['run_stats']['last_run_at'] !== null));

    $this->actingAs($this->user)
        ->get(route('company.marketing.automations.index', ['status' => 'not_live']))
        ->assertInertia(fn (Assert $page) => $page->has('automations.data', 2));
});
