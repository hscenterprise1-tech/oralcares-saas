<?php

use App\HealthcareSpecialty;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\Rules\IndianMobile;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    setPermissionsTeamId(0);
    $this->org = Organization::factory()->create();
});

function dealIntakeStaffWith(array $permissions, Organization $org): User
{
    $user = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $org->id]);

    foreach ($permissions as $name) {
        $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }

    return $user;
}

function newDeal(array $overrides = []): array
{
    return array_merge([
        'company_name' => 'Intake Rules Dental',
        'contact_name' => 'Dr Intake',
        'phone' => '9876543210',
        'city' => 'Pune',
        'healthcare_specialties' => [HealthcareSpecialty::Dental->value],
        'source' => 'referral',
    ], $overrides);
}

describe('deal mobile number', function () {
    it('accepts ten digits, with or without +91, and saves the ten digits', function (string $typed) {
        $rep = dealIntakeStaffWith(['create leads', 'view-leads'], $this->org);

        $this->actingAs($rep)->post(route('company.crm.leads.store'), newDeal(['phone' => $typed]))->assertSessionHasNoErrors();

        expect(Lead::sole()->phone)->toBe('9876543210');
    })->with(['9876543210', '+919876543210', '+91 98765 43210', '+91-98765-43210', ' 98765-43210 ', '98765 43210']);

    it('refuses anything else', function (string $typed) {
        $rep = dealIntakeStaffWith(['create leads', 'view-leads'], $this->org);

        $this->actingAs($rep)->post(route('company.crm.leads.store'), newDeal(['phone' => $typed]))->assertSessionHasErrors('phone');

        expect(Lead::count())->toBe(0);
    })->with([
        'too short' => '123',
        'nine digits' => '987654321',
        'eleven digits' => '98765432101',
        'letters' => 'abcdefghij',
        'mixed' => '98765abcde',
        'starts below 6' => '5876543210',
        'other country code' => '+449876543210',
        'bare 91 prefix' => '919876543210',
        'plus without 91' => '+9876543210',
        'double prefix' => '+91+919876543210',
        'zero prefix' => '09876543210',
    ]);

    it('applies the same rule when a deal is edited, and leaves another valid number alone', function () {
        $rep = dealIntakeStaffWith(['create leads', 'view-leads', 'edit own leads', 'view-all-leads'], $this->org);
        $lead = Lead::factory()->create(['organization_id' => $this->org->id, 'assigned_user_id' => $rep->id, 'phone' => '9123456780']);

        $this->actingAs($rep)->put(route('company.crm.leads.update', $lead), ['phone' => '12'])->assertSessionHasErrors('phone');
        expect($lead->fresh()->phone)->toBe('9123456780');

        $this->actingAs($rep)->put(route('company.crm.leads.update', $lead), ['phone' => '+91 91234 56781'])->assertSessionHasNoErrors();
        expect($lead->fresh()->phone)->toBe('9123456781');
    });

    it('is one rule class with one normaliser', function () {
        expect(IndianMobile::normalize('+91 98765 43210'))->toBe('9876543210')
            ->and(IndianMobile::normalize('123'))->toBeNull()
            ->and(IndianMobile::normalize(null))->toBeNull();
    });
});

describe('who may create a deal', function () {
    it('lets a user who can only look at the CRM open it but not add a deal', function () {
        $viewer = dealIntakeStaffWith(['view-leads', 'view-crm'], $this->org);

        $this->actingAs($viewer)->get(route('company.crm.leads.create'))->assertForbidden();
        $this->actingAs($viewer)->post(route('company.crm.leads.store'), newDeal())->assertForbidden();

        expect(Lead::count())->toBe(0);
    });

    it('lets a user who holds create leads add one', function () {
        $rep = dealIntakeStaffWith(['create leads', 'view-leads'], $this->org);

        $this->actingAs($rep)->get(route('company.crm.leads.create'))->assertOk();
        $this->actingAs($rep)->post(route('company.crm.leads.store'), newDeal())->assertRedirect();

        expect(Lead::count())->toBe(1);
    });

    it('still honours the legacy name that means the same permission', function () {
        $legacy = dealIntakeStaffWith(['manage_leads'], $this->org);

        $this->actingAs($legacy)->post(route('company.crm.leads.store'), newDeal())->assertRedirect();

        expect(Lead::count())->toBe(1);
    });

    it('shows an unauthorised user no field names and no hint that a deal exists', function () {
        $viewer = dealIntakeStaffWith(['view-leads'], $this->org);
        $existing = Lead::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($viewer)->postJson(route('company.crm.leads.store'), [])->assertForbidden()->assertJsonMissingValidationErrors();

        $this->actingAs($viewer)->postJson(route('company.crm.leads.merge', $existing), [])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('company.crm.leads.merge', $existing), ['merge_lead_id' => 999999])->assertForbidden();
    });

    it('keeps normal validation for an authorised user', function () {
        $rep = dealIntakeStaffWith(['create leads', 'view-leads'], $this->org);

        $this->actingAs($rep)->postJson(route('company.crm.leads.store'), [])->assertUnprocessable()->assertJsonValidationErrors(['company_name', 'phone', 'city']);
    });
});

describe('administration settings', function () {
    it('is closed to an account that holds no permission at all', function () {
        $nobody = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);

        $this->actingAs($nobody)->get(route('company.administration.settings.index'))->assertForbidden();
        $this->actingAs($nobody)->put(route('company.administration.settings.company'), ['name' => 'x'])->assertForbidden();
    });

    it('opens for an account with any permission, and for a master admin', function () {
        $viewer = dealIntakeStaffWith(['view-leads'], $this->org);
        $master = User::factory()->create(['user_type' => UserType::MasterAdmin]);

        $this->actingAs($viewer)->get(route('company.administration.settings.index'))->assertOk();
        $this->actingAs($master)->get(route('company.administration.settings.index'))->assertOk();
    });

    it('never sends the company profile to someone who may not edit it', function () {
        $viewer = dealIntakeStaffWith(['view-leads'], $this->org);

        $this->actingAs($viewer)->get(route('company.administration.settings.index'))
            ->assertInertia(fn ($page) => $page->where('canEditCompany', false)->where('company', null));
    });
});
