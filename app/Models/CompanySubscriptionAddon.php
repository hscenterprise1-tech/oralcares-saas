<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanySubscriptionAddon extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'company_subscription_id',
        'addon_type',
        'quantity',
        'price',
        'is_active',
        'activated_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'activated_at' => 'datetime',
            'price' => 'decimal:2',
        ];
    }

    /** Bought once, so no renewal charges for it again. */
    public function isOneTime(): bool
    {
        $type = (string) $this->addon_type;

        return str_starts_with($type, 'catalogue:')
            && (CompanyPackageAddon::find((int) substr($type, strlen('catalogue:')))?->isOneTime() ?? false);
    }

    /**
     * What a person reads: the limit it raises, the module it unlocks, or the
     * catalogue name of a service that grants no limit (`catalogue:<id>`).
     */
    public function label(): string
    {
        $type = (string) $this->addon_type;

        if (isset(CompanyPackageAddon::LIMIT_ENTITLEMENTS[$type])) {
            return CompanyPackageAddon::LIMIT_ENTITLEMENTS[$type];
        }

        if (str_starts_with($type, 'module:')) {
            $key = substr($type, strlen('module:'));

            return (CompanyFeature::query()->where('key', $key)->value('name') ?? ucfirst($key)).' module';
        }

        if (str_starts_with($type, 'catalogue:')) {
            return CompanyPackageAddon::query()->whereKey((int) substr($type, strlen('catalogue:')))->value('name') ?? 'Add-on';
        }

        return str($type)->replace('_', ' ')->headline()->toString();
    }

    /**
     * Get the subscription details.
     *
     * @return BelongsTo<CompanySubscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(CompanySubscription::class, 'company_subscription_id');
    }
}
