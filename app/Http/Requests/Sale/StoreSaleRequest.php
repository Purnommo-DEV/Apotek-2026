<?php

namespace App\Http\Requests\Sale;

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
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'patient_id' => ['nullable', 'integer', Rule::exists('patients', 'id')->whereNull('deleted_at')],
            'prescription_id' => ['nullable', 'integer', Rule::exists('prescriptions', 'id')->whereNull('deleted_at')],
            'cash_session_id' => ['nullable', 'integer', Rule::exists('cash_sessions', 'id')],
            'sale_number' => ['required', 'string', 'max:100', Rule::unique('sales', 'sale_number')],
            'sale_date' => ['required', 'date'],
            'payment_method' => ['required', Rule::enum(SalePaymentMethod::class)],
            'paid_amount' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => ['required', 'integer', Rule::exists('medicines', 'id')->whereNull('deleted_at')],
            'items.*.prescription_item_id' => ['nullable', 'integer', Rule::exists('prescription_items', 'id')],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'sale_number' => $this->input('sale_number') ? str($this->input('sale_number'))->upper()->replace(' ', '-')->toString() : null,
            'patient_id' => $this->input('patient_id') ?: null,
            'prescription_id' => $this->input('prescription_id') ?: null,
            'cash_session_id' => $this->input('cash_session_id') ?: null,
            'payment_method' => $this->input('payment_method') ?: SalePaymentMethod::Cash->value,
        ]);
    }
}
