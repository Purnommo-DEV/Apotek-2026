<?php

namespace Database\Factories;

use App\Enums\MembershipStatus;
use App\Models\MembershipLevel;
use App\Models\MembershipHistory;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MembershipHistory>
 */
class MembershipHistoryFactory extends Factory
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
            'changed_by' => User::factory(),
            'member_number' => strtoupper(fake()->unique()->bothify('MEM-######')),
            'status' => MembershipStatus::Active,
            'started_at' => now()->toDateString(),
            'ended_at' => null,
            'notes' => null,
        ];
    }
}
