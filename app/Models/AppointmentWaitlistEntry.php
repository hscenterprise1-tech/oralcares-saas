<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Database\Factories\AppointmentWaitlistEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone waiting for an earlier or a suitable time at a branch. */
class AppointmentWaitlistEntry extends Model
{
    /** @use HasFactory<AppointmentWaitlistEntryFactory> */
    use ClinicScoped, HasFactory;

    public const WAITING = 'waiting';

    public const BOOKED = 'booked';

    public const REMOVED = 'removed';

    public const PERIODS = ['morning', 'afternoon', 'evening'];

    protected $fillable = ['clinic_id', 'branch_id', 'patient_id', 'name', 'phone', 'practitioner_id', 'wanted_date', 'wanted_period', 'note', 'status', 'appointment_id', 'created_by', 'closed_by', 'closed_at'];

    protected $attributes = ['status' => self::WAITING];

    /** `wanted_date` stays a plain "Y-m-d" string, so a day is found by the same text on every database. */
    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function practitioner(): BelongsTo
    {
        return $this->belongsTo(ClinicEmployee::class, 'practitioner_id');
    }
}
