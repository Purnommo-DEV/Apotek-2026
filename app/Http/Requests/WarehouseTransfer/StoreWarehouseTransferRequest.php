<?php

namespace App\Http\Requests\WarehouseTransfer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWarehouseTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('warehouse-transfers.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'source_warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->whereNull('deleted_at')],
            'destination_warehouse_id' => ['required', 'integer', 'different:source_warehouse_id', Rule::exists('warehouses', 'id')->whereNull('deleted_at')],
            'transfer_number' => ['nullable', 'string', 'max:100', Rule::unique('warehouse_transfers', 'transfer_number')],
            'requested_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.source_stock_id' => ['required', 'integer', 'distinct', Rule::exists('medicine_stocks', 'id')],
            'items.*.unit_id' => ['nullable', 'integer', Rule::exists('medicine_units', 'id')->whereNull('deleted_at')],
            'items.*.requested_quantity' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'transfer_number' => $this->input('transfer_number') ? str($this->input('transfer_number'))->upper()->replace(' ', '-')->toString() : null,
            'requested_at' => $this->input('requested_at') ?: now()->format('Y-m-d H:i:s'),
        ]);
    }
}
