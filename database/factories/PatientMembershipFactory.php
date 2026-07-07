<?php

namespace Database\Factories;

use App\Enums\MembershipStatus;
use App\Models\MembershipLevel;
use App\Models\Patient;
use App\Models\PatientMembership;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientMembership>
 */
class PatientMembershipFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'membership_level_id' => MembershipLevel::factory(),
            'member_number' => strtoupper(fake()->unique()->bothify('MEM-######')),
            'registered_at' => now()->toDateString(),
            'expired_at' => now()->addYear()->toDateString(),
            'status' => MembershipStatus::Active,
            'point_balance' => 0,
            'notes' => null,
        ];
    }
}
