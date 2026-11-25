<?php

namespace App\Services\CRM;

use App\Models\CompanyPlan;
use App\Support\Specialty\PlanSpecialty;
use Illuminate\Support\Collection;

/**
 * What an account that has outgrown its package would pay a year to move up.
 *
 * It is read from the package catalogue and nothing else: the cheapest active
 * package that costs more than the account's current one and is big enough for
 * what the account already uses. The figure is the difference in yearly price.
 * When no package fits, or the account has no package to move from, the answer
 * is null — "we cannot say" — rather than a round number made up to fill the
 * column, which is what every account in this position used to be shown.
 */
class UpsellEstimator
{
    /** @var Collection<int, CompanyPlan>|null */
    private ?Collection $plans = null;

    public function annualUpsell(?CompanyPlan $current, int $usedSeats, int $activeBranches): ?float
    {
        if ($current === null) {
            return null;
        }

        $currentMonthly = $this->monthly($current);

        $specialty = app(PlanSpecialty::class);

        $next = $this->plans()
            ->filter(fn (CompanyPlan $plan) => $plan->id !== $current->id
                /* An account moves up within its own specialty (or to a general package), never onto another's product. */
                && $specialty->fitsPlan($plan, $current)
                && $this->monthly($plan) > $currentMonthly
                && (int) $plan->max_users >= $usedSeats
                && (int) $plan->max_branches >= $activeBranches)
            ->sortBy(fn (CompanyPlan $plan) => $this->monthly($plan))
            ->first();

        return $next === null ? null : round(($this->monthly($next) - $currentMonthly) * 12, 2);
    }

    /** A yearly package is compared by what it costs each month. */
    protected function monthly(CompanyPlan $plan): float
    {
        return $plan->billing_period === 'yearly' ? (float) $plan->price / 12 : (float) $plan->price;
    }

    /**
     * @return Collection<int, CompanyPlan>
     */
    protected function plans(): Collection
    {
        return $this->plans ??= CompanyPlan::query()->with('features:id,key')->where('is_active', true)->get();
    }
}
