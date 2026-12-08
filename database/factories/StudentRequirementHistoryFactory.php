<?php

namespace Database\Factories;

use App\Models\StudentRequirement;
use App\Models\StudentRequirementHistory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentRequirementHistory>
 */
class StudentRequirementHistoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_requirement_id' => StudentRequirement::factory(),
            'patient_identity_id' => null,
            'requirement_name' => fake()->randomElement([
                'Medical history form',
                'Physical examination',
                'Vaccination record',
            ]),
            'status' => 'pending',
            'assessment' => null,
            'intervention' => null,
            'follow_up_at' => null,
            'recorded_by_user_id' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (StudentRequirementHistory $history): void {
            if ($history->student_requirement_id !== null && $history->patient_identity_id === null) {
                $history->patient_identity_id = StudentRequirement::query()
                    ->findOrFail($history->student_requirement_id)
                    ->patient_identity_id;
            }
        });
    }
}
