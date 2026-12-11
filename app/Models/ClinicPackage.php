<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Illuminate\Database\Eloquent\Model;

/** Services offered together at one price ("cleaning + whitening"). */
class ClinicPackage extends Model
{
    use ClinicScoped;

    protected $fillable = ['clinic_id', 'name', 'price', 'procedure_ids', 'is_active'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'procedure_ids' => 'array', 'is_active' => 'boolean'];
    }
}
