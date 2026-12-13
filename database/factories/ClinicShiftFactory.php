<?php

namespace Database\Factories;

use App\Models\ClinicShift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Pass `clinic_id`.
 *
 * @extends Factory<ClinicShift>
 */
class ClinicShiftFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'starts_at' => '09:00:00',
            'ends_at' => '14:00:00',
        ];
    }
}
