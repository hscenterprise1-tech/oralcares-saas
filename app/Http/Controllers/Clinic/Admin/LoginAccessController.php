<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClinicEmployee;
use App\Services\ClinicContext;
use App\Services\Staff\AccessReason;
use App\Services\Staff\LoginAccess;
use App\Services\Staff\StaffDirectory;
use App\Services\Staff\TeamLinks;
use App\Services\Staff\TeamOverview;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who can sign in to this clinic, and the controls over those sign-ins.
 *
 * Behind `staff.manage`. Every action re-checks that the person is one this
 * manager may see (their branches), so a guessed id reaches nobody else.
 */
class LoginAccessController extends Controller
{
    public function __construct(
        protected ClinicContext $context,
        protected LoginAccess $access,
        protected StaffDirectory $directory,
    ) {}

    public function index(TeamOverview $overview): Response
    {
        $clinic = $this->context->clinic();
        $rows = $this->access->rows($clinic, $this->context->membership());

        return Inertia::render('ClinicPortal/Staff/Logins', [
            'people' => $rows,
            'counts' => $this->access->counts($rows),
            'seats' => $overview->seats($clinic),
            'links' => $this->links(),
        ]);
    }

    public function invitations(): Response
    {
        $data = $this->access->invitations($this->context->clinic(), $this->context->membership());

        return Inertia::render('ClinicPortal/Staff/Invitations', [
            ...$data,
            'links' => $this->links(),
        ]);
    }

    public function resend(ClinicEmployee $employee): RedirectResponse
    {
        $this->authorizeFor($employee);

        return $this->attempt(function () use ($employee) {
            $email = $this->access->resend($employee, request()->user());

            return config('mail.default') === 'log'
                ? ['warning', "The invitation is saved, but email is not set up on this server, so nothing was delivered to {$email}."]
                : ['success', "A new invitation is on its way to {$email}. The earlier link no longer works."];
        });
    }

    public function sendPasswordReset(ClinicEmployee $employee): RedirectResponse
    {
        $this->authorizeFor($employee);

        return $this->attempt(function () use ($employee) {
            $this->access->sendPasswordReset($employee, request()->user());

            return ['success', "A link to choose a new password was emailed to {$employee->name}."];
        });
    }

    public function signOut(ClinicEmployee $employee): RedirectResponse
    {
        $this->authorizeFor($employee);
        $note = AccessReason::from(request(), false)['reason'];

        return $this->attempt(function () use ($employee, $note) {
            $ended = $this->access->signOutEverywhere($employee, request()->user(), $note);

            return ['success', $ended === 0
                ? "{$employee->name} had no open sessions. Any remember-me sign-in was cleared."
                : "{$employee->name} was signed out of {$ended} ".($ended === 1 ? 'device' : 'devices').'.'];
        });
    }

    public function unlock(ClinicEmployee $employee): RedirectResponse
    {
        $this->authorizeFor($employee);
        $note = AccessReason::from(request(), false)['reason'];

        return $this->attempt(function () use ($employee, $note) {
            $released = $this->access->unlock($employee, request()->user(), $note);

            return ['success', $released === 0
                ? "{$employee->name} was not locked. The count of wrong passwords was cleared."
                : "{$employee->name} can sign in again."];
        });
    }

    private function authorizeFor(ClinicEmployee $employee): void
    {
        abort_unless($this->directory->canSee($employee, $this->context->clinic(), $this->context->membership()), 403);
    }

    /**
     * @param  callable(): array{0: string, 1: string}  $action  returns the flash kind and message
     */
    private function attempt(callable $action): RedirectResponse
    {
        try {
            [$kind, $message] = $action();
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with($kind, $message);
    }

    /**
     * @return array<string, string>
     */
    private function links(): array
    {
        return [
            'resend' => route('admin.logins.resend', ['employee' => '__ID__']),
            'reset' => route('admin.logins.reset', ['employee' => '__ID__']),
            'signOut' => route('admin.logins.sign-out', ['employee' => '__ID__']),
            'unlock' => route('admin.logins.unlock', ['employee' => '__ID__']),
            'revoke' => route('admin.invitations.revoke', ['invitation' => '__ID__']),
            'status' => route('admin.employees.status', ['employee' => '__ID__']),
            'profile' => route('admin.employees.show', ['employee' => '__ID__']),
            ...$this->tabLinks(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function tabLinks(): array
    {
        return TeamLinks::tabs();
    }
}
