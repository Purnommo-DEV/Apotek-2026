<?php

namespace Database\Factories;

use App\Enums\CashSessionStatus;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\ShiftSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashSession>
 */
class CashSessionFactory extends Factory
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
            'shift_session_id' => ShiftSession::factory(),
            'opened_by' => User::factory(),
            'closed_by' => null,
            'approved_by' => null,
            'cash_date' => now()->toDateString(),
            'opening_cash' => 500000,
            'expected_cash' => 0,
            'actual_cash' => 0,
            'variance' => 0,
            'status' => CashSessionStatus::Open,
            'opened_at' => now(),
            'closed_at' => null,
            'approved_at' => null,
            'rejected_at' => null,
            'opening_notes' => null,
            'closing_notes' => null,
            'approval_notes' => null,
        ];
    }
}
