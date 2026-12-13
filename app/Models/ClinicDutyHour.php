<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Database\Factories\ClinicDutyHourFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One weekday of a staff member's duty roster (0 = Sunday), as "HH:MM:SS" times. */
class ClinicDutyHour extends Model
{
    /** @use HasFactory<ClinicDutyHourFactory> */
    use ClinicScoped, HasFactory;

    protected $fillable = ['clinic_id', 'clinic_employee_id', 'clinic_shift_id', 'day_of_week', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['day_of_week' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(ClinicEmployee::class, 'clinic_employee_id');
    }
}
