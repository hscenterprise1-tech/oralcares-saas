<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * One immutable version of a visit fee. Only `ClinicFees` writes these.
 */
class ClinicFeeVersion extends Model
{
    use ClinicScoped;

    public const REGISTRATION = 'registration';

    public const CONSULTATION_NEW = 'consultation_new';

    public const CONSULTATION_REPEAT = 'consultation_repeat';

    public const CONSULTATION_FOLLOW_UP = 'consultation_follow_up';

    public const CONSULTATION_EMERGENCY = 'consultation_emergency';

    public const KEYS = [
        self::REGISTRATION,
        self::CONSULTATION_NEW,
        self::CONSULTATION_REPEAT,
        self::CONSULTATION_FOLLOW_UP,
        self::CONSULTATION_EMERGENCY,
    ];

    protected $fillable = [
        'clinic_id', 'branch_id', 'doctor_id', 'fee_key', 'is_enabled', 'amount', 'effective_from', 'effective_to', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'amount' => 'decimal:2',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
        ];
    }
}
