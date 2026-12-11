<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A claim sent to an insurer for one bill. Written only by `InsuranceClaims`. */
class InsuranceClaim extends Model
{
    use ClinicScoped;

    public const SENT = 'sent';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const PAID = 'paid';

    /** Still waiting on the insurer. */
    public const OPEN = [self::SENT, self::APPROVED];

    protected $table = 'patient_insurance_claims';

    protected $fillable = [
        'clinic_id', 'branch_id', 'patient_id', 'patient_billing_id', 'insurer', 'policy_number', 'claim_number',
        'claimed_amount', 'approved_amount', 'status', 'note', 'created_by', 'decided_at', 'paid_at',
    ];

    protected function casts(): array
    {
        return ['claimed_amount' => 'decimal:2', 'approved_amount' => 'decimal:2', 'decided_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(PatientBilling::class, 'patient_billing_id');
    }
}
