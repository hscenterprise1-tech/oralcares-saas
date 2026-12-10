<?php

namespace App\Http\Controllers\Company\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompanyFeature;
use App\Models\CompanyPackageAddon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The add-on catalogue: what can be sold on top of a plan, and what buying it
 * grants. Lives on the Packages page, under the same permission.
 */
class AddonController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('crm.packages.manage');

        $addon = CompanyPackageAddon::create($this->validated($request));

        return back()->with('success', "Add-on \"{$addon->name}\" created.");
    }

    public function update(Request $request, CompanyPackageAddon $addon): RedirectResponse
    {
        Gate::authorize('crm.packages.manage');

        $addon->update($this->validated($request));

        return back()->with('success', "Add-on \"{$addon->name}\" updated.");
    }

    public function destroy(CompanyPackageAddon $addon): RedirectResponse
    {
        Gate::authorize('crm.packages.manage');

        if ($addon->quotationItems()->exists()) {
            return back()->with('error', 'Quotations already use this add-on. Deactivate it instead, so they keep it.');
        }

        $addon->delete();

        return back()->with('success', 'Add-on removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $moduleKeys = CompanyFeature::query()->pluck('key')->map(fn (string $key) => "module:{$key}")->all();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['nullable', 'string', 'max:60'],
            'entitlement' => ['nullable', 'string', Rule::in([...array_keys(CompanyPackageAddon::LIMIT_ENTITLEMENTS), ...$moduleKeys])],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'pricing_basis' => ['required', Rule::in(['flat', 'per_user', 'per_month'])],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);

        /* The popup has no order field, so an edit leaves the saved order alone. A new add-on takes the column's default. */
        if (($data['sort_order'] ?? null) === null) {
            unset($data['sort_order']);
        }

        return $data;
    }
}
