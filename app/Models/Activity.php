<?php

namespace App\Models;

use App\ActivityType;
use App\Services\CRM\DealAutopilot;
use App\Services\CRM\DealStageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Activity extends Model
{
    use HasFactory;

    protected $fillable = [
        'subject_type',
        'subject_id',
        'user_id',
        'type',
        'description',
        'properties',
    ];

    protected static function booted(): void
    {
        /*
         * The first real conversation with a deal moves it out of New on its own.
         * Only the kinds of entry that mean a person was reached count — the
         * system's own rows never do — and it only matters while the deal is new.
         */
        static::created(function (Activity $activity): void {
            $type = $activity->type instanceof ActivityType ? $activity->type->value : (string) $activity->type;

            /*
             * A demo entry is the product recording its own booking, and a "NOT sent"
             * entry is an automation noting that nothing went out — neither is a person
             * having been reached.
             */
            if ($type === 'demo'
                || ! in_array($type, DealStageService::CONTACT_ACTIVITY_TYPES, true)
                || str_contains((string) $activity->description, 'NOT sent')
                || ($activity->properties['automated'] ?? false)) {
                return;
            }

            $subject = $activity->subject;

            if ($subject instanceof Lead && in_array((string) ($subject->status?->value ?? $subject->status), ['new', 'assigned'], true)) {
                app(DealAutopilot::class)->advance($subject, $activity->causer);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => ActivityType::class,
            'properties' => 'array',
        ];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function causer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
