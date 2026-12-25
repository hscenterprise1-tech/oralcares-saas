<?php

namespace App\Services\Staff;

use App\Http\Requests\Auth\ClinicLoginRequest;
use App\Models\User;
use App\Services\Security\SecurityAudit;
use App\UserType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * What the clinic sign-in lockout is doing to one login, so a manager can see
 * it and clear it.
 *
 * The lockout itself is the rate limiter in `ClinicLoginRequest`: five wrong
 * passwords for one email from one address. That limiter is keyed on the
 * address as well, so on its own nobody could find or clear it without knowing
 * where the attempts came from. This keeps a short list, per email, of the
 * limiter keys that were hit and how often, for a day.
 *
 * It holds no password, no token and no address beyond the key itself. What a
 * manager is shown is whether the login is locked now, for how many more
 * seconds, and how many wrong passwords were tried in the last day.
 */
class SignInLocks
{
    private const KEEP_SECONDS = 86400;

    private const MAX_SOURCES = 20;

    /**
     * Note one wrong password. Called by the sign-in form beside the limiter hit.
     */
    public function noteFailure(string $email, string $throttleKey): void
    {
        $registryKey = $this->registryKey($email);
        $registry = Cache::get($registryKey, []);

        $registry[$throttleKey] = [
            'count' => (int) ($registry[$throttleKey]['count'] ?? 0) + 1,
            'last' => now()->timestamp,
        ];

        if (count($registry) > self::MAX_SOURCES) {
            uasort($registry, fn (array $a, array $b) => $b['last'] <=> $a['last']);
            $registry = array_slice($registry, 0, self::MAX_SOURCES, true);
        }

        Cache::put($registryKey, $registry, self::KEEP_SECONDS);
    }

    /**
     * Put a lockout in the security trail, once, when the limit is reached.
     * Only for a real clinic login: guessing emails that do not exist is not
     * written down. No password, address or attempt text is stored.
     */
    public function auditLockout(string $email): void
    {
        $user = User::query()->where('email', Str::lower(trim($email)))->where('user_type', UserType::ClinicUser)->first();
        if ($user === null) {
            return;
        }

        app(SecurityAudit::class)->record('auth.locked_out', $user, [
            'attempts' => ClinicLoginRequest::MAX_ATTEMPTS,
            'locked_for_seconds' => ClinicLoginRequest::DECAY_SECONDS,
        ], ['actor_user_id' => null, 'clinic_id' => null, 'branch_id' => null]);
    }

    /**
     * @return array{locked: bool, seconds_left: int, failures: int, last_failed_at: string|null}
     */
    public function inspect(string $email): array
    {
        $registry = Cache::get($this->registryKey($email), []);
        $dayAgo = now()->subSeconds(self::KEEP_SECONDS)->timestamp;

        $locked = false;
        $secondsLeft = 0;
        $failures = 0;
        $last = null;

        foreach ($registry as $key => $source) {
            if (($source['last'] ?? 0) < $dayAgo) {
                continue;
            }

            $failures += (int) $source['count'];
            $last = max($last ?? 0, (int) $source['last']);

            if (RateLimiter::tooManyAttempts($key, ClinicLoginRequest::MAX_ATTEMPTS)) {
                $locked = true;
                $secondsLeft = max($secondsLeft, RateLimiter::availableIn($key));
            }
        }

        return [
            'locked' => $locked,
            'seconds_left' => $secondsLeft,
            'failures' => $failures,
            'last_failed_at' => $last === null ? null : Carbon::createFromTimestamp($last)->toIso8601String(),
        ];
    }

    /**
     * Clear every lockout and the failure count for this email.
     *
     * @return int how many locked sources were released
     */
    public function unlock(string $email): int
    {
        $registryKey = $this->registryKey($email);
        $released = 0;

        foreach (array_keys(Cache::get($registryKey, [])) as $key) {
            if (RateLimiter::tooManyAttempts($key, ClinicLoginRequest::MAX_ATTEMPTS)) {
                $released++;
            }
            RateLimiter::clear($key);
        }

        Cache::forget($registryKey);

        return $released;
    }

    private function registryKey(string $email): string
    {
        return 'clinic-signin-failures|'.sha1(Str::lower(trim($email)));
    }
}
