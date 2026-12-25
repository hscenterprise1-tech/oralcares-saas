<?php

namespace App\Services\Auth;

use App\ClinicMembershipStatus;
use App\ClinicStatus;
use App\Jobs\SendPasswordOtpWhatsApp;
use App\Mail\ClinicPasswordResetMailable;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Scopes\TenantScope;
use App\Services\WhatsApp\ClinicWhatsApp;
use App\UserType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The 6-digit code behind "Forgot your password?". One code goes to the
 * account's email and, when OralCares' number can send it, to its WhatsApp.
 *
 * A challenge is made for every request, with or without an account, so the
 * page behaves the same either way. Only the code's hash is kept, for
 * `TTL_MINUTES`, and it can be guessed at most `MAX_TRIES` times.
 *
 * The WhatsApp code goes only to `users.phone`, which only the account holder
 * edits. A clinic's staff record is editable by that clinic's admin, so it is
 * never used to recover a sign-in that may belong to other clinics too.
 */
class ClinicPasswordOtp
{
    public const TTL_MINUTES = 10;

    public const MAX_TRIES = 5;

    private const MAX_SENDS = 3;

    private const SEND_DECAY_SECONDS = 15 * 60;

    /** Whether OralCares' own WhatsApp number can send codes at all. */
    public function whatsAppAvailable(): bool
    {
        return filled(config('clinic_whatsapp.password_otp.template'))
            && WhatsAppConnection::query()->where('mode', WhatsAppConnection::SHARED)->whereNull('clinic_id')->active()->exists();
    }

    /**
     * Send a new code. When the account or the address has had too many, no
     * challenge is made, so the last code sent stays usable.
     *
     * @return array{id: ?string, user: ?User, limited: bool}
     */
    public function send(string $identifier, ?string $clinicSlug): array
    {
        $key = 'clinic-password-reset|'.$identifier;

        if (RateLimiter::tooManyAttempts($key, self::MAX_SENDS)) {
            return ['id' => null, 'user' => null, 'limited' => true];
        }
        RateLimiter::hit($key, self::SEND_DECAY_SECONDS);

        $user = $this->find($identifier, $clinicSlug);

        if ($user) {
            // One account reached by email and by mobile still has one allowance.
            $userKey = 'clinic-password-reset|user|'.$user->id;
            if (RateLimiter::tooManyAttempts($userKey, self::MAX_SENDS)) {
                return ['id' => null, 'user' => $user, 'limited' => true];
            }
            RateLimiter::hit($userKey, self::SEND_DECAY_SECONDS);
        }

        $id = (string) Str::uuid();
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->cacheKey($id), [
            'user_id' => $user?->id,
            'hash' => Hash::make($code),
        ], now()->addMinutes(self::TTL_MINUTES));

        if ($user) {
            Mail::to($user->email)->send(new ClinicPasswordResetMailable($user, $code));

            $phone = ClinicWhatsApp::normalizePhone($user->phone);
            if ($phone !== null && $this->whatsAppAvailable()) {
                SendPasswordOtpWhatsApp::dispatch($phone, $code);
            }
        }

        return ['id' => $id, 'user' => $user, 'limited' => false];
    }

    /** The account this code unlocks, or null. A right code works once. */
    public function verify(string $id, string $code, ?string $clinicSlug): ?User
    {
        if (RateLimiter::hit('clinic-password-code|'.$id, self::TTL_MINUTES * 60) > self::MAX_TRIES) {
            return null;
        }

        $challenge = Cache::get($this->cacheKey($id));

        if (! $challenge || ! Hash::check($code, $challenge['hash']) || $challenge['user_id'] === null) {
            return null;
        }

        Cache::forget($this->cacheKey($id));

        // Asked again: the account may have been switched off since the code went out.
        return $this->eligible($clinicSlug)->whereKey($challenge['user_id'])->first();
    }

    /** The one account an email or a mobile number names; two sharing a number get nothing. */
    private function find(string $identifier, ?string $clinicSlug): ?User
    {
        if (str_contains($identifier, '@')) {
            return $this->eligible($clinicSlug)->whereRaw('LOWER(email) = ?', [$identifier])->first();
        }

        $digits = preg_replace('/\D+/', '', $identifier) ?? '';

        if (strlen($digits) < 10) {
            return null;
        }

        $matches = $this->eligible($clinicSlug)
            ->whereRaw("REPLACE(REPLACE(phone, ' ', ''), '-', '') LIKE ?", ['%'.substr($digits, -10)])
            ->limit(2)
            ->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * Active clinic users with an active membership in an active clinic,
     * scoped to the requested clinic when there is one.
     *
     * @return Builder<User>
     */
    private function eligible(?string $clinicSlug): Builder
    {
        return User::query()
            ->where('user_type', UserType::ClinicUser)
            ->whereHas('clinicMemberships', function ($query) use ($clinicSlug): void {
                $query->withoutGlobalScope(TenantScope::class)
                    ->where('status', ClinicMembershipStatus::Active)
                    ->whereHas('clinic', function ($clinicQuery) use ($clinicSlug): void {
                        $clinicQuery->where('status', ClinicStatus::Active)
                            ->when($clinicSlug !== null, fn ($q) => $q->where('slug', $clinicSlug));
                    });
            });
    }

    private function cacheKey(string $id): string
    {
        return 'clinic-password-code:'.$id;
    }
}
