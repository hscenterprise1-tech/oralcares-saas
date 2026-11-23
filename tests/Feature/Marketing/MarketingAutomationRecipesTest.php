<?php

use App\Models\MarketingAutomation;
use App\Models\MarketingContact;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\Organization;
use App\Models\User;
use App\Services\Marketing\MarketingAutomationRecipes;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->rep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($this->rep);

    $this->account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id, 'provider' => 'meta', 'phone_number_id' => '9990001111', 'status' => 'connected',
    ]);
    $this->contact = MarketingContact::create([
        'organization_id' => $this->org->id, 'name' => 'Dr. Rahul Patel', 'phone' => '9876543210',
        'normalized_phone' => '9876543210', 'organization' => 'Patel Dental Clinic', 'marketing_status' => 'active',
    ]);
    $this->conversation = MarketingWhatsAppConversation::create([
        'organization_id' => $this->org->id, 'whatsapp_account_id' => $this->account->id, 'contact_id' => $this->contact->id,
        'phone' => '9876543210', 'normalized_phone' => '9876543210', 'assigned_user_id' => $this->rep->id,
    ]);
});

/** A tap on a template button, in the shape Meta really delivers it. */
function tapTemplateButton(string $label, string $id)
{
    return test()->postJson(route('webhooks.whatsapp.handle'), ['entry' => [['changes' => [['value' => [
        'metadata' => ['phone_number_id' => '9990001111'],
        'messages' => [['from' => '919876543210', 'id' => $id, 'timestamp' => time(), 'type' => 'button', 'button' => ['text' => $label]]],
    ]]]]]]);
}

function installRecipe(string $key)
{
    return test()->actingAs(test()->rep)->post(route('company.marketing.automations.recipes.install', $key));
}

it('turns the replies of a fresh account into leads and suppressions with one click each', function () {
    installRecipe('interested_creates_lead')->assertSessionHas('success');
    installRecipe('not_interested_suppresses')->assertSessionHas('success');

    expect(MarketingAutomation::where('status', 'active')->count())->toBe(2);

    tapTemplateButton('Interested', 'wamid.Tap1')->assertOk();

    $this->assertDatabaseHas('leads', [
        'marketing_contact_id' => $this->contact->id,
        'assigned_user_id' => $this->rep->id,
        'source' => 'whatsapp_automation',
    ]);
    expect($this->contact->fresh()->marketing_status)->toBe('active');
});

it('suppresses on Not interested and does not mistake it for Interested', function () {
    installRecipe('interested_creates_lead');
    installRecipe('not_interested_suppresses');

    tapTemplateButton('Not interested', 'wamid.Tap2')->assertOk();

    expect($this->contact->fresh()->marketing_status)->toBe('suppressed')
        ->and($this->contact->fresh()->crmLeads()->count())->toBe(0);
});

it('ignores the case of the label and any other button', function () {
    installRecipe('interested_creates_lead');

    tapTemplateButton('Maybe later', 'wamid.Tap3')->assertOk();
    expect($this->contact->fresh()->crmLeads()->count())->toBe(0);

    tapTemplateButton('INTERESTED', 'wamid.Tap4')->assertOk();
    expect($this->contact->fresh()->crmLeads()->count())->toBe(1);
});

it('installs each recipe once, however many times it is asked', function () {
    installRecipe('interested_creates_lead');
    installRecipe('interested_creates_lead');

    expect(MarketingAutomation::count())->toBe(1);
});

it('says which recipes are installed and refuses one that does not exist', function () {
    installRecipe('interested_creates_lead');

    expect(app(MarketingAutomationRecipes::class)->installed($this->org->id))->toBe(['interested_creates_lead' => 'active']);

    installRecipe('does_not_exist')->assertSessionHas('error');
    expect(MarketingAutomation::count())->toBe(1);
});

it('keeps one organisation from seeing or reusing another organisation recipe', function () {
    installRecipe('interested_creates_lead');

    $other = Organization::factory()->create();

    expect(app(MarketingAutomationRecipes::class)->installed($other->id))->toBe([]);
});

it('shows the recipes and their state on the automations page', function () {
    installRecipe('interested_creates_lead');

    $this->actingAs($this->rep)->get(route('company.marketing.automations.index'))
        ->assertInertia(fn ($page) => $page
            ->has('recipes', 2)
            ->where('recipes.0.key', 'interested_creates_lead')
            ->where('recipes.0.status', 'active')
            ->where('recipes.1.status', null));
});
