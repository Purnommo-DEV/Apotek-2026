<?php

namespace Database\Factories;

use App\Enums\SupplierDebtStatus;
use App\Models\Branch;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierDebt>
 */
class SupplierDebtFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $amount = fake()->numberBetween(100000, 1000000);

        return [
            'branch_id' => Branch::factory(),
            'supplier_id' => Supplier::factory(),
            'purchase_order_id' => null,
            'created_by' => User::factory(),
            'invoice_number' => strtoupper(fake()->unique()->bothify('INV-SUP-######')),
            'invoice_date' => now()->toDateString(),
            'term_days' => 30,
            'due_date' => now()->addDays(30)->toDateString(),
            'amount' => $amount,
            'paid_amount' => 0,
            'remaining_amount' => $amount,
            'status' => SupplierDebtStatus::Unpaid,
            'notes' => null,
        ];
    }
}
