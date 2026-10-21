<?php

namespace Database\Factories;

use App\Enums\ProcurementLetterType;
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
            'procurement_letter_id' => null,
            'procurement_letter_type' => ProcurementLetterType::Regular,
            'created_by' => User::factory(),
            'received_by' => null,
            'purchase_number' => strtoupper(fake()->unique()->bothify('PO-######')),
            'supplier_invoice_number' => null,
            'delivery_note_number' => null,
            'purchase_date' => now()->toDateString(),
            'invoice_date' => now()->toDateString(),
            'received_date' => null,
            'due_date' => null,
            'salesman_name' => null,
            'received_at' => null,
            'subtotal' => 100000,
            'discount_total' => 0,
            'tax_total' => 11000,
            'grand_total' => 111000,
            'payment_method' => 'credit',
            'payment_status' => 'unpaid',
            'paid_amount' => 0,
            'cash_amount' => 0,
            'bank_amount' => 0,
            'payment_reference_number' => null,
            'admin_fee' => 0,
            'shipping_cost' => 0,
            'status' => PurchaseStatus::Draft,
            'notes' => null,
        ];
    }
}
