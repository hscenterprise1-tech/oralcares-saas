<?php

namespace Database\Factories;

use App\Models\CompanySubscription;
use App\Models\SubscriptionOrder;
use App\SubscriptionOrderStatus;
use App\SubscriptionOrderType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionOrder>
 */
class SubscriptionOrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_subscription_id' => CompanySubscription::factory(),
            'organization_id' => fn (array $attributes) => CompanySubscription::findOrFail($attributes['company_subscription_id'])->organization_id,
            'type' => SubscriptionOrderType::Renewal,
            'status' => SubscriptionOrderStatus::AwaitingPayment,
            'months' => 1,
            'amount' => 4999,
        ];
    }
}
