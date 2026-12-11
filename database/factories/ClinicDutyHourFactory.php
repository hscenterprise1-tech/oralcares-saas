<?php

namespace Database\Factories;

use App\Models\ClinicDutyHour;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Pass `clinic_id` and `clinic_employee_id`: staff are not made by a factory.
 *
 * @extends Factory<ClinicDutyHour>
 */
class ClinicDutyHourFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'day_of_week' => 1,
            'starts_at' => '10:00:00',
            'ends_at' => '19:00:00',
        ];
    }
}
