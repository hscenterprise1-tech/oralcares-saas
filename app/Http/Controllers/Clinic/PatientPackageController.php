<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\ClinicPackage;
use App\Models\Patient;
use App\Services\Billing\ClinicPackages;
use App\Services\ClinicContext;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Billing a package to a patient, at the branch the member is working in (`billing.create` there). */
class PatientPackageController extends Controller
{
    public function __construct(protected ClinicContext $clinicContext, protected ClinicPackages $packages) {}

    public function store(Request $request, Patient $patient): RedirectResponse
    {
        abort_unless($patient->clinic_id === $this->clinicContext->clinic()?->id, 404);
        $this->authorize('view', $patient);
        $branch = $this->clinicContext->branch() ?? abort(403);
        abort_unless($request->user()->hasClinicPermissionAt(ClinicPermission::BillingCreate, $branch), 403);
        $data = $request->validate(['package_id' => ['required', 'integer']]);
        $package = ClinicPackage::query()->where('clinic_id', $patient->clinic_id)->findOrFail($data['package_id']);

        try {
            $bill = $this->packages->bill($package, $patient, $branch, $this->clinicContext->currentEmployee());
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['package_id' => $e->getMessage()]);
        }

        return back()->with('success', "Bill {$bill->billing_number} made for {$package->name}.");
    }
}
