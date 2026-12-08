<?php

namespace Database\Factories;

use App\Models\ClinicProvider;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicProvider>
 */
class ClinicProviderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'provider_type' => User::ROLE_PHYSICIAN,
            'is_active' => true,
            'duty_status' => ClinicProvider::DUTY_UNAVAILABLE,
        ];
    }
}
