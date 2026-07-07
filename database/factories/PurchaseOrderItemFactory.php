<?php

namespace Database\Factories;

use App\Models\Medicine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrderItem>
 */
class PurchaseOrderItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'medicine_id' => Medicine::factory(),
            'medicine_stock_id' => null,
            'batch_number' => strtoupper(fake()->unique()->bothify('BATCH-####')),
            'expired_at' => now()->addYear()->toDateString(),
            'quantity' => 10,
            'received_quantity' => 0,
            'unit_price' => 10000,
            'discount_percent' => 0,
            'discount_amount' => 0,
            'tax_base' => 100000,
            'tax_percent' => 0,
            'tax_mode' => 'exclude',
            'tax_amount' => 0,
            'line_total' => 100000,
            'notes' => null,
        ];
    }
}
