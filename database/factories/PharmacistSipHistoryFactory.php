<?php

namespace Database\Factories;

use App\Models\Pharmacist;
use App\Models\PharmacistSipHistory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PharmacistSipHistory>
 */
class PharmacistSipHistoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pharmacist_id' => Pharmacist::factory(),
            'sip_number' => strtoupper(fake()->unique()->bothify('SIPA-####')),
            'issued_at' => now()->subYear()->toDateString(),
            'expired_at' => now()->addYears(4)->toDateString(),
            'is_active' => true,
            'notes' => null,
        ];
    }
}
