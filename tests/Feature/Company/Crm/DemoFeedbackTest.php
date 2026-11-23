<?php

use App\Models\Demo;
use App\Models\Lead;
use App\Models\MarketingAutomationEvent;
use App\Models\MarketingContact;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\MarketingWhatsAppTemplate;
use App\Models\Organization;
use App\Models\User;
use App\Services\CRM\DemoFeedbackService;
use App\Services\LeadWorkspaceService;
use App\Services\Marketing\Providers\MetaWhatsAppProvider;
use App\Services\Marketing\WhatsAppManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->rep = User::factory()->companyUser()->create(['organization_id' => $this->org->id]);

    $this->lead = Lead::factory()->create([
        'organization_id' => $this->org->id,
        'assigned_user_id' => $this->rep->id,
        'company_name' => 'Apex Dental',
        'contact_name' => 'Dr. Sharma',
        'phone' => '+91 98765 43210',
        'normalized_phone' => '9876543210',
    ]);

    $this->demo = Demo::factory()->create(['lead_id' => $this->lead->id, 'status' => 'completed', 'scheduled_at' => now()->subHour()]);
});

function tapFeedback(string $answer, ?Demo $demo = null, string $phone = '919876543210'): bool
{
    return app(DemoFeedbackService::class)->recordFromButton(
        DemoFeedbackService::payloadFor($demo ?? test()->demo, $answer),
        $phone,
    );
}

/* ═════════════════════════ recording a tap ═══════════════════════════ */

it('saves the client answer on the demo and on the deal timeline', function () {
    expect(tapFeedback('excellent'))->toBeTrue();

    $demo = $this->demo->fresh();
    expect($demo->client_rating)->toBe('excellent')
        ->and($demo->client_rated_at)->not->toBeNull()
        ->and($this->lead->activities()->where('description', 'The client rated the demo: Excellent.')->count())->toBe(1);
});

it('keeps the first answer and ignores a second tap', function () {
    tapFeedback('good');

    expect(tapFeedback('needs_improvement'))->toBeFalse()
        ->and($this->demo->fresh()->client_rating)->toBe('good');
});

it('accepts only the sender the demo was with', function () {
    expect(tapFeedback('excellent', phone: '919000000000'))->toBeFalse()
        ->and(tapFeedback('excellent', phone: ''))->toBeFalse()
        ->and($this->demo->fresh()->client_rating)->toBeNull();
});

it('ignores a payload that is not one of the three answers or not about a demo', function () {
    $service = app(DemoFeedbackService::class);

    expect($service->recordFromButton("demo_feedback:{$this->demo->id}:amazing", '919876543210'))->toBeFalse()
        ->and($service->recordFromButton('demo_feedback:abc:good', '919876543210'))->toBeFalse()
        ->and($service->recordFromButton('demo_feedback:999999:good', '919876543210'))->toBeFalse()
        ->and($service->recordFromButton('interested', '919876543210'))->toBeFalse()
        ->and($service->recordFromButton(null, '919876543210'))->toBeFalse()
        ->and($this->demo->fresh()->client_rating)->toBeNull();
});

it('tells the rep, and treats a poor rating as urgent', function () {
    tapFeedback('needs_improvement');

    $notification = DB::table('ent_notifications')->where('title', 'A client was not happy with the demo')->first();

    expect($notification)->not->toBeNull()
        ->and($notification->notifiable_id)->toBe($this->rep->id)
        ->and($notification->priority)->toBe('high');

    tapFeedback('good', Demo::factory()->create(['lead_id' => $this->lead->id, 'status' => 'completed']));

    expect(DB::table('ent_notifications')->where('title', 'Demo feedback received')->value('priority'))->toBe('normal');
});

it('maps a button label to the answer it stands for', function () {
    expect(DemoFeedbackService::answerForLabel('Excellent'))->toBe('excellent')
        ->and(DemoFeedbackService::answerForLabel('Needs improvement'))->toBe('needs_improvement')
        ->and(DemoFeedbackService::answerForLabel('Something else'))->toBeNull();
});

/* ═════════════════════════ the real Meta shape ═══════════════════════ */

