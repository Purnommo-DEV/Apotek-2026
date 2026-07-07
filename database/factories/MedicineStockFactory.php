<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicineStock>
 */
class MedicineStockFactory extends Factory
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
            'warehouse_id' => null,
            'medicine_id' => Medicine::factory(),
            'batch_number' => strtoupper(fake()->unique()->bothify('BATCH-####')),
            'expired_at' => now()->addYear()->toDateString(),
            'received_at' => now()->subDays(10)->toDateString(),
            'quantity' => 100,
        ];
    }
}
