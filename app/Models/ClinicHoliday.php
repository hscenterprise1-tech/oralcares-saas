<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A day the clinic is closed: for every branch (no branch) or one, once or
 * every year. Read through `ClinicHolidays`, which also honours the older
 * date list in the appointment settings.
 */
class ClinicHoliday extends Model
{
    protected $fillable = ['clinic_id', 'branch_id', 'name', 'holiday_date', 'repeats_yearly', 'created_by_user_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['holiday_date' => 'date:Y-m-d', 'repeats_yearly' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
