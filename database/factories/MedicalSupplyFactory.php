<?php

namespace Database\Factories;

use App\Models\MedicalSupply;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicalSupply>
 */
class MedicalSupplyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['Gauze pads', 'Exam gloves', 'Alcohol swabs']),
            'sku' => fake()->unique()->bothify('SUP-####-??'),
            'unit' => fake()->randomElement(['box', 'pack', 'piece']),
            'quantity_on_hand' => fake()->numberBetween(0, 100),
            'reorder_level' => fake()->numberBetween(5, 20),
            'is_active' => true,
        ];
    }
}
