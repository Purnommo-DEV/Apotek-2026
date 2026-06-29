<?php

namespace App\Http\Requests\Purchase;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('purchases.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'purchase_number' => ['required', 'string', 'max:100', Rule::unique('purchase_orders', 'purchase_number')],
            'purchase_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => ['required', 'integer', Rule::exists('medicines', 'id')->whereNull('deleted_at')],
            'items.*.batch_number' => ['required', 'string', 'max:100'],
            'items.*.expired_at' => ['required', 'date'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $items = collect($this->input('items', []))
            ->map(function (array $item): array {
                $item['batch_number'] = isset($item['batch_number']) ? str($item['batch_number'])->upper()->replace(' ', '-')->toString() : null;

                return $item;
            })
            ->all();

        $this->merge([
            'purchase_number' => $this->input('purchase_number') ? str($this->input('purchase_number'))->upper()->replace(' ', '-')->toString() : null,
            'items' => $items,
        ]);
    }
}
