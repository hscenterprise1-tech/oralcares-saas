<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A mobile number for a deal: ten digits starting 6 to 9, optionally written
 * with the `+91` country code. Spaces and hyphens between digits are allowed;
 * anything else (letters, a different country code, a bare `91` prefix, too
 * few or too many digits) is refused.
 *
 * Deals are saved as the ten national digits, so the same number typed
 * `+91 98765-43210` and `9876543210` is one number to duplicate detection.
 * Contacts abroad are not deals' primary mobiles and keep their own rules.
 */
class IndianMobile implements ValidationRule
{
    public const MESSAGE = 'Enter a 10-digit Indian mobile number, with or without +91.';

    /** The ten digits, or null when the text is not a valid Indian mobile. */
    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        if (preg_match('/^\s*(?:\+91[\s\-]?)?([6-9](?:[\s\-]?\d){9})\s*$/', $value, $matches) !== 1) {
            return null;
        }

        return preg_replace('/\D/', '', $matches[1]);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (self::normalize($value) === null) {
            $fail(self::MESSAGE);
        }
    }
}
