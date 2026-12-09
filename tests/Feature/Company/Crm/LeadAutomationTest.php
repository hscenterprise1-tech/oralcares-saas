<?php

use App\Jobs\SendLeadWelcomeJob;
use App\LeadStatus;
use App\Models\CompanyQuotation;
use App\Models\CrmSettings;
use App\Models\Lead;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppTemplate;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use App\QuotationStatus;
use App\Services\CRM\CrmSettingsService;
use App\Services\CRM\LeadAutomationService;
use App\Shared\Notification\Models\EnterpriseNotification;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * The CRM runs a lot of itself: it says hello to an enquiry, chases a lead nobody has
 * called, follows up an unanswered quotation, closes what has gone cold and tells the
 * managers each morning. Each pass leaves a marker on the deal, so running it again
 * sends nothing twice.
 */
beforeEach(function () {
    // Jobs are run by hand below, so a lead created here is not welcomed behind the test's back.
    Queue::fake();

    // Nothing in here may reach Meta; a delivered message is a faked one.
    Http::fake(['graph.facebook.com/*' => Http::response(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.test']]], 200)]);

    $this->org = Organization::factory()->provider()->create();
    $this->manager = User::factory()->masterAdmin()->create(['organization_id' => $this->org->id]);
    $this->rep = User::factory()->create(['organization_id' => $this->org->id, 'user_type' => UserType::CompanyUser]);
    $this->automation = fn () => app(LeadAutomationService::class);

    $this->lead = fn (array $attributes = []) => Lead::factory()->create(array_merge([
        'organization_id' => $this->org->id,
        'assigned_user_id' => $this->rep->id,
        'status' => LeadStatus::New,
        'source' => 'website',
        'phone' => '9811100001',
    ], $attributes));

    $this->connectWhatsApp = fn () => MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id,
        'provider' => 'meta',
        'business_account_id' => '1029384756',
        'phone_number_id' => 'automation-acct-1',
        'display_phone_number' => '+91 9800000001',
        'verified_name' => 'Automation Test',
        'access_token_encrypted' => Crypt::encryptString('test_token'),
        'status' => 'connected',
    ]);
});

it('welcomes an enquiry that came in by itself and does not count the welcome as a conversation', function () {
    ($this->connectWhatsApp)();
    $lead = ($this->lead)();

    expect(($this->automation)()->welcome($lead))->toBeTrue()
        ->and($lead->activities()->where('properties->automation', 'welcome')->count())->toBe(1)
        // A message the system sent is not a person having been reached.
        ->and($lead->fresh()->status)->toBe(LeadStatus::New);

    // And it is said once.
    expect(($this->automation)()->welcome($lead->fresh()))->toBeFalse();
});

it('does not welcome a lead a person is already talking to, or when it is switched off', function () {
    ($this->connectWhatsApp)();
    $chat = ($this->lead)(['source' => 'whatsapp']);
    $typed = ($this->lead)(['source' => 'manual_entry', 'phone' => '9811100002']);
    $off = ($this->lead)(['phone' => '9811100003']);
    CrmSettings::create(['organization_id' => $this->org->id, 'welcome_new_leads' => false]);

    expect(($this->automation)()->welcome($chat))->toBeFalse()
        ->and(($this->automation)()->welcome($typed))->toBeFalse()
        ->and(($this->automation)()->welcome($off))->toBeFalse();
});

it('welcomes a new lead from the queue a few seconds after it is created', function () {
    Queue::fake();

    ($this->lead)();

    Queue::assertPushed(SendLeadWelcomeJob::class);
});

it('pushes the owner, then the managers, once, while a lead has not been contacted', function () {
    $lead = ($this->lead)();
    $lead->forceFill(['created_at' => now()->subHours(3)])->saveQuietly();

    $first = ($this->automation)()->chaseUncontacted();
    $again = ($this->automation)()->chaseUncontacted();

    expect($first['owner'])->toBe(1)
        ->and($first['managers'])->toBe(1)
        ->and($again['owner'])->toBe(0)
        ->and($again['managers'])->toBe(0)
        ->and($lead->fresh()->priority->value)->toBe('high');
});

it('leaves a lead alone that was only just created or has been contacted', function () {
    $fresh = ($this->lead)();
    $contacted = ($this->lead)(['status' => LeadStatus::Contacted, 'phone' => '9811100004']);
    $contacted->forceFill(['created_at' => now()->subDays(2)])->saveQuietly();

    $done = ($this->automation)()->chaseUncontacted();

    expect($done)->toBe(['owner' => 0, 'managers' => 0, 'tasks' => 0])
        ->and($fresh->activities()->where('properties->automation', 'first_contact_owner')->exists())->toBeFalse();
});

it('adds one follow-up task for the latest cadence day that is due, never three at once', function () {
    $lead = ($this->lead)();
    $lead->forceFill(['created_at' => now()->subDays(8)])->saveQuietly();

    ($this->automation)()->chaseUncontacted();
    ($this->automation)()->chaseUncontacted();

    $tasks = Task::query()->where('taskable_id', $lead->id)->where('title', 'like', 'Still not contacted%')->get();

    expect($tasks)->toHaveCount(1)
        ->and($tasks->first()->title)->toContain('day 7')
        ->and($tasks->first()->assigned_user_id)->toBe($this->rep->id);
});

it('stops chasing when the switch is off', function () {
    CrmSettings::create(['organization_id' => $this->org->id, 'chase_uncontacted_leads' => false]);
    $lead = ($this->lead)();
    $lead->forceFill(['created_at' => now()->subHours(3)])->saveQuietly();

    expect(($this->automation)()->chaseUncontacted())->toBe(['owner' => 0, 'managers' => 0, 'tasks' => 0]);
});

it('follows up a quotation nobody has answered, with the client and the owner, once per step', function () {
    ($this->connectWhatsApp)();
    $lead = ($this->lead)(['status' => LeadStatus::QuotationSent]);
    $quotation = CompanyQuotation::factory()->create([
        'lead_id' => $lead->id,
        'status' => QuotationStatus::Sent,
        'sent_at' => now()->subDays(3),
    ]);

    $first = ($this->automation)()->nudgeQuotations();
    $again = ($this->automation)()->nudgeQuotations();

    expect($first['tasks'])->toBe(1)
        ->and($again)->toBe(['clients' => 0, 'tasks' => 0])
        ->and($lead->activities()->where('properties->automation', "quotation_{$quotation->id}_nudge_2")->exists())->toBeTrue()
        ->and(Task::query()->where('taskable_id', $lead->id)->where('title', 'like', 'Quotation unanswered%')->count())->toBe(1);
});

it('does not nudge a quotation that was answered', function () {
    $lead = ($this->lead)(['status' => LeadStatus::QuotationApproved]);
    CompanyQuotation::factory()->create(['lead_id' => $lead->id, 'status' => QuotationStatus::Approved, 'sent_at' => now()->subDays(6)]);

    expect(($this->automation)()->nudgeQuotations())->toBe(['clients' => 0, 'tasks' => 0]);
});

it('closes a cold early-stage lead only when switched on, and never one that has had activity', function () {
    $cold = ($this->lead)();
    $cold->forceFill(['created_at' => now()->subDays(120)])->saveQuietly();
    $cold->activities()->delete();

    $warm = ($this->lead)(['phone' => '9811100005']);
    $warm->forceFill(['created_at' => now()->subDays(120)])->saveQuietly();
    $warm->activities()->delete();
    $warm->activities()->create(['type' => 'note', 'description' => 'Spoke to them last week.']);

    expect(($this->automation)()->tidyColdLeads()['closed'])->toBe(0);
    expect($cold->fresh()->status)->toBe(LeadStatus::New);

    app(CrmSettingsService::class)->update($this->org->id, ['archive_cold_leads' => true]);

    expect(($this->automation)()->tidyColdLeads()['closed'])->toBe(1)
        ->and($cold->fresh()->status)->toBe(LeadStatus::Lost)
        ->and($warm->fresh()->status)->not->toBe(LeadStatus::Lost);
});

it('gives a lost deal a date to try again, by why it was lost', function () {
    $timing = ($this->lead)(['status' => LeadStatus::Lost, 'lost_reason' => 'Timing', 'lost_at' => now()->subDays(5)]);
    $other = ($this->lead)(['status' => LeadStatus::Lost, 'lost_reason' => 'Other', 'lost_at' => now()->subDays(5), 'phone' => '9811100006']);

    expect(($this->automation)()->tidyColdLeads()['winbacks'])->toBe(1)
        ->and($timing->fresh()->winback_scheduled_at->toDateString())->toBe(now()->addDays(25)->toDateString())
        ->and($other->fresh()->winback_scheduled_at)->toBeNull();
});

it('tells the managers how the day looks, and says nothing on a quiet day', function () {
    expect(($this->automation)()->sendManagerDigest())->toBe(0);

    $lead = ($this->lead)();
    $lead->forceFill(['created_at' => now()->subHours(5)])->saveQuietly();

    expect(($this->automation)()->sendManagerDigest())->toBe(1)
        ->and(EnterpriseNotification::query()->where('data->metadata->type', 'manager_digest')->exists())->toBeTrue();
});

it('sends the welcome through the approved template, so it reaches a client who never wrote to us', function () {
    $account = ($this->connectWhatsApp)();
    MarketingWhatsAppTemplate::create([
        'organization_id' => $this->org->id,
        'whatsapp_account_id' => $account->id,
        'name' => 'lead_welcome',
        'language' => 'en',
        'category' => 'UTILITY',
        'status' => 'approved',
        'body' => 'Namaste {{1}}, thank you. {{2}} will call you shortly. {{3}}',
        'variables' => ['1', '2', '3'],
    ]);
    $lead = ($this->lead)(['contact_name' => 'Dr. Sharma']);

    expect(($this->automation)()->welcome($lead))->toBeTrue();

    expect($lead->activities()->where('properties->template', 'lead_welcome')->count())->toBe(1);
    expect($lead->activities()->where('properties->automation', 'welcome')->count())->toBeGreaterThanOrEqual(1);
});

it('keeps a template for every message the CRM sends by name', function () {
    $defined = array_keys(config('crm_whatsapp_templates'));

    foreach (['lead_welcome', 'quotation_nudge', 'quotation_shared', 'demo_reminder_client', 'demo_feedback_request',
        'trial_created', 'trial_started', 'trial_extended', 'trial_ending_soon', 'trial_ending_tomorrow',
        'trial_expired', 'trial_grace_started', 'trial_grace_ending', 'trial_lapsed'] as $name) {
        expect($defined)->toContain($name);
    }

    /* Every body must use exactly as many {{n}} as it lists variables. */
    foreach (config('crm_whatsapp_templates') as $key => $definition) {
        preg_match_all('/\{\{(\d+)\}\}/', $definition['body'], $found);

        expect(count(array_unique($found[1])))->toBe(count($definition['variables']), $key)
            ->and(count($definition['examples']))->toBe(count($definition['variables']), $key);
    }
});
