<?php

namespace App\Http\Requests\SupplierDebt;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierDebtPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('supplier-debts.edit') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'payment_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'payment_method' => ['required', 'string', Rule::in(['transfer', 'cash', 'qris', 'card', 'credit_note'])],
            'credit_note_usage_mode' => ['nullable', 'string', Rule::in(['none', 'all', 'partial'])],
            'credit_note_usage_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'payment_date' => $this->input('payment_date') ?: now()->toDateString(),
            'payment_method' => $this->input('payment_method') ?: 'transfer',
            'credit_note_usage_mode' => $this->input('credit_note_usage_mode') ?: 'none',
            'credit_note_usage_amount' => $this->input('credit_note_usage_amount') ?? 0,
            'reference_number' => $this->input('reference_number')
                ? str($this->input('reference_number'))->upper()->replace(' ', '-')->toString()
                : null,
        ]);
    }
}
