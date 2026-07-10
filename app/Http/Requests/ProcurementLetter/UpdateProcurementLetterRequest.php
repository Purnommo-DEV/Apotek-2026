<?php

namespace App\Http\Requests\ProcurementLetter;

use App\Enums\ProductType;
use App\Models\ProcurementLetter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProcurementLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('procurementLetter')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var ProcurementLetter $letter */
        $letter = $this->route('procurementLetter');

        return [
            'code' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('procurement_letters', 'code')->whereNull('deleted_at')->ignore($letter->id)],
            'name' => ['required', 'string', 'max:160'],
            'letter_category' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
            'template_document' => ['nullable', 'string', 'max:20000'],
            'number_prefix' => ['required', 'string', 'max:50', 'alpha_dash'],
            'number_format' => ['required', 'string', 'max:160'],
            'number_reset_period' => ['required', Rule::in(['daily', 'monthly', 'yearly', 'never'])],
            'number_length' => ['required', 'integer', 'min:1', 'max:12'],
            'date_format' => ['nullable', 'string', 'max:30'],
            'product_types' => ['required', 'array', 'min:1'],
            'product_types.*' => ['required', Rule::in($this->productTypeValues())],
            'default_product_types' => ['nullable', 'array'],
            'default_product_types.*' => ['required', Rule::in($this->productTypeValues())],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => $this->input('code') ? str($this->input('code'))->upper()->replace(' ', '-')->toString() : null,
            'letter_category' => $this->input('letter_category') ? str($this->input('letter_category'))->lower()->replace(' ', '-')->toString() : null,
            'is_active' => $this->boolean('is_active'),
            'number_prefix' => $this->input('number_prefix') ? str($this->input('number_prefix'))->upper()->replace(' ', '-')->toString() : null,
            'number_format' => $this->input('number_format') ?: '{prefix}-{date}-{number}',
            'number_reset_period' => $this->input('number_reset_period') ?: 'daily',
            'number_length' => $this->input('number_length') ?: 6,
            'date_format' => $this->input('date_format') ?: 'Ymd',
            'product_types' => $this->input('product_types', []),
            'default_product_types' => $this->input('default_product_types', []),
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $productTypes = collect($this->input('product_types', []))->map(fn (mixed $value): string => (string) $value);
            $defaultTypes = collect($this->input('default_product_types', []))->map(fn (mixed $value): string => (string) $value);

            if ($defaultTypes->diff($productTypes)->isNotEmpty()) {
                $validator->errors()->add('default_product_types', 'Default kategori produk harus termasuk kategori produk yang didukung.');
            }
        });
    }

    /**
     * @return array<int, string>
     */
    private function productTypeValues(): array
    {
        return collect(ProductType::cases())->map(fn (ProductType $type): string => $type->value)->all();
    }
}
