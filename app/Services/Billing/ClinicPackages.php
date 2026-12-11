<?php

namespace App\Services\Billing;

use App\Models\Branch;
use App\Models\ClinicalProcedure;
use App\Models\ClinicEmployee;
use App\Models\ClinicPackage;
use App\Models\Patient;
use App\Models\PatientBilling;
use App\Services\BillingService;
use DomainException;
use Illuminate\Support\Collection;

/**
 * The clinic's packages, and billing one to a patient: an ordinary bill with
 * one line at the package price that names what is included.
 */
class ClinicPackages
{
    public function __construct(protected BillingService $billing) {}

    /**
     * @return list<array{id: int, name: string, price: float, procedure_ids: list<int>, includes: list<string>, active: bool}>
     */
    public function list(int $clinicId, bool $activeOnly = false): array
    {
        $packages = ClinicPackage::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('name')->limit(100)->get();
        $names = $this->names($clinicId, $packages->flatMap(fn (ClinicPackage $package) => $package->procedure_ids));

        return $packages->map(fn (ClinicPackage $package) => [
            'id' => $package->id,
            'name' => $package->name,
            'price' => (float) $package->price,
            'procedure_ids' => array_values(array_map('intval', $package->procedure_ids)),
            'includes' => collect($package->procedure_ids)->map(fn ($id) => $names->get((int) $id))->filter()->values()->all(),
            'active' => $package->is_active,
        ])->all();
    }

    public function bill(ClinicPackage $package, Patient $patient, Branch $branch, ?ClinicEmployee $by): PatientBilling
    {
        if (! $package->is_active) {
            throw new DomainException('That package is switched off.');
        }
        $included = $this->names($package->clinic_id, collect($package->procedure_ids))->values()->implode(', ');

        return $this->billing->createBill($branch->clinic, $patient, $branch, [[
            'description' => mb_strimwidth($package->name.($included === '' ? '' : " (includes {$included})"), 0, 250, '…'),
            'quantity' => 1,
            'unit_price' => (float) $package->price,
        ]], creator: $by);
    }

    /**
     * @param  Collection<int, mixed>  $ids
     * @return Collection<int, string>
     */
    private function names(int $clinicId, Collection $ids): Collection
    {
        return ClinicalProcedure::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)->whereIn('id', $ids->unique()->all())->pluck('name', 'id');
    }
}
