<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\CompanySignIn;
use App\Services\Auth\CompanyTwoFactor;
use App\Services\People\AutoAttendance;
use App\Support\PeopleScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class CompanyLoginController extends Controller
{
    public function create()
    {
        return Inertia::render('Auth/CompanyLogin', [
            'status' => session('status'),
        ]);
    }

    public function store(Request $request, CompanySignIn $signIn, CompanyTwoFactor $twoFactor)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        /*
         * The password is checked without signing anyone in, so a user who still
         * owes a second factor never has a session, and the sign-in is not
         * recorded until it is complete.
         */
        $provider = Auth::guard('web')->getProvider();
        $user = $provider->retrieveByCredentials(['email' => $credentials['email']]);

        if (! $user || ! $provider->validateCredentials($user, $credentials)) {
            return back()->withErrors([
                'email' => 'The provided credentials do not match our records.',
            ])->onlyInput('email');
        }

        $signIn->assertMayEnter($user);

        $remember = $request->boolean('remember');

        if ($twoFactor->isEnabled($user)) {
            $request->session()->regenerate();
            $request->session()->put('company_2fa', [
                'user_id' => $user->id,
                'remember' => $remember,
                'expires_at' => now()->addMinutes(10)->timestamp,
            ]);

            return redirect()->route('company.two-factor.challenge');
        }

        return $signIn->complete($request, $user, $remember);
    }

    public function destroy(Request $request, AutoAttendance $attendance)
    {
        /* Signing out is leaving for the day, until they sign in again within hours. */
        if ($employee = PeopleScope::employeeFor($request->user())) {
            $attendance->signedOut($employee);
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('company.login');
    }
}
