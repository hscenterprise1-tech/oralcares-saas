<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class ClinicRoom extends Model
{
    protected $fillable = [
        'branch_id',
        'parent_id',
        'name',
        'key',
        'type',
        'floor',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** Whether chairs can be placed inside rooms here: false until that migration has run. */
    public static function supportsNesting(): bool
    {
        return once(fn () => Schema::hasColumn('clinic_rooms', 'parent_id'));
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
