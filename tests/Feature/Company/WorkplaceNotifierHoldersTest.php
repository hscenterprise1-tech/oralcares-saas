<?php

declare(strict_types=1);

use App\Models\CompanyEmployee;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\Services\Finance\ExpenseService;
use App\Services\People\WorkplaceNotifier;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * Who holds a permission, as the notifier and the expense screen ask it. The lookup reads every person's roles and
 * permissions ahead of asking, so what it answers must be exactly what asking one person at a time would answer.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
});

function holderStaff(): User
{
    $user = User::factory()->create(['user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);

    return $user;
}

function forgetHolderCache(): void
{
    setPermissionsTeamId(CompanyRoleService::TEAM);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

it('finds a holder who has the permission through a role', function () {
    $staff = holderStaff();
    $role = Role::findOrCreate('Expense Approver (test)', 'web');
    $role->givePermissionTo(Permission::findOrCreate('approve-expenses', 'web'));
    app(CompanyRoleService::class)->assign($staff, $role);
    forgetHolderCache();

    $notifier = app(WorkplaceNotifier::class);

    expect($notifier->holders('approve-expenses')->pluck('id')->all())->toBe([$staff->id])
        ->and($notifier->hasHolder('approve-expenses'))->toBeTrue();
});

it('finds a holder who has the permission directly', function () {
    $staff = holderStaff();
    setPermissionsTeamId(CompanyRoleService::TEAM);
    $staff->givePermissionTo(Permission::findOrCreate('approve-expenses', 'web'));
    forgetHolderCache();

    expect(app(WorkplaceNotifier::class)->holders('approve-expenses')->pluck('id')->all())->toBe([$staff->id]);
});

it('does not count someone who lacks the permission, or the person excluded', function () {
    $staff = holderStaff();
    forgetHolderCache();

    $notifier = app(WorkplaceNotifier::class);

    expect($notifier->holders('approve-expenses'))->toBeEmpty()
        ->and($notifier->hasHolder('approve-expenses'))->toBeFalse();

    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    /* A master admin passes every check, so is a holder — unless they are the one being excluded. */
    expect($notifier->hasHolder('approve-expenses'))->toBeTrue()
        ->and($notifier->hasHolder('approve-expenses', $admin->id))->toBeFalse()
        ->and($notifier->holders('approve-expenses', $admin->id))->toBeEmpty();
});

it('lets the master admin approve their own expense only while nobody else can', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $service = app(ExpenseService::class);

    expect($service->maySelfApprove($admin))->toBeTrue();

    $staff = holderStaff();
    $role = Role::findOrCreate('Expense Approver (test)', 'web');
    $role->givePermissionTo(Permission::findOrCreate('approve-expenses', 'web'));
    app(CompanyRoleService::class)->assign($staff, $role);
    forgetHolderCache();

    expect($service->maySelfApprove($admin))->toBeFalse()
        ->and($service->maySelfApprove($staff))->toBeFalse();
});
