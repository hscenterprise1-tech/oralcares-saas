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
            'code' => Str::upper(Str::random(6)),
            'whatsapp_account_id' => null,
            'prefilled_message' => 'Hi, I would like to know more',
            'is_active' => true,
        ];
    }
}
