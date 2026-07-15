<?php

namespace App\Http\Requests\Sale;

use App\Enums\MedicineStatus;
use App\Enums\SalePaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('sales.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'patient_id' => ['nullable', 'integer', Rule::exists('patients', 'id')->whereNull('deleted_at')],
            'customer_type_id' => ['nullable', 'integer', Rule::exists('customer_types', 'id')->whereNull('deleted_at')],
            'prescription_id' => ['nullable', 'integer', Rule::exists('prescriptions', 'id')->whereNull('deleted_at')],
            'transaction_type' => ['nullable', Rule::in(['prescription', 'non_prescription'])],
            'promotion_id' => ['nullable', 'integer', Rule::exists('promotions', 'id')->whereNull('deleted_at')],
            'cash_session_id' => ['nullable', 'integer', Rule::exists('cash_sessions', 'id')],
            'sale_number' => ['nullable', 'string', 'max:100', Rule::unique('sales', 'sale_number')],
            'sale_date' => ['required', 'date'],
            'payment_method' => ['required', Rule::enum(SalePaymentMethod::class)],
            'paid_amount' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'payments' => ['nullable', 'array'],
            'payments.*.payment_method' => ['required_with:payments', Rule::enum(SalePaymentMethod::class)],
            'payments.*.amount' => ['required_with:payments', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'payments.*.reference_number' => ['nullable', 'string', 'max:100'],
            'payments.*.notes' => ['nullable', 'string', 'max:500'],
            'credit_term_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'credit_due_date' => ['nullable', 'date', 'after_or_equal:sale_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => [
                'required',
                'integer',
                Rule::exists('medicines', 'id')
                    ->where('status', MedicineStatus::Active->value)
                    ->whereNull('deleted_at'),
            ],
            'items.*.unit_id' => ['nullable', 'integer', Rule::exists('medicine_units', 'id')->whereNull('deleted_at')],
            'items.*.prescription_item_id' => ['nullable', 'integer', Rule::exists('prescription_items', 'id')],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'sale_number' => $this->input('sale_number') ? str($this->input('sale_number'))->upper()->replace(' ', '-')->toString() : null,
            'patient_id' => $this->input('patient_id') ?: null,
            'customer_type_id' => $this->input('customer_type_id') ?: null,
            'prescription_id' => $this->input('prescription_id') ?: null,
            'transaction_type' => $this->input('transaction_type') ?: ($this->input('prescription_id') ? 'prescription' : 'non_prescription'),
            'promotion_id' => $this->input('promotion_id') ?: null,
            'cash_session_id' => $this->input('cash_session_id') ?: null,
            'payment_method' => $this->input('payment_method') ?: SalePaymentMethod::Cash->value,
            'payments' => $this->normalizedPayments(),
            'credit_term_days' => $this->input('credit_term_days') ?: 14,
            'credit_due_date' => $this->input('credit_due_date') ?: null,
        ]);
    }

    private function normalizedPayments(): mixed
    {
        $payments = $this->input('payments', []);

        if (! is_array($payments)) {
            return $payments;
        }

        return collect($payments)
            ->filter(fn (mixed $payment): bool => is_array($payment) && filled($payment['payment_method'] ?? null) && (float) ($payment['amount'] ?? 0) > 0)
            ->map(fn (array $payment): array => [
                'payment_method' => $payment['payment_method'],
                'amount' => $payment['amount'],
                'reference_number' => $payment['reference_number'] ?? null,
                'notes' => $payment['notes'] ?? null,
            ])
            ->values()
            ->all();
    }
}
