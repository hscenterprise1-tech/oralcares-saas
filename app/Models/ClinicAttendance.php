<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Database\Factories\ClinicAttendanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One staff member's attendance on one day. Leave is not stored here: approved leave says so itself. */
class ClinicAttendance extends Model
{
    /** @use HasFactory<ClinicAttendanceFactory> */
    use ClinicScoped, HasFactory;

    public const PRESENT = 'present';

    public const HALF_DAY = 'half_day';

    public const ABSENT = 'absent';

    public const STATUSES = [self::PRESENT, self::HALF_DAY, self::ABSENT];

    protected $fillable = ['clinic_id', 'clinic_employee_id', 'branch_id', 'work_date', 'status', 'check_in_at', 'check_out_at', 'note', 'recorded_by'];

    /** `work_date` stays a plain "Y-m-d" string, so a day is found by the same text on every database. */
    protected function casts(): array
    {
        return ['check_in_at' => 'datetime', 'check_out_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(ClinicEmployee::class, 'clinic_employee_id');
    }

    /** Minutes between check-in and check-out; null until both are recorded. */
    public function minutesWorked(): ?int
    {
        if ($this->check_in_at === null || $this->check_out_at === null) {
            return null;
        }

        return max(0, (int) $this->check_in_at->diffInMinutes($this->check_out_at));
    }
}
