<?php

namespace App\Support\Specialty;

use App\Models\CompanyPlan;
use App\Models\Lead;
use Illuminate\Support\Collection;

/**
 * Which specialty product a package sells, and whether a deal may be sold it.
 *
 * A package names its product through its features: a feature named after a
 * registry module (`dental`, `physiotherapy`) makes it a Dental or a Physio
 * package, and a package with no such feature is a general one that suits any
 * clinic. The clinic side already honours that when it decides what a clinic
 * may use (`SpecialtyEntitlements`); this is the selling side of the same rule.
 *
 * Without it every package was offered to every deal, so a dental clinic could
 * be quoted, trialled and onboarded on the Physio plan — and the entitlement
 * model, correctly, then switched Physio on for it.
 */
class PlanSpecialty
{
    /** A deal that says it is multi-speciality is not narrowed to one product. */
    private const UNRESTRICTED_DEAL_SPECIALTY = 'multi_specialty';

    public function __construct(protected PracticeAreas $areas) {}

    /**
     * The modules a package sells — empty for a general package.
     *
     * @return list<string>
     */
    public function modulesOfPlan(CompanyPlan $plan): array
    {
        $plan->loadMissing('features:id,key');
        $known = array_keys($this->areas->modules());

        return array_values(array_intersect($plan->features->pluck('key')->all(), $known));
    }

    /**
     * The modules a deal practises, or null when it is not narrowed to any.
     *
     * Null means "no restriction": a deal with no recorded specialty, one that
     * is multi-speciality, or one whose specialties are not products we sell.
     *
     * @return list<string>|null
     */
    public function modulesOfLead(Lead $lead): ?array
    {
        return $this->modulesOfSpecialties((array) $lead->healthcare_specialties);
    }

    /**
     * The same, for a list of specialty keys not yet saved on a deal.
     *
     * @param  array<int, mixed>  $specialties
     * @return list<string>|null
     */
    public function modulesOfSpecialties(array $specialties): ?array
    {
        $specialties = array_values(array_filter($specialties, 'is_string'));

        if ($specialties === [] || in_array(self::UNRESTRICTED_DEAL_SPECIALTY, $specialties, true)) {
            return null;
        }

        $modules = array_values(array_unique(array_filter(
            array_map(fn (string $specialty) => $this->areas->moduleOfSpecialty($specialty), $specialties)
        )));

        return $modules === [] ? null : $modules;
    }

    /**
     * Whether a package suits a set of specialty keys — for a deal being created
     * or edited, before its specialties are saved.
     *
     * @param  array<int, mixed>  $specialties
     */
    public function fitsSpecialties(CompanyPlan $plan, array $specialties): bool
    {
        return $this->fits($this->modulesOfPlan($plan), $this->modulesOfSpecialties($specialties));
    }

    /** Whether a package may be sold to a deal. */
    public function fitsLead(CompanyPlan $plan, Lead $lead): bool
    {
        return $this->fits($this->modulesOfPlan($plan), $this->modulesOfLead($lead));
    }

    /**
     * Whether a package may replace another on the same account: a Dental
     * customer is not moved onto Physio, though either may move to or from a
     * general package.
     */
    public function fitsPlan(CompanyPlan $plan, ?CompanyPlan $current): bool
    {
        return $current === null || $this->fits($this->modulesOfPlan($plan), $this->modulesOfPlan($current) ?: null);
    }

    /**
     * The packages from a list that a deal may be sold.
     *
     * @template T of iterable<int, CompanyPlan>
     *
     * @param  iterable<int, CompanyPlan>  $plans
     * @return Collection<int, CompanyPlan>
     */
    public function forLead(iterable $plans, Lead $lead): Collection
    {
        return collect($plans)->filter(fn (CompanyPlan $plan) => $this->fitsLead($plan, $lead))->values();
    }

    /** "Dental", "Physiotherapy" — or null for a general package. */
    public function label(CompanyPlan $plan): ?string
    {
        $labels = array_map(fn (string $module) => $this->areas->moduleLabel($module) ?? $module, $this->modulesOfPlan($plan));

        return $labels === [] ? null : implode(' + ', $labels);
    }

    /** Why a package cannot be sold to a deal, for a validation message. */
    public function refusal(CompanyPlan $plan, Lead|array $deal): string
    {
        $modules = $deal instanceof Lead ? $this->modulesOfLead($deal) : $this->modulesOfSpecialties($deal);
        $deal = array_map(fn (string $module) => $this->areas->moduleLabel($module) ?? $module, $modules ?? []);

        return sprintf(
            '"%s" is a %s package; this deal is %s. Choose a %s or a general package.',
            $plan->name,
            $this->label($plan) ?? 'general',
            $deal === [] ? 'not narrowed to a specialty' : 'a '.implode(' / ', $deal).' clinic',
            $deal === [] ? 'matching' : implode(' / ', $deal)
        );
    }

    /**
     * @param  list<string>  $planModules
     * @param  list<string>|null  $targetModules  null = no restriction
     */
    private function fits(array $planModules, ?array $targetModules): bool
    {
        if ($planModules === [] || $targetModules === null) {
            return true;
        }

        return array_intersect($planModules, $targetModules) !== [];
    }
}
