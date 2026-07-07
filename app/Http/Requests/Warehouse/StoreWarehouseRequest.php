<?php

namespace App\Http\Requests\Warehouse;

use App\Enums\WarehouseStatus;
use App\Enums\WarehouseType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('warehouses.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'code' => ['nullable', 'string', 'max:100', Rule::unique('warehouses', 'code')],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(WarehouseType::class)],
            'status' => ['required', Rule::enum(WarehouseStatus::class)],
            'is_default' => ['nullable', 'boolean'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'branch_id' => $this->input('branch_id') ?: null,
            'code' => $this->input('code') ? str($this->input('code'))->upper()->replace(' ', '-')->toString() : null,
            'type' => $this->input('type') ?: WarehouseType::Branch->value,
            'status' => $this->input('status') ?: WarehouseStatus::Active->value,
            'is_default' => $this->boolean('is_default'),
        ]);
    }
}
