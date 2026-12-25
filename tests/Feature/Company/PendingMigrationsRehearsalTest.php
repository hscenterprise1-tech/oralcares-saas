<?php

declare(strict_types=1);

use App\Models\CompanyEmployee;
use App\Models\Organization;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\Support\Company\CompanyRoleCatalogue;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * The migrations prepared for Phase 4 live in docs/audit/phase-4-pending-migrations and are not run on any real
 * database. They are rehearsed here, on the throwaway in-memory database every test gets, so that what is handed over
 * for approval is known to apply, to hold its rules and to reverse.
 */
function pendingMigration(string $name): object
{
    return require base_path("docs/audit/phase-4-pending-migrations/{$name}.php");
}

it('applies the approval-limit tables, holds their rules and reverses cleanly', function () {
    $migration = pendingMigration('2026_12_25_100000_create_approval_limit_and_maker_checker_tables');
    expect(Schema::hasTable('approval_limits'))->toBeFalse('the tables are prepared, not part of the application yet');

    $migration->up();

    expect(Schema::hasTable('approval_limits'))->toBeTrue()
        ->and(Schema::hasTable('approval_requests'))->toBeTrue()
        ->and(Schema::hasTable('approval_decisions'))->toBeTrue()
        ->and(Schema::hasColumns('approval_limits', ['kind', 'subject_type', 'subject', 'max_amount_minor', 'second_approver_above_minor', 'effective_from', 'effective_to', 'supersedes_id', 'set_by']))->toBeTrue()
        ->and(Schema::hasColumn('approval_limits', 'updated_at'))->toBeFalse('a limit is replaced by a newer row, never edited');

    $owner = User::factory()->create();
    $maker = User::factory()->create();
    $checker = User::factory()->create();
    $limit = ['kind' => 'expense', 'subject_type' => 'role', 'subject' => 'Finance Manager', 'max_amount_minor' => 5_000_000, 'effective_from' => '2026-12-25 00:00:00', 'set_by' => $owner->id, 'created_at' => now()];
    DB::table('approval_limits')->insert($limit);

    /* The same limit cannot be written twice for the same moment: the history has one row per version. */
    expect(fn () => DB::table('approval_limits')->insert($limit))->toThrow(QueryException::class);

    $requestId = DB::table('approval_requests')->insertGetId(['kind' => 'expense', 'subject_type' => 'company_expense', 'subject_id' => 1, 'amount_minor' => 800_000, 'maker_id' => $maker->id, 'requested_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('approval_decisions')->insert(['approval_request_id' => $requestId, 'checker_id' => $checker->id, 'decision' => 'approve', 'decided_at' => now()]);

    /* One decision per checker per request. */
    expect(fn () => DB::table('approval_decisions')->insert(['approval_request_id' => $requestId, 'checker_id' => $checker->id, 'decision' => 'reject', 'decided_at' => now()]))->toThrow(QueryException::class);

    $migration->down();

    expect(Schema::hasTable('approval_limits'))->toBeFalse()
        ->and(Schema::hasTable('approval_requests'))->toBeFalse()
        ->and(Schema::hasTable('approval_decisions'))->toBeFalse();
});

it('gives the holder of a retired role its replacement and takes nothing away', function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $provider = Organization::factory()->provider()->create();
    $roles = app(CompanyRoleService::class);
    $holder = User::factory()->create(['organization_id' => $provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $holder->id]);
    $retired = Role::findOrCreate('Support', 'web');
    setPermissionsTeamId(0);
    $holder->assignRole($retired);

    pendingMigration('2026_12_25_100100_map_legacy_company_roles_to_catalogue_roles')->up();

    expect($roles->heldBy($holder)->pluck('name')->sort()->values()->all())->toBe(['Support', 'Support Executive']);
});

it('deletes only permissions nobody holds and nothing enforces, and brings them back on the way down', function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);

    foreach (CompanyRoleCatalogue::UNUSED as $name) {
        Permission::findOrCreate($name, 'web');
    }

    $held = Permission::findOrCreate('view-branches', 'web');
    Role::findByName('HR Manager', 'web')->givePermissionTo($held);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $migration = pendingMigration('2026_12_25_100200_retire_unused_company_permissions');
    $migration->up();

    $left = Permission::query()->whereIn('name', CompanyRoleCatalogue::UNUSED)->pluck('name')->all();

    expect($left)->toBe(['view-branches'], 'a permission somebody holds is never deleted');

    $migration->down();

    expect(Permission::query()->whereIn('name', CompanyRoleCatalogue::UNUSED)->count())->toBe(count(CompanyRoleCatalogue::UNUSED));
});
