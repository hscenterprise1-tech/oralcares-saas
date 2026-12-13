<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use App\Traits\InheritsClinicOwnership;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A patient's treatment plan: proposed in a consultation, accepted by the
 * patient, then worked through item by item across visits. Written through
 * `Dental\DentalRecord`.
 */
class TreatmentPlan extends Model
{
    use ClinicScoped, InheritsClinicOwnership;

    public const PROPOSED = 'proposed';

    public const ACCEPTED = 'accepted';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const DRAFT = 'draft';

    /** Accepted and under way: at least one treatment has been done. */
    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const DECLINED = 'declined';

    /** Sent to another clinician or clinic: the work is theirs now. */
    public const REFERRED = 'referred';

    /** Shown to the patient with its estimate and not yet answered. */
    public const PRESENTED = 'presented';

    /** How the patient can have agreed, with the clinic's consent record as evidence. */
    public const CONSENT_METHODS = ['verbal', 'written', 'digital'];

    /** Accepted in the visit itself (the work was planned or done there): no consent form behind it. */
    public const CHAIRSIDE = 'chairside';

    /** Plans whose treatments can still be done. */
    public const WORKABLE = [self::ACCEPTED, self::ACTIVE];

    /** Plans that are finished one way or another. */
    public const CLOSED = [self::COMPLETED, self::DECLINED, self::CANCELLED, self::REFERRED];

    protected $fillable = [
        'clinic_id',
        'patient_id',
        'encounter_id',
        'title',
        'status',
        'notes',
        'created_by',
        'accepted_at',
        'presented_at',
        'presented_by',
        'consent_record_id',
        'consent_method',
        'consented_by_name',
        'referred_at',
        'referred_to',
        'completed_at',
        'paused_at',
        'declined_at',
        'cancelled_at',
        'status_reason',
    ];

    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
            'presented_at' => 'datetime',
            'referred_at' => 'datetime',
            'completed_at' => 'datetime',
            'paused_at' => 'datetime',
            'declined_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::PROPOSED, self::ACCEPTED, 'draft'], true);
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function encounter(): BelongsTo
    {
        return $this->belongsTo(ClinicalEncounter::class, 'encounter_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(ClinicEmployee::class, 'created_by');
    }

    /** The consent record that is the evidence of the patient's agreement, when one was captured. */
    public function consent(): BelongsTo
    {
        return $this->belongsTo(ConsentRecord::class, 'consent_record_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(TreatmentRecord::class);
    }
}
