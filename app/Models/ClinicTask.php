<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A piece of work the clinic gives one of its own staff ("call the lab",
 * "order gloves"), optionally about a patient. Not the platform's CRM
 * `Task`, which never belongs to clinic users.
 */
class ClinicTask extends Model
{
    use ClinicScoped;

    public const OPEN = 'open';

    public const IN_PROGRESS = 'in_progress';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::OPEN, self::IN_PROGRESS, self::DONE, self::CANCELLED];

    /** Still to be done. */
    public const PENDING = [self::OPEN, self::IN_PROGRESS];

    public const PRIORITIES = ['normal', 'high', 'urgent'];

    protected $fillable = [
        'clinic_id', 'patient_id', 'assigned_employee_id', 'created_by', 'title', 'details', 'priority', 'status', 'due_on', 'completed_at', 'completed_by', 'proof_path', 'proof_name', 'proof_at',
    ];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'completed_at' => 'datetime', 'proof_at' => 'datetime'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(ClinicEmployee::class, 'assigned_employee_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ClinicTaskComment::class)->orderBy('id');
    }
}
