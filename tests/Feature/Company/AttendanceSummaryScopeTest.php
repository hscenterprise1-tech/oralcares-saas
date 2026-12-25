<?php

declare(strict_types=1);

use App\Models\CompanyEmployee;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * The figures at the top of the attendance page must be counted over the people the reader may see, the same people as the
 * list beneath them. They used to count the whole company for everyone, so a Finance Executive could read the company's
 * headcount and how many were in today while seeing only their own row below.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
});

function attendanceStaff(string $roleName): User
{
    $user = User::factory()->create(['user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);
    app(CompanyRoleService::class)->assign($user, Role::findByName($roleName, 'web'));
    setPermissionsTeamId(0);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function attendanceSummaryFor(User $user): array
{
    $response = test()->actingAs($user)->get(route('company.people.attendance.index'))->assertOk();
    $props = $response->original->getData()['page']['props'];

    return ['summary' => $props['summary'], 'rows' => count($props['records'])];
}

it('counts only their own record for someone without the attendance permission', function () {
    $executive = attendanceStaff('Finance Executive');
    CompanyEmployee::factory()->count(6)->create();

    $seen = attendanceSummaryFor($executive);

    expect($seen['summary']['headcount'])->toBe(1);
});

it('counts the whole company for someone who holds the attendance permission', function () {
    $hr = attendanceStaff('HR Manager');
    CompanyEmployee::factory()->count(6)->create();

    $seen = attendanceSummaryFor($hr);

    expect($seen['summary']['headcount'])->toBe(CompanyEmployee::query()->count());
});

it('counts a manager over themselves and their direct reports', function () {
    $manager = attendanceStaff('Sales Manager');
    $managerEmployee = CompanyEmployee::query()->where('user_id', $manager->id)->firstOrFail();
    CompanyEmployee::factory()->count(2)->create(['manager_id' => $managerEmployee->id]);
    CompanyEmployee::factory()->count(4)->create();

    expect(attendanceSummaryFor($manager)['summary']['headcount'])->toBe(3);
});
