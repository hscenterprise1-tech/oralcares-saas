<?php

use App\ClinicPermission;
use App\ClinicRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Stock for one clinic. An item's code was unique across every clinic,
     * so two clinics could not both use `COMPOSITE-A2`: it is now unique
     * within a clinic. Each stock movement also records who made it (the
     * login, not only an employee record), the supplier, what it cost, the
     * invoice it came with and why a correction was made. The standard
     * roles get the new stock permissions (a clinic's owner may still change
     * them under Roles & permissions). Nothing is deleted; safe to run again.
     */
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropUnique(['sku']);
            $table->unique(['clinic_id', 'sku'], 'inventory_items_clinic_sku_unique');
        });

        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->foreignId('created_by_user_id')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->after('created_by_user_id')->constrained('inventory_vendors')->nullOnDelete();
            $table->decimal('unit_cost', 10, 2)->nullable()->after('vendor_id');
            $table->string('invoice_reference', 80)->nullable()->after('unit_cost');
            $table->string('reason', 60)->nullable()->after('invoice_reference');
            $table->index(['clinic_id', 'branch_id', 'created_at'], 'inventory_tx_clinic_branch_time');
        });

        $this->grant(true);
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropIndex('inventory_tx_clinic_branch_time');
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropConstrainedForeignId('vendor_id');
            $table->dropColumn(['unit_cost', 'invoice_reference', 'reason']);
        });

        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropUnique('inventory_items_clinic_sku_unique');
            $table->unique('sku');
        });

        $this->grant(false);
    }

    private function grant(bool $give): void
    {
        $grants = [
            ClinicRole::ClinicAdmin->value => [ClinicPermission::InventoryView, ClinicPermission::InventoryUse, ClinicPermission::InventoryManage],
            ClinicRole::Doctor->value => [ClinicPermission::InventoryView, ClinicPermission::InventoryUse],
            ClinicRole::Receptionist->value => [ClinicPermission::InventoryView],
        ];

        setPermissionsTeamId(null);
        foreach ($grants as $roleName => $permissions) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->whereNull('branch_id')->first();
            if (! $role) {
                continue;
            }
            foreach ($permissions as $case) {
                $permission = Permission::firstOrCreate(['name' => $case->value, 'guard_name' => 'web']);
                if ($give) {
                    $role->hasPermissionTo($permission) || $role->givePermissionTo($permission);
                } else {
                    $role->hasPermissionTo($permission) && $role->revokePermissionTo($permission);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
