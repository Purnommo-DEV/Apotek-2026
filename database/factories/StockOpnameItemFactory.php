<?php

namespace Database\Factories;

use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockOpnameItem>
 */
class StockOpnameItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'stock_opname_id' => StockOpname::factory(),
            'medicine_stock_id' => MedicineStock::factory(),
            'medicine_id' => Medicine::factory(),
            'batch_number' => strtoupper(fake()->bothify('BATCH-####')),
            'expired_at' => now()->addYear()->toDateString(),
            'system_quantity' => 100,
            'counted_quantity' => 100,
            'difference_quantity' => 0,
            'notes' => null,
        ];
    }
}
