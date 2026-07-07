<?php

namespace App\Http\Requests\SupplierDebt;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierDebtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('supplier-debts.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'purchase_order_id' => ['nullable', 'integer', Rule::exists('purchase_orders', 'id')->whereNull('deleted_at')],
            'invoice_number' => ['nullable', 'string', 'max:100', Rule::unique('supplier_debts', 'invoice_number')],
            'invoice_date' => ['required', 'date'],
            'term_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'branch_id' => $this->input('branch_id') ?: null,
            'purchase_order_id' => $this->input('purchase_order_id') ?: null,
            'invoice_number' => $this->input('invoice_number') ? str($this->input('invoice_number'))->upper()->replace(' ', '-')->toString() : null,
            'invoice_date' => $this->input('invoice_date') ?: now()->toDateString(),
            'term_days' => $this->input('term_days') ?: 0,
        ]);
    }
}
