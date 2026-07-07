<?php

namespace App\Http\Requests\ReturnOrder;

use App\Enums\ReturnOrderType;
use App\Models\ReturnOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreReturnOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ReturnOrder::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'return_number' => ['nullable', 'string', 'max:100', Rule::unique('return_orders', 'return_number')],
            'type' => ['required', new Enum(ReturnOrderType::class)],
            'sale_id' => ['nullable', 'integer', 'exists:sales,id'],
            'exchange_sale_id' => ['nullable', 'integer', 'exists:sales,id', 'different:sale_id'],
            'purchase_order_id' => ['nullable', 'integer', 'exists:purchase_orders,id'],
            'return_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['nullable', 'integer', 'exists:sale_items,id'],
            'items.*.purchase_order_item_id' => ['nullable', 'integer', 'exists:purchase_order_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'return_number' => $this->input('return_number') ? str($this->input('return_number'))->upper()->replace(' ', '-')->toString() : null,
            'sale_id' => $this->input('sale_id') ?: null,
            'exchange_sale_id' => $this->input('exchange_sale_id') ?: null,
            'purchase_order_id' => $this->input('purchase_order_id') ?: null,
        ]);
    }
}
