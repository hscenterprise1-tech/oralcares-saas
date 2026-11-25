<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one sales rep is expected to close in one month.
 */
class SalesTarget extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'user_id',
        'period_month',
        'target_deals',
        'target_revenue',
        'set_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_month' => 'date:Y-m-d',
            'target_deals' => 'integer',
            'target_revenue' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
