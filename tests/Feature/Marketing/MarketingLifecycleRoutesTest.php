<?php

use App\Models\MarketingAudience;
use App\Models\MarketingAutomation;
use App\Models\MarketingCampaign;
use App\Models\MarketingContact;
use App\Models\MarketingLeadSource;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\MarketingWhatsAppTemplate;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The Marketing write routes that changed a record's lifecycle without a test of their own: pause,
 * resume, archive, duplicate and activate on automations; pause on campaigns; segment edits and
 * counts; marking a conversation read; removing a lead source. Each is tried by someone who holds the
 * permission, someone who only holds view, and a user of another organisation.
 */
beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->other = Organization::factory()->provider()->create();
    $this->operator = grantMarketingPermissions(User::factory()->create(['organization_id' => $this->org->id, 'user_type' => UserType::CompanyUser]));
    $this->viewer = grantMarketingPermissions(User::factory()->create(['organization_id' => $this->org->id, 'user_type' => UserType::CompanyUser]), ['view-marketing']);
    $this->stranger = grantMarketingPermissions(User::factory()->create(['organization_id' => $this->other->id, 'user_type' => UserType::CompanyUser]));

    $this->account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id, 'phone_number_id' => '100000000000001', 'waba_id' => '200000000000001',
        'display_name' => 'Line', 'display_phone_number' => '+919876543210', 'status' => 'connected',
    ]);
    $this->template = MarketingWhatsAppTemplate::create([
        'organization_id' => $this->org->id, 'whatsapp_account_id' => $this->account->id, 'name' => 'welcome_template',
        'language' => 'en', 'category' => 'MARKETING', 'status' => 'approved', 'body' => 'Hello {{1}}', 'components' => [],
    ]);
});

function lifecycleAutomation(string $status = 'draft', ?array $definition = null): MarketingAutomation
{
    return MarketingAutomation::create([
        'organization_id' => test()->org->id, 'name' => 'Welcome flow', 'status' => $status, 'trigger_type' => 'whatsapp.reply_received',
        'definition' => $definition ?? [
            'version' => 1, 'trigger' => ['type' => 'whatsapp.reply_received'],
            'steps' => [['id' => 'step_1', 'type' => 'send_template', 'template_id' => test()->template->id]],
        ],
    ]);
}

describe('automations', function () {
    it('activates a valid draft, pauses it, resumes it and archives it', function () {
        $automation = lifecycleAutomation();

        $this->actingAs($this->operator)->post(route('company.marketing.automations.activate', $automation->id))->assertSessionHas('success');
        expect($automation->fresh()->status)->toBe('active');

        $this->actingAs($this->operator)->post(route('company.marketing.automations.pause', $automation->id))->assertSessionHas('success');
        expect($automation->fresh()->status)->toBe('paused');

        $this->actingAs($this->operator)->post(route('company.marketing.automations.resume', $automation->id))->assertSessionHas('success');
        expect($automation->fresh()->status)->toBe('active');

        $this->actingAs($this->operator)->post(route('company.marketing.automations.archive', $automation->id))->assertSessionHas('success');
        expect($automation->fresh()->status)->toBe('archived')->and($automation->fresh()->archived_at)->not->toBeNull();
    });

    it('refuses to activate an automation whose definition is invalid', function () {
        $automation = lifecycleAutomation('draft', ['version' => 1, 'trigger' => ['type' => 'whatsapp.reply_received'], 'steps' => []]);

        $this->actingAs($this->operator)->post(route('company.marketing.automations.activate', $automation->id))->assertSessionHas('error');

        expect($automation->fresh()->status)->toBe('draft');
    });

    it('resumes only a paused automation, so Resume cannot skip the check Activate makes', function (string $status) {
        $automation = lifecycleAutomation($status);

        $this->actingAs($this->operator)->post(route('company.marketing.automations.resume', $automation->id))->assertSessionHas('error');

        expect($automation->fresh()->status)->toBe($status);
    })->with(['draft', 'archived', 'active']);

    it('will not resume a paused automation whose definition has since become invalid', function () {
        $automation = lifecycleAutomation('paused');
        $automation->update(['definition' => ['version' => 1, 'trigger' => ['type' => 'whatsapp.reply_received'], 'steps' => []]]);

        $this->actingAs($this->operator)->post(route('company.marketing.automations.resume', $automation->id))->assertSessionHas('error');

        expect($automation->fresh()->status)->toBe('paused');
    });

    it('duplicates into a separate draft and leaves the original alone', function () {
        $automation = lifecycleAutomation('active');

        $this->actingAs($this->operator)->post(route('company.marketing.automations.duplicate', $automation->id))->assertRedirect();

        $copy = MarketingAutomation::query()->whereKeyNot($automation->id)->sole();
        expect($copy->status)->toBe('draft')->and($copy->name)->toBe('Welcome flow (Copy)')->and($copy->definition)->toEqual($automation->definition)
            ->and($automation->fresh()->status)->toBe('active');
    });

    it('updates the name and definition, and rejects an invalid definition without saving it', function () {
        $automation = lifecycleAutomation();
        $payload = ['name' => 'Renamed', 'trigger_type' => 'whatsapp.reply_received', 'definition' => $automation->definition];

        $this->actingAs($this->operator)->put(route('company.marketing.automations.update', $automation->id), $payload)->assertSessionHasNoErrors();
        expect($automation->fresh()->name)->toBe('Renamed');

        $this->actingAs($this->operator)->put(route('company.marketing.automations.update', $automation->id), ['name' => 'Broken'] + ['definition' => ['version' => 1, 'trigger' => ['type' => 'x'], 'steps' => []]] + $payload)
            ->assertSessionHasErrors('definition');
        expect($automation->fresh()->name)->toBe('Renamed');
    });

    it('refuses every lifecycle route to someone who may only view Marketing, and to another organisation', function (string $method, string $route) {
        $automation = lifecycleAutomation();

        $this->actingAs($this->viewer)->{$method}(route($route, $automation->id))->assertForbidden();
        $this->actingAs($this->stranger)->{$method}(route($route, $automation->id), ['name' => 'x', 'trigger_type' => 'x', 'definition' => []])->assertNotFound();

        expect($automation->fresh()->status)->toBe('draft')->and(MarketingAutomation::count())->toBe(1);
    })->with([
        'activate' => ['post', 'company.marketing.automations.activate'],
        'pause' => ['post', 'company.marketing.automations.pause'],
        'resume' => ['post', 'company.marketing.automations.resume'],
        'archive' => ['post', 'company.marketing.automations.archive'],
        'duplicate' => ['post', 'company.marketing.automations.duplicate'],
        'update' => ['put', 'company.marketing.automations.update'],
    ]);
});

