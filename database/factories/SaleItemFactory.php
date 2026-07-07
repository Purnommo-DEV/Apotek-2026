<?php

namespace Database\Factories;

use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SaleItem>
 */
class SaleItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sale_id' => Sale::factory(),
            'medicine_id' => Medicine::factory(),
            'medicine_stock_id' => MedicineStock::factory(),
            'prescription_item_id' => null,
            'batch_number' => strtoupper(fake()->bothify('BATCH-####')),
            'expired_at' => now()->addYear()->toDateString(),
            'quantity' => 2,
            'unit_price' => 12500,
            'discount_percent' => 0,
            'discount_amount' => 0,
            'tax_base' => 25000,
            'tax_percent' => 0,
            'tax_mode' => 'none',
            'tax_amount' => 0,
            'line_total' => 25000,
            'notes' => null,
        ];
    }
}
