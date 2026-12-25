<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a merge be undone: who undid it and when, and a record that was
 * separated again may be merged once more (so one merge per record is no
 * longer a database rule; the service allows one that is still in force).
 * Existing merges are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_merges', function (Blueprint $table) {
            // The source foreign key needs an index of its own before the unique one goes (MySQL).
            $table->index(['source_patient_id', 'clinic_id'], 'patient_merges_source_index');
        });
        Schema::table('patient_merges', function (Blueprint $table) {
            $table->dropUnique('patient_merges_source_unique');
            $table->timestamp('reverted_at')->nullable();
            $table->foreignId('reverted_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('patient_merges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reverted_by');
            $table->dropColumn('reverted_at');
            // Fails if a record has since been merged twice; that history must be kept.
            $table->unique('source_patient_id', 'patient_merges_source_unique');
        });
        Schema::table('patient_merges', function (Blueprint $table) {
            $table->dropIndex('patient_merges_source_index');
        });
    }
};
