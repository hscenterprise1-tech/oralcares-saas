<?php

declare(strict_types=1);

use App\Support\Company\CompanyRoleCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/*
 * Permission hygiene, held as tests so it cannot drift (permission matrix findings P1 to P3, and test 3 of its section 9).
 *
 *  - Every permission a Company route is gated on is defined: a gate typo would otherwise fail open to nobody or to everybody.
 *  - Every permission a catalogue role holds exists in the permission table.
 *  - The permissions that exist and that nothing in the code enforces are listed, exactly. They give a false sense of
 *    control; they are neither removed nor wired here (that changes who can do what, so it is a decision), and a NEW one
 *    appearing fails this test.
 */
function hygienePermissions(): array
{
    return array_column(json_decode(file_get_contents(__DIR__.'/../../Fixtures/CompanyRoles/dev_permissions_snapshot_2026-12-24.json'), true)['permissions'], 'holders', 'name');
}

/** Source that decides access: everything except the places that only *give* permissions to roles. */
function hygieneSources(): array
{
    $files = [];

    foreach (['app', 'routes', 'resources/js'] as $dir) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir), FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', $file->getPathname());

            if (preg_match('/\.(php|tsx?|ts)$/', $path) && ! preg_match('#(CompanyRoleCatalogue\.php|CompanyPermissionGuide\.php|CrmRolePermissionSeeder|/database/seeders/|/node_modules/|/build/)#', $path)) {
                $files[$path] = file_get_contents($path);
            }
        }
    }

    return $files;
}

it('gates every Company route on something that exists', function () {
    $defined = array_keys(hygienePermissions());
    $unknown = [];

    foreach (Route::getRoutes() as $route) {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'can:') || ! str_starts_with($route->uri(), 'company/')) {
                continue;
            }

            $parts = explode(',', substr($middleware, 4));
            $ability = $parts[0];

            /* A policy ability on a model ("viewAny,App\Models\Lead", "view,organization") is checked by the policy, not by name. */
            if (count($parts) > 1 || in_array($ability, $defined, true) || Gate::has($ability)) {
                continue;
            }

            $unknown[$ability] = $route->uri();
        }
    }

    expect($unknown)->toBe([]);
});

it('only gives a catalogue role permissions that exist', function () {
    $defined = array_keys(hygienePermissions());
    $missing = [];

    foreach (CompanyRoleCatalogue::roles() as $role => $definition) {
        foreach (array_diff($definition['permissions'], $defined) as $permission) {
            $missing[] = "{$role}: {$permission}";
        }
    }

    expect($missing)->toBe([]);
});

it('knows exactly which defined permissions no code enforces', function () {
    $sources = hygieneSources();
    $unreferenced = [];

    foreach (array_keys(hygienePermissions()) as $name) {
        $found = false;

        foreach ($sources as $text) {
            if (str_contains($text, "'{$name}'") || str_contains($text, "\"{$name}\"") || str_contains($text, 'can:'.$name)) {
                $found = true;

                break;
            }
        }

        if (! $found) {
            $unreferenced[] = $name;
        }
    }

    $recorded = json_decode(file_get_contents(__DIR__.'/../../Fixtures/CompanyRoles/unreferenced_permissions.json'), true);

    expect($unreferenced)->toEqualCanonicalizing($recorded);
});

it('has decided what to do with every permission nothing enforces (R4)', function () {
    $recorded = json_decode(file_get_contents(__DIR__.'/../../Fixtures/CompanyRoles/unreferenced_permissions.json'), true);
    $decided = [...array_keys(CompanyRoleCatalogue::SUPERSEDED), ...CompanyRoleCatalogue::UNUSED, ...CompanyRoleCatalogue::LEGACY_ONLY];

    /* Nothing is left undecided, and nothing is decided that is not so. */
    expect($decided)->toEqualCanonicalizing($recorded);
});

it('retires a superseded permission without changing anyone\'s access', function () {
    $roles = CompanyRoleCatalogue::roles();

    $changes = [];

    foreach (CompanyRoleCatalogue::SUPERSEDED as $old => $successor) {
        foreach ($roles as $name => $definition) {
            if (in_array($old, $definition['permissions'], true) && ! in_array($successor, $definition['permissions'], true)) {
                $changes[] = "{$name} holds {$old} but not {$successor}";
            }
        }
    }

    expect($changes)->toBe([]);
});

it('holds nothing in the catalogue that is marked unused or held only by retired roles', function () {
    $held = collect(CompanyRoleCatalogue::roles())->flatMap(fn (array $role) => $role['permissions'])->unique()->all();

    expect(array_intersect([...CompanyRoleCatalogue::UNUSED, ...CompanyRoleCatalogue::LEGACY_ONLY], $held))->toBe([]);
});

it('enforces what the approved catalogue says the CRM Manager keeps: the CRM settings and lead imports', function () {
    expect(array_diff(['manage-crm-settings', 'manage-lead-imports'], CompanyRoleCatalogue::roles()['CRM Manager']['permissions']))->toBe([]);

    foreach (['manage-crm-settings', 'manage-lead-imports'] as $permission) {
        $enforced = false;

        foreach (hygieneSources() as $text) {
            $enforced = $enforced || str_contains($text, "'{$permission}'");
        }

        expect($enforced)->toBeTrue("{$permission} is held by the CRM Manager and must be enforced somewhere");
    }
});

it('keeps the four naming conventions from growing', function () {
    $names = array_keys(hygienePermissions());
    $count = fn (callable $test) => count(array_filter($names, $test));

    /* Recorded 24 Dec 2026: kebab (view-leads), dotted (leads.view), snake (view_crm), spaced (view own leads). A new permission uses kebab-case. */
    expect($count(fn (string $n) => str_contains($n, ' ')))->toBe(6)
        ->and($count(fn (string $n) => (bool) preg_match('/^[a-z]+_[a-z_]+$/', $n)))->toBe(6)
        ->and($count(fn (string $n) => (bool) preg_match('/^[a-z]+(-[a-z0-9]+)+$/', $n)))->toBe(79)
        ->and($count(fn (string $n) => (bool) preg_match('/^[a-z_]+\.[a-z_.]+$/', $n)))->toBe(86);
});
