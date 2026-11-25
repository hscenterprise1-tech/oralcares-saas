<?php

use App\Models\Lead;
use App\Models\MarketingContact;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Database\Seeders\CrmRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * The header search finds a record, and only one the reader may open.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CrmRolePermissionSeeder::class);
    $this->org = Organization::factory()->create();

    $this->person = function (string $role): User {
        setPermissionsTeamId(0);
        $user = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
        $user->assignRole(Role::findByName($role, 'web'));
        $user->forgetCachedPermissions();

        return $user->fresh();
    };
});

it('finds only the deals a Sales Executive may see', function () {
    $rep = ($this->person)('Sales Executive');
    $other = ($this->person)('Sales Executive');

    $mine = Lead::factory()->create(['organization_id' => $this->org->id, 'assigned_user_id' => $rep->id, 'company_name' => 'Zephyr Dental Studio']);
    Lead::factory()->create(['organization_id' => $this->org->id, 'assigned_user_id' => $other->id, 'company_name' => 'Zephyr Dental Rival']);

    $response = $this->actingAs($rep)->getJson('/company/search?q=Zephyr')->assertOk();

    $labels = collect($response->json('results'))->flatMap(fn ($group) => collect($group['items'])->pluck('href'))->all();

    expect($labels)->toBe(["/company/crm/leads/{$mine->id}"]);
});

it('leaves out a group the reader has no permission for rather than returning it empty', function () {
    MarketingContact::query()->create([
        'organization_id' => $this->org->id,
        'name' => 'Zephyr Contact',
        'phone' => '9000000001',
        'normalized_phone' => '919000000001',
    ]);

    $rep = ($this->person)('Sales Executive');

    $groups = collect($this->actingAs($rep)->getJson('/company/search?q=Zephyr')->json('results'))->pluck('group');

    expect($groups)->not->toContain('Contacts');

    Permission::findOrCreate('view-marketing', 'web');
    $marketer = ($this->person)('Sales Executive');
    $marketer->givePermissionTo('view-marketing');
    $marketer->forgetCachedPermissions();

    $groups = collect($this->actingAs($marketer->fresh())->getJson('/company/search?q=Zephyr')->json('results'))->pluck('group');

    expect($groups)->toContain('Contacts');
});

it('answers a too-short or empty query with nothing', function () {
    $rep = ($this->person)('Sales Executive');

    $this->actingAs($rep)->getJson('/company/search?q=a')->assertOk()->assertExactJson(['results' => []]);
    $this->actingAs($rep)->getJson('/company/search')->assertOk()->assertExactJson(['results' => []]);
});

it('is not available to a signed-out visitor', function () {
    $this->get('/company/search?q=Zephyr')->assertRedirect();
});

it('puts a name that starts with the term first and finds a customer by a word inside its name', function () {
    $rep = ($this->person)('Sales Executive');

    $older = Lead::factory()->create(['organization_id' => $this->org->id, 'assigned_user_id' => $rep->id, 'company_name' => 'Smile Zephyr Care']);
    $starts = Lead::factory()->create(['organization_id' => $this->org->id, 'assigned_user_id' => $rep->id, 'company_name' => 'Zephyr Studio']);
    $newest = Lead::factory()->create(['organization_id' => $this->org->id, 'assigned_user_id' => $rep->id, 'company_name' => 'Another Zephyr Clinic']);

    $deals = collect($this->actingAs($rep)->getJson('/company/search?q=Zephyr')->json('results'))->firstWhere('group', 'Deals');

    expect($deals['items'][0]['href'])->toBe("/company/crm/leads/{$starts->id}")
        ->and($deals['all'])->toBe('/company/crm/deals?search=Zephyr');
});

it('finds a marketing contact by a word inside the name and links to the full list', function () {
    Permission::findOrCreate('view-marketing', 'web');
    $marketer = ($this->person)('Sales Executive');
    $marketer->givePermissionTo('view-marketing');
    $marketer->forgetCachedPermissions();

    MarketingContact::query()->create([
        'organization_id' => $this->org->id,
        'name' => 'Dr. Rao Zephyr',
        'phone' => '9000000002',
        'normalized_phone' => '919000000002',
    ]);

    $contacts = collect($this->actingAs($marketer->fresh())->getJson('/company/search?q=Zephyr')->json('results'))->firstWhere('group', 'Contacts');

    expect($contacts['items'])->toHaveCount(1)
        ->and($contacts['all'])->toBe('/company/marketing/contacts?search=Zephyr');
});
