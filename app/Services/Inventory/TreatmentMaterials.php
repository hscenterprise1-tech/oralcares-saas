<?php

namespace App\Services\Inventory;

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;
use App\Models\ClinicalProcedureMaterial;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\User;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicClock;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * What each service uses from stock. The clinic lists it once on the service;
 * signing a consultation then takes it out of the branch's stock.
 */
class TreatmentMaterials
{
    public function __construct(
        protected ClinicInventory $inventory,
        protected SecurityAudit $audit,
    ) {}

    /**
     * Replace the list for one service.
     *
     * @param  list<array{item_id: int|string, quantity: float|int|string}>  $rows
     *
     * @throws DomainException
     */
    public function save(Clinic $clinic, ClinicalProcedure $service, array $rows, User $by): void
    {
        $ids = array_map(fn (array $row) => (int) $row['item_id'], $rows);
        if (InventoryItem::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->whereIn('id', $ids)->count() !== count($ids)) {
            throw new DomainException('Choose each thing once, from your own stock list.');
        }

        DB::transaction(function () use ($clinic, $service, $rows, $by) {
            ClinicalProcedureMaterial::query()->withoutGlobalScopes()->where('clinical_procedure_id', $service->id)->delete();
            foreach ($rows as $row) {
                ClinicalProcedureMaterial::query()->create([
                    'clinic_id' => $clinic->id, 'clinical_procedure_id' => $service->id,
                    'inventory_item_id' => (int) $row['item_id'], 'quantity' => round((float) $row['quantity'], 2),
                ]);
            }
            $this->audit->record('inventory.service_materials_saved', $service, ['clinic_id' => $clinic->id, 'service' => $service->name, 'items' => count($rows)], ['clinic_id' => $clinic->id, 'actor_user_id' => $by->id]);
        });
    }

    /**
     * Take out of stock what the work done in this consultation used. Takes
     * only what the branch holds: a short shelf never stops a doctor signing.
     */
    public function useFor(ClinicalEncounter $encounter, User $by): void
    {
        $done = $encounter->procedures()->withoutGlobalScopes()->whereNotNull('clinical_procedure_id')
            ->whereIn('status', ['performed', 'completed'])->get(['clinical_procedure_id', 'quantity']);
        if ($done->isEmpty()) {
            return;
        }
        $materials = ClinicalProcedureMaterial::query()->withoutGlobalScopes()->where('clinic_id', $encounter->clinic_id)
            ->whereIn('clinical_procedure_id', $done->pluck('clinical_procedure_id'))->get();
        if ($materials->isEmpty()) {
            return;
        }

        $times = $done->groupBy('clinical_procedure_id')->map(fn ($rows) => $rows->sum(fn ($row) => max(1, (int) $row->quantity)));
        $needed = $materials->groupBy('inventory_item_id')
            ->map(fn ($rows) => $rows->sum(fn (ClinicalProcedureMaterial $row) => (float) $row->quantity * $times[$row->clinical_procedure_id]));

        $clinic = Clinic::query()->findOrFail($encounter->clinic_id);
        $branch = Branch::query()->withoutGlobalScopes()->findOrFail($encounter->branch_id);
        $today = ClinicClock::today()->toDateString();

        foreach ($needed as $itemId => $quantity) {
            $item = InventoryItem::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->find($itemId);
            if (! $item) {
                continue;
            }
            $held = (float) InventoryBatch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->where('inventory_item_id', $item->id)
                ->where(fn ($q) => $q->whereNull('expiry_date')->orWhere('expiry_date', '>=', $today))->sum('current_quantity');
            $take = round(min($quantity, $held), 2);
            if ($take > 0) {
                $this->inventory->consume($clinic, $branch, $by, $item, $take, "Used in consultation {$encounter->encounter_number}");
            }
        }
    }
}
