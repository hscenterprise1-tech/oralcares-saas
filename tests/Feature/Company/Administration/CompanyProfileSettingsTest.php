<?php

use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Database\Seeders\CompanyOrganizationSeeder;
use Database\Seeders\CrmRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * The company profile is the seller on every quotation and invoice, so who may
 * change it, and what it accepts, both matter.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CrmRolePermissionSeeder::class);

    $this->company = Organization::factory()->provider()->create(['name' => 'OralCares HQ']);

    $this->owner = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->company->id]);

    $this->rep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->company->id]);
    $this->rep->assignRole(Role::findByName('Sales Representative', 'web'));
    $this->rep->forgetCachedPermissions();
    $this->rep = $this->rep->fresh();

    $this->profile = fn (array $overrides = []) => array_merge([
        'name' => 'OralCares',
        'legal_name' => 'OralCares Technologies Pvt Ltd',
        'email' => 'accounts@oralcares.test',
        'gst' => '24ABCDE1234F1Z5',
        'address' => '12 Ring Road',
        'city' => 'Surat',
        'state' => 'Gujarat',
        'country' => 'India',
        'timezone' => 'Asia/Kolkata',
        'bank_account_number' => '123456789012',
        'bank_ifsc' => 'HDFC0001234',
        'upi_id' => 'oralcares@hdfcbank',
    ], $overrides);
});

it('saves the profile onto the provider organization that documents print as the seller', function () {
    $this->actingAs($this->owner)
        ->put(route('company.administration.settings.company'), ($this->profile)())
        ->assertSessionHasNoErrors();

    $company = Organization::provider();

    expect($company->legal_name)->toBe('OralCares Technologies Pvt Ltd')
        ->and($company->gst)->toBe('24ABCDE1234F1Z5')
        ->and($company->bank_ifsc)->toBe('HDFC0001234')
        ->and($company->city)->toBe('Surat');
});

it('refuses a malformed GSTIN, IFSC, account number or UPI id', function () {
    $this->actingAs($this->owner)
        ->put(route('company.administration.settings.company'), ($this->profile)([
            'gst' => '12345',
            'bank_ifsc' => 'BAD',
            'bank_account_number' => '12ab',
            'upi_id' => 'not a upi',
        ]))
        ->assertSessionHasErrors(['gst', 'bank_ifsc', 'bank_account_number', 'upi_id']);

    expect(Organization::provider()->gst)->toBeNull();
});

it('does not let someone without settings access change the profile', function () {
    $this->actingAs($this->rep)
        ->put(route('company.administration.settings.company'), ($this->profile)())
        ->assertForbidden();

    expect(Organization::provider()->legal_name)->toBeNull();
});

it('sends the editable profile only to a reader who may change it', function () {
    $this->actingAs($this->owner)
        ->get(route('company.administration.settings.index'))
        ->assertInertia(fn ($page) => $page->where('canEditCompany', true)->where('company.name', 'OralCares HQ'));

    $this->actingAs($this->rep)
        ->get(route('company.administration.settings.index'))
        ->assertInertia(fn ($page) => $page->where('canEditCompany', false)->where('company', null));
});

it('has a company organization on a fresh install so the profile can be saved', function () {
    Organization::query()->delete();

    $this->seed(CompanyOrganizationSeeder::class);
    $this->seed(CompanyOrganizationSeeder::class);

    expect(Organization::provider())->not->toBeNull()
        ->and(Organization::query()->providers()->count())->toBe(1);
});
