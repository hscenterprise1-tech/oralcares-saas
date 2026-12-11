<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_encounters', function (Blueprint $table) {
            // What the dentist has typed or ticked in the dental workspace and not yet signed; cleared when the visit is signed.
            $table->json('workspace_draft')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clinical_encounters', function (Blueprint $table) {
            $table->dropColumn('workspace_draft');
        });
    }
};
