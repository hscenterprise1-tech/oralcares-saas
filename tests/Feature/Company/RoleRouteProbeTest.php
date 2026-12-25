<?php

declare(strict_types=1);

use App\Models\CompanyEmployee;
use App\Models\Organization;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\Support\Company\CompanyHome;
use App\Support\Company\CompanyRoleCatalogue;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * The role-by-route probe, regenerated from today's route table (the 9 December probe was a snapshot).
 *
 * All 31 roles in the database: the 18 of the Company role catalogue, the 9 retired legacy names and the 4 clinic-side
 * roles. Each is given to a company user and that user asks, over HTTP, for every parameter-free Company page. Held to:
 *
 *   1. No page answers with a server error for any role.
 *   2. A page behind a `can:` gate is refused (403) exactly when the gate refuses that user, and opened when it does not.
 *   3. A role's landing page opens.
 *   4. The retired and clinic-side roles open only what they are recorded as opening (a snapshot): a change that opens a
 *      new page to a role nobody is supposed to hold fails here and must be a decision, not an accident.
 *
 * Retired and clinic-side roles are given the permissions they hold in the development database (a SELECT of
 * 24 December 2026, kept as a fixture). Nothing is granted to them automatically.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create();
});

/** @return array{retired: array<string, list<string>>, clinic: array<string, list<string>>} */
function probeSnapshot(): array
{
    return json_decode(file_get_contents(__DIR__.'/../../Fixtures/CompanyRoles/dev_roles_snapshot_2026-12-24.json'), true, flags: JSON_THROW_ON_ERROR);
}

function probeUser(string $role): User
{
    setPermissionsTeamId(0);
    $snapshot = probeSnapshot();
    $legacy = $snapshot['retired'][$role] ?? $snapshot['clinic'][$role] ?? null;

    if ($legacy !== null && ! Role::query()->where('name', $role)->where('guard_name', 'web')->exists()) {
        $made = Role::create(['name' => $role, 'guard_name' => 'web']);
        $made->syncPermissions(array_map(fn (string $name) => Permission::findOrCreate($name, 'web'), $legacy));
    }

    $user = User::factory()->create(['organization_id' => test()->provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);

    $assigned = Role::query()->where('name', $role)->where('guard_name', 'web')->firstOrFail();
    /* A retired or clinic-side role can no longer be given through the service (R7), but accounts that already hold one exist, and the probe must see what they open. */
    $legacy !== null ? $user->assignRole($assigned) : app(CompanyRoleService::class)->assign($user, $assigned);
    setPermissionsTeamId(0);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

/**
 * Every parameter-free GET page of the Company portal, with the `can:` gates on it.
 *
 * @return list<array{uri: string, gates: list<array{ability: string, arguments: list<string>}>}>
 */
function probeRoutes(): array
{
    $routes = [];

    foreach (Route::getRoutes() as $route) {
        /** @var RoutingRoute $route */
        $uri = $route->uri();

        if (! in_array('GET', $route->methods(), true) || ! str_starts_with($uri, 'company/') || str_contains($uri, '{')) {
            continue;
        }

        $gates = [];

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                $parts = explode(',', substr($middleware, 4));
                $gates[] = ['ability' => array_shift($parts), 'arguments' => $parts];
            }
        }

        $routes[$uri] = ['uri' => '/'.$uri, 'gates' => $gates];
    }

    ksort($routes);

    return array_values($routes);
}

function probeGateAllows(User $user, array $gates): bool
{
    foreach ($gates as $gate) {
        if (Gate::forUser($user)->denies($gate['ability'], $gate['arguments'])) {
            return false;
        }
    }

    return true;
}

$allRoles = fn () => [
    ...array_keys(CompanyRoleCatalogue::roles()),
    ...array_keys(probeSnapshot()['retired']),
    ...array_keys(probeSnapshot()['clinic']),
];

