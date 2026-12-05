<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /* One row: the company's own office hours. */
        Schema::create('company_office_hours', function (Blueprint $table) {
            $table->id();
            $table->string('starts_at', 5)->default('09:30');
            $table->string('ends_at', 5)->default('18:30');
            $table->unsignedSmallInteger('grace_minutes')->default(15);
            $table->boolean('remind_missing')->default(true);
            $table->timestamps();
        });

        Schema::table('company_attendance_records', function (Blueprint $table) {
            $table->timestamp('last_seen_at')->nullable();
            /* `logout` or `system` when nobody pressed Check out. */
            $table->string('checked_out_by', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_attendance_records', function (Blueprint $table) {
            $table->dropColumn(['last_seen_at', 'checked_out_by']);
        });

        Schema::dropIfExists('company_office_hours');
    }
};
