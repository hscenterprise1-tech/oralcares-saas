<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\SecurityAuditLog;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Walks `security_audit_logs` in order and checks every entry against the chain. It only reads.
 *
 * Each entry is held to two separate facts, so a failure says what kind it is:
 *
 *  - the link: the entry's `prev_hash` is the hash the entry before it carries. A row deleted, inserted or reordered
 *    breaks the link at the row after the gap.
 *  - the content: the entry's own fields, with its own `prev_hash`, hash to its `entry_hash`. A row edited in place
 *    breaks the content of that row only.
 *
 * It does not stop at the first failure. The next entry is linked against the hash the failing row *carries*, so one
 * edited row is reported as one edited row and everything after it that is intact still verifies, and the list of
 * damaged ids is complete.
 *
 * Time. An entry is hashed with its time as a UTC instant, but the table stores the time as digits, which mean what the
 * application's clock zone said when they were written. If that zone is changed, digits written before the change read
 * as a different instant afterwards and their hashes no longer match, though nothing was altered. `$utcUntilId` states
 * the boundary: entries up to and including that id were written while the application kept UTC, so their stored digits
 * are read as UTC. It is a declared fact, not a leniency: an entry still has to verify under exactly one reading, a
 * boundary that is wrong fails the entries on the wrong side of it, and a failing entry that would verify under the
 * other reading is classified `timezone` rather than `hash` so a person can tell the two apart. No hash is ever
 * recomputed into the database; nothing is written.
 */
final class AuditChainVerifier
{
    public const LINK = 'link';

    public const HASH = 'hash';

    public const TIMEZONE = 'timezone';

    /** How many failing entries a report lists by name; the count is always complete. */
    public const LISTED = 200;

    public function __construct(private SecurityAudit $audit) {}

    /**
     * @return array{
     *     intact: bool,
     *     checked: int,
     *     verified: int,
     *     legacy_utc: int,
     *     unchained: int,
     *     failed: int,
     *     by_class: array<string, int>,
     *     failures: list<array{id: int, event: string, class: string, note: string}>,
     *     first_failure_id: int|null,
     *     first_id: int|null,
     *     last_id: int|null,
     *     head: array{id: int, hash: string}|null,
     *     utc_until_id: int|null,
     *     suggested_utc_until_id: int|null,
     *     app_timezone: string
     * }
     */
    public function verify(?int $utcUntilId = null): array
    {
        $previous = null;
        $report = [
            'intact' => true, 'checked' => 0, 'verified' => 0, 'legacy_utc' => 0, 'unchained' => 0, 'failed' => 0,
            'by_class' => [self::LINK => 0, self::HASH => 0, self::TIMEZONE => 0],
            'failures' => [], 'first_failure_id' => null, 'first_id' => null, 'last_id' => null, 'head' => null,
            'utc_until_id' => $utcUntilId, 'suggested_utc_until_id' => null, 'app_timezone' => (string) config('app.timezone'),
        ];
        $timezoneIds = [];
        $chainedIds = [];

        foreach (SecurityAuditLog::query()->orderBy('id')->lazyById(500) as $row) {
            if ($row->entry_hash === null) {
                $report['unchained']++;

                continue;
            }

            $report['first_id'] ??= $row->id;
            $report['last_id'] = $row->id;
            $report['checked']++;
            $chainedIds[] = $row->id;
            $legacy = $utcUntilId !== null && $row->id <= $utcUntilId;
            $class = null;
            $note = '';

            if ($row->prev_hash !== $previous) {
                $class = self::LINK;
                $note = 'The hash this entry points back to is not the hash of the entry before it: an entry was removed, added or moved here.';
            } elseif (! $this->contentHolds($row, $legacy ? 'utc' : 'app')) {
                if (! $legacy && $this->contentHolds($row, 'utc')) {
                    $class = self::TIMEZONE;
                    $note = 'Does not verify as stored, but does when its time is read as UTC: written before the application clock zone changed.';
                    $timezoneIds[] = $row->id;
                } else {
                    $class = self::HASH;
                    $note = $legacy ? 'Its content does not match its hash, read as UTC as the boundary declares.' : 'Its content does not match its hash: the entry was changed after it was written.';
                }
            }

            if ($class === null) {
                $report['verified']++;
                $report['legacy_utc'] += $legacy ? 1 : 0;
            } else {
                $report['failed']++;
                $report['by_class'][$class]++;
                $report['first_failure_id'] ??= $row->id;

                if (count($report['failures']) < self::LISTED) {
                    $report['failures'][] = ['id' => $row->id, 'event' => $row->event, 'class' => $class, 'note' => $note];
                }
            }

            /* The next entry is linked against what this one carries, whether or not this one verified. */
            $previous = $row->entry_hash;
            $report['head'] = ['id' => $row->id, 'hash' => $row->entry_hash];
        }

        $report['intact'] = $report['failed'] === 0;
        $report['suggested_utc_until_id'] = $this->suggestion($report, $timezoneIds, $chainedIds);

        return $report;
    }

    /**
     * Whether the entry's own fields hash to its own hash, with its time read in the given way.
     *
     * @param  'app'|'utc'  $reading  app: the stored digits in the application's zone, as the model returns them; utc: the same digits as UTC
     */
    private function contentHolds(SecurityAuditLog $row, string $reading): bool
    {
        $entry = [
            'event' => $row->event,
            'actor_user_id' => $row->actor_user_id,
            'clinic_id' => $row->clinic_id,
            'branch_id' => $row->branch_id,
            'subject_type' => $row->subject_type,
            'subject_id' => $row->subject_id,
            'ip_address' => $row->ip_address,
            'user_agent' => $row->user_agent,
            'request_id' => $row->request_id,
            'context' => $row->context,
            'occurred_at' => $reading === 'utc' ? $this->asUtc($row) : $row->occurred_at,
        ];

        return hash_equals($this->audit->hashFor($entry, $row->prev_hash), (string) $row->entry_hash);
    }

    private function asUtc(SecurityAuditLog $row): DateTimeInterface
    {
        return CarbonImmutable::parse((string) $row->getRawOriginal('occurred_at'), 'UTC');
    }

    /**
     * A boundary to propose, only when the failures are exactly the time-zone kind and are the first entries of the chain.
     *
     * Advisory: a person confirms it against the shipped security log before declaring it.
     *
     * @param  array<string, mixed>  $report
     * @param  list<int>  $timezoneIds
     * @param  list<int>  $chainedIds
     */
    private function suggestion(array $report, array $timezoneIds, array $chainedIds): ?int
    {
        if ($report['failed'] === 0 || $report['failed'] !== count($timezoneIds) || $timezoneIds === []) {
            return null;
        }

        return array_slice($chainedIds, 0, count($timezoneIds)) === $timezoneIds ? max($timezoneIds) : null;
    }
}
