<?php

namespace Database\Factories;

use App\Models\MarketingLeadSource;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MarketingLeadSource>
 */
class MarketingLeadSourceFactory extends Factory
{
    protected $model = MarketingLeadSource::class;

    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->words(2, true),
            'channel' => 'instagram',
            'whatsapp_account_id' => null,
            'prefilled_message' => 'Hi, I saw the '.Str::random(8).' stall and would like to know more.',
            'is_active' => true,
        ];
    }
}
