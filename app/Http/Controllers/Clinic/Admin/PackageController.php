<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClinicPackage;
use App\Services\Clinic\BranchAccess;
use App\Services\ClinicContext;
use App\Services\Security\SecurityAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Making and changing the clinic's packages (`catalog.manage`). A package is switched off, never deleted. */
class PackageController extends Controller
{
    public function __construct(protected ClinicContext $clinicContext, protected SecurityAudit $audit, protected BranchAccess $access) {}

    public function store(Request $request): RedirectResponse
    {
        // A package has one price for every branch.
        $this->access->authorizeClinicWide();
        $package = ClinicPackage::create(['clinic_id' => $this->clinicContext->clinic()->id] + $this->validated($request));
        $this->audit->record('catalog.package_created', $package, ['price' => (float) $package->price]);

        return back()->with('success', "Package “{$package->name}” added.");
    }

    public function update(Request $request, int $package): RedirectResponse
    {
        $this->access->authorizeClinicWide();
        $found = ClinicPackage::query()->where('clinic_id', $this->clinicContext->clinic()->id)->findOrFail($package);
        $found->update($this->validated($request));
        $this->audit->record('catalog.package_changed', $found, ['price' => (float) $found->price, 'active' => $found->is_active]);

        return back()->with('success', 'Package saved.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'price' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'procedure_ids' => ['required', 'array', 'min:1', 'max:20'],
            'procedure_ids.*' => ['integer', 'distinct', Rule::exists('clinical_procedures', 'id')->where('clinic_id', $this->clinicContext->clinic()->id)],
            'is_active' => ['sometimes', 'boolean'],
        ], ['procedure_ids.required' => 'Pick at least one service for the package.']);
    }
}
