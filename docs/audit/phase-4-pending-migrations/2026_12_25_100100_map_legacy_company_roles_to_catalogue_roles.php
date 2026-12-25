<?php

use App\Services\CompanyRoleService;
use App\Support\Company\CompanyRoleCatalogue;
use App\Models\User;
use App\UserType;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

/*
 * PREPARED, NOT RUN, NOT IN database/migrations (decision R6, docs/audit/PHASE-4-ROLE-EXPERIENCE-REPORT.md).
 *
 * Gives every staff account that holds a retired role the catalogue role that replaces it, so the retired role can be
 * taken away. It ADDS a role and never removes one: the retired role stays until a person decides to revoke it on the
 * Roles page, so nobody loses access in this step. The mapping is the least-privilege one: each retired name goes to the
 * Executive level of its department, never to a Manager role, and the names that opened nothing (Developer) map to
 * nothing. The owner confirms or changes the table before this runs, and it is rehearsed on a restored copy first.
 */
return new class extends Migration
{
    private const MAP = [
        'CRM' => 'CRM Manager',
        'Sales' => 'Sales Executive',
        'Sales Representative' => 'Sales Executive',
        'Marketing' => 'Marketing Executive',
        'Finance' => 'Finance Executive',
        'HR' => 'HR Executive',
        'Support' => 'Support Executive',
        'Operations' => 'Operations Manager',
    ];

    public function up(): void
    {
        $roles = app(CompanyRoleService::class);

        foreach (self::MAP as $retired => $replacement) {
            $old = Role::query()->where('name', $retired)->where('guard_name', 'web')->first();
            $new = Role::query()->where('name', $replacement)->where('guard_name', 'web')->first();

            if (! $old || ! $new || ! array_key_exists($replacement, CompanyRoleCatalogue::roles())) {
                continue;
            }

            foreach ($roles->holderIds($old) as $userId) {
                $user = User::query()->find($userId);

                if ($user && $user->user_type === UserType::CompanyUser) {
                    $roles->assign($user, $new);
                }
            }
        }
    }

    /** Taking the added roles away again would also take away roles given on purpose, so the way back is the backup. */
    public function down(): void {}
};
