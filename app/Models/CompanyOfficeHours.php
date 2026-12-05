<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When the company's own day starts and ends. One row; the column defaults
 * apply until somebody saves their own.
 */
class CompanyOfficeHours extends Model
{
    protected $table = 'company_office_hours';

    protected $fillable = ['starts_at', 'ends_at', 'grace_minutes', 'remind_missing'];

    protected $attributes = [
        'starts_at' => '09:30',
        'ends_at' => '18:30',
        'grace_minutes' => 15,
        'remind_missing' => true,
    ];

    protected function casts(): array
    {
        return ['grace_minutes' => 'integer', 'remind_missing' => 'boolean'];
    }

    public static function current(): self
    {
        return self::query()->first() ?? new self;
    }

    public function startsOn(Carbon $day): Carbon
    {
        return $day->copy()->setTimeFromTimeString($this->starts_at);
    }

    public function endsOn(Carbon $day): Carbon
    {
        return $day->copy()->setTimeFromTimeString($this->ends_at);
    }

    /** After this a check-in is late, and a missing one is chased. */
    public function lateAfter(Carbon $day): Carbon
    {
        return $this->startsOn($day)->addMinutes($this->grace_minutes);
    }
}
