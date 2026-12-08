<?php

namespace Database\Factories;

use App\Models\PatientIdentity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientIdentity>
 */
class PatientIdentityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'identity_type' => 'student',
            'school_id' => fake()->unique()->numerify('00#######'),
            'employee_id' => null,
            'first_name' => fake()->firstName(),
            'middle_name' => fake()->optional()->firstName(),
            'last_name' => fake()->lastName(),
            'date_of_birth' => fake()->dateTimeBetween('-35 years', '-18 years')->format('Y-m-d'),
            'program' => fake()->optional()->randomElement(['Nursing', 'Physical Therapy', 'Medical Technology']),
            'year_level' => fake()->randomElement(User::STUDENT_YEAR_LEVELS),
            'department' => null,
            'position' => null,
        ];
    }

    public function employee(): static
    {
        return $this->state(fn (): array => [
            'identity_type' => 'employee',
            'school_id' => null,
            'employee_id' => fake()->unique()->bothify('EMP-#####'),
            'program' => null,
            'year_level' => null,
            'department' => fake()->optional()->randomElement(['Clinic', 'Administration', 'Student Services']),
            'position' => fake()->optional()->jobTitle(),
        ]);
    }
}
