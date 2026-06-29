<?php

namespace Database\Factories;

use App\Enums\MedicineStatus;
use App\Models\MedicineManufacturer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicineManufacturer>
 */
class MedicineManufacturerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('PRD-###')),
            'name' => fake()->unique()->company(),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->unique()->companyEmail(),
            'address' => fake()->address(),
            'description' => fake()->sentence(),
            'status' => MedicineStatus::Active,
        ];
    }
}
