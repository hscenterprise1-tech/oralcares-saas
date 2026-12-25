<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One doctor covering another's patient between two moments, for the named
 * things (`ABILITIES`). Ended early by revoking; past its end it grants
 * nothing, whatever its status still says.
 */
class PatientCoverage extends Model
{
    use ClinicScoped;

    public const ACTIVE = 'active';

    public const REVOKED = 'revoked';

    public const EXPIRED = 'expired';

    /** What a cover may grant, on top of the doctor's own permissions. Reading the record is always part of it. */
    public const ABILITIES = [
        'view' => 'View profile, history, dental chart and past treatment',
        'consult' => 'Start a consultation',
        'notes' => 'Write clinical notes, chart and prescriptions',
        'treatment' => 'Manage and continue treatment',
    ];

    protected $fillable = [
        'clinic_id', 'patient_id', 'original_doctor_id', 'covering_doctor_id', 'starts_at', 'expires_at',
        'reason', 'permissions', 'status', 'created_by', 'revoked_by', 'revoked_at',
    ];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime', 'permissions' => 'array'];
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('status', self::ACTIVE)->where('starts_at', '<=', now())->where('expires_at', '>', now());
    }

    public function grants(string $ability): bool
    {
        return $ability === 'view' || in_array($ability, $this->permissions ?? [], true);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function coveringDoctor(): BelongsTo
    {
        return $this->belongsTo(ClinicEmployee::class, 'covering_doctor_id');
    }

    public function originalDoctor(): BelongsTo
    {
        return $this->belongsTo(ClinicEmployee::class, 'original_doctor_id');
    }
}
