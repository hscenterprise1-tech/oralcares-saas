<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Campaigns created by a user with no organisation of their own were saved
     * without one, so pages scoped to the company left them out.
     */
    public function up(): void
    {
        DB::table('marketing_campaigns')
            ->whereNull('organization_id')
            ->update(['organization_id' => DB::raw('(select organization_id from marketing_audiences where marketing_audiences.id = marketing_campaigns.audience_id)')]);
    }

    /** The missing value carried no information, so there is nothing to restore. */
    public function down(): void {}
};
