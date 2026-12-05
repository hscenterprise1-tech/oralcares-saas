<?php

use App\Models\MarketingAudience;
use App\Models\MarketingCampaign;
use App\Models\MarketingCampaignRecipient;
use App\Models\MarketingContact;
use App\Models\MarketingSettings;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppTemplate;
use App\Models\Organization;
use App\Models\User;
use App\Services\Marketing\MarketingCostEstimator;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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
        'phone_number_id' => '5550009',
        'status' => 'connected',
    ]);
    $audience = MarketingAudience::create([
        'organization_id' => $this->org->id,
        'name' => 'Everyone',
        'rules' => ['match' => 'all', 'rules' => []],
    ]);
    $this->template = MarketingWhatsAppTemplate::create([
        'organization_id' => $this->org->id,
        'whatsapp_account_id' => $account->id,
        'name' => 'report_template',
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
        'template_id' => $this->template->id,
        'name' => 'Report Campaign',
        'status' => 'completed',
    ]);
});

function reportRecipient(int $campaignId, string $phone, array $attributes = [], string $name = 'Someone'): MarketingCampaignRecipient
{
    $contact = MarketingContact::create([
        'organization_id' => test()->org->id,
        'name' => $name,
        'phone' => $phone,
        'normalized_phone' => ltrim($phone, '+'),
        'marketing_status' => 'active',
    ]);

    return MarketingCampaignRecipient::create(array_merge([
        'campaign_id' => $campaignId,
        'contact_id' => $contact->id,
        'phone' => $phone,
        'normalized_phone' => ltrim($phone, '+'),
        'status' => 'sent',
        'sent_at' => now()->subHours(3),
    ], $attributes));
}

it('uses Meta defaults for the cost of a message until the organisation sets its own', function () {
    $estimator = app(MarketingCostEstimator::class);

    expect($estimator->rateFor('MARKETING', $this->org->id))->toBe(0.7846)
        ->and($estimator->rateFor('utility', $this->org->id))->toBe(0.115)
        ->and($estimator->cost(10, 'MARKETING', $this->org->id))->toBe(7.85);

    MarketingSettings::create(['organization_id' => $this->org->id, 'message_rates' => ['MARKETING' => 1.0]]);

    expect($estimator->rateFor('MARKETING', $this->org->id))->toBe(1.0)
        ->and($estimator->rateFor('UTILITY', $this->org->id))->toBe(0.115);
});

it('reading a rate never creates a settings row', function () {
    app(MarketingCostEstimator::class)->rates($this->org->id);

    expect(MarketingSettings::where('organization_id', $this->org->id)->exists())->toBeFalse();
});

it('saves the rates an organisation types and ignores blank ones', function () {
    $this->actingAs($this->user)
        ->put(route('company.marketing.settings.update'), [
            'max_daily_messages' => 5000,
            'hourly_dispatch_rate' => 500,
            'quiet_hours_enabled' => false,
            'quiet_hours_start' => '21:00',
            'quiet_hours_end' => '09:00',
            'auto_suppress_on_failures' => true,
            'max_consecutive_failures' => 3,
            'message_rates' => ['MARKETING' => '0.90', 'UTILITY' => '', 'AUTHENTICATION' => null],
        ])
        ->assertSessionHasNoErrors();

    expect(MarketingSettings::where('organization_id', $this->org->id)->first()->message_rates)->toBe(['MARKETING' => 0.9]);
});

it('prices a campaign by the messages that were delivered', function () {
    reportRecipient($this->campaign->id, '+919000000001', ['status' => 'delivered', 'delivered_at' => now()]);
    reportRecipient($this->campaign->id, '+919000000002', ['status' => 'read', 'delivered_at' => now(), 'read_at' => now()]);
    reportRecipient($this->campaign->id, '+919000000003', ['status' => 'failed', 'sent_at' => null, 'failed_at' => now()]);

    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.index'))
        ->assertInertia(fn (Assert $page) => $page->where('campaigns.data.0.stats.cost', 1.57));

    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.show', $this->campaign->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('cost.delivered', 2)
            ->where('cost.estimated', 1.57)
            ->where('cost.outside_india', 0));
});

