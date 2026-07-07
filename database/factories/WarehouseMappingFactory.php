<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Warehouse;
use App\Models\WarehouseMapping;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WarehouseMapping>
 */
class WarehouseMappingFactory extends Factory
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
            'warehouse_id' => Warehouse::factory(),
            'is_primary' => false,
            'notes' => null,
        ];
    }
}
