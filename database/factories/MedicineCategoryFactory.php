<?php

namespace Database\Factories;

use App\Enums\MedicineStatus;
use App\Models\MedicineCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicineCategory>
 */
class MedicineCategoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('KAT-###')),
            'name' => fake()->unique()->words(2, true),
            'description' => fake()->sentence(),
            'status' => MedicineStatus::Active,
        ];
    }
}
