<?php

namespace App\Models;

use App\SubscriptionOrderStatus;
use App\SubscriptionOrderType;
use Database\Factories\SubscriptionOrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A contract change waiting for its money: a renewal, a plan change or an
 * add-on. {@see SubscriptionOrderService} bills it and applies it when paid.
 */
class SubscriptionOrder extends Model
{
    /** @use HasFactory<SubscriptionOrderFactory> */
    use HasFactory;

    protected $fillable = [
        'company_subscription_id',
        'organization_id',
        'type',
        'status',
        'company_plan_id',
        'company_package_addon_id',
        'quantity',
        'months',
        'new_monthly',
        'amount',
        'company_quotation_id',
        'requested_by_id',
        'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => SubscriptionOrderType::class,
            'status' => SubscriptionOrderStatus::class,
            'quantity' => 'integer',
            'months' => 'integer',
            'new_monthly' => 'decimal:2',
            'amount' => 'decimal:2',
            'applied_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<SubscriptionOrder>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', SubscriptionOrderStatus::open());
    }

    /** @return BelongsTo<CompanySubscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(CompanySubscription::class, 'company_subscription_id');
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<CompanyPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(CompanyPlan::class, 'company_plan_id');
    }

    /** @return BelongsTo<CompanyPackageAddon, $this> */
    public function addon(): BelongsTo
    {
        return $this->belongsTo(CompanyPackageAddon::class, 'company_package_addon_id');
    }

    /** @return BelongsTo<CompanyQuotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(CompanyQuotation::class, 'company_quotation_id');
    }
}
