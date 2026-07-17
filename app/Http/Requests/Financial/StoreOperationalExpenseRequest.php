<?php

namespace App\Http\Requests\Financial;

use App\Enums\OperationalExpenseCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOperationalExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('financial-records.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'transaction_date' => ['required', 'date'],
            'expense_category' => ['required', Rule::in(array_column(OperationalExpenseCategory::cases(), 'value'))],
            'payment_method' => ['required', Rule::in(['cash', 'transfer', 'qris', 'debit_card', 'credit_card', 'e_wallet'])],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'reference_number' => ['required', 'string', 'max:100'],
            'notes' => ['required', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'branch_id' => $this->input('branch_id') ?: null,
            'transaction_date' => $this->input('transaction_date') ?: now()->toDateString(),
            'reference_number' => $this->input('reference_number')
                ? str($this->input('reference_number'))->upper()->replace(' ', '-')->toString()
                : null,
        ]);
    }
}
