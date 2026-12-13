<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The dentist's structured examination (intraoral, extraoral, mobility, caries, gums, soft tissue,
     * restorations, other), each finding linked to a tooth or a region. The readable text of it still goes
     * to `examination`; this keeps the structure, signed with the visit.
     */
    public function up(): void
    {
        Schema::table('clinical_encounters', function (Blueprint $table) {
            $table->json('examination_findings')->nullable()->after('examination');
        });
    }

    public function down(): void
    {
        Schema::table('clinical_encounters', function (Blueprint $table) {
            $table->dropColumn('examination_findings');
        });
    }
};
