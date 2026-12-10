<?php

namespace App\Models;

use Database\Factories\CompanyPackageAddonFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An optional add-on a quotation package can attach — Module A, Module B,
 * Cloud Backup, Support/AMC. A global catalogue, not scoped to one plan: the
 * business sells the same add-on the same way regardless of which base
 * package it rides on.
 */
class CompanyPackageAddon extends Model
{
    /** @use HasFactory<CompanyPackageAddonFactory> */
    use HasFactory;

    /**
     * The limits a subscription add-on can raise, as `ResourceLimitService`
     * already counts them, with the label a person picks by. A module is not
     * listed: it is `module:<feature key>`, one per `CompanyFeature`.
     *
     * @var array<string, string>
     */
    public const LIMIT_ENTITLEMENTS = [
        'additional_doctors' => 'Extra doctor logins',
        'additional_staff' => 'Extra staff logins',
        'additional_users' => 'Extra logins, any role',
        'extra_branch' => 'Extra branches',
        'extra_storage' => 'Extra storage (10 GB each)',
    ];

    protected $fillable = [
        'name',
        'type',
        'entitlement',
        'price',
        'pricing_basis',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Charged once rather than every month: a setup visit, a data import. One
     * that raises a limit or opens a module is had for as long as it is paid for,
     * however its price was entered.
     */
    public function isOneTime(): bool
    {
        return $this->pricing_basis === 'flat' && blank($this->entitlement);
    }

    public function quotationItems(): HasMany
    {
        return $this->hasMany(CompanyQuotationItem::class);
    }
}