it('says how many delivered messages went to numbers outside India', function () {
    $delivered = ['status' => 'delivered', 'delivered_at' => now()];
    reportRecipient($this->campaign->id, '+919000000001', $delivered);
    reportRecipient($this->campaign->id, '919000000002', $delivered);
    reportRecipient($this->campaign->id, '9000000003', $delivered);
    reportRecipient($this->campaign->id, '+971501234567', $delivered);
    reportRecipient($this->campaign->id, '+6591234567', $delivered);
    reportRecipient($this->campaign->id, '447911123456', $delivered);
    reportRecipient($this->campaign->id, '+15551234567', ['status' => 'failed', 'failed_at' => now()]);

    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.show', $this->campaign->id))
        ->assertInertia(fn (Assert $page) => $page->where('cost.outside_india', 3));
});

it('names the best hour only once there is enough to say', function () {
    $this->actingAs($this->user)
        ->get(route('company.marketing.analytics.index', ['period' => 'last_90_days']))
        ->assertInertia(fn (Assert $page) => $page->where('analytics.best_times.ready', false)->where('analytics.best_times.best_hour', null));

    $tz = MarketingContact::resolveBusinessTimezone($this->org);

    for ($i = 0; $i < 60; $i++) {
        $hour = $i < 30 ? 11 : 20;
        $read = $i < 30 ? $i % 10 !== 0 : $i % 10 === 0;
        $sentAt = now($tz)->subDay()->setTime($hour, 5)->setTimezone(config('app.timezone'));

        reportRecipient($this->campaign->id, '+9190001'.str_pad((string) $i, 5, '0', STR_PAD_LEFT), [
            'status' => $read ? 'read' : 'delivered',
            'sent_at' => $sentAt,
            'delivered_at' => $sentAt,
            'read_at' => $read ? $sentAt : null,
        ]);
    }

    /* The overview is cached for thirty seconds; the first request above would otherwise be replayed. */
    Cache::flush();

    $this->actingAs($this->user)
        ->get(route('company.marketing.analytics.index', ['period' => 'last_90_days']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('analytics.best_times.ready', true)
            ->where('analytics.best_times.best_hour', 11));
});

it('groups failures by reason and filters the recipients by one', function () {
    reportRecipient($this->campaign->id, '+919000000011', ['status' => 'failed', 'sent_at' => null, 'failure_reason' => 'Number not on WhatsApp']);
    reportRecipient($this->campaign->id, '+919000000012', ['status' => 'failed', 'sent_at' => null, 'failure_reason' => 'Number not on WhatsApp']);
    reportRecipient($this->campaign->id, '+919000000013', ['status' => 'failed', 'sent_at' => null, 'failure_reason' => 'Template paused']);
    reportRecipient($this->campaign->id, '+919000000014', ['status' => 'delivered', 'delivered_at' => now()]);

    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.show', $this->campaign->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('failureReasons.0.reason', 'Number not on WhatsApp')
            ->where('failureReasons.0.total', 2)
            ->where('failureReasons.1.reason', 'Template paused')
            ->has('recipients.data', 4));

    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.show', [$this->campaign->id, 'reason' => 'Template paused']))
        ->assertInertia(fn (Assert $page) => $page->has('recipients.data', 1));

    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.show', [$this->campaign->id, 'status' => 'all']))
        ->assertInertia(fn (Assert $page) => $page->has('recipients.data', 4));
});

it('exports who was messaged and when each stage happened, guarding formulas', function () {
    reportRecipient($this->campaign->id, '+919000000021', [
        'status' => 'replied',
        'delivered_at' => now(),
        'read_at' => now(),
        'replied_at' => now(),
    ], '=HYPERLINK("http://evil")');
    reportRecipient($this->campaign->id, '+919000000022', ['status' => 'failed', 'sent_at' => null, 'failure_reason' => 'Number not on WhatsApp']);

    $csv = $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.export', $this->campaign->id))
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain('Name,Phone,Organisation,Status,Sent,Delivered,Read,Replied,"Failure reason"')
        ->and($csv)->toContain("'=HYPERLINK")
        ->and($csv)->toContain('+919000000021')
        ->and($csv)->toContain('Number not on WhatsApp');
});

it('will not export another organisation\'s campaign', function () {
    $other = Organization::factory()->create();
    $foreign = MarketingCampaign::create([
        'organization_id' => $other->id,
        'whatsapp_account_id' => $this->campaign->whatsapp_account_id,
        'audience_id' => $this->campaign->audience_id,
        'template_id' => $this->template->id,
        'name' => 'Theirs',
        'status' => 'completed',
    ]);

    $this->actingAs($this->user)
        ->get(route('company.marketing.campaigns.export', $foreign->id))
        ->assertNotFound();
});
