<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The seeded team of the Operations department was named "Operations Operations". */
    public function up(): void
    {
        DB::table('company_teams')
            ->where('code', 'operations-operations')
            ->where('name', 'Operations Operations')
            ->update(['name' => 'Operations Team']);
    }

    public function down(): void {}
};
