<?php

namespace Database\Seeders;

use App\Models\CompanyPackageAddon;
use Illuminate\Database\Seeder;

/**
 * The add-ons sold on top of a plan, each priced a month.
 *
 * Only creates what is missing: a price changed in Admin → Packages stays.
 */
class CompanyAddonCatalogueSeeder extends Seeder
{
    /**
     * @var list<array{entitlement: string, name: string, price: int}>
     */
    private const ADDONS = [
        ['entitlement' => 'additional_users', 'name' => 'Extra user', 'price' => 299],
        ['entitlement' => 'additional_doctors', 'name' => 'Extra doctor', 'price' => 799],
        ['entitlement' => 'extra_branch', 'name' => 'Extra branch', 'price' => 1999],
        ['entitlement' => 'extra_storage', 'name' => 'Extra 10 GB storage', 'price' => 199],
    ];

    public function run(): void
    {
        foreach (self::ADDONS as $position => $addon) {
            CompanyPackageAddon::query()->firstOrCreate(
                ['entitlement' => $addon['entitlement']],
                [
                    'name' => $addon['name'],
                    'type' => 'limit',
                    'price' => $addon['price'],
                    'pricing_basis' => 'per_month',
                    'is_active' => true,
                    'sort_order' => $position,
                ],
            );
        }
    }
}
