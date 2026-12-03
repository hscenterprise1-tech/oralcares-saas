<?php

use App\Models\Organization;
use App\Models\User;
use App\Services\CRM\CrmSettingsService;
use App\Services\CRM\DealsQueryService;
use App\Services\QuotationApprovalService;
use App\UserType;
use Database\Seeders\CrmRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CrmRolePermissionSeeder::class);

    $this->company = Organization::factory()->provider()->create();
    $this->owner = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->company->id]);

    $this->rep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->company->id]);
    $this->rep->assignRole(Role::findByName('Sales Representative', 'web'));
    $this->rep->forgetCachedPermissions();
    $this->rep = $this->rep->fresh();

    $this->form = fn (array $overrides = []) => array_merge([
        'stale_lead_days' => '', 'discount_approval_enabled' => true, 'discount_approval_percent' => '',
        'trial_default_days' => '', 'trial_max_days' => '', 'remind_clients_of_demos' => true,
        'send_rep_daily_agenda' => true, 'ask_demo_feedback' => true,
    ], $overrides);
});

it('keeps the built-in defaults until the organisation sets its own', function () {
    $settings = app(CrmSettingsService::class);

    expect($settings->staleLeadDays())->toBe(14)
        ->and($settings->discountApprovalPercent())->toBe(5.0)
        ->and($settings->trialDefaultDays())->toBe(14)
        ->and($settings->remindsClientsOfDemos())->toBeTrue()
        ->and($settings->welcomesNewLeads())->toBeTrue()
        ->and($settings->nudgesQuotations())->toBeTrue()
        // Closing deals on its own is something a person turns on, never a default.
        ->and($settings->archivesColdLeads())->toBeFalse();
});

it('lets a settings manager change how quiet deals, discounts and trials behave', function () {
    $this->actingAs($this->owner)
        ->put(route('company.crm.settings.update'), ($this->form)([
            'stale_lead_days' => 7, 'discount_approval_percent' => 10, 'trial_default_days' => 7, 'trial_max_days' => 30,
            'ask_demo_feedback' => false,
        ]))
        ->assertSessionHasNoErrors();

    $settings = app(CrmSettingsService::class);

    expect($settings->staleLeadDays())->toBe(7)
        ->and(app(DealsQueryService::class)->stalledThresholdDays())->toBe(7)
        ->and(app(QuotationApprovalService::class)->threshold())->toBe(10.0)
        ->and($settings->trialDefaultDays())->toBe(7)
        ->and($settings->trialMaxDays())->toBe(30)
        ->and($settings->asksDemoFeedback())->toBeFalse();
});

it('lets the organisation switch the discount approval gate off', function () {
    $this->actingAs($this->owner)
        ->put(route('company.crm.settings.update'), ($this->form)(['discount_approval_enabled' => false]))
        ->assertSessionHasNoErrors();

    expect(app(QuotationApprovalService::class)->threshold())->toBeNull();
});

it('goes back to the default when a figure is cleared', function () {
    $this->actingAs($this->owner)->put(route('company.crm.settings.update'), ($this->form)(['stale_lead_days' => 3]));
    $this->actingAs($this->owner)->put(route('company.crm.settings.update'), ($this->form)(['stale_lead_days' => '']));

    expect(app(CrmSettingsService::class)->staleLeadDays())->toBe(14);
});

it('refuses a longest trial shorter than the standard one, and nonsense figures', function () {
    $this->actingAs($this->owner)
        ->put(route('company.crm.settings.update'), ($this->form)(['trial_default_days' => 30, 'trial_max_days' => 10]))
        ->assertSessionHasErrors('trial_max_days');

    $this->actingAs($this->owner)
        ->put(route('company.crm.settings.update'), ($this->form)(['stale_lead_days' => 0, 'discount_approval_percent' => 150]))
        ->assertSessionHasErrors(['stale_lead_days', 'discount_approval_percent']);
});

it('refuses a salesperson who is not a settings manager', function () {
    $this->actingAs($this->rep)
        ->put(route('company.crm.settings.update'), ($this->form)(['stale_lead_days' => 3]))
        ->assertForbidden();

    expect(app(CrmSettingsService::class)->staleLeadDays())->toBe(14);
});

it('lets the organisation switch the automatic lead handling on and off', function () {
    $this->actingAs($this->owner)
        ->put(route('company.crm.settings.update'), ($this->form)([
            'welcome_new_leads' => false, 'nudge_quotations' => false, 'archive_cold_leads' => true,
        ]))
        ->assertSessionHasNoErrors();

    $settings = app(CrmSettingsService::class);

    expect($settings->welcomesNewLeads())->toBeFalse()
        ->and($settings->nudgesQuotations())->toBeFalse()
        ->and($settings->archivesColdLeads())->toBeTrue()
        ->and($settings->chasesUncontactedLeads())->toBeTrue();
});

it('opens inside CRM, and sends the old settings tabs to their own module', function () {
    $this->actingAs($this->owner)->get(route('company.crm.settings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Company/Crm/Settings/Index')->where('settings.read_whatsapp_addresses', true));

    $this->actingAs($this->owner)->get(route('company.administration.settings.index', ['tab' => 'crm']))
        ->assertRedirect(route('company.crm.settings.index'));
    $this->actingAs($this->owner)->get(route('company.administration.settings.index', ['tab' => 'marketing']))
        ->assertRedirect(route('company.marketing.settings.index'));
});
