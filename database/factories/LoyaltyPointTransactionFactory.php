<?php

namespace Database\Factories;

use App\Enums\LoyaltyPointTransactionType;
use App\Models\LoyaltyPointTransaction;
use App\Models\Patient;
use App\Models\PatientMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoyaltyPointTransaction>
 */
class LoyaltyPointTransactionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $points = fake()->numberBetween(1, 100);

        return [
            'patient_id' => Patient::factory(),
            'patient_membership_id' => PatientMembership::factory(),
            'sale_id' => null,
            'created_by' => User::factory(),
            'type' => LoyaltyPointTransactionType::Earn,
            'points' => $points,
            'balance_before' => 0,
            'balance_after' => $points,
            'expires_at' => now()->addYear()->toDateString(),
            'occurred_at' => now(),
            'reference_number' => strtoupper(fake()->unique()->bothify('LP-######')),
            'description' => null,
        ];
    }
}
