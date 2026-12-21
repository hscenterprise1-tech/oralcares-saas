<?php

namespace App\Http\Controllers\Company\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompanyFeature;
use App\Models\CompanyPackageAddon;
use App\Models\CompanyPlan;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\SubscriptionOrder;
use App\Support\Specialty\PlanSpecialty;
use App\Support\Specialty\PracticeAreas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PackageController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('crm.packages.view');

        $plans = CompanyPlan::query()
            ->withCount(['subscriptions', 'trials'])
            ->with('features:id,key,name')
            ->orderBy('price')
            ->get()
            ->map(fn (CompanyPlan $plan) => $this->transform($plan));

        $features = CompanyFeature::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'key', 'name', 'description']);

        $specialtyKeys = array_keys(app(PracticeAreas::class)->modules());

        return Inertia::render('Company/Admin/Packages/Index', [
            'addons' => CompanyPackageAddon::query()
                ->withCount('quotationItems')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
                ->map(fn (CompanyPackageAddon $addon) => [
                    'id' => $addon->id,
                    'name' => $addon->name,
                    'type' => $addon->type,
                    'entitlement' => $addon->entitlement,
                    'price' => (float) $addon->price,
                    'pricing_basis' => $addon->pricing_basis,
                    'is_active' => $addon->is_active,
                    'quoted_count' => $addon->quotation_items_count,
                ])
                ->values(),
            /* What an add-on can grant: a limit the checks already count, or a module. */
            'entitlementOptions' => [
                ...collect(CompanyPackageAddon::LIMIT_ENTITLEMENTS)->map(fn (string $label, string $key) => ['value' => $key, 'label' => $label])->values()->all(),
                ...$features->map(fn (CompanyFeature $feature) => ['value' => "module:{$feature->key}", 'label' => "{$feature->name} module"])->all(),
            ],
            'packages' => $plans,
            /* Whether a package price already holds the GST, so the form says what billing will do. */
            'pricesIncludeGst' => (bool) config('commercial.prices_include_gst'),
            'gstRate' => (float) config('commercial.default_gst_rate', 18.00),
            /*
             * The two lists the form needs, split: the specialty a package sells
             * (one of them, or none) and the ordinary modules it includes. They
             * were one checklist, so "Dental" sat between "Billing" and "Lab" and
             * nothing said it decided who the package could be sold to.
             */
            'specialtyModules' => $features
                ->filter(fn (CompanyFeature $feature) => in_array($feature->key, $specialtyKeys, true))
                ->map(fn (CompanyFeature $feature) => [
                    'key' => $feature->key,
                    'label' => app(PracticeAreas::class)->moduleLabel($feature->key) ?? $feature->name,
                ])
                ->values(),
            'features' => $features->reject(fn (CompanyFeature $feature) => in_array($feature->key, $specialtyKeys, true))->values(),
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('crm.packages.manage');

        $validated = $this->validatePackage($request);
        $moduleKeys = $validated['module_keys'] ?? [];
        unset($validated['module_keys']);

        $plan = CompanyPlan::create($validated + [
            'key' => str($validated['name'])->slug().'-'.str()->random(4),
            'version' => 1,
        ]);

        $plan->features()->sync(CompanyFeature::whereIn('key', $moduleKeys)->pluck('id'));

        return back()->with('success', "Package \"{$plan->name}\" created.");
    }

    public function update(Request $request, CompanyPlan $package)
    {
        Gate::authorize('crm.packages.manage');

        $validated = $this->validatePackage($request, $package);
        $moduleKeys = $validated['module_keys'] ?? [];
        unset($validated['module_keys']);

        /*
         * A package that has been sold keeps the product it was sold as. Switching
         * Dental to Physio would, through the entitlement model, switch Physio on
         * and Dental off for every clinic already on it.
         */
        $specialty = app(PlanSpecialty::class);
        $before = $specialty->modulesOfPlan($package);
        $after = array_values(array_intersect($moduleKeys, array_keys(app(PracticeAreas::class)->modules())));

        $changed = array_diff($before, $after) !== [] || array_diff($after, $before) !== [];

        if ($changed && $package->subscriptions()->exists()) {
            throw ValidationException::withMessages([
                'module_keys' => 'This package already has subscribers, so its specialty cannot change. Create a new package for the other specialty instead.',
            ]);
        }

        $package->update($validated);
        $package->features()->sync(CompanyFeature::whereIn('key', $moduleKeys)->pluck('id'));

        return back()->with('success', "Package \"{$package->name}\" updated.");
    }

    public function destroy(CompanyPlan $package)
    {
        Gate::authorize('crm.packages.manage');

        if ($package->subscriptions()->exists()) {
            return back()->with('error', 'Cannot delete a package with active subscriptions. Deactivate it instead.');
        }

        /* The database would blank the plan on every sale that points at it. */
        if ($package->trials()->withoutGlobalScopes()->exists()
            || CompanyQuotation::query()->withoutGlobalScopes()->where('company_plan_id', $package->id)->exists()
            || SubscriptionOrder::query()->withoutGlobalScopes()->where('company_plan_id', $package->id)->exists()
            || Lead::query()->where('selected_plan_id', $package->id)->exists()) {
            return back()->with('error', 'Deals, trials or quotations already use this package. Switch it off instead, so they keep it.');
        }

        $package->delete();

        return back()->with('success', 'Package removed.');
    }

    protected function validatePackage(Request $request, ?CompanyPlan $ignore = null): array
    {
        $validated = $request->validate([
            /* Two packages with one name cannot be told apart in a quotation. */
            'name' => ['required', 'string', 'max:255', Rule::unique('company_plans', 'name')->ignore($ignore?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', 'numeric', 'min:0'],
            'billing_period' => ['required', 'string', 'in:monthly,yearly'],
            'max_users' => ['required', 'integer', 'min:1'],
            'additional_user_price' => ['nullable', 'numeric', 'min:0'],
            'max_doctors' => ['required', 'integer', 'min:1'],
            'max_staff' => ['nullable', 'integer', 'min:0'],
            'max_branches' => ['required', 'integer', 'min:1'],
            'storage_limit_gb' => ['required', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
            'is_trial_available' => ['sometimes', 'boolean'],
            'trial_duration_days' => ['required_if:is_trial_available,true', 'nullable', 'integer', 'min:1', 'max:90'],
            'module_keys' => ['sometimes', 'array'],
            'module_keys.*' => ['string', 'exists:company_features,key'],
        ]);

        /* Doctors hold logins too, so a plan cannot allow more doctors than it allows logins. */
        if ((int) $validated['max_doctors'] > (int) $validated['max_users']) {
            throw ValidationException::withMessages([
                'max_doctors' => 'Doctors cannot be more than total logins.',
            ]);
        }

        /* A package sells one specialty's product, or none (any clinic) — never two at once. */
        $selling = array_values(array_intersect($validated['module_keys'] ?? [], array_keys(app(PracticeAreas::class)->modules())));

        if (count($selling) > 1) {
            throw ValidationException::withMessages([
                'module_keys' => 'A package sells one specialty. Choose Dental or Physiotherapy, or leave it general for any clinic.',
            ]);
        }

        return $validated;
    }

    protected function transform(CompanyPlan $plan): array
    {
        return [
            'id' => $plan->id,
            'name' => $plan->name,
            'description' => $plan->description,
            'price' => (float) $plan->price,
            'billing_period' => $plan->billing_period,
            'max_users' => $plan->max_users,
            'additional_user_price' => $plan->additional_user_price !== null ? (float) $plan->additional_user_price : null,
            'max_doctors' => $plan->max_doctors,
            'max_staff' => $plan->max_staff,
            'max_branches' => $plan->max_branches,
            'storage_limit_gb' => $plan->storage_limit_gb,
            'is_active' => $plan->is_active,
            'is_trial_available' => $plan->is_trial_available,
            'trial_duration_days' => $plan->trial_duration_days,
            'subscriptions_count' => $plan->subscriptions_count ?? 0,
            'module_keys' => $plan->features->pluck('key')->all(),
            /* The specialty product this package sells, or null for a general one: what groups the catalogue. */
            'specialty' => app(PlanSpecialty::class)->label($plan),
        ];
    }
}
