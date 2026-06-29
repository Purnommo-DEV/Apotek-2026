<?php

namespace Database\Factories;

use App\Enums\DoctorStatus;
use App\Models\Doctor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Doctor>
 */
class DoctorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('DR-###')),
            'name' => fake()->name(),
            'specialization' => fake()->randomElement(['Umum', 'Gigi', 'Anak', 'Penyakit Dalam']),
            'sip_number' => strtoupper(fake()->unique()->bothify('SIP-####')),
            'str_number' => strtoupper(fake()->unique()->bothify('STR-####')),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->unique()->safeEmail(),
            'service_fee' => fake()->numberBetween(50000, 250000),
            'status' => DoctorStatus::Active,
            'notes' => null,
        ];
    }
}