describe('campaigns', function () {
    function lifecycleCampaign(string $status): MarketingCampaign
    {
        return MarketingCampaign::create([
            'organization_id' => test()->org->id, 'whatsapp_account_id' => test()->account->id, 'audience_id' => MarketingAudience::create(['organization_id' => test()->org->id, 'name' => 'All', 'rules' => [], 'status' => 'active'])->id,
            'template_id' => test()->template->id, 'name' => 'Diwali offer', 'status' => $status,
        ]);
    }

    it('pauses a campaign that is on its way out', function (string $status) {
        $campaign = lifecycleCampaign($status);

        $this->actingAs($this->operator)->post(route('company.marketing.campaigns.pause', $campaign->id))->assertSessionHas('success');

        expect($campaign->fresh()->status)->toBe('paused');
    })->with(['scheduled', 'preparing', 'sending']);

    it('will not pause a finished, cancelled or draft campaign, so Launch cannot send it again', function (string $status) {
        $campaign = lifecycleCampaign($status);

        $this->actingAs($this->operator)->post(route('company.marketing.campaigns.pause', $campaign->id))->assertSessionHas('error');

        expect($campaign->fresh()->status)->toBe($status);
    })->with(['completed', 'cancelled', 'draft', 'failed']);

    it('refuses pause to a viewer and hides another organisation\'s campaign', function () {
        $campaign = lifecycleCampaign('sending');

        $this->actingAs($this->viewer)->post(route('company.marketing.campaigns.pause', $campaign->id))->assertForbidden();
        $this->actingAs($this->stranger)->post(route('company.marketing.campaigns.pause', $campaign->id))->assertNotFound();

        expect($campaign->fresh()->status)->toBe('sending');
    });
});

describe('segments, conversations and lead sources', function () {
    it('counts a segment without saving anything', function () {
        MarketingContact::create(['organization_id' => $this->org->id, 'name' => 'A', 'phone' => '+919876500001', 'normalized_phone' => '919876500001', 'marketing_status' => 'active']);

        $this->actingAs($this->operator)->postJson(route('company.marketing.audiences.preview-count'), ['rules' => []])->assertOk()->assertJsonStructure(['count', 'preview']);

        expect(MarketingAudience::count())->toBe(0);
    });

    it('updates a segment and refuses a viewer', function () {
        $audience = MarketingAudience::create(['organization_id' => $this->org->id, 'name' => 'Old', 'rules' => [], 'status' => 'active']);

        $this->actingAs($this->viewer)->put(route('company.marketing.audiences.update', $audience->id), ['name' => 'Hijack', 'status' => 'active', 'rules' => []])->assertForbidden();
        expect($audience->fresh()->name)->toBe('Old');

        $this->actingAs($this->operator)->put(route('company.marketing.audiences.update', $audience->id), ['name' => 'New', 'status' => 'active', 'rules' => []])->assertSessionHasNoErrors();
        expect($audience->fresh()->name)->toBe('New');
    });

    it('marks a conversation read and clears its unread count, for its own organisation only', function () {
        $contact = MarketingContact::create(['organization_id' => $this->org->id, 'name' => 'A', 'phone' => '+919876500001', 'normalized_phone' => '919876500001', 'marketing_status' => 'active']);
        $conversation = MarketingWhatsAppConversation::create([
            'organization_id' => $this->org->id, 'whatsapp_account_id' => $this->account->id, 'contact_id' => $contact->id,
            'phone' => '+919876500001', 'normalized_phone' => '919876500001', 'status' => 'active', 'unread_count' => 4,
        ]);

        $this->actingAs($this->stranger)->post(route('company.marketing.conversations.read', $conversation->id))->assertNotFound();
        expect($conversation->fresh()->unread_count)->toBe(4);

        $this->actingAs($this->operator)->post(route('company.marketing.conversations.read', $conversation->id))->assertRedirect();
        expect($conversation->fresh()->unread_count)->toBe(0);
    });

    it('removes a lead source for settings authority only and only inside its organisation', function () {
        $source = MarketingLeadSource::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($this->viewer)->delete(route('company.marketing.lead-sources.destroy', $source->id))->assertForbidden();
        $this->actingAs($this->stranger)->delete(route('company.marketing.lead-sources.destroy', $source->id))->assertNotFound();
        expect(MarketingLeadSource::count())->toBe(1);

        $this->actingAs($this->operator)->delete(route('company.marketing.lead-sources.destroy', $source->id))->assertSessionHas('success');
        expect(MarketingLeadSource::count())->toBe(0);
    });
});
