<?php

namespace Database\Factories;

use App\Models\Medicine;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReturnOrderItem>
 */
class ReturnOrderItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'return_order_id' => ReturnOrder::factory(),
            'medicine_id' => Medicine::factory(),
            'quantity' => 1,
            'unit_price' => 10000,
            'line_total' => 10000,
            'reason' => fake()->sentence(),
        ];
    }
}
