<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\CompanySignIn;
use App\Services\Auth\CompanyTwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The code step of a company sign-in, for users with two-factor on.
 *
 * The password step leaves a short-lived note in the session saying who passed
 * it. There is no signed-in user until this step succeeds, so nothing else in
 * the portal can be reached from here.
 */
class CompanyTwoFactorChallengeController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if (! $this->pendingUser($request)) {
            return redirect()->route('company.login');
        }

        return Inertia::render('Auth/TwoFactorChallenge', [
            'action' => route('company.two-factor.verify'),
        ]);
    }

    public function store(Request $request, CompanyTwoFactor $twoFactor, CompanySignIn $signIn): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if (! $user) {
            return redirect()->route('company.login');
        }

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:12'],
            'recovery_code' => ['nullable', 'string', 'max:20'],
        ]);

        if (! $twoFactor->verifyLogin($user, $validated['code'] ?? null, $validated['recovery_code'] ?? null)) {
            return back()->withErrors([
                'code' => 'That code did not work. Check your authenticator app and try again.',
            ]);
        }

        $remember = (bool) $request->session()->pull('company_2fa.remember', false);
        $request->session()->forget('company_2fa');

        return $signIn->complete($request, $user, $remember);
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('company_2fa');

        if (! is_array($pending) || ($pending['expires_at'] ?? 0) < now()->timestamp) {
            $request->session()->forget('company_2fa');

            return null;
        }

        return User::find($pending['user_id']);
    }
}
