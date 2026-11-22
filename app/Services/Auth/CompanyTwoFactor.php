<?php

namespace App\Services\Auth;

use App\Models\CompanyTwoFactorCredential;
use App\Models\User;
use App\Services\Security\SecurityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Authenticator-app second factor for company sign-in.
 *
 * Enrolment is two steps. The secret is stored unconfirmed, and only a correct
 * code from the user's app confirms it, so a user can never be locked out by a
 * secret they failed to scan. Confirming also issues the recovery codes, shown
 * once and kept only as SHA-256 digests.
 *
 * A code is accepted once: the step it belongs to is remembered and anything at
 * or before it is refused.
 */
class CompanyTwoFactor
{
    public const RECOVERY_CODE_COUNT = 10;

    public function __construct(protected Totp $totp, protected SecurityAudit $audit) {}

    public function isEnabled(User $user): bool
    {
        return CompanyTwoFactorCredential::query()
            ->where('user_id', $user->id)
            ->whereNotNull('confirmed_at')
            ->exists();
    }

    /**
     * Whether policy says this user must use a second factor: anyone who can
     * manage roles, which includes every master admin.
     */
    public function isRequired(User $user): bool
    {
        return $user->isMasterAdmin() || $user->can('roles.manage');
    }

    public function enforcementOn(): bool
    {
        return (bool) config('auth.company_two_factor.enforce', false);
    }

    /**
     * Start, or restart, enrolment with a fresh secret.
     *
     * @return array{secret: string, uri: string}
     */
    public function beginEnrolment(User $user): array
    {
        if ($this->isEnabled($user)) {
            throw new RuntimeException('Two-factor authentication is already on for this account.');
        }

        $secret = $this->totp->generateSecret();

        CompanyTwoFactorCredential::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['secret' => $secret, 'confirmed_at' => null, 'last_used_step' => null, 'recovery_codes' => null],
        );

        return ['secret' => $secret, 'uri' => $this->uri($user, $secret)];
    }

    /**
     * The pending secret, for showing again after a failed confirmation.
     *
     * @return array{secret: string, uri: string}|null
     */
    public function pendingEnrolment(User $user): ?array
    {
        $credential = CompanyTwoFactorCredential::query()->where('user_id', $user->id)->whereNull('confirmed_at')->first();

        return $credential ? ['secret' => $credential->secret, 'uri' => $this->uri($user, $credential->secret)] : null;
    }

    /**
     * Confirm enrolment with a code from the user's app.
     *
     * @return list<string>|null The recovery codes, once — null when the code is wrong.
     */
    public function confirm(User $user, string $code): ?array
    {
        return DB::transaction(function () use ($user, $code) {
            $credential = CompanyTwoFactorCredential::query()->where('user_id', $user->id)->whereNull('confirmed_at')->lockForUpdate()->first();

            if (! $credential) {
                return null;
            }

            $step = $this->totp->verify($credential->secret, $code);

            if ($step === null) {
                return null;
            }

            $codes = $this->newRecoveryCodes();

            $credential->update([
                'confirmed_at' => now(),
                'last_used_step' => $step,
                'recovery_codes' => array_map($this->digest(...), $codes),
            ]);

            $this->audit->record('two_factor.enabled', $user);

            return $codes;
        });
    }

    /**
     * Check a sign-in code, or a recovery code, for a user with two-factor on.
     */
    public function verifyLogin(User $user, ?string $code, ?string $recoveryCode): bool
    {
        return DB::transaction(function () use ($user, $code, $recoveryCode) {
            $credential = CompanyTwoFactorCredential::query()->where('user_id', $user->id)->whereNotNull('confirmed_at')->lockForUpdate()->first();

            if (! $credential) {
                return false;
            }

            if ($code !== null && $code !== '') {
                $step = $this->totp->verify($credential->secret, $code, $credential->last_used_step);

                if ($step === null) {
                    return false;
                }

                $credential->update(['last_used_step' => $step]);

                return true;
            }

            if ($recoveryCode !== null && $recoveryCode !== '') {
                $digest = $this->digest($recoveryCode);
                $remaining = $credential->recovery_codes ?? [];
                $index = null;

                foreach ($remaining as $position => $stored) {
                    if (hash_equals($stored, $digest)) {
                        $index = $position;
                    }
                }

                if ($index === null) {
                    return false;
                }

                unset($remaining[$index]);
                $credential->update(['recovery_codes' => array_values($remaining)]);

                $this->audit->record('two_factor.recovery_code_used', $user, ['remaining' => count($remaining)]);

                return true;
            }

            return false;
        });
    }

    /**
     * Replace every recovery code. The old ones stop working.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $credential = CompanyTwoFactorCredential::query()->where('user_id', $user->id)->whereNotNull('confirmed_at')->firstOrFail();

        $codes = $this->newRecoveryCodes();
        $credential->update(['recovery_codes' => array_map($this->digest(...), $codes)]);

        $this->audit->record('two_factor.recovery_codes_regenerated', $user);

        return $codes;
    }

    public function recoveryCodesRemaining(User $user): int
    {
        return count(CompanyTwoFactorCredential::query()->where('user_id', $user->id)->value('recovery_codes') ?? []);
    }

    /**
     * Turn two-factor off for a user. `$by` is whoever did it, which is the
     * user themselves unless an administrator reset a locked-out account.
     */
    public function disable(User $user, ?User $by = null): void
    {
        $removed = CompanyTwoFactorCredential::query()->where('user_id', $user->id)->delete();

        if ($removed > 0) {
            $this->audit->record('two_factor.disabled', $user, ['by_self' => $by === null || $by->is($user)]);
        }
    }

    /**
     * @return list<string>
     */
    private function newRecoveryCodes(): array
    {
        return collect(range(1, self::RECOVERY_CODE_COUNT))
            ->map(fn () => strtoupper(Str::random(5).'-'.Str::random(5)))
            ->all();
    }

    private function digest(string $code): string
    {
        return hash('sha256', strtoupper(trim($code)));
    }

    private function uri(User $user, string $secret): string
    {
        return $this->totp->provisioningUri($secret, $user->email, (string) config('app.name', 'OralCares'));
    }
}
