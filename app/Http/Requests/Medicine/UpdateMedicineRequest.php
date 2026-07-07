<?php

namespace App\Http\Requests\Medicine;

use App\Enums\MedicineStatus;
use App\Enums\ProductType;
use App\Enums\TaxClass;
use App\Models\Medicine;
use App\Support\ProductGenericSupport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMedicineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('medicine')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Medicine $medicine */
        $medicine = $this->route('medicine');

        return [
            'code' => ['nullable', 'string', 'max:50', 'alpha_dash', Rule::unique('medicines', 'code')->ignore($medicine->id)],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('medicines', 'barcode')->ignore($medicine->id)],
            'internal_barcode' => ['nullable', 'string', 'max:100', Rule::unique('medicines', 'internal_barcode')->ignore($medicine->id)],
            'manufacturer_barcode' => ['nullable', 'string', 'max:100', Rule::unique('medicines', 'manufacturer_barcode')->ignore($medicine->id)],
            'product_type' => ['nullable', Rule::enum(ProductType::class)],
            'name' => ['required', 'string', 'max:180'],
            'generic_name' => ['nullable', 'string', 'max:180'],
            'brand' => ['nullable', 'string', 'max:150'],
            'sub_category' => ['nullable', 'string', 'max:150'],
            'classification' => ['nullable', 'string', 'max:60', Rule::in(array_keys(config('pharmacy.product_classifications', [])))],
            'photo_path' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'medicine_category_id' => ['required', 'integer', Rule::exists('medicine_categories', 'id')],
            'medicine_group_id' => [Rule::requiredIf(fn (): bool => $this->isMedicineProduct()), 'nullable', 'integer', Rule::exists('medicine_groups', 'id')],
            'dosage_form_id' => [Rule::requiredIf(fn (): bool => $this->isMedicineProduct()), 'nullable', 'integer', Rule::exists('dosage_forms', 'id')],
            'medicine_unit_id' => ['required', 'integer', Rule::exists('medicine_units', 'id')],
            'base_unit_id' => ['nullable', 'integer', Rule::exists('medicine_units', 'id')],
            'purchase_unit_id' => ['nullable', 'integer', Rule::exists('medicine_units', 'id')],
            'selling_unit_id' => ['nullable', 'integer', Rule::exists('medicine_units', 'id')],
            'allow_fraction_sale' => ['nullable', 'boolean'],
            'medicine_manufacturer_id' => ['nullable', 'integer', Rule::exists('medicine_manufacturers', 'id')],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'manual_cost_reference' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'manual_cost_reference_notes' => ['nullable', 'string', 'max:1000'],
            'selling_price' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'margin_percent' => ['required', 'numeric', 'min:0', 'max:10000'],
            'margin_mode' => ['nullable', Rule::in(['auto', 'override'])],
            'tax_class' => ['required', Rule::enum(TaxClass::class)],
            'rack' => ['nullable', 'string', 'max:100'],
            'minimum_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'maximum_stock' => ['nullable', 'integer', 'min:0', 'max:1000000', 'gte:minimum_stock'],
            'uses_batch' => ['nullable', 'boolean'],
            'uses_expiry' => ['nullable', 'boolean'],
            'requires_prescription' => ['nullable', 'boolean'],
            'status' => ['required', Rule::enum(MedicineStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'unit_conversions' => ['nullable', 'array'],
            'unit_conversions.*.unit_id' => ['required_with:unit_conversions', 'integer', Rule::exists('medicine_units', 'id')],
            'unit_conversions.*.conversion_factor' => ['required_with:unit_conversions', 'numeric', 'min:0.000001', 'max:999999999999.999999'],
            'unit_conversions.*.status' => ['nullable', Rule::enum(MedicineStatus::class)],
            'unit_conversions.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $barcode = $this->input('barcode')
            ? str($this->input('barcode'))->upper()->replace(' ', '')->toString()
            : null;
        $conversions = $this->normalizedConversions();

        $this->merge([
            'code' => $this->input('code') ? str($this->input('code'))->upper()->replace(' ', '-')->toString() : null,
            'barcode' => $barcode,
            'internal_barcode' => $this->input('internal_barcode')
                ? str($this->input('internal_barcode'))->upper()->replace(' ', '')->toString()
                : $barcode,
            'manufacturer_barcode' => $this->input('manufacturer_barcode')
                ? str($this->input('manufacturer_barcode'))->upper()->replace(' ', '')->toString()
                : null,
            'product_type' => $this->input('product_type') ?: $this->currentProductType(),
            'tax_class' => $this->input('tax_class') ?: TaxClass::Taxable->value,
            'base_unit_id' => $this->input('base_unit_id') ?: $this->input('medicine_unit_id'),
            'purchase_unit_id' => $this->input('purchase_unit_id') ?: $this->input('medicine_unit_id'),
            'selling_unit_id' => $this->input('selling_unit_id') ?: $this->input('medicine_unit_id'),
            'allow_fraction_sale' => $this->has('allow_fraction_sale') ? $this->boolean('allow_fraction_sale') : true,
            'classification' => $this->input('classification') ?: 'produk_lainnya',
            'purchase_price' => $this->normalizedNumber('purchase_price') ?? 0,
            'manual_cost_reference' => $this->normalizedNumber('manual_cost_reference'),
            'selling_price' => $this->normalizedNumber('selling_price'),
            'margin_percent' => $this->normalizedNumber('margin_percent'),
            'margin_mode' => $this->input('margin_mode') ?: 'override',
            'tax_percent' => 0,
            'uses_batch' => $this->has('uses_batch') ? $this->boolean('uses_batch') : true,
            'uses_expiry' => $this->has('uses_expiry') ? $this->boolean('uses_expiry') : true,
            'requires_prescription' => $this->isMedicineProduct() && $this->boolean('requires_prescription'),
            'medicine_manufacturer_id' => $this->input('medicine_manufacturer_id') ?: null,
            'unit_conversions' => $conversions,
        ]);
    }

    private function normalizedConversions(): mixed
    {
        $conversions = $this->input('unit_conversions', []);

        if (! is_array($conversions)) {
            return $conversions;
        }

        return collect($conversions)
            ->filter(fn (mixed $conversion): bool => is_array($conversion) && filled($conversion['unit_id'] ?? null))
            ->map(fn (array $conversion): array => [
                'unit_id' => $conversion['unit_id'],
                'conversion_factor' => $conversion['conversion_factor'] ?? 1,
                'status' => $conversion['status'] ?? MedicineStatus::Active->value,
                'notes' => $conversion['notes'] ?? null,
            ])
            ->values()
            ->all();
    }

    private function normalizedNumber(string $field): mixed
    {
        $value = $this->input($field);

        if ($value === null || $value === '') {
            return null;
        }

        $text = trim((string) $value);

        if (str_contains($text, ',')) {
            $text = str_replace('.', '', $text);
            $text = str_replace(',', '.', $text);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $text) === 1) {
            $text = str_replace('.', '', $text);
        }

        $text = preg_replace('/[^0-9.-]/', '', $text) ?? '';

        return $text === '' ? null : $text;
    }

    private function isMedicineProduct(): bool
    {
        return ProductGenericSupport::isMedicineType($this->input('product_type') ?: $this->currentProductType());
    }

    private function currentProductType(): string
    {
        $medicine = $this->route('medicine');

        if ($medicine instanceof Medicine && $medicine->product_type instanceof ProductType) {
            return $medicine->product_type->value;
        }

        return ProductType::Medicine->value;
    }
}
