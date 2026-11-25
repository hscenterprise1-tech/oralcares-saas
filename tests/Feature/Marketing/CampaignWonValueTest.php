<?php

use App\LeadStatus;
use App\Models\Lead;
use App\Models\MarketingAudience;
use App\Models\MarketingCampaign;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppTemplate;
use App\Models\Organization;
use App\Services\Marketing\Analytics\CampaignAnalyticsService;
use App\Services\Marketing\Analytics\MarketingAnalyticsFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();

    $account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id,
        'provider' => 'meta',
        'phone_number_id' => '5550001',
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
        'name' => 'welcome_template',
        'language' => 'en',
        'category' => 'MARKETING',
        'status' => 'approved',
        'body' => 'Hello {{1}}',
        'components' => [],
    ]);

    $this->campaign = MarketingCampaign::create([
        'organization_id' => $this->org->id,
        'whatsapp_account_id' => $account->id,
        'audience_id' => $audience->id,
        'template_id' => $template->id,
        'name' => 'Diwali Outreach',
        'status' => 'completed',
    ]);
});

function campaignLead(array $attributes): Lead
{
    return Lead::factory()->create(array_merge([
        'organization_id' => test()->org->id,
        'marketing_campaign_id' => test()->campaign->id,
        'assigned_user_id' => null,
    ], $attributes));
}

it('adds up what the won deals from a campaign are worth in a year', function () {
    campaignLead(['status' => LeadStatus::Won->value, 'expected_arr' => 120000, 'expected_mrr' => 0]);
    campaignLead(['status' => LeadStatus::Won->value, 'expected_arr' => 0, 'expected_mrr' => 5000]);
    campaignLead(['status' => LeadStatus::Lost->value, 'expected_arr' => 900000, 'expected_mrr' => 0]);
    campaignLead(['status' => LeadStatus::New->value, 'expected_arr' => 700000, 'expected_mrr' => 0]);

    $detail = app(CampaignAnalyticsService::class)->getCampaignDetailAnalytics($this->campaign);

    expect($detail['summary']['won'])->toBe(2)
        ->and($detail['summary']['won_value'])->toBe(180000.0);
});

it('reports the same won value on the campaign list', function () {
    campaignLead(['status' => LeadStatus::Won->value, 'expected_arr' => 120000, 'expected_mrr' => 0]);
    campaignLead(['status' => LeadStatus::Lost->value, 'expected_arr' => 900000, 'expected_mrr' => 0]);

    $rows = app(CampaignAnalyticsService::class)->getCampaignPerformanceTable($this->org->id, new MarketingAnalyticsFilter);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['won'])->toBe(1)
        ->and($rows[0]['won_value'])->toBe(120000.0);
});

it('shows zero rather than failing for a campaign with no won deals', function () {
    campaignLead(['status' => LeadStatus::New->value, 'expected_arr' => 50000, 'expected_mrr' => 0]);

    $detail = app(CampaignAnalyticsService::class)->getCampaignDetailAnalytics($this->campaign);

    expect($detail['summary']['won_value'])->toBe(0.0);
});
