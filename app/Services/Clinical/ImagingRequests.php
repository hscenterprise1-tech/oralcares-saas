<?php

namespace App\Services\Clinical;

use App\Models\ClinicalOrderItem;
use App\Models\Patient;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The imaging a doctor has asked for and not yet been given: the only patients
 * someone who takes images, without the patient directory, works with.
 */
class ImagingRequests
{
    /**
     * @param  list<int>|null  $branchIds  null for every branch
     */
    public static function openPatientIds(int $clinicId, ?array $branchIds): Builder
    {
        return DB::table('clinical_orders')
            ->join('clinical_order_items', 'clinical_order_items.clinical_order_id', '=', 'clinical_orders.id')
            ->where('clinical_orders.clinic_id', $clinicId)
            ->where('clinical_order_items.category', 'imaging')
            ->whereIn('clinical_order_items.status', [ClinicalOrderItem::ORDERED, ClinicalOrderItem::COLLECTED])
            ->when($branchIds !== null, fn (Builder $query) => $query->whereIn('clinical_orders.branch_id', $branchIds === [] ? [0] : $branchIds))
            ->select('clinical_orders.patient_id');
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    public static function isOpenFor(Patient $patient, ?array $branchIds): bool
    {
        return self::openPatientIds((int) $patient->clinic_id, $branchIds)->where('clinical_orders.patient_id', $patient->id)->exists();
    }
}
