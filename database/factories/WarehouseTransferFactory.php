<?php

namespace Database\Factories;

use App\Enums\WarehouseTransferStatus;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WarehouseTransfer>
 */
class WarehouseTransferFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_warehouse_id' => Warehouse::factory(),
            'destination_warehouse_id' => Warehouse::factory(),
            'requested_by' => User::factory(),
            'approved_by' => null,
            'shipped_by' => null,
            'received_by' => null,
            'transfer_number' => strtoupper(fake()->unique()->bothify('TRF-######')),
            'requested_at' => now(),
            'approved_at' => null,
            'shipped_at' => null,
            'received_at' => null,
            'status' => WarehouseTransferStatus::Requested,
            'notes' => null,
            'rejection_notes' => null,
        ];
    }
}
