<?php

use App\OrganizationRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Marketing records added by a user with no organisation of their own were
     * saved without one, so pages and automations scoped to the company left
     * them out. File them under the company.
     */
    public function up(): void
    {
        $companyId = DB::table('organizations')
            ->where('role', OrganizationRole::Provider->value)
            ->orderBy('id')
            ->value('id');

        if ($companyId === null) {
            return;
        }

        foreach (['marketing_contacts', 'marketing_contact_imports', 'marketing_audiences', 'marketing_campaigns', 'marketing_automations'] as $table) {
            DB::table($table)->whereNull('organization_id')->update(['organization_id' => $companyId]);
        }
    }

    /** The missing value carried no information, so there is nothing to restore. */
    public function down(): void {}
};
