<?php

namespace App\Http\Requests\Stock;

use App\Enums\StockMovementType;
use App\Support\ProductGenericSupport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreStockAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('stocks.edit') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'medicine_id' => ['required', 'integer', Rule::exists('medicines', 'id')->whereNull('deleted_at')],
            'unit_id' => ['nullable', 'integer', Rule::exists('medicine_units', 'id')->whereNull('deleted_at')],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'expired_at' => ['nullable', 'date'],
            'received_at' => ['nullable', 'date'],
            'movement_type' => ['required', Rule::in([
                StockMovementType::AdjustmentIn->value,
                StockMovementType::AdjustmentOut->value,
                StockMovementType::Correction->value,
            ])],
            'quantity' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            ...ProductGenericSupport::normalizeInventoryPayload([
                'medicine_id' => $this->input('medicine_id'),
                'batch_number' => $this->input('batch_number'),
                'expired_at' => $this->input('expired_at'),
            ]),
            'reference_number' => $this->input('reference_number') ? str($this->input('reference_number'))->upper()->replace(' ', '-')->toString() : null,
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            ProductGenericSupport::addInventoryPayloadErrors($validator, $this->all());
        });
    }
}
