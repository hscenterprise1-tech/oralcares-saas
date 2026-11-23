<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What buying the add-on actually grants.
     *
     * The catalogue was a sales list only: nothing connected a quoted add-on to
     * a limit. `entitlement` names the one thing the limit checks already
     * count — `additional_doctors`, `additional_staff`, `additional_users`,
     * `extra_branch`, `extra_storage`, or `module:<feature key>` — and is null
     * for a service that grants no limit, such as an AMC.
     */
    public function up(): void
    {
        Schema::table('company_package_addons', function (Blueprint $table) {
            $table->string('entitlement')->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('company_package_addons', function (Blueprint $table) {
            $table->dropColumn('entitlement');
        });
    }
};
