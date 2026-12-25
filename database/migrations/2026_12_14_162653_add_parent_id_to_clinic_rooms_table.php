<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A dental chair may sit inside a room. Removing the room leaves the chair on its own. */
    public function up(): void
    {
        Schema::table('clinic_rooms', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('branch_id')->constrained('clinic_rooms')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('clinic_rooms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
