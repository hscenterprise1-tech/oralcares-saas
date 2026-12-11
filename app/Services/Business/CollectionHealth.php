<?php

namespace App\Services\Business;

use App\Models\Clinic;
use App\Models\ClinicSettingAudit;
use App\Models\User;
use App\Services\Billing\BillingRegister;
use App\Support\ClinicAccess\BranchReach;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;

/**
 * How the clinic's money is doing: this month against the owner's target, and
 * whether collections have suddenly fallen. Money is what was received less
 * what was given back, as `BillingRegister` counts it.
 */
class CollectionHealth
{
    /** A week this much lower than the one before it is worth telling the owner. */
    private const DROP_BELOW = 0.6;

    /** A quieter week than this before is too small to compare against. */
    private const DROP_FLOOR = 5000;

    public function __construct(protected BillingRegister $register) {}

    /**
     * This month for the whole clinic, with last month over the same days.
     * The target is the owner's, for all branches together.
     *
     * @return array{target: float|null, collected: float, last_month: float, days_left: int}
     */
    public function month(Clinic $clinic, BranchReach $reach): array
    {
        $today = ClinicClock::today();
        $lastStart = $today->startOfMonth()->subMonth();
        $lastEnd = $lastStart->addDays(min($today->day, $lastStart->daysInMonth) - 1);

        return [
            'target' => $this->target($clinic),
            'collected' => $this->net($clinic, $reach, null, $today->startOfMonth(), $today),
            'last_month' => $this->net($clinic, $reach, null, $lastStart, $lastEnd),
            // Today counts: there is still time to collect.
            'days_left' => $today->daysInMonth - $today->day + 1,
        ];
    }

    /**
     * The last seven full days against the seven before them, only when the
     * fall is large. Today is left out because it is not over.
     *
     * @return array{recent: float, before: float}|null
     */
    public function drop(Clinic $clinic, BranchReach $reach, ?int $branch = null): ?array
    {
        $end = ClinicClock::today()->subDay();
        $before = $this->net($clinic, $reach, $branch, $end->subDays(13), $end->subDays(7));
        if ($before < self::DROP_FLOOR) {
            return null;
        }
        $recent = $this->net($clinic, $reach, $branch, $end->subDays(6), $end);

        return $recent < $before * self::DROP_BELOW ? ['recent' => $recent, 'before' => $before] : null;
    }

    public function target(Clinic $clinic): ?float
    {
        $target = $clinic->dashboard_config['monthly_target'] ?? null;

        return $target ? (float) $target : null;
    }

    public function setTarget(Clinic $clinic, ?float $amount, User $actor): void
    {
        $before = $this->target($clinic);
        if ($before === $amount) {
            return;
        }

        $config = $clinic->dashboard_config ?? [];
        $config['monthly_target'] = $amount;
        $clinic->update(['dashboard_config' => array_filter($config)]);

        ClinicSettingAudit::create([
            'clinic_id' => $clinic->id,
            'user_id' => $actor->id,
            'section' => 'monthly_target',
            'old_values' => ['monthly_target' => $before],
            'new_values' => ['monthly_target' => $amount],
        ]);
    }

    private function net(Clinic $clinic, BranchReach $reach, ?int $branch, CarbonImmutable $from, CarbonImmutable $to): float
    {
        return (float) $this->register->summary($clinic->id, $reach, null, [
            'q' => '', 'status' => null, 'branch' => $branch, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'method' => null, 'type' => null,
        ])['figures']['net_collected'];
    }
}
