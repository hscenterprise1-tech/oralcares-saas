<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompanyVendor extends Model
{
    protected $fillable = ['name', 'contact_name', 'email', 'phone', 'gstin', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(CompanyExpense::class, 'vendor_id');
    }
}
