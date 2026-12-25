<?php

namespace App\Support;

use App\Support\ClinicAccess\ClinicAccess;
use Illuminate\Support\Facades\Route;

/**
 * The role workspaces: one primary daily surface per responsibility.
 *
 * - Command Center: the owner's or administrator's view of the clinic.
 * - Reception: the front office runs the day's patients from it (the Reception Control Center).
 * - Today: a practitioner's patients and clinical work.
 * - Billing: the work center of someone whose job is billing alone.
 *
 * Which ones a user has is `ClinicAccess::workspaces()` (the one rule
 * engine); this registry only names them and says where each one lives.
 * `clinic.dashboard` shows each member their role dashboard; a user with more than one
 * switches between them from the shell.
 */
class ClinicWorkspaces
{
    public const WORKSPACES = [
        'command_center' => ['label' => 'Dashboard', 'icon' => 'command-center', 'route' => 'clinic.dashboard'],
        'front_desk' => ['label' => 'Reception', 'icon' => 'front-desk', 'route' => 'clinic.reception'],
        'today' => ['label' => 'Today', 'icon' => 'doctor', 'route' => 'clinic.consultations.index'],
        'billing' => ['label' => 'Billing', 'icon' => 'billing', 'route' => 'clinic.billing.index'],
    ];

    /**
     * The user's workspaces, primary first.
     *
     * @param  array<string, string>  $routeParameters
     * @return list<array{key: string, label: string, icon: string, href: string, primary: bool}>
     */
    public static function for(ClinicAccess $access, array $routeParameters = []): array
    {
        $resolved = [];
        foreach ($access->workspaces() as $index => $key) {
            $workspace = self::WORKSPACES[$key];
            if (! Route::has($workspace['route'])) {
                continue;
            }
            $resolved[] = [
                'key' => $key,
                'label' => $workspace['label'],
                'icon' => $workspace['icon'],
                'href' => route($workspace['route'], $routeParameters, false),
                'primary' => $index === 0,
            ];
        }

        return $resolved;
    }

    /**
     * Where a signed-in user lands (after login, onboarding, an invitation, or
     * the logo).
     *
     * Every role has its own dashboard at `clinic.dashboard` (`DashboardAccess`).
     *
     * @param  array<string, string>  $routeParameters
     */
    public static function landing(ClinicAccess $access, array $routeParameters = []): string
    {
        return route(self::home($access), $routeParameters);
    }

    /**
     * The route name of this user's home (see `landing`): every role has its
     * own dashboard. A member with no permissions, or no branch to work at, sees
     * their messages instead: there is nothing a dashboard could show them.
     */
    public static function home(ClinicAccess $access): string
    {
        // A practitioner's main dashboard is their day (My Day): one dashboard for the role, not that and a second one. A
        // doctor-owner who also runs the desk keeps the Dashboard, which carries the desk's work.
        if (self::doctorHome($access) && ! $access->isOwner() && ! in_array('front_desk', $access->workspaces(), true) && $access->permissions() !== []) {
            return 'clinic.consultations.index';
        }

        return self::hasDashboard($access) ? 'clinic.dashboard' : 'clinic.notifications.index';
    }

    /** Whether there is a Dashboard to show this member: they have permissions and a branch to work at. */
    public static function hasDashboard(ClinicAccess $access): bool
    {
        $works = $access->allows(['branch' => 'active']) || $access->allows(['multi_branch' => true]) || $access->clinicWide();

        return $works && $access->permissions() !== [];
    }

    /**
     * A nurse or dental assistant: reads clinical records and runs the queue
     * without being a practitioner or running the desk. Their day is the
     * branch's patients (nothing there can be started or signed by them). A
     * doctor whose practitioner record is not set up yet starts treatments, so
     * is not one.
     */
    public static function supportHome(ClinicAccess $access): bool
    {
        return $access->primaryWorkspace() === null && Route::has('clinic.consultations.index') && ClinicFrontend::available('clinic.consultations.index')
            && $access->allows(['permissions_all' => ['clinical.view', 'queue.manage'], 'module' => 'patients'])
            && ! $access->allows(['permissions' => ['treatment.start']]);
    }

    /** A lab technician: reads what is asked of the lab, and neither runs the queue nor writes in the record. */
    public static function labHome(ClinicAccess $access): bool
    {
        return $access->primaryWorkspace() === null && Route::has('clinic.lab.index') && ClinicFrontend::available('clinic.lab.index')
            && $access->allows(['permissions' => ['clinical.view'], 'extensions' => ['odontogram'], 'module' => 'patients'])
            && ! $access->allows(['permissions' => ['queue.manage', 'clinical.edit', 'treatment.execute']]);
    }

    /** Whether this user has the Command Center, the one page `clinic.dashboard` still shows (`OwnerCommandCenter::appliesTo`). */
    public static function commandCenter(ClinicAccess $access): bool
    {
        return in_array('command_center', $access->workspaces(), true);
    }

    /**
     * Whether this user's dashboard is the Front Desk: their primary
     * workspace is the front office (whoever runs the clinic has the Command
     * Center first). The sidebar's Dashboard is then the Front Desk.
     */
    public static function receptionHome(ClinicAccess $access): bool
    {
        return ! self::commandCenter($access) && $access->primaryWorkspace() === 'front_desk' && Route::has('clinic.reception') && ClinicFrontend::available('clinic.reception');
    }

    /**
     * Whether this user's dashboard is the Doctor Dashboard (Today): a
     * practitioner whose primary workspace is their day of patients. The
     * sidebar's Dashboard is then that page; Appointments stays the calendar.
     */
    public static function doctorHome(ClinicAccess $access): bool
    {
        return ! self::commandCenter($access) && ! self::receptionHome($access) && $access->primaryWorkspace() === 'today'
            && Route::has('clinic.consultations.index') && ClinicFrontend::available('clinic.consultations.index');
    }
}
