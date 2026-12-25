<?php

namespace App\Support\Dashboards;

use App\Support\ClinicClock;
use Carbon\CarbonImmutable;

/** The period the dashboard's charts and tables cover, on the clinic's own calendar. */
final class DashboardRange
{
    /** A chosen period is never longer than this. */
    private const MAX_DAYS = 366;

    public const PRESETS = ['today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'custom' => 'Chosen dates'];

    private function __construct(
        public readonly string $preset,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    /**
     * @param  array<string, mixed>  $query  `range`, `from` and `to` from the address; anything else gives the last 30 days
     */
    /**
     * The dates of one section, from `range_{section}` (with `from_{section}` and `to_{section}`), else the member's
     * preferred period. Without a section, today's dates never move: the preferred period only.
     *
     * @param  array<string, mixed>  $query
     */
    public static function forSection(array $query, ?string $section, ?string $preferred = null): self
    {
        $asked = $section === null ? [] : [
            'range' => $query["range_{$section}"] ?? null,
            'from' => $query["from_{$section}"] ?? null,
            'to' => $query["to_{$section}"] ?? null,
        ];
        $asked['range'] ??= $preferred;

        return self::fromQuery(array_filter($asked, fn ($value) => is_string($value)));
    }

    public static function fromQuery(array $query): self
    {
        $today = ClinicClock::today()->startOfDay();
        $preset = is_string($query['range'] ?? null) && isset(self::PRESETS[$query['range']]) ? $query['range'] : '30d';

        if ($preset === 'custom') {
            $from = self::day($query['from'] ?? null);
            $to = self::day($query['to'] ?? null);
            if ($from !== null && $to !== null && $from <= $to && $to <= $today && $from->diffInDays($to) < self::MAX_DAYS) {
                return new self($preset, $from, $to);
            }
            $preset = '30d';
        }

        $from = match ($preset) {
            'today' => $today,
            '7d' => $today->subDays(6),
            'month' => $today->startOfMonth(),
            default => $today->subDays(29),
        };

        return new self($preset, $from, $today);
    }

    public function label(): string
    {
        return $this->preset === 'custom' ? $this->from->format('j M').' – '.$this->to->format('j M Y') : self::PRESETS[$this->preset];
    }

    /**
     * @return array{preset: string, from: string, to: string, label: string, today: string}
     */
    public function toArray(): array
    {
        return ['preset' => $this->preset, 'from' => $this->from->toDateString(), 'to' => $this->to->toDateString(), 'label' => $this->label(), 'today' => ClinicClock::today()->toDateString()];
    }

    private static function day(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false
            ? CarbonImmutable::parse($value, ClinicClock::timezone())->startOfDay()
            : null;
    }
}
