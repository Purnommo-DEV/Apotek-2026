<?php

namespace Database\Factories;

use App\Enums\StockOpnameStatus;
use App\Models\Branch;
use App\Models\StockOpname;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockOpname>
 */
class StockOpnameFactory extends Factory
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
            'created_by' => User::factory(),
            'opname_number' => strtoupper(fake()->unique()->bothify('OPN-####')),
            'opname_date' => now()->toDateString(),
            'status' => StockOpnameStatus::Completed,
            'notes' => null,
            'completed_at' => now(),
        ];
    }
}
