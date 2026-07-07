<?php

namespace Database\Factories;

use App\Enums\WarehouseStatus;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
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
            'code' => strtoupper(fake()->unique()->bothify('GDG-###')),
            'name' => 'Gudang '.fake()->city(),
            'type' => WarehouseType::Branch,
            'status' => WarehouseStatus::Active,
            'is_default' => false,
            'address' => fake()->address(),
            'phone' => fake()->phoneNumber(),
            'notes' => null,
        ];
    }
}
