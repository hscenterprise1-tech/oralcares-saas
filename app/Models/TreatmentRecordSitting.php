<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One visit of a multi-visit dental treatment: which stage it covered, what the doctor noted, what was charged.
 */
class TreatmentRecordSitting extends Model
{
    use ClinicScoped;

    protected $fillable = [
        'clinic_id',
        'treatment_record_id',
        'encounter_id',
        'doctor_id',
        'patient_procedure_id',
        'number',
        'stage',
        'note',
        'materials',
        'next_plan',
        'next_instructions',
        'next_visit_on',
        'charged',
        'done_at',
    ];

    protected function casts(): array
    {
        return ['charged' => 'decimal:2', 'done_at' => 'datetime', 'next_visit_on' => 'date'];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(TreatmentRecord::class, 'treatment_record_id');
    }

    /** The doctor who did this sitting. */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(ClinicEmployee::class, 'doctor_id');
    }

    public function encounter(): BelongsTo
    {
        return $this->belongsTo(ClinicalEncounter::class, 'encounter_id');
    }
}
