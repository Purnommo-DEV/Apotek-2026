<?php

namespace Database\Factories;

use App\Enums\PurchaseStatus;
use App\Models\Branch;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrder>
 */
class PurchaseOrderFactory extends Factory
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
            'supplier_id' => Supplier::factory(),
            'created_by' => User::factory(),
            'received_by' => null,
            'purchase_number' => strtoupper(fake()->unique()->bothify('PO-######')),
            'purchase_date' => now()->toDateString(),
            'received_at' => null,
            'subtotal' => 100000,
            'discount_total' => 0,
            'tax_total' => 11000,
            'grand_total' => 111000,
            'status' => PurchaseStatus::Draft,
            'notes' => null,
        ];
    }
}