it('reads a tap on a template button the way Meta really sends it', function () {
    $events = (new MetaWhatsAppProvider)->parseWebhookPayload(['entry' => [['changes' => [['value' => ['messages' => [
        ['from' => '919876543210', 'id' => 'wamid.T1', 'timestamp' => time(), 'type' => 'button', 'button' => ['payload' => 'demo_feedback:7:good', 'text' => 'Good']],
        ['from' => '919876543210', 'id' => 'wamid.T2', 'timestamp' => time(), 'type' => 'button', 'button' => ['text' => 'Interested']],
    ]]]]]]]);

    expect($events[0]['button_id'])->toBe('demo_feedback:7:good')
        ->and($events[0]['button_title'])->toBe('Good')
        ->and($events[1]['button_id'])->toBe('Interested')
        ->and($events[1]['body'])->toBe('Interested');
});

it('records the rating when the tap arrives at the webhook', function () {
    $account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id, 'provider' => 'meta', 'phone_number_id' => '9990001111', 'status' => 'connected',
    ]);
    $contact = MarketingContact::create([
        'organization_id' => $this->org->id, 'name' => 'Dr. Sharma', 'phone' => '9876543210',
        'normalized_phone' => '9876543210', 'marketing_status' => 'active',
    ]);
    MarketingWhatsAppConversation::create([
        'organization_id' => $this->org->id, 'whatsapp_account_id' => $account->id, 'contact_id' => $contact->id,
        'phone' => '9876543210', 'normalized_phone' => '9876543210',
    ]);

    $payload = ['entry' => [['changes' => [['value' => [
        'metadata' => ['phone_number_id' => '9990001111'],
        'messages' => [[
            'from' => '919876543210', 'id' => 'wamid.Fb1', 'timestamp' => time(), 'type' => 'button',
            'button' => ['payload' => DemoFeedbackService::payloadFor($this->demo, 'good'), 'text' => 'Good'],
        ]],
    ]]]]]];

    $this->postJson(route('webhooks.whatsapp.handle'), $payload)->assertOk();

    expect($this->demo->fresh()->client_rating)->toBe('good')
        /* It is still an ordinary button tap for automations to see. */
        ->and(MarketingAutomationEvent::where('event_type', 'whatsapp.button_reply')->exists())->toBeTrue();
});

/* ═════════════════════════ sending the question ══════════════════════ */

it('sends the three buttons with a payload that names this demo', function () {
    $account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id, 'provider' => 'meta', 'business_account_id' => '1',
        'phone_number_id' => '9990001111', 'access_token_encrypted' => Crypt::encryptString('test_token_sandbox'),
        'webhook_verify_token_encrypted' => Crypt::encryptString('v'), 'status' => 'connected',
    ]);
    MarketingWhatsAppTemplate::create([
        'organization_id' => $this->org->id, 'whatsapp_account_id' => $account->id, 'name' => 'demo_feedback_request',
        'language' => 'en', 'category' => 'UTILITY', 'status' => 'approved', 'body' => 'Hello {{1}}, how was it?',
        'variables' => ['1'], 'buttons' => [
            ['type' => 'QUICK_REPLY', 'text' => 'Excellent'],
            ['type' => 'QUICK_REPLY', 'text' => 'Good'],
            ['type' => 'QUICK_REPLY', 'text' => 'Needs improvement'],
        ],
    ]);

    $captured = null;
    $provider = Mockery::mock(MetaWhatsAppProvider::class)->makePartial();
    $provider->shouldReceive('sendTemplateMessage')->once()->andReturnUsing(function ($account, $phone, $name, $language, $components) use (&$captured) {
        $captured = $components;

        return ['success' => true, 'provider_message_id' => 'wamid.sent1', 'status' => 'sent'];
    });
    $manager = Mockery::mock(WhatsAppManager::class);
    $manager->shouldReceive('driver')->andReturn($provider);
    app()->instance(WhatsAppManager::class, $manager);

    $sent = app(LeadWorkspaceService::class)->sendDemoFeedbackRequest($this->demo);

    $buttons = collect($captured)->where('type', 'button')->values();

    expect($sent)->toBeTrue()
        ->and($buttons)->toHaveCount(3)
        ->and($buttons[0]['index'])->toBe('0')
        ->and($buttons[0]['parameters'][0]['payload'])->toBe("demo_feedback:{$this->demo->id}:excellent")
        ->and($buttons[2]['parameters'][0]['payload'])->toBe("demo_feedback:{$this->demo->id}:needs_improvement");
});
