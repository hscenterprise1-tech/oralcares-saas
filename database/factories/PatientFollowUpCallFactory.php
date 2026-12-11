<?php

namespace Database\Factories;

use App\Models\PatientFollowUp;
use App\Models\PatientFollowUpCall;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientFollowUpCall>
 */
class PatientFollowUpCallFactory extends Factory
{
    /**
     * Pair with `about()`: a call always belongs to a follow-up.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outcome' => fake()->randomElement(array_keys(PatientFollowUpCall::OUTCOMES)),
            'note' => null,
        ];
    }

    public function about(PatientFollowUp $followUp): static
    {
        return $this->state(['clinic_id' => $followUp->clinic_id, 'follow_up_id' => $followUp->id]);
    }

    public function unanswered(): static
    {
        return $this->state(['outcome' => PatientFollowUpCall::NO_ANSWER]);
    }
}
