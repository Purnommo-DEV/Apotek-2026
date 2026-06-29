<?php

namespace Database\Factories;

use App\Enums\PharmacistStatus;
use App\Models\Pharmacist;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pharmacist>
 */
class PharmacistFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('APT-###')),
            'name' => fake()->name(),
            'sip_number' => strtoupper(fake()->unique()->bothify('SIPA-####')),
            'str_number' => strtoupper(fake()->unique()->bothify('STRA-####')),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->unique()->safeEmail(),
            'address' => fake()->address(),
            'status' => PharmacistStatus::Active,
            'notes' => null,
        ];
    }
}
