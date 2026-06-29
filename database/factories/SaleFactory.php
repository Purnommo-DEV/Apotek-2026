<?php

namespace Database\Factories;

use App\Enums\SalePaymentMethod;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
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
            'patient_id' => Patient::factory(),
            'prescription_id' => null,
            'cash_session_id' => null,
            'cashier_id' => User::factory(),
            'voided_by' => null,
            'sale_number' => strtoupper(fake()->unique()->bothify('SL-######')),
            'sale_date' => now(),
            'payment_method' => SalePaymentMethod::Cash,
            'subtotal' => 25000,
            'discount_total' => 0,
            'tax_total' => 0,
            'grand_total' => 25000,
            'paid_amount' => 25000,
            'change_amount' => 0,
            'status' => SaleStatus::Paid,
            'voided_at' => null,
            'notes' => null,
            'void_notes' => null,
        ];
    }
}
