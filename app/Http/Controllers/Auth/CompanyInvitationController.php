<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\CompanyEmployeeInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use LogicException;

/**
 * The link an invited employee opens to choose their password.
 *
 * Public by necessity: the person has no way to sign in yet. What stands in for
 * a login is the token, which is single use, expires, and is replaced whenever
 * a new invitation is sent.
 */
class CompanyInvitationController extends Controller
{
    public function __construct(protected CompanyEmployeeInvitationService $invitations) {}

    public function show(string $token): Response
    {
        try {
            $invitation = $this->invitations->validateToken($token);
        } catch (InvalidArgumentException|LogicException $exception) {
            return Inertia::render('Auth/AcceptInvitation', ['problem' => $exception->getMessage()]);
        }

        return Inertia::render('Auth/AcceptInvitation', [
            'token' => $token,
            'name' => $invitation->employee->user?->name,
            'email' => $invitation->email,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()],
        ]);

        try {
            $this->invitations->acceptInvitation($token, $validated['password']);
        } catch (InvalidArgumentException|LogicException $exception) {
            throw ValidationException::withMessages(['password' => $exception->getMessage()]);
        }

        return redirect()
            ->route('company.login')
            ->with('status', 'Your password is set. Sign in with your work email.');
    }
}
