<?php

namespace Database\Factories;

use App\Enums\PatientGender;
use App\Enums\PatientStatus;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_number' => strtoupper(fake()->unique()->bothify('RM-######')),
            'name' => fake()->name(),
            'gender' => fake()->randomElement(PatientGender::cases()),
            'birth_date' => fake()->dateTimeBetween('-70 years', '-1 year')->format('Y-m-d'),
            'identity_number' => fake()->unique()->numerify('################'),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->unique()->safeEmail(),
            'address' => fake()->address(),
            'city' => fake()->city(),
            'province' => fake()->state(),
            'postal_code' => fake()->postcode(),
            'emergency_contact_name' => fake()->name(),
            'emergency_contact_phone' => fake()->phoneNumber(),
            'allergy_notes' => null,
            'status' => PatientStatus::Active,
            'notes' => null,
        ];
    }
}
