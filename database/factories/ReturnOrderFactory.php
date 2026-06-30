<?php

namespace Database\Factories;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Models\Branch;
use App\Models\ReturnOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReturnOrder>
 */
class ReturnOrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'created_by' => User::factory(),
            'return_number' => strtoupper(fake()->unique()->bothify('RT-######')),
            'type' => ReturnOrderType::Sale,
            'return_date' => now()->toDateString(),
            'subtotal' => 10000,
            'status' => ReturnOrderStatus::Pending,
            'notes' => null,
        ];
    }
}
