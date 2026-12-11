<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * Two patients of one clinic who are family. `relation` says what
 * `relative_patient_id` is to `patient_id`; from the other side it reads
 * the other way round (`PatientFamily`).
 */
class PatientFamilyLink extends Model
{
    use ClinicScoped;

    /** The relation, and how it reads from the relative's own record. */
    public const RELATIONS = [
        'spouse' => 'spouse',
        'child' => 'parent',
        'parent' => 'child',
        'sibling' => 'sibling',
        'other' => 'other',
    ];

    public const LABELS = [
        'spouse' => 'Husband / wife',
        'child' => 'Child',
        'parent' => 'Parent',
        'sibling' => 'Brother / sister',
        'other' => 'Other family',
    ];

    protected $fillable = ['clinic_id', 'patient_id', 'relative_patient_id', 'relation', 'created_by'];
}
