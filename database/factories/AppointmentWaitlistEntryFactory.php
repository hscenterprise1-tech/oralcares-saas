<?php

namespace Database\Factories;

use App\Models\AppointmentWaitlistEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Pass `clinic_id` and `branch_id`. By default the person takes any doctor, any day, any time.
 *
 * @extends Factory<AppointmentWaitlistEntry>
 */
class AppointmentWaitlistEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => fake()->unique()->numerify('9#########'),
            'status' => AppointmentWaitlistEntry::WAITING,
        ];
    }
}
