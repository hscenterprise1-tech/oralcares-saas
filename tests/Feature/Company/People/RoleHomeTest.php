<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CompanyEmployee;
use App\Models\Organization;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\Support\Company\CompanyHome;
use App\Support\Company\CompanyRoleCatalogue;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/*
 * Every role a member of staff can be given opens a home page, and every page
 * its menu offers. A role that lands on "you may not" is a person who cannot
 * start work.
 */
beforeEach(function () {
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create();
});

function staffWith(string $roleName, string $password = 'a-long-password-2026'): User
{
    $user = User::factory()->create([
        'organization_id' => test()->provider->id,
        'user_type' => UserType::CompanyUser,
        'password' => $password,
    ]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);
    app(CompanyRoleService::class)->assign($user, Role::findByName($roleName, 'web'));

    return $user;
}

/**
 * Every menu destination, read from the registry the menu is drawn from.
 *
 * @return list<array{href: string, permission: ?string}>
 */
function menuDestinations(): array
{
    $source = File::get(base_path('resources/js/ovs/layouts/sidebar-configs.ts'));
    preg_match('/export const COMPANY_MODULES[^\n]*\n(.*?)\n\];/s', $source, $registry);
    preg_match_all("/\{ id: '[^']+',\s*label: '[^']+',\s*href: '([^']+)'(.*?)\},/", $registry[1], $items, PREG_SET_ORDER);

    return array_map(fn (array $item) => [
        'href' => $item[1],
        'permission' => preg_match("/permission: '([^']+)'/", $item[2], $found) ? $found[1] : null,
    ], $items);
}

/** The permission names the menu is filtered by, as the page receives them. */
function menuPermissions(User $user): array
{
    $method = new ReflectionMethod(HandleInertiaRequests::class, 'resolvedPermissions');

    return $method->invoke(app(HandleInertiaRequests::class), $user->fresh())->all();
}

it('offers the roles the company uses and none of the retired or not-yet-used ones', function () {
    $offered = app(CompanyRoleService::class)->assignable()->pluck('name')->sort()->values()->all();

    expect($offered)->toBe(['CEO', 'Marketing Manager', 'Support Manager'])
        ->and(array_intersect($offered, CompanyRoleCatalogue::RETIRED))->toBe([]);
});

it('signs each role in on its own home page, which opens', function (string $roleName) {
    $user = staffWith($roleName);
    $home = route(CompanyRoleCatalogue::roles()[$roleName]['home']);

    $this->post('/company/login', ['email' => $user->email, 'password' => 'a-long-password-2026'])->assertRedirect($home);

    $this->actingAs($user->fresh())->get($home)->assertOk();
})->with(fn () => array_keys(CompanyRoleCatalogue::roles()));

it('opens every page its menu offers the role', function (string $roleName) {
    $user = staffWith($roleName);
    setPermissionsTeamId(CompanyRoleService::TEAM);
    $held = menuPermissions($user);

    $refused = [];

    foreach (menuDestinations() as $item) {
        if ($item['permission'] !== null && ! in_array($item['permission'], $held, true)) {
            continue;
        }

        $status = $this->actingAs($user->fresh())->get($item['href'])->getStatusCode();

        if ($status !== 200) {
            $refused[] = "{$item['href']} ({$status})";
        }
    }

    expect($refused)->toBe([]);
})->with(fn () => array_keys(CompanyRoleCatalogue::roles()));

it('takes somebody without the dashboard to their own home instead of refusing them', function () {
    $user = staffWith('Support Executive');

    $this->actingAs($user)
        ->get(route('company.dashboard'))
        ->assertRedirect(route('company.home.support'));
});

it('starts somebody with no role on their calendar', function () {
    $user = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);

    expect(app(CompanyHome::class)->routeName($user))->toBe('company.calendar');
});
