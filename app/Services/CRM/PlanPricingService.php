<?php

namespace App\Services\CRM;

use App\Models\CompanyPackageAddon;
use App\Models\CompanyPlan;
use App\Models\Lead;
use Illuminate\Support\Collection;

/**
 * What a package costs for a particular clinic.
 *
 * A price comes from exactly two places: the package, and the add-on catalogue.
 * A package's price covers the doctors and branches it names. A clinic with
 * more buys the "extra doctor" and "extra branch" add-ons, one for each beyond
 * that — so the figure a rep quotes follows the clinic in front of them, and
 * the add-on lines on the quotation are the same catalogue add-ons that raise
 * the clinic's limits once it is a customer. Nothing is typed in: if the
 * catalogue has no add-on for what the clinic needs, the package cannot be
 * quoted for it and says what to set up.
 */
class PlanPricingService
{
    /**
     * Doctors and branches recorded on the deal. Null for doctors when nobody
     * has recorded them: "not asked" is not the same as "none", and only the
     * rep can supply the number.
     *
     * @return array{doctors: int|null, branches: int}
     */
    public function facilityCounts(Lead $lead): array
    {
        $lead->loadMissing('branches');

        $recorded = $lead->branches->pluck('doctor_count')->filter(fn ($count) => $count !== null);

        return [
            'doctors' => $recorded->isEmpty() ? null : (int) $recorded->sum(),
            'branches' => max((int) $lead->branch_count, $lead->branches->count(), 1),
        ];
    }

    /**
     * The package priced for this many doctors and branches.
     *
     * @return array{
     *     plan_id: int, name: string, base: float, extra_doctors: int, extra_branches: int,
     *     lines: list<array<string, mixed>>, total: float, can_price: bool, problems: list<string>
     * }
     */
    public function price(CompanyPlan $plan, int $doctors, int $branches): array
    {
        $extraDoctors = max(0, $doctors - (int) $plan->max_doctors);
        $extraBranches = max(0, $branches - (int) $plan->max_branches);
        $problems = [];
        $lines = [];
        $total = (float) $plan->price;

        foreach ([
            ['additional_doctors', $extraDoctors, 'doctor', 'doctors', (int) $plan->max_doctors],
            ['extra_branch', $extraBranches, 'branch', 'branches', (int) $plan->max_branches],
        ] as [$entitlement, $extra, $singular, $plural, $included]) {
            if ($extra === 0) {
                continue;
            }

            $addon = $this->addonFor($entitlement);

            if ($addon === null) {
                $problems[] = "{$plan->name} includes {$included} ".($included === 1 ? $singular : $plural)
                    .', and no "'.CompanyPackageAddon::LIMIT_ENTITLEMENTS[$entitlement].'" add-on is set up to sell more.';

                continue;
            }

            $total += round($extra * (float) $addon->price, 2);
            $lines[] = [
                'title' => "{$addon->name} (+{$extra})",
                'description' => "Beyond the {$included} {$plural} included in {$plan->name}.",
                'item_type' => 'addon',
                'company_package_addon_id' => $addon->id,
                'quantity' => $extra,
                'unit_price' => (float) $addon->price,
                'discount' => 0.00,
            ];
        }

        return [
            'plan_id' => $plan->id,
            'name' => $plan->name,
            'base' => (float) $plan->price,
            'extra_doctors' => $extraDoctors,
            'extra_branches' => $extraBranches,
            'lines' => $lines,
            'total' => round($total, 2),
            'can_price' => $problems === [],
            'problems' => $problems,
        ];
    }

    /**
     * Every active package priced for this clinic, the cheapest that can serve
     * it marked as the recommendation.
     *
     * @param  Collection<int, CompanyPlan>  $plans
     * @return list<array<string, mixed>>
     */
    public function options(Collection $plans, int $doctors, int $branches): array
    {
        $options = $plans->map(fn (CompanyPlan $plan) => $this->price($plan, $doctors, $branches) + [
            'max_doctors' => (int) $plan->max_doctors,
            'max_branches' => (int) $plan->max_branches,
            'billing_period' => $plan->billing_period,
        ])->sortBy([['can_price', 'desc'], ['total', 'asc']])->values();

        $recommended = $options->firstWhere('can_price', true)['plan_id'] ?? null;

        return $options->map(fn (array $option) => $option + ['recommended' => $option['plan_id'] === $recommended])->all();
    }

    /**
     * The catalogue add-on that sells one more of something: the first active
     * one, in the order the catalogue lists them.
     */
    protected function addonFor(string $entitlement): ?CompanyPackageAddon
    {
        return CompanyPackageAddon::query()
            ->where('is_active', true)
            ->where('entitlement', $entitlement)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
    }
}
