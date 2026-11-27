<?php

namespace Database\Factories;

use App\Models\MarketingCannedReply;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarketingCannedReply>
 */
class MarketingCannedReplyFactory extends Factory
{
    protected $model = MarketingCannedReply::class;

    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'user_id' => null,
            'title' => fake()->words(2, true),
            'body' => 'Hello {{name}}, thanks for writing in. '.fake()->sentence(),
            'uses' => 0,
        ];
    }

    /** One person's own reply rather than the team's. */
    public function ownedBy(int $userId): static
    {
        return $this->state(fn () => ['user_id' => $userId]);
    }
}
