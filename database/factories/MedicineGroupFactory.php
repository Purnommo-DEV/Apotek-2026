<?php

namespace Database\Factories;

use App\Enums\MedicineStatus;
use App\Models\MedicineGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicineGroup>
 */
class MedicineGroupFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('GOL-###')),
            'name' => fake()->unique()->words(2, true),
            'requires_prescription' => fake()->boolean(30),
            'description' => fake()->sentence(),
            'status' => MedicineStatus::Active,
        ];
    }
}
