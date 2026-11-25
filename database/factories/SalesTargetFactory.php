<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\SalesTarget;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesTarget>
 */
class SalesTargetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory()->provider(),
            'user_id' => User::factory(),
            'period_month' => now()->startOfMonth()->toDateString(),
            'target_deals' => 5,
            'target_revenue' => 500000,
        ];
    }
}
