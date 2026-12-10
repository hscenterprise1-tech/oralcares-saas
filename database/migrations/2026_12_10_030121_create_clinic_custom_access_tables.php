<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Roles a clinic's owner makes for their own clinic, who holds them, and what
     * the owner has allowed or denied one login on top of its roles. Read through
     * `ClinicCustomAccess` only.
     */
    public function up(): void
    {
        Schema::create('clinic_custom_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('template', 60)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['clinic_id', 'name']);
        });

        Schema::create('clinic_custom_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_custom_role_id')->constrained()->cascadeOnDelete();
            $table->string('permission', 80);

            $table->unique(['clinic_custom_role_id', 'permission'], 'custom_role_permission_unique');
        });

        Schema::create('clinic_member_custom_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_membership_id')->constrained()->cascadeOnDelete();
            $table->foreignId('clinic_custom_role_id')->constrained()->cascadeOnDelete();

            $table->unique(['clinic_membership_id', 'clinic_custom_role_id'], 'member_custom_role_unique');
        });

        Schema::create('clinic_member_permission_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_membership_id')->constrained()->cascadeOnDelete();
            $table->string('permission', 80);
            $table->boolean('granted');
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['clinic_membership_id', 'permission'], 'member_permission_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_member_permission_overrides');
        Schema::dropIfExists('clinic_member_custom_roles');
        Schema::dropIfExists('clinic_custom_role_permissions');
        Schema::dropIfExists('clinic_custom_roles');
    }
};
