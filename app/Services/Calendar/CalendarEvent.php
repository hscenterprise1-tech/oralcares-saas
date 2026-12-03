<?php

namespace App\Services\Calendar;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * One line on the company calendar, in the single shape the page reads.
 */
final class CalendarEvent
{
    /** Per source, so one busy month cannot crowd out the rest. */
    public const LIMIT = 300;

    /** Long enough for what somebody actually writes, short enough to keep the page light. */
    private const NOTES_LENGTH = 600;

    /**
     * @param  array<int, string|null>  $facts  Short lines about the record; empty ones are dropped.
     * @param  User|null  $owner  Whose day this lands on, where the record says.
     * @param  bool  $happened  A record of something that took place, not work still ahead.
     * @return array{id: string, kind: string, title: string, detail: ?string, facts: list<string>, notes: ?string, amount: ?float, owner: ?array{id: int, name: string}, flag: ?string, warnings: list<string>, at: string, all_day: bool, href: ?string, complete_url: ?string, done: bool, happened: bool, minutes: ?int, join_url: ?string}
     */
    public static function make(
        string $id,
        string $kind,
        string $title,
        CarbonInterface $at,
        bool $allDay = true,
        ?string $href = null,
        ?string $detail = null,
        array $facts = [],
        ?string $notes = null,
        float|string|null $amount = null,
        ?User $owner = null,
        ?string $flag = null,
        ?string $completeUrl = null,
        bool $done = false,
        bool $happened = false,
        ?int $minutes = null,
        ?string $joinUrl = null,
    ): array {
        $notes = trim((string) $notes);

        return [
            'id' => $id,
            'kind' => $kind,
            'title' => $title,
            'detail' => $detail,
            'facts' => array_values(array_filter($facts)),
            'notes' => $notes === '' ? null : Str::limit($notes, self::NOTES_LENGTH),
            'amount' => $amount === null ? null : (float) $amount,
            'owner' => $owner ? ['id' => (int) $owner->id, 'name' => (string) $owner->name] : null,
            'flag' => $flag,
            'warnings' => [],
            'at' => ($allDay ? $at->copy()->startOfDay() : $at)->toIso8601String(),
            'all_day' => $allDay,
            'href' => $href,
            'complete_url' => $completeUrl,
            'done' => $done,
            'happened' => $happened,
            'minutes' => $minutes,
            /* It becomes a link on the page, so nothing but a web address may pass. */
            'join_url' => Str::startsWith((string) $joinUrl, ['https://', 'http://']) ? $joinUrl : null,
        ];
    }

    /** The plain-language name of a status, priority or category. */
    public static function label(mixed $value): ?string
    {
        if (is_object($value) && method_exists($value, 'label')) {
            return $value->label();
        }

        $text = self::value($value);

        return $text === '' ? null : Str::of($text)->replace('_', ' ')->ucfirst()->toString();
    }

    public static function value(mixed $value): string
    {
        return $value instanceof \BackedEnum ? (string) $value->value : (string) $value;
    }
}
