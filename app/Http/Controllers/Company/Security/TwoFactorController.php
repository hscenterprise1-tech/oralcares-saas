<?php

namespace App\Http\Controllers\Company\Security;

use App\Http\Controllers\Controller;
use App\Services\Auth\CompanyTwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A company user's own two-factor settings. Every action is on the signed-in
 * user's own account; nothing here takes a user id.
 */
class TwoFactorController extends Controller
{
    public function __construct(protected CompanyTwoFactor $twoFactor) {}

    public function show(Request $request): Response
    {
        Gate::authorize('manage-own-two-factor');

        return Inertia::render('Company/Security/TwoFactor', $this->settings($request));
    }

    /**
     * What the two-factor panel shows, here and in the popup on Security.
     *
     * @return array<string, mixed>
     */
    public function settings(Request $request): array
    {
        $user = $request->user();
        $enabled = $this->twoFactor->isEnabled($user);

        return [
            'enabled' => $enabled,
            'required' => $this->twoFactor->isRequired($user),
            'enforced' => $this->twoFactor->enforcementOn(),
            'pending' => $enabled ? null : $this->twoFactor->pendingEnrolment($user),
            'recoveryCodesRemaining' => $enabled ? $this->twoFactor->recoveryCodesRemaining($user) : 0,
            /* Flashed once, straight after confirming or regenerating. */
            'recoveryCodes' => $request->session()->pull('two_factor_recovery_codes'),
        ];
    }

    public function start(Request $request): RedirectResponse
    {
        Gate::authorize('manage-own-two-factor');

        if ($this->twoFactor->isEnabled($request->user())) {
            return back()->with('error', 'Two-factor authentication is already on.');
        }

        $this->twoFactor->beginEnrolment($request->user());

        return back();
    }

    public function confirm(Request $request): RedirectResponse
    {
        Gate::authorize('manage-own-two-factor');

        $validated = $request->validate(['code' => ['required', 'string', 'max:12']]);

        $codes = $this->twoFactor->confirm($request->user(), $validated['code']);

        if ($codes === null) {
            return back()->withErrors(['code' => 'That code did not match. Check the app and try the next code.']);
        }

        $request->session()->put('two_factor_recovery_codes', $codes);

        return back()->with('success', 'Two-factor authentication is on. Save your recovery codes now.');
    }

    public function regenerate(Request $request): RedirectResponse
    {
        Gate::authorize('manage-own-two-factor');

        $this->requirePassword($request);

        $request->session()->put('two_factor_recovery_codes', $this->twoFactor->regenerateRecoveryCodes($request->user()));

        return back()->with('success', 'New recovery codes issued. The old ones no longer work.');
    }

    public function disable(Request $request): RedirectResponse
    {
        Gate::authorize('manage-own-two-factor');

        $user = $request->user();

        if ($this->twoFactor->enforcementOn() && $this->twoFactor->isRequired($user)) {
            return back()->with('error', 'Your role requires two-factor authentication, so it cannot be turned off.');
        }

        $this->requirePassword($request);

        $this->twoFactor->disable($user);

        return back()->with('success', 'Two-factor authentication is off.');
    }

    private function requirePassword(Request $request): void
    {
        $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check($request->string('password')->toString(), $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'That password is not correct.']);
        }
    }
}
