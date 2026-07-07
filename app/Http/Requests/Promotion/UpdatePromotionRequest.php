<?php

namespace App\Http\Requests\Promotion;

use App\Enums\PromotionType;
use App\Models\Promotion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('promotions.edit') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Promotion|null $promotion */
        $promotion = $this->route('promotion');

        return [
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'medicine_category_id' => ['nullable', 'integer', Rule::exists('medicine_categories', 'id')],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'buy_medicine_id' => ['nullable', 'integer', Rule::exists('medicines', 'id')->whereNull('deleted_at')],
            'get_medicine_id' => ['nullable', 'integer', Rule::exists('medicines', 'id')->whereNull('deleted_at')],
            'code' => ['nullable', 'string', 'max:100', Rule::unique('promotions', 'code')->ignore($promotion?->id)],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(PromotionType::class)],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'minimum_purchase' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'buy_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'get_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => $this->input('code') ? str($this->input('code'))->upper()->replace(' ', '-')->toString() : null,
            'branch_id' => $this->input('branch_id') ?: null,
            'medicine_category_id' => $this->input('medicine_category_id') ?: null,
            'supplier_id' => $this->input('supplier_id') ?: null,
            'buy_medicine_id' => $this->input('buy_medicine_id') ?: null,
            'get_medicine_id' => $this->input('get_medicine_id') ?: null,
            'discount_percent' => $this->input('discount_percent') ?: 0,
            'discount_amount' => $this->input('discount_amount') ?: 0,
            'minimum_purchase' => $this->input('minimum_purchase') ?: 0,
            'buy_quantity' => $this->input('buy_quantity') ?: 0,
            'get_quantity' => $this->input('get_quantity') ?: 0,
            'usage_limit' => $this->input('usage_limit') ?: null,
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : true,
        ]);
    }
}
