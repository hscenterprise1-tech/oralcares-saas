<?php

namespace Database\Factories;

use App\Models\ClinicAttendance;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Pass `clinic_id` and `clinic_employee_id`: staff are not made by a factory.
 *
 * @extends Factory<ClinicAttendance>
 */
class ClinicAttendanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'work_date' => ClinicClock::today()->toDateString(),
            'status' => ClinicAttendance::PRESENT,
        ];
    }

    public function absent(): static
    {
        return $this->state(['status' => ClinicAttendance::ABSENT]);
    }

    public function halfDay(): static
    {
        return $this->state(['status' => ClinicAttendance::HALF_DAY]);
    }
}
