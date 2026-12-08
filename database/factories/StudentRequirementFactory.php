<?php

namespace Database\Factories;

use App\Models\PatientIdentity;
use App\Models\StudentRequirement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentRequirement>
 */
class StudentRequirementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_identity_id' => PatientIdentity::factory()->state([
                'identity_type' => 'student',
                'identity_verified_at' => now(),
            ]),
            'requirement_name' => fake()->words(3, true),
            'status' => 'pending',
            'assessment' => null,
            'intervention' => null,
            'follow_up_at' => null,
            'created_by_user_id' => null,
            'updated_by_user_id' => null,
        ];
    }
}