it('has exactly the 31 roles the database holds: 18 in the catalogue, 9 retired and 4 clinic-side', function () {
    $snapshot = probeSnapshot();

    expect(count(CompanyRoleCatalogue::roles()))->toBe(18)
        ->and(array_keys($snapshot['retired']))->toEqualCanonicalizing(CompanyRoleCatalogue::RETIRED)
        ->and(array_keys($snapshot['clinic']))->toEqualCanonicalizing(['Billing Staff', 'Clinic Admin', 'Doctor', 'Receptionist'])
        ->and(count($snapshot['retired']) + count($snapshot['clinic']) + 18)->toBe(31)
        ->and(array_keys($snapshot['catalogue_in_dev']))->toEqualCanonicalizing(array_keys(CompanyRoleCatalogue::roles()));
});

it('answers every page without a server error and refuses exactly what the gate refuses', function (string $role) {
    $user = probeUser($role);
    $statuses = [];
    $wrong = [];

    foreach (probeRoutes() as $route) {
        $response = $this->actingAs($user)->get($route['uri']);
        $status = $response->getStatusCode();
        $location = $response->headers->get('Location');
        unset($response);
        $statuses[$route['uri']] = $status;

        if ($status >= 500) {
            $wrong[] = "{$route['uri']} answered {$status}";

            continue;
        }

        if ($route['gates'] !== []) {
            $allowed = probeGateAllows($user, $route['gates']);

            if ($allowed && $status === 403) {
                $wrong[] = "{$route['uri']} refused a role its gate admits";
            }

            /* The dashboard address is the one page a refused person is not refused at: they are taken to their own home. */
            $refusal = $route['uri'] === '/company/dashboard' ? 302 : 403;

            if (! $allowed && $status !== $refusal) {
                $wrong[] = "{$route['uri']} answered {$status} to a role its gate refuses";
            }

            if (! $allowed && $route['uri'] === '/company/dashboard' && $location !== app(CompanyHome::class)->url($user)) {
                $wrong[] = 'the dashboard sent a refused role somewhere other than its own home';
            }
        }
    }

    expect($wrong)->toBe([]);

    /* The retired and clinic-side roles open only what is recorded: a snapshot, so a new grant is a decision and not an accident. */
    if (! array_key_exists($role, CompanyRoleCatalogue::roles())) {
        $opened = array_keys(array_filter($statuses, fn (int $status) => $status === 200));
        $path = __DIR__.'/../../Fixtures/CompanyRoles/non_catalogue_open_pages.json';
        $recorded = file_exists($path) ? json_decode(file_get_contents($path), true) : [];

        if (getenv('GENERATE_PROBE_SNAPSHOT') === '1') {
            $recorded[$role] = $opened;
            ksort($recorded);
            file_put_contents($path, json_encode($recorded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        expect($recorded)->toHaveKey($role)->and($opened)->toBe($recorded[$role] ?? []);
    }
})->with($allRoles);

it('opens each catalogue role\'s landing page', function (string $role) {
    $user = probeUser($role);
    $url = app(CompanyHome::class)->url($user);

    $this->actingAs($user)->get($url)->assertOk();
})->with(fn () => array_keys(CompanyRoleCatalogue::roles()));

it('never opens a single Company page to a clinic user, whatever clinic role they hold', function (string $role) {
    setPermissionsTeamId(0);
    $snapshot = probeSnapshot();
    $made = Role::query()->where('name', $role)->where('guard_name', 'web')->first()
        ?? Role::create(['name' => $role, 'guard_name' => 'web']);
    $made->syncPermissions(array_map(fn (string $name) => Permission::findOrCreate($name, 'web'), $snapshot['clinic'][$role]));
    $clinicUser = User::factory()->create(['user_type' => UserType::ClinicUser]);
    $clinicUser->assignRole($made);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $opened = [];

    foreach (probeRoutes() as $route) {
        $status = $this->actingAs($clinicUser)->get($route['uri'])->getStatusCode();

        if ($status === 200) {
            $opened[] = $route['uri'];
        }
    }

    /* The only pages a clinic user can read are the public ones every visitor can: sign-in, the error pages and the notices. */
    expect(array_values(array_diff($opened, ['/company/browser-unsupported', '/company/error/403', '/company/error/404', '/company/error/500', '/company/login', '/company/maintenance', '/company/offline', '/company/session-expired', '/company/session-timeout', '/company/unauthorized'])))->toBe([]);
})->with(['Billing Staff', 'Clinic Admin', 'Doctor', 'Receptionist']);
