<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing from stock that a service uses each time it is done. Written by `TreatmentMaterials` only.
 */
class ClinicalProcedureMaterial extends Model
{
    use ClinicScoped;

    protected $fillable = ['clinic_id', 'clinical_procedure_id', 'inventory_item_id', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
