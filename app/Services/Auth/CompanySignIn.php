<?php

namespace App\Services\Auth;

use App\EmploymentStatus;
use App\Models\User;
use App\Services\CompanyEmployeeInvitationService;
use App\Services\CompanyRoleService;
use App\Support\Company\CompanyHome;
use App\UserType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The two halves of a company sign-in that must agree: who may enter, and what
 * happens once they have. Shared by the password step and, for users with
 * two-factor on, the code step that follows it.
 */
class CompanySignIn
{
    /**
     * Refuse anyone who is not allowed into the company portal at all.
     *
     * @throws ValidationException
     */
    public function assertMayEnter(User $user): void
    {
        if ($user->user_type !== UserType::MasterAdmin && $user->user_type !== UserType::CompanyUser) {
            throw ValidationException::withMessages([
                'email' => 'Unauthorized action. Company portal access required.',
            ]);
        }

        if ($user->user_type === UserType::CompanyUser) {
            $employee = $user->companyEmployee;

            if (! $employee || $employee->employment_status !== EmploymentStatus::Active) {
                throw ValidationException::withMessages([
                    'email' => 'Your employee account is not active.',
                ]);
            }
        }
    }

    /**
     * Sign the user in and send them where they were going.
     */
    public function complete(Request $request, User $user, bool $remember): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();

        /* Nobody was signed in when this request started, so no team is set yet. */
        app(CompanyRoleService::class)->useCompanyScope($user);

        if ($user->user_type === UserType::CompanyUser) {
            $employee = $user->companyEmployee;

            if ($employee && ! $employee->activities()->where('event', 'First Login')->exists()) {
                app(CompanyEmployeeInvitationService::class)->logActivity(
                    $employee,
                    'First Login',
                    'Employee performed their first login.'
                );
            }
        }

        /* Each person starts on their own job's page. */
        return redirect()->intended(app(CompanyHome::class)->url($user));
    }
}
