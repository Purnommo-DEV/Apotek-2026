<?php

namespace App\Http\Requests\Stock;

use App\Enums\OpeningStockSource;
use App\Models\MedicineStock;
use App\Support\ProductGenericSupport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreOpeningStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('adjust', MedicineStock::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'opening_number' => ['nullable', 'string', 'max:100', Rule::unique('opening_stocks', 'opening_number')],
            'opening_date' => ['required', 'date'],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')],
            'medicine_id' => ['required', 'integer', Rule::exists('medicines', 'id')],
            'unit_id' => ['nullable', 'integer', Rule::exists('medicine_units', 'id')],
            'source' => ['required', Rule::enum(OpeningStockSource::class)],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'expired_at' => ['nullable', 'date'],
            'quantity' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'acquisition_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'opening_number' => $this->input('opening_number')
                ? str($this->input('opening_number'))->upper()->replace(' ', '-')->toString()
                : null,
            ...ProductGenericSupport::normalizeInventoryPayload([
                'medicine_id' => $this->input('medicine_id'),
                'batch_number' => $this->input('batch_number'),
                'expired_at' => $this->input('expired_at'),
            ]),
            'warehouse_id' => $this->input('warehouse_id') ?: null,
            'unit_id' => $this->input('unit_id') ?: null,
            'acquisition_cost' => $this->input('acquisition_cost') ?? 0,
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            ProductGenericSupport::addInventoryPayloadErrors($validator, $this->all());
        });
    }
}
