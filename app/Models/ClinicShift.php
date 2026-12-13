<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Database\Factories\ClinicShiftFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A named shift of a clinic with its start and end as "HH:MM:SS". */
class ClinicShift extends Model
{
    /** @use HasFactory<ClinicShiftFactory> */
    use ClinicScoped, HasFactory;

    protected $fillable = ['clinic_id', 'name', 'starts_at', 'ends_at'];
}
