<?php

namespace App\Http\Requests\Medicine;

use App\Enums\MedicineStatus;
use App\Models\Medicine;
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
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('medicines', 'barcode')->ignore($medicine->id)],
            'name' => ['required', 'string', 'max:180'],
            'generic_name' => ['nullable', 'string', 'max:180'],
            'medicine_category_id' => ['required', 'integer', Rule::exists('medicine_categories', 'id')],
            'medicine_group_id' => ['required', 'integer', Rule::exists('medicine_groups', 'id')],
            'dosage_form_id' => ['required', 'integer', Rule::exists('dosage_forms', 'id')],
            'medicine_unit_id' => ['required', 'integer', Rule::exists('medicine_units', 'id')],
            'medicine_manufacturer_id' => ['nullable', 'integer', Rule::exists('medicine_manufacturers', 'id')],
            'purchase_price' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'selling_price' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'margin_percent' => ['required', 'numeric', 'min:0', 'max:10000'],
            'tax_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'rack' => ['nullable', 'string', 'max:100'],
            'minimum_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'status' => ['required', Rule::enum(MedicineStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'barcode' => $this->input('barcode')
                ? str($this->input('barcode'))->upper()->replace(' ', '')->toString()
                : null,
            'medicine_manufacturer_id' => $this->input('medicine_manufacturer_id') ?: null,
        ]);
    }
}
