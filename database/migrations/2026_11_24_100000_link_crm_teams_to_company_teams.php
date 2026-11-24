<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M1 of the team integration: a pointer between the two team systems.
 *
 * HR's `company_teams` is the source of truth for who belongs to a team; the
 * CRM `teams` table stays as the sales-assignment layer (strategy, territory,
 * rota). `teams.company_team_id` ties one to the other, and
 * `company_teams.leader_employee_id` says who leads the HR team. Both are
 * nullable and additive: nothing that exists today changes, and `team_users`
 * is untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_teams', function (Blueprint $table) {
            $table->foreignId('leader_employee_id')->nullable()->after('status')
                ->constrained('company_employees')->nullOnDelete();
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->foreignId('company_team_id')->nullable()->unique()
                ->constrained('company_teams')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_team_id');
        });

        Schema::table('company_teams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('leader_employee_id');
        });
    }
};
