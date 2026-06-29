<?php

namespace Database\Factories;

use App\Enums\MedicineStatus;
use App\Models\MedicineUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicineUnit>
 */
class MedicineUnitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('SAT-###')),
            'name' => fake()->randomElement(['Strip', 'Botol', 'Box', 'Tube', 'Ampul']).' '.fake()->unique()->numberBetween(1, 999),
            'symbol' => strtoupper(fake()->lexify('???')),
            'description' => fake()->sentence(),
            'status' => MedicineStatus::Active,
        ];
    }
}
