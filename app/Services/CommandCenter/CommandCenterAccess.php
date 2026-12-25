<?php

declare(strict_types=1);

namespace App\Services\CommandCenter;

use App\Models\User;
use App\UserType;
use Illuminate\Support\Facades\Gate;

/**
 * Who may open the Super Admin Command Center, and which of its blocks each of
 * them may see.
 *
 * The page is not another ordinary Company role's dashboard. It is opened by the
 * master admin, or by someone who holds every one of the four authorities that
 * together mean "runs the company and its system": the executive dashboard,
 * role management, company settings and the audit trail. Every role in the
 * catalogue other than CEO and Super Admin is missing at least one of them, so no
 * ordinary job reaches it by accident, and no new permission had to be invented
 * (which would have needed a seeder run on a database nobody has approved
 * touching).
 *
 * Opening the page is not seeing everything on it. Each block names the
 * permission of the page it summarises, and the server leaves the block out when
 * the viewer could not open that page — the same rule the ordinary Dashboard
 * applies, so a number never reaches somebody the page behind it would refuse.
 */
final class CommandCenterAccess
{
    /** The Gate that guards the route and every action under it. */
    public const GATE = 'company.command-center';

    /**
     * All four are needed. See the class comment for why these and no others.
     *
     * @var list<string>
     */
    public const REQUIRED_PERMISSIONS = ['view executive dashboard', 'roles.manage', 'manage-settings', 'view-audit-logs'];

    /**
     * Block => any one of these permissions opens it. A block missing from this
     * map is never sent.
     *
     * @var array<string, list<string>>
     */
    public const BLOCKS = [
        'organizations' => ['view-organizations'],
        'usage' => ['view-usage'],
        'pipeline' => ['view-leads', 'view-crm'],
        'subscriptions' => ['view-subscriptions'],
        'money' => ['view-finance'],
        'receivables' => ['view-payments', 'view-finance'],
        'provisioning' => ['view-provisioning'],
        'onboarding' => ['view-onboarding'],
        'trials' => ['view-trials'],
        'support' => ['view-support'],
        'platform' => ['view-platform'],
        'integrations' => ['view-integrations'],
        'audit' => ['view-audit-logs'],
    ];

    public static function allows(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->isMasterAdmin()) {
            return true;
        }

        if ($user->user_type !== UserType::CompanyUser) {
            return false;
        }

        foreach (self::REQUIRED_PERMISSIONS as $permission) {
            if (! Gate::forUser($user)->allows($permission)) {
                return false;
            }
        }

        return true;
    }

    /** Whether this viewer may see the named block. Unknown blocks are never visible. */
    public static function canSee(User $user, string $block): bool
    {
        $permissions = self::BLOCKS[$block] ?? [];

        foreach ($permissions as $permission) {
            if (Gate::forUser($user)->allows($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every block with whether this viewer may see it, so the page can say what
     * it left out instead of silently showing less.
     *
     * @return array<string, bool>
     */
    public static function visibleBlocks(User $user): array
    {
        $visible = [];

        foreach (array_keys(self::BLOCKS) as $block) {
            $visible[$block] = self::canSee($user, $block);
        }

        return $visible;
    }
}
