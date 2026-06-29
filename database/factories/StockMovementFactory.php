<?php

namespace Database\Factories;

use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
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
            'medicine_id' => Medicine::factory(),
            'medicine_stock_id' => MedicineStock::factory(),
            'created_by' => User::factory(),
            'movement_type' => StockMovementType::Initial,
            'reference_number' => strtoupper(fake()->bothify('REF-####')),
            'batch_number' => strtoupper(fake()->bothify('BATCH-####')),
            'expired_at' => now()->addYear()->toDateString(),
            'quantity_before' => 0,
            'quantity_change' => 100,
            'quantity_after' => 100,
            'movement_at' => now(),
            'notes' => null,
        ];
    }
}
