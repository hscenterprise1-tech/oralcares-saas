<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Money the clinic paid a supplier. Written by `ClinicPurchasing` only.
 */
class InventoryVendorPayment extends Model
{
    protected $fillable = ['clinic_id', 'vendor_id', 'amount', 'paid_on', 'payment_method', 'note', 'recorded_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date'];
    }
}
