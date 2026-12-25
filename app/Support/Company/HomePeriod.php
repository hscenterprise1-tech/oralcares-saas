<?php

declare(strict_types=1);

namespace App\Support\Company;

use Carbon\CarbonImmutable;

/**
 * The period a role home's flow figures cover, on the company's own calendar.
 *
 * One definition for all four homes, so "This week" means the same days on each. The period always ends today: nothing
 * has happened yet in the days after it, so a longer window would only pad the figures with empty days. Dates are read
 * from the address only as `period`, `from` and `to`; anything that does not parse, or asks for a window that is
 * backwards, in the future or longer than a year, gives today and says so in `notice`, so a bad link cannot show a
 * figure for dates nobody asked for.
 */
final class HomePeriod
{
    public const DEFAULT = 'today';

    /** A chosen window is never longer than this many days. */
    public const MAX_DAYS = 366;

    public const PRESETS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'week' => 'This week',
        'month' => 'This month',
        'quarter' => 'This quarter',
        'custom' => 'Custom range',
    ];

    private function __construct(
        public readonly string $preset,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?string $notice = null,
    ) {}

    /**
     * @param  array<string, mixed>  $query  `period`, `from` and `to` from the address
     */
    public static function fromQuery(array $query, ?CarbonImmutable $now = null): self
    {
        $today = ($now ?? CarbonImmutable::now())->startOfDay();
        $asked = $query['period'] ?? null;
        $preset = is_string($asked) && isset(self::PRESETS[$asked]) ? $asked : self::DEFAULT;
        $notice = $asked !== null && $preset === self::DEFAULT && $asked !== self::DEFAULT ? 'That period is not one of the choices, so today is shown.' : null;

        if ($preset === 'custom') {
            $from = self::day($query['from'] ?? null);
            $to = self::day($query['to'] ?? null);

            if ($from === null || $to === null) {
                return new self(self::DEFAULT, $today, $today, 'Both dates are needed for a custom range, so today is shown.');
            }

            if ($from > $to) {
                return new self(self::DEFAULT, $today, $today, 'The first date is after the last, so today is shown.');
            }

            if ($to > $today) {
                return new self(self::DEFAULT, $today, $today, 'A range cannot end after today, so today is shown.');
            }

            if ($from->diffInDays($to) >= self::MAX_DAYS) {
                return new self(self::DEFAULT, $today, $today, 'A range is at most a year long, so today is shown.');
            }

            return new self('custom', $from, $to);
        }

        return match ($preset) {
            'yesterday' => new self($preset, $today->subDay(), $today->subDay()),
            'week' => new self($preset, $today->startOfWeek(), $today),
            'month' => new self($preset, $today->startOfMonth(), $today),
            'quarter' => new self($preset, $today->startOfQuarter(), $today),
            default => new self(self::DEFAULT, $today, $today, $notice),
        };
    }

    /** The first moment covered. */
    public function start(): CarbonImmutable
    {
        return $this->from->startOfDay();
    }

    /** The last moment covered. */
    public function end(): CarbonImmutable
    {
        return $this->to->endOfDay();
    }

    public function isSingleDay(): bool
    {
        return $this->from->isSameDay($this->to);
    }

    public function label(): string
    {
        return match (true) {
            $this->preset === 'custom' => $this->from->format('j M').' – '.$this->to->format('j M Y'),
            $this->preset === 'today', $this->preset === 'yesterday' => self::PRESETS[$this->preset].' · '.$this->from->format('j M'),
            default => self::PRESETS[$this->preset].' · '.$this->from->format('j M').' – '.$this->to->format('j M'),
        };
    }

    /**
     * @return array{preset: string, from: string, to: string, label: string, today: string, notice: ?string, presets: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'preset' => $this->preset,
            'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(),
            'label' => $this->label(),
            'today' => CarbonImmutable::now()->toDateString(),
            'notice' => $this->notice,
            'presets' => self::PRESETS,
        ];
    }

    private static function day(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? CarbonImmutable::create($year, $month, $day)->startOfDay() : null;
    }
}
