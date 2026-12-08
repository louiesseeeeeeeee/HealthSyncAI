<?php

namespace Database\Factories;

use App\Models\Patient;
use App\Models\PatientReferral;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientReferral>
 */
class PatientReferralFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'referred_to' => fake()->company(),
            'specialty' => fake()->randomElement(['Dental', 'Ophthalmology', 'Physical therapy']),
            'reason' => fake()->sentence(),
            'referred_at' => fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'status' => 'referred',
            'notes' => null,
            'recorded_by_user_id' => null,
        ];
    }
}
