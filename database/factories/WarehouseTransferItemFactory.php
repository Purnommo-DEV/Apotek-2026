<?php

namespace Database\Factories;

use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WarehouseTransferItem>
 */
class WarehouseTransferItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'warehouse_transfer_id' => WarehouseTransfer::factory(),
            'medicine_id' => Medicine::factory(),
            'source_stock_id' => MedicineStock::factory(),
            'destination_stock_id' => null,
            'batch_number' => strtoupper(fake()->unique()->bothify('BATCH-####')),
            'expired_at' => now()->addYear()->toDateString(),
            'requested_quantity' => 1,
            'shipped_quantity' => 0,
            'received_quantity' => 0,
            'notes' => null,
        ];
    }
}
