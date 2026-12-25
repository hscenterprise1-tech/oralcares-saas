<?php

namespace App\Services\Staff;

/**
 * The places the team is looked after, as the tabs shown above every team
 * screen. One list, so no screen can show a different set.
 */
class TeamLinks
{
    /**
     * @return array<string, string>
     */
    public static function tabs(): array
    {
        return [
            'overview' => route('admin.team.overview'),
            'staff' => route('admin.employees.index'),
            'doctors' => route('admin.doctors.index'),
            'logins' => route('admin.logins.index'),
            'invitations' => route('admin.invitations.index'),
            'access' => route('admin.branch-access.index'),
            'activity' => route('admin.security-activity.index'),
        ];
    }
}
