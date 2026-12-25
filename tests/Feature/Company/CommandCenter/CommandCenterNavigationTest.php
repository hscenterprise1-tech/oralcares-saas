<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CompanyEmployee;
use App\Models\Organization;
use App\Models\User;
use App\Services\CommandCenter\CommandCenterAccess;
use App\Services\CompanyRoleService;
use App\Support\Company\CompanyRoleCatalogue;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * Where the Command Center is offered, and to whom.
 *
 * It is offered in three places — the Admin menu (and the mobile sheet built from the same list), the command palette
 * and a shortcut on the Dashboard. None of them keeps its own copy of the rule. The gate asks for four permissions at
 * once and a navigation entry carries one string, so the server puts the gate's own name into the signed-in user's
 * permission list when — and only when — the gate would admit them; every surface asks the shared guard for that name.
 *
 * What these tests prove, role by role: the name is present exactly when the page opens, so nobody is shown an entry
 * the route refuses and nobody who may open the page is left without one. The route itself is the protection; hiding
 * an entry is only courtesy, so direct requests are walked too.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create();
});

function ccnStaff(string $roleName): User
{
    $user = User::factory()->create(['organization_id' => test()->provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);
    setPermissionsTeamId(0);
    app(CompanyRoleService::class)->assign($user, Role::findByName($roleName, 'web'));
    setPermissionsTeamId(0);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

/** @param  list<string>  $permissions */
function ccnStaffWith(array $permissions): User
{
    setPermissionsTeamId(0);
    $user = User::factory()->create(['organization_id' => test()->provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);

    foreach ($permissions as $name) {
        $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }

    return $user;
}

/**
 * The permission list a signed-in user's every Company page carries, which is what the menus read.
 *
 * My Space is open to every employee, so it is the page that can be loaded for any role — including the ones the
 * Dashboard itself would refuse.
 *
 * @return list<string>
 */
function ccnSharedPermissions(User $user): array
{
    $props = test()->actingAs($user)->get(route('company.me.index'))->assertOk()->viewData('page')['props'];

    return array_values($props['auth']['user']['permissions']);
}

/** The source of a front-end file, so the join between it and the server can be asserted. */
function ccnSource(string $path): string
{
    return File::get(base_path($path));
}

dataset('ccn roles', fn () => array_keys(CompanyRoleCatalogue::roles()));

/* ═════════════ 1. the menus' permission list, role by role ═════════════ */

it('puts the entry in the shared permission list of exactly the roles whose page opens', function (string $role) {
    $user = ccnStaff($role);
    $admitted = in_array($role, ['CEO', 'Super Admin'], true);

    expect(in_array(CommandCenterAccess::GATE, ccnSharedPermissions($user), true))->toBe($admitted);

    /* The entry and the page agree: present means the route opens, absent means it refuses. */
    $response = $this->actingAs($user)->get(route('company.command-center.index'));
    $admitted ? $response->assertOk() : $response->assertForbidden();
})->with('ccn roles');

it('gives the master admin the entry and keeps the super-admin signal the guard reads', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    $props = $this->actingAs($admin)->get(route('company.dashboard'))->assertOk()->viewData('page')['props'];

    expect($props['auth']['user']['is_super_admin'])->toBeTrue()
        ->and($props['auth']['user']['permissions'])->toContain(CommandCenterAccess::GATE);
});

it('gives the entry to someone holding all four authorities and to nobody holding three', function () {
    $all = ccnStaffWith(CommandCenterAccess::REQUIRED_PERMISSIONS);

    expect(ccnSharedPermissions($all))->toContain(CommandCenterAccess::GATE);

    foreach (CommandCenterAccess::REQUIRED_PERMISSIONS as $missing) {
        $three = ccnStaffWith(array_values(array_diff(CommandCenterAccess::REQUIRED_PERMISSIONS, [$missing])));

        expect(ccnSharedPermissions($three))->not->toContain(CommandCenterAccess::GATE, "held without {$missing}");
        $this->actingAs($three)->get(route('company.command-center.index'))->assertForbidden();
    }
});

it('does not add the entry for a clinic user or for a user with no permissions at all', function () {
    $resolve = fn (User $user): array => collect((new ReflectionMethod(HandleInertiaRequests::class, 'resolvedPermissions'))
        ->invoke(app(HandleInertiaRequests::class), $user))->all();

    $clinicUser = User::factory()->create(['user_type' => UserType::ClinicUser]);
    $bare = ccnStaffWith([]);

    expect($resolve($clinicUser))->not->toContain(CommandCenterAccess::GATE)
        ->and($resolve($bare))->not->toContain(CommandCenterAccess::GATE);
});

/* ═════════════ 2. direct addresses, however they are asked for ═════════════ */

it('refuses a direct request for the page or an action in every shape a client can send', function (string $role) {
    if (in_array($role, ['CEO', 'Super Admin'], true)) {
        expect(true)->toBeTrue();

        return;
    }

    $user = ccnStaff($role);

    /* A plain request, a JSON client and an Inertia visit all get the same refusal. */
    $this->actingAs($user)->get(route('company.command-center.index'))->assertForbidden();
    $this->actingAs($user)->getJson(route('company.command-center.index'))->assertForbidden();
    $this->actingAs($user)->withHeaders([
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/')),
    ])->get(route('company.command-center.index'))->assertForbidden();

    /* The query that asks for fresh figures does not change the answer. */
    $this->actingAs($user)->get(route('company.command-center.index', ['fresh' => 1, 'period' => 'month']))->assertForbidden();

    foreach (['acknowledge', 'assign', 'resolve', 'reopen'] as $action) {
        $this->actingAs($user)->postJson(route("company.command-center.alerts.{$action}"), ['ref' => 'payments.late_bills', 'note' => 'x', 'assignee_id' => $user->id])->assertForbidden();
    }
})->with('ccn roles');

it('asks a guest to sign in rather than showing or hiding anything', function () {
    /* The application sends a guest to sign in whatever the client asked for; none of it is ever served. */
    $this->get(route('company.command-center.index'))->assertRedirect();

    expect($this->getJson(route('company.command-center.index'))->status())->toBeIn([302, 401])
        ->and($this->postJson(route('company.command-center.alerts.acknowledge'), ['ref' => 'payments.late_bills'])->status())->toBeIn([302, 401]);
});

/* ═════════════ 3. one declaration, three surfaces, one rule ═════════════ */

it('declares the Command Center once, first in the Admin menu, under the gate\'s own name', function () {
    $registry = ccnSource('resources/js/ovs/layouts/sidebar-configs.ts');

    preg_match('/export const COMPANY_MODULES[^\n]*\n(.*?)\n\];/s', $registry, $modules);
    expect($modules)->not->toBeEmpty();

    /* One destination: nothing else in the registry points at the page. */
    expect(substr_count($modules[1], '/company/command-center'))->toBe(1);

    preg_match("/\{ id: 'admin-command-center'[^\n]*\},/", $modules[1], $entry);
    expect($entry)->not->toBeEmpty();

    expect($entry[0])
        ->toContain("label: 'Command Center'")
        ->toContain("href: '/company/command-center'")
        ->toContain("permission: '".CommandCenterAccess::GATE."'")
        ->toContain("paletteLabel: 'Go to Command Center'");

    /* First in the Admin pillar, which is where a primary entry belongs. */
    preg_match("/id: 'admin',.*?items: \[\s*(?:\/\*.*?\*\/\s*)?\{ id: '([^']+)'/s", $modules[1], $first);
    expect($first[1] ?? null)->toBe('admin-command-center');
});

it('points the entry at a route the gate itself guards', function () {
    $route = Route::getRoutes()->getByName('company.command-center.index');

    expect('/'.$route->uri())->toBe('/company/command-center')
        ->and($route->gatherMiddleware())->toContain('can:'.CommandCenterAccess::GATE)
        ->and(CommandCenterAccess::GATE)->toBe('company.command-center');
});

it('keeps the floating rails, the shell and the menu components as they were', function () {
    /*
     * The entry joins the registry and nothing else. The rails list ids, so it is on none of them; the header menu,
     * the mobile sheet, the rail, the bell and the messages popup are built from the registry and name no page.
     */
    $registry = ccnSource('resources/js/ovs/layouts/sidebar-configs.ts');
    preg_match('/export const COMPANY_WORKSPACES[^\n]*\n(.*?)\n\];/s', $registry, $rails);

    expect($rails[1])->not->toContain('admin-command-center')
        ->and($rails[1])->not->toContain('command-center');

    foreach (['CrmShell', 'CrmModuleNav', 'CrmNotificationBell', 'CrmMessagesPopup', 'CrmFlash', 'CrmCanvas'] as $file) {
        expect(ccnSource("resources/js/pages/Company/design/{$file}.tsx"))->not->toContain('command-center', "{$file} names the page");
    }
});

it('puts the palette action on the shared guard, labelled as an action', function () {
    $palette = ccnSource('resources/js/pages/Company/design/CrmCommandPalette.tsx');

    expect($palette)
        /* Projected from the registry, not listed beside it. */
        ->toContain('COMPANY_MODULES')
        ->toContain('label: item.paletteLabel ?? item.label')
        /* Filtered by the one guard every menu asks. */
        ->toContain('useNavAuthorization')
        ->toContain('allowed = DESTINATIONS.filter((item) => mayOpen(item.permission))')
        /* And it names no page of its own. */
        ->not->toContain('command-center');
});

it('puts the Dashboard shortcut on the same guard and keeps its own copy of nothing', function () {
    $dashboard = ccnSource('resources/js/pages/Company/Dashboard.tsx');

    expect($dashboard)
        ->toContain('Open Command Center')
        ->toContain('reach(route("company.command-center.index"))')
        /* useCanReach reads the registry's entry through useNavAuthorization. */
        ->toContain('useCanReach');

    /* It does not re-derive who may open the page. */
    foreach (CommandCenterAccess::REQUIRED_PERMISSIONS as $permission) {
        expect($dashboard)->not->toContain("'{$permission}'")->not->toContain("\"{$permission}\"");
    }

    expect($dashboard)->not->toContain('is_super_admin')->not->toContain('hasPermission');

    $reach = ccnSource('resources/js/pages/Company/design/useCanReach.ts');
    expect($reach)->toContain('useNavAuthorization')->toContain('EXECUTIVE_NAV_GROUPS');
});

it('leaves the Dashboard hero exactly as it was for someone who may not open the page', function () {
    /* The row layout is applied only when the shortcut is drawn, so nobody else's header changes. */
    $dashboard = ccnSource('resources/js/pages/Company/Dashboard.tsx');

    expect($dashboard)->toContain('${commandCenter ? "sm:flex-row sm:items-end sm:justify-between" : ""}')
        ->and($dashboard)->toContain('{commandCenter && (');
});

it('keeps the ordinary Dashboard serving its own role and carrying the entry only for the admitted', function () {
    $ceo = ccnStaff('CEO');
    $props = $this->actingAs($ceo)->get(route('company.dashboard'))->assertOk()->viewData('page')['props'];

    expect($props['auth']['user']['permissions'])->toContain(CommandCenterAccess::GATE, 'view executive dashboard');

    /* Holding the executive dashboard alone is not enough for the shortcut. */
    $dashboardOnly = ccnStaffWith(['view executive dashboard']);
    $props = $this->actingAs($dashboardOnly)->get(route('company.dashboard'))->assertOk()->viewData('page')['props'];

    expect($props['auth']['user']['permissions'])->toContain('view executive dashboard')->not->toContain(CommandCenterAccess::GATE);
});
