<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockOpnameRequest extends FormRequest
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
            'medicine_stock_id' => ['required', 'integer', Rule::exists('medicine_stocks', 'id')],
            'unit_id' => ['nullable', 'integer', Rule::exists('medicine_units', 'id')->whereNull('deleted_at')],
            'opname_date' => ['required', 'date'],
            'counted_quantity' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'notes' => ['required', 'string', 'max:1000'],
        ];
    }
}
