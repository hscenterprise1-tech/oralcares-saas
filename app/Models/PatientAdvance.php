<?php

namespace App\Models;

use App\PaymentMethod;
use App\Traits\ClinicScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * Money a patient left with the clinic (`deposit`) or took back (`return`).
 * Written only by `PatientAdvances`.
 */
class PatientAdvance extends Model
{
    use ClinicScoped;

    public const DEPOSIT = 'deposit';

    public const RETURNED = 'return';

    protected $fillable = ['clinic_id', 'branch_id', 'patient_id', 'kind', 'receipt_number', 'amount', 'payment_method', 'note', 'recorded_by', 'request_key'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'payment_method' => PaymentMethod::class];
    }
}
