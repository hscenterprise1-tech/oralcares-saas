<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Setting the support response targets gets its own permission.
 *
 * It used to come with `manage-support`, which also belongs to the people who
 * answer tickets, so they could move the deadlines they are measured against.
 * This only adds: it grants the new permission to the jobs that run a desk.
 */
return new class extends Migration
{
    private const PERMISSION = 'manage-support-targets';

    private const ROLES = [
        'CEO', 'Super Admin', 'Operations Manager', 'Customer Success Manager', 'Support Manager',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::findOrCreate(self::PERMISSION, 'web');

        Role::query()->whereIn('name', self::ROLES)->where('guard_name', 'web')->get()
            ->each(fn (Role $role) => $role->givePermissionTo(self::PERMISSION));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()->where('name', self::PERMISSION)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
