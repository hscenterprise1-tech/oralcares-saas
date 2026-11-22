<?php

namespace App\Services\Auth;

/**
 * Time-based one-time passwords, RFC 6238 over RFC 4226 (HMAC-SHA1, 6 digits,
 * 30-second steps) — the parameters every authenticator app assumes.
 *
 * Pure functions of a secret and a time. Storage, replay protection and rate
 * limiting belong to the caller, see {@see CompanyTwoFactor}.
 */
final class Totp
{
    public const PERIOD = 30;

    public const DIGITS = 6;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function generateSecret(int $bytes = 20): string
    {
        return $this->base32Encode(random_bytes($bytes));
    }

    public function stepAt(?int $time = null): int
    {
        return intdiv($time ?? time(), self::PERIOD);
    }

    public function codeAtStep(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), $this->base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;

        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($binary % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * The step a code belongs to, or null when it matches none.
     *
     * One step either side of now is accepted, for a phone clock that has
     * drifted. Steps at or before `$afterStep` are refused so a code that was
     * already used cannot be used again inside its window.
     */
    public function verify(string $secret, string $code, ?int $afterStep = null, ?int $time = null, int $window = 1): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (! preg_match('/^\d{'.self::DIGITS.'}$/', $code)) {
            return null;
        }

        $now = $this->stepAt($time);
        $matched = null;

        /* Every candidate is compared, so timing does not reveal which step was close. */
        for ($offset = -$window; $offset <= $window; $offset++) {
            $step = $now + $offset;

            if ($afterStep !== null && $step <= $afterStep) {
                continue;
            }

            if (hash_equals($this->codeAtStep($secret, $step), $code)) {
                $matched = $step;
            }
        }

        return $matched;
    }

    public function provisioningUri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account)
            .'?secret='.$secret
            .'&issuer='.rawurlencode($issuer)
            .'&algorithm=SHA1&digits='.self::DIGITS.'&period='.self::PERIOD;
    }

    private function base32Encode(string $data): string
    {
        $bits = '';

        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';

        foreach (str_split($bits, 5) as $chunk) {
            $encoded .= self::ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        return $encoded;
    }

    private function base32Decode(string $secret): string
    {
        $bits = '';

        foreach (str_split(strtoupper(str_replace([' ', '='], '', $secret))) as $char) {
            $position = strpos(self::ALPHABET, $char);

            if ($position === false) {
                continue;
            }

            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $decoded = '';

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $decoded .= chr(bindec($byte));
            }
        }

        return $decoded;
    }
}
