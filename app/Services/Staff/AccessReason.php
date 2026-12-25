<?php

namespace App\Services\Staff;

use App\EmploymentStatus;
use Illuminate\Http\Request;

/**
 * The reason a manager gives when they change someone's access.
 *
 * Required when a login is switched off (suspended, deactivated, resigned):
 * that is the action someone may later have to explain. Optional for the
 * routine and reversible ones (sign out, unlock, reactivate), so nobody types
 * a justification every day. One field name everywhere: `reason`.
 *
 * It is kept in the audit trail as typed. It is free text, so people are told
 * on the form not to put passwords or links in it.
 */
final class AccessReason
{
    public const MIN = 5;

    public const MAX = 300;

    /** A pasted sign-in, reset or invitation link must never reach the trail. */
    private const LINK_PATTERN = '/(https?:\/\/|www\.|\/(invitation|password|reset)[\/-])/i';

    /**
     * @return array<string, list<string>>
     */
    public static function rules(bool $required): array
    {
        return ['reason' => [
            $required ? 'required' : 'nullable',
            'string',
            'min:'.self::MIN,
            'max:'.self::MAX,
            'not_regex:'.self::LINK_PATTERN,
        ]];
    }

    /**
     * Whether moving to this status needs a reason.
     */
    public static function requiredFor(string $newStatus): bool
    {
        return in_array($newStatus, EmploymentStatus::accessEnding(), true);
    }

    /**
     * Validate the reason on this request and return it trimmed, or null when none was given.
     *
     * @return array{reason: string|null}
     */
    public static function from(Request $request, bool $required): array
    {
        $reason = $request->validate(self::rules($required))['reason'] ?? null;

        return ['reason' => is_string($reason) && trim($reason) !== '' ? trim($reason) : null];
    }
}
