<?php

namespace Database\Factories;

use App\Models\MedicalSupplyTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicalSupplyTransaction>
 */
class MedicalSupplyTransactionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'medical_supply_id' => MedicalSupply::factory(),
            'patient_id' => null,
            'recorded_by_user_id' => null,
            'movement_type' => 'usage',
            'quantity' => fake()->numberBetween(1, 5),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
