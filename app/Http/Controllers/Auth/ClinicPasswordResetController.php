<?php

namespace App\Http\Controllers\Auth;

use App\ClinicPasswordTokenPurpose;
use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Services\Auth\ClinicPasswordOtp;
use App\Services\Auth\ClinicPasswordTokenService;
use App\Services\ClinicContext;
use App\Services\Security\SecurityAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Forgot your password?" for clinic users.
 *
 * A 6-digit code goes by email and WhatsApp (`ClinicPasswordOtp`); typing it
 * back opens the same one-time `reset` page a link used to. The reply never
 * depends on whether an account exists, so the form cannot be used to find
 * out who has one.
 */
class ClinicPasswordResetController extends Controller
{
    private const SESSION_KEY = 'clinic_password_code';

    public function __construct(
        protected ClinicPasswordTokenService $tokens,
        protected ClinicPasswordOtp $otp,
        protected ClinicContext $clinicContext,
        protected SecurityAudit $audit,
    ) {}

    public function create(Request $request): Response
    {
        $clinic = $this->requestedClinic($request);

        return Inertia::render('Clinic/Auth/ForgotPassword', [
            'clinicName' => $clinic?->branding_name,
            'clinicLogo' => $clinic?->logo_url,
            'whatsApp' => $this->otp->whatsAppAvailable(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
        ]);

        return $this->sendCode($request, Str::lower(trim($validated['identifier'])));
    }

    /** Another code to the same email or mobile. */
    public function resend(Request $request): RedirectResponse
    {
        $asked = $request->session()->get(self::SESSION_KEY);

        if (! $asked) {
            return $this->toPage($request, 'clinic.password.request');
        }

        return $this->sendCode($request, $asked['identifier']);
    }

    public function code(Request $request): Response|RedirectResponse
    {
        $asked = $request->session()->get(self::SESSION_KEY);

        if (! $asked) {
            return $this->toPage($request, 'clinic.password.request');
        }

        $clinic = $this->requestedClinic($request);

        return Inertia::render('Clinic/Auth/EnterCode', [
            'sentTo' => $asked['identifier'],
            'whatsApp' => $this->otp->whatsAppAvailable(),
            'clinicName' => $clinic?->branding_name,
            'clinicLogo' => $clinic?->logo_url,
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $validated = $request->validate(['code' => ['required', 'digits:6']]);
        $asked = $request->session()->get(self::SESSION_KEY);

        if (! $asked) {
            return $this->toPage($request, 'clinic.password.request');
        }

        $clinicSlug = $this->clinicContext->requestedClinicSlug($request);
        $user = $this->otp->verify($asked['id'], $validated['code'], $clinicSlug);

        if (! $user) {
            throw ValidationException::withMessages(['code' => 'That code is not right or has expired. Check it, or ask for a new one.']);
        }

        $request->session()->forget(self::SESSION_KEY);
        $token = $this->tokens->issue($user, ClinicPasswordTokenPurpose::Reset);

        return redirect()->route('clinic.password.reset', array_filter(['token' => $token, 'clinic' => $clinicSlug]));
    }

    public function edit(Request $request, string $token): Response
    {
        $record = $this->tokens->find($token, ClinicPasswordTokenPurpose::Reset);
        $clinic = $this->requestedClinic($request);

        if (! $record) {
            return Inertia::render('Clinic/Auth/SetupPassword', [
                'status' => 'invalid',
                'mode' => 'reset',
                'clinicName' => $clinic?->branding_name,
                'clinicLogo' => $clinic?->logo_url,
            ]);
        }

        return Inertia::render('Clinic/Auth/SetupPassword', [
            'status' => 'valid',
            'mode' => 'reset',
            'token' => $token,
            'email' => $record->user->email,
            'clinicName' => $clinic?->branding_name,
            'clinicLogo' => $clinic?->logo_url,
        ]);
    }

    /**
     * Set the new password, then send the person to sign in rather than
     * signing them in here, so the sign-in checks (the clinic's status and
     * the membership) still apply.
     */
    public function update(Request $request, string $token): RedirectResponse|Response
    {
        $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = $this->tokens->redeem($token, ClinicPasswordTokenPurpose::Reset, $request->string('password')->toString());

        if (! $user) {
            $clinic = $this->requestedClinic($request);

            return Inertia::render('Clinic/Auth/SetupPassword', [
                'status' => 'invalid',
                'mode' => 'reset',
                'clinicName' => $clinic?->branding_name,
                'clinicLogo' => $clinic?->logo_url,
            ]);
        }

        return redirect()
            ->route('clinic.login', array_filter(['clinic' => $this->clinicContext->requestedClinicSlug($request)]))
            ->with('success', 'Your password has been reset. Sign in with your new password.');
    }

    private function sendCode(Request $request, string $identifier): RedirectResponse
    {
        $clinicSlug = $this->clinicContext->requestedClinicSlug($request);
        $sent = $this->otp->send($identifier, $clinicSlug);
        $asked = $request->session()->get(self::SESSION_KEY);

        // Over the limit: the code already sent to this address stays the one in play.
        $id = $sent['id'] ?? (($asked['identifier'] ?? null) === $identifier ? $asked['id'] : (string) Str::uuid());
        $request->session()->put(self::SESSION_KEY, ['id' => $id, 'identifier' => $identifier]);

        // Every request is recorded, whether or not a code went out. The
        // person on the page sees one reply either way; the trail says which.
        $this->audit->record('auth.password_reset_requested', $sent['user'], [
            'identifier' => $identifier,
            'requested_clinic' => $clinicSlug,
            'code_sent' => $sent['user'] !== null && ! $sent['limited'],
            'rate_limited' => $sent['limited'],
        ], ['actor_user_id' => null]);

        return $this->toPage($request, 'clinic.password.code')
            ->with('success', 'If that matches an account at this clinic, a 6-digit code is on its way. It works for 10 minutes.');
    }

    private function toPage(Request $request, string $route): RedirectResponse
    {
        return redirect()->route($route, array_filter(['clinic' => $this->clinicContext->requestedClinicSlug($request)]));
    }

    private function requestedClinic(Request $request): ?Clinic
    {
        $slug = $this->clinicContext->requestedClinicSlug($request);

        return $slug ? Clinic::where('slug', $slug)->first() : null;
    }
}
