<?php

namespace App\Http\Requests\Medicine;

use App\Enums\TaxClass;
use App\Models\Medicine;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimulateMedicinePricingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Medicine::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'medicine_id' => ['nullable', 'integer', Rule::exists('medicines', 'id')->whereNull('deleted_at')],
            'classification' => ['nullable', 'string', 'max:60', Rule::in(array_keys(config('pharmacy.product_classifications', [])))],
            'tax_class' => ['nullable', Rule::enum(TaxClass::class)],
            'cost_reference_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'manual_cost_reference' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'selling_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'margin_percent' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'margin_mode' => ['nullable', Rule::in(['auto', 'override'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'cost_reference_value' => $this->normalizedNumber('cost_reference_value'),
            'manual_cost_reference' => $this->normalizedNumber('manual_cost_reference'),
            'selling_price' => $this->normalizedNumber('selling_price'),
            'margin_percent' => $this->normalizedNumber('margin_percent'),
        ]);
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
}
