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
        'incentive_bonus',
        'incentive_commission_percent',
        'incentive_accelerator_percent',
        'incentive_paid_at',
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
            'incentive_bonus' => 'decimal:2',
            'incentive_commission_percent' => 'decimal:2',
            'incentive_accelerator_percent' => 'decimal:2',
            'incentive_paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
