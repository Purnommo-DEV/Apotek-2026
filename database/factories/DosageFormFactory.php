<?php

namespace Database\Factories;

use App\Enums\MedicineStatus;
use App\Models\DosageForm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DosageForm>
 */
class DosageFormFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('BNT-###')),
            'name' => fake()->randomElement(['Tablet', 'Kapsul', 'Sirup', 'Salep', 'Injeksi']).' '.fake()->unique()->numberBetween(1, 999),
            'description' => fake()->sentence(),
            'status' => MedicineStatus::Active,
        ];
    }
}
