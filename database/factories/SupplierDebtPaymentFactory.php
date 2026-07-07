<?php

namespace Database\Factories;

use App\Models\SupplierDebt;
use App\Models\SupplierDebtPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierDebtPayment>
 */
class SupplierDebtPaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_debt_id' => SupplierDebt::factory(),
            'paid_by' => User::factory(),
            'payment_date' => now()->toDateString(),
            'amount' => 100000,
            'payment_method' => 'transfer',
            'reference_number' => strtoupper(fake()->unique()->bothify('PAY-SUP-######')),
            'notes' => null,
        ];
    }
}
