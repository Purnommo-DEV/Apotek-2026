<?php

namespace Database\Factories;

use App\Enums\ShiftSessionStatus;
use App\Models\Branch;
use App\Models\Pharmacist;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShiftSession>
 */
class ShiftSessionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'shift_id' => Shift::factory(),
            'user_id' => User::factory(),
            'pharmacist_id' => Pharmacist::factory(),
            'shift_date' => now()->toDateString(),
            'status' => ShiftSessionStatus::Open,
            'opened_at' => now(),
            'closed_at' => null,
            'opening_notes' => null,
            'closing_notes' => null,
        ];
    }
}
