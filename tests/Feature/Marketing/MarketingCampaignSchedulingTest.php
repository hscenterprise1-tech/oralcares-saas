<?php

use App\Jobs\DispatchDueCampaignsJob;
use App\Jobs\PrepareCampaignJob;
use App\Models\MarketingAudience;
use App\Models\MarketingCampaign;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppTemplate;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->user = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($this->user);

    $this->account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id, 'provider' => 'meta', 'phone_number_id' => '999', 'status' => 'connected',
    ]);
    $this->audience = MarketingAudience::create(['organization_id' => $this->org->id, 'name' => 'All', 'rules' => [], 'status' => 'active']);
    $this->template = MarketingWhatsAppTemplate::create([
        'organization_id' => $this->org->id, 'whatsapp_account_id' => $this->account->id, 'name' => 'offer', 'language' => 'en',
        'category' => 'MARKETING', 'status' => 'approved', 'body' => 'Hello',
    ]);
});

function makeCampaign(array $attributes): MarketingCampaign
{
    return MarketingCampaign::create($attributes + [
        'organization_id' => test()->org->id,
        'whatsapp_account_id' => test()->account->id,
        'audience_id' => test()->audience->id,
        'template_id' => test()->template->id,
        'name' => 'Test campaign',
        'variable_mapping' => [],
    ]);
}

function campaignPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Diwali offer',
        'whatsapp_account_id' => test()->account->id,
        'audience_id' => test()->audience->id,
        'template_id' => test()->template->id,
        'action' => 'schedule',
        'scheduled_at' => now('Asia/Kolkata')->addHours(3)->format('Y-m-d\TH:i'),
    ], $overrides);
}

it('schedules a campaign for a time and holds it as scheduled', function () {
    Queue::fake();

    $this->actingAs($this->user)->post(route('company.marketing.campaigns.store'), campaignPayload())->assertSessionHas('success');

    $campaign = MarketingCampaign::sole();
    expect($campaign->status)->toBe('scheduled')
        ->and($campaign->scheduled_at)->not->toBeNull();

    Queue::assertNotPushed(PrepareCampaignJob::class);
});

it('reads the time on the organisation clock and stores it as an instant', function () {
    $this->actingAs($this->user)->post(route('company.marketing.campaigns.store'), campaignPayload([
        'scheduled_at' => '2030-06-15T10:00',
    ]));

    /* 10:00 in India is 04:30 UTC. */
    expect(MarketingCampaign::sole()->scheduled_at->utc()->format('Y-m-d H:i'))->toBe('2030-06-15 04:30');
});

it('requires a time, and not one in the next few minutes or the past', function () {
    $this->actingAs($this->user)->post(route('company.marketing.campaigns.store'), campaignPayload(['scheduled_at' => null]))->assertSessionHasErrors('scheduled_at');
    $this->actingAs($this->user)->post(route('company.marketing.campaigns.store'), campaignPayload(['scheduled_at' => now('Asia/Kolkata')->addMinutes(3)->format('Y-m-d\TH:i')]))->assertSessionHasErrors('scheduled_at');
    $this->actingAs($this->user)->post(route('company.marketing.campaigns.store'), campaignPayload(['scheduled_at' => now('Asia/Kolkata')->subDay()->format('Y-m-d\TH:i')]))->assertSessionHasErrors('scheduled_at');

    expect(MarketingCampaign::count())->toBe(0);
});

it('releases only the campaigns that are due, once', function () {
    Bus::fake([PrepareCampaignJob::class]);

    $due = makeCampaign(['status' => 'scheduled', 'scheduled_at' => now()->subMinute()]);
    $later = makeCampaign(['status' => 'scheduled', 'scheduled_at' => now()->addHour()]);
    $draft = makeCampaign(['status' => 'draft', 'scheduled_at' => now()->subMinute()]);

    (new DispatchDueCampaignsJob)->handle();
    (new DispatchDueCampaignsJob)->handle();

    expect($due->fresh()->status)->toBe('preparing')
        ->and($later->fresh()->status)->toBe('scheduled')
        ->and($draft->fresh()->status)->toBe('draft');

    Bus::assertDispatchedTimes(PrepareCampaignJob::class, 1);
});

it('catches up on a campaign that was missed while nothing was running', function () {
    Bus::fake([PrepareCampaignJob::class]);

    $overdue = makeCampaign(['status' => 'scheduled', 'scheduled_at' => now()->subDays(2)]);

    (new DispatchDueCampaignsJob)->handle();

    expect($overdue->fresh()->status)->toBe('preparing');
});

it('does not start a scheduled campaign that was cancelled in the meantime', function () {
    Bus::fake([PrepareCampaignJob::class]);

    $campaign = makeCampaign(['status' => 'scheduled', 'scheduled_at' => now()->subMinute()]);
    $this->actingAs($this->user)->post(route('company.marketing.campaigns.cancel', $campaign->id));

    (new DispatchDueCampaignsJob)->handle();

    expect($campaign->fresh()->status)->toBe('cancelled');
    Bus::assertNotDispatched(PrepareCampaignJob::class);
});

it('is on the schedule every minute', function () {
    $scheduled = collect(app(Schedule::class)->events())
        ->contains(fn ($event) => str_contains($event->description ?? $event->command ?? '', 'DispatchDueCampaignsJob'));

    expect($scheduled)->toBeTrue();
});

it('shows a scheduled campaign with the time it goes out', function () {
    $this->actingAs($this->user)->post(route('company.marketing.campaigns.store'), campaignPayload());
    $campaign = MarketingCampaign::sole();

    $this->actingAs($this->user)->get(route('company.marketing.campaigns.show', $campaign->id))
        ->assertInertia(fn ($page) => $page->where('campaign.status', 'scheduled')->whereNot('campaign.scheduled_at', null));
});
