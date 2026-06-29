<?php

namespace App\Http\Requests\System;

use App\Models\SystemSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSystemSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', SystemSetting::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:150'],
            'pharmacy_clinic_name' => ['required', 'string', 'max:150'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:ico,png', 'max:512'],
            'company_address' => ['nullable', 'string', 'max:1000'],
            'company_city' => ['nullable', 'string', 'max:100'],
            'company_province' => ['nullable', 'string', 'max:100'],
            'company_postal_code' => ['nullable', 'string', 'max:20'],
            'company_phone' => ['nullable', 'string', 'max:50'],
            'company_email' => ['nullable', 'email', 'max:150'],
            'company_website' => ['nullable', 'url', 'max:150'],
            'company_tax_number' => ['nullable', 'string', 'max:50'],

            'timezone' => ['required', 'timezone'],
            'date_format' => ['required', Rule::in(['d/m/Y', 'Y-m-d', 'd-m-Y'])],
            'time_format' => ['required', Rule::in(['H:i', 'H:i:s', 'h:i A'])],
            'currency' => ['required', 'string', 'max:10'],

            'sales_invoice_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'purchase_invoice_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'prescription_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'patient_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'doctor_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'pharmacist_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'supplier_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'auto_number' => ['nullable', 'boolean'],

            'default_ppn' => ['required', 'numeric', 'min:0', 'max:100'],
            'tax_calculation' => ['required', Rule::in(['include', 'exclude'])],

            'default_cash_name' => ['required', 'string', 'max:150'],
            'transaction_rounding' => ['required', Rule::in(['none', 'nearest_100', 'nearest_500', 'nearest_1000'])],

            'default_minimum_stock' => ['required', 'integer', 'min:0'],
            'default_fefo' => ['nullable', 'boolean'],
            'allow_minus_stock' => ['nullable', 'boolean'],
            'block_expired_medicine' => ['nullable', 'boolean'],

            'medical_record_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'default_exam_duration' => ['required', 'integer', 'min:5', 'max:240'],

            'receipt_logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'thermal_paper_size' => ['required', Rule::in(['58mm', '80mm', 'A4'])],

            'max_upload_size' => ['required', 'integer', 'min:1', 'max:20480'],
            'image_formats' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9,]+$/i'],
            'document_formats' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9,]+$/i'],

            'backup_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $booleanKeys = [
            'auto_number',
            'default_fefo',
            'allow_minus_stock',
            'block_expired_medicine',
        ];

        $normalized = [];

        foreach ($booleanKeys as $key) {
            $normalized[$key] = $this->boolean($key);
        }

        $prefixKeys = [
            'sales_invoice_prefix',
            'purchase_invoice_prefix',
            'prescription_prefix',
            'patient_prefix',
            'doctor_prefix',
            'pharmacist_prefix',
            'supplier_prefix',
            'medical_record_prefix',
        ];

        foreach ($prefixKeys as $key) {
            $normalized[$key] = strtoupper((string) $this->input($key));
        }

        $normalized['currency'] = strtoupper((string) $this->input('currency'));
        $normalized['image_formats'] = strtolower(str_replace(' ', '', (string) $this->input('image_formats')));
        $normalized['document_formats'] = strtolower(str_replace(' ', '', (string) $this->input('document_formats')));

        $this->merge($normalized);
    }
}
