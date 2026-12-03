<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The three things that reach real customers or change who may be messaged
     * were all covered by being able to see Marketing: launching a campaign,
     * importing or deleting contacts, and suppressing or un-suppressing someone.
     * Each now has its own permission.
     *
     * So that nobody loses access on the day this runs, every role and every
     * person who holds `view-marketing` today is given the three. Tightening it
     * for a particular role is then a deliberate removal, not a surprise.
     */
    private const NEW = ['send-marketing-campaigns', 'manage-marketing-contacts', 'manage-marketing-compliance'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::NEW as $name) {
            Permission::findOrCreate($name, 'web');
        }

        if (! Permission::query()->where('name', 'view-marketing')->where('guard_name', 'web')->exists()) {
            return;
        }

        Role::query()->whereHas('permissions', fn ($query) => $query->where('name', 'view-marketing'))->get()
            ->each(fn (Role $role) => $role->givePermissionTo(self::NEW));

        /* People given view-marketing directly rather than through a role. */
        User::query()->whereHas('permissions', fn ($query) => $query->where('name', 'view-marketing'))->get()
            ->each(fn ($user) => $user->givePermissionTo(self::NEW));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        /* The permissions are left in place: removing them would silently revoke them from anyone who has since been given them on purpose. */
    }
};
