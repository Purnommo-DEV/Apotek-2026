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
        if ($this->routeIs('settings.company-profile.update')) {
            return $this->companyProfileRules();
        }

        if ($this->routeIs('settings.documents.numbering.update')) {
            return $this->documentNumberingRules();
        }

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

            'locale' => ['required', Rule::in(['id_ID', 'en_US'])],
            'timezone' => ['required', 'timezone'],
            'date_format' => ['required', Rule::in(['d/m/Y', 'Y-m-d', 'd-m-Y'])],
            'time_format' => ['required', Rule::in(['H:i', 'H:i:s', 'h:i A'])],
            'datetime_format' => ['required', Rule::in(['d/m/Y H:i', 'Y-m-d H:i', 'd-m-Y H:i', 'd/m/Y H:i:s'])],
            'currency' => ['required', 'string', 'max:10'],
            'currency_symbol' => ['required', 'string', 'max:10'],
            'currency_position' => ['required', Rule::in(['before', 'after'])],
            'decimal_digits' => ['required', 'integer', 'min:0', 'max:4'],
            'thousands_separator' => ['required', 'string', 'max:3'],
            'decimal_separator' => ['required', 'string', 'max:3'],

            'sales_invoice_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'purchase_invoice_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'prescription_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'patient_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'doctor_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'pharmacist_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'supplier_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'auto_number' => ['nullable', 'boolean'],

            'default_tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'default_ppn' => ['required', 'numeric', 'min:0', 'max:100'],
            'enable_purchase_tax' => ['nullable', 'boolean'],
            'enable_sales_tax' => ['nullable', 'boolean'],
            'enable_tax_override' => ['nullable', 'boolean'],
            'tax_calculation' => ['required', Rule::in(['include', 'exclude'])],
            'default_purchase_tax_policy' => ['required', Rule::in(['include', 'exclude', 'none'])],
            'default_purchase_tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'default_sales_tax_policy' => ['required', Rule::in(['include', 'exclude', 'none'])],
            'default_sales_tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_rounding_method' => ['required', Rule::in(['round', 'floor', 'ceil'])],
            'tax_decimal_precision' => ['required', Rule::in(['0', '2', '4'])],
            'default_supplier_is_pkp' => ['nullable', 'boolean'],

            'default_cash_name' => ['required', 'string', 'max:150'],
            'transaction_rounding' => ['required', Rule::in(['none', 'nearest_100', 'nearest_500', 'nearest_1000'])],

            'default_minimum_stock' => ['required', 'integer', 'min:0'],
            'default_fefo' => ['nullable', 'boolean'],
            'allow_minus_stock' => ['nullable', 'boolean'],
            'block_expired_medicine' => ['nullable', 'boolean'],
            'stock_minus_policy' => ['nullable', Rule::in(['deny', 'approval', 'allow'])],
            'require_batch' => ['nullable', 'boolean'],
            'require_expiry' => ['nullable', 'boolean'],
            'enable_reserved_stock' => ['nullable', 'boolean'],
            'expired_warning_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'critical_stock_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'batch_lifecycle_enabled' => ['nullable', 'boolean'],
            'batch_lifecycle_version' => ['nullable', 'string', 'max:40'],
            'batch_lifecycle_effective_from' => ['nullable', 'date'],

            'auto_generate_product_code' => ['nullable', 'boolean'],
            'enable_internal_barcode' => ['nullable', 'boolean'],
            'enable_manufacturer_barcode' => ['nullable', 'boolean'],
            'enable_fraction_sale' => ['nullable', 'boolean'],
            'enable_multi_unit' => ['nullable', 'boolean'],
            'enable_multi_price' => ['nullable', 'boolean'],

            'medical_record_prefix' => ['required', 'string', 'max:20', 'alpha_dash'],
            'default_exam_duration' => ['required', 'integer', 'min:5', 'max:240'],
            'prescription_policy' => ['nullable', Rule::in(['reject', 'warning', 'approval'])],

            'enable_multi_supplier' => ['nullable', 'boolean'],
            'enable_supplier_comparison' => ['nullable', 'boolean'],
            'enable_purchase_return' => ['nullable', 'boolean'],
            'enable_partial_receiving' => ['nullable', 'boolean'],
            'enable_price_history' => ['nullable', 'boolean'],
            'purchase_request_requires_approval' => ['nullable', 'boolean'],
            'credit_note_validity_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'credit_note_reminder_days' => ['required', 'string', 'max:100', 'regex:/^\s*\d+\s*(,\s*\d+\s*)*$/'],

            'selling_price_policy' => ['nullable', Rule::in(['manual', 'recommendation', 'automatic'])],
            'dynamic_pricing_enabled' => ['nullable', 'boolean'],
            'dynamic_pricing_mode' => ['nullable', Rule::in(['shadow', 'authority'])],
            'dynamic_pricing_version' => ['nullable', 'string', 'max:40'],
            'dynamic_pricing_effective_from' => ['nullable', 'date'],
            'dynamic_pricing_effective_to' => ['nullable', 'date', 'after_or_equal:dynamic_pricing_effective_from'],
            'dynamic_pricing_priority' => ['nullable', 'json'],
            'dynamic_pricing_near_expiry_tiers' => ['nullable', 'json'],
            'dynamic_pricing_batch_rules' => ['nullable', 'json'],
            'dynamic_pricing_min_margin_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'dynamic_pricing_minimum_unit_price' => ['nullable', 'numeric', 'min:0'],
            'dynamic_pricing_max_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'dynamic_pricing_guardrail_action' => ['nullable', Rule::in(['approval', 'deny'])],
            'dynamic_pricing_approval_thresholds' => ['nullable', 'json'],
            'dynamic_pricing_member_enabled' => ['nullable', 'boolean'],
            'dynamic_pricing_supplier_agreement_enabled' => ['nullable', 'boolean'],
            'dynamic_pricing_campaign_enabled' => ['nullable', 'boolean'],
            'dynamic_pricing_clearance_enabled' => ['nullable', 'boolean'],
            'dynamic_pricing_bundle_enabled' => ['nullable', 'boolean'],
            'default_markup_type' => ['nullable', Rule::in(['percent', 'nominal'])],
            'default_markup_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'default_margin_obat_bebas' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'default_margin_obat_bebas_terbatas' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'default_margin_antibiotik' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'default_margin_oot' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'default_margin_prekursor' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'default_margin_psikotropika' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'default_margin_narkotika' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'default_margin_alkes' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'default_margin_bmhp' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'default_margin_herbal' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'default_margin_vitamin' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'default_margin_kosmetik' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'default_margin_produk_lainnya' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'price_rounding_policy' => ['nullable', Rule::in(['none', 'nearest_50', 'nearest_100', 'nearest_500', 'nearest_1000'])],
            'price_rounding_method' => ['nullable', Rule::in(['up', 'down', 'math'])],

            'enable_multi_payment' => ['nullable', 'boolean'],
            'enable_split_payment' => ['nullable', 'boolean'],
            'enable_exchange_transaction' => ['nullable', 'boolean'],
            'enable_customer_type' => ['nullable', 'boolean'],
            'health_worker_default_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'enable_sales_discount' => ['nullable', 'boolean'],
            'enable_keyboard_shortcut' => ['nullable', 'boolean'],

            'customer_return_same_day_only' => ['nullable', 'boolean'],
            'customer_return_window_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'customer_return_requires_invoice' => ['nullable', 'boolean'],
            'customer_return_requires_receipt' => ['nullable', 'boolean'],
            'customer_return_requires_packaging' => ['nullable', 'boolean'],
            'customer_return_requires_seal' => ['nullable', 'boolean'],
            'customer_return_requires_box' => ['nullable', 'boolean'],
            'customer_return_requires_accessories' => ['nullable', 'boolean'],
            'customer_return_requires_pharmacist' => ['nullable', 'boolean'],
            'customer_return_requires_owner' => ['nullable', 'boolean'],
            'customer_return_owner_threshold' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],

            'dashboard_show_stock_alert' => ['nullable', 'boolean'],
            'dashboard_show_expired_alert' => ['nullable', 'boolean'],
            'dashboard_show_sales' => ['nullable', 'boolean'],
            'dashboard_show_purchase' => ['nullable', 'boolean'],
            'dashboard_show_cash' => ['nullable', 'boolean'],
            'dashboard_show_activity' => ['nullable', 'boolean'],

            'notify_low_stock' => ['nullable', 'boolean'],
            'notify_out_of_stock' => ['nullable', 'boolean'],
            'notify_expired_product' => ['nullable', 'boolean'],
            'notify_pending_approval' => ['nullable', 'boolean'],

            'receipt_logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'print_default_printer' => ['nullable', 'string', 'max:150'],
            'receipt_header' => ['nullable', 'string', 'max:1000'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'thermal_paper_size' => ['required', Rule::in(['58mm', '80mm', 'A4'])],
            'receipt_template' => ['required', Rule::in(['thermal-58', 'thermal-80', 'a4'])],
            'receipt_paper_size' => ['required', Rule::in(['58mm', '80mm', 'A4'])],
            'print_auto_print' => ['nullable', 'boolean'],
            'print_preview_before_print' => ['nullable', 'boolean'],
            'receipt_margin_mm' => ['required', 'numeric', 'min:0', 'max:30'],
            'receipt_copy_count' => ['required', 'integer', 'min:1', 'max:5'],
            'receipt_show_qr' => ['nullable', 'boolean'],
            'receipt_show_barcode' => ['nullable', 'boolean'],
            'network_printer_host' => ['nullable', 'string', 'max:150'],
            'label_width_mm' => ['required', 'numeric', 'min:20', 'max:120'],
            'label_height_mm' => ['required', 'numeric', 'min:15', 'max:80'],
            'label_margin_mm' => ['required', 'numeric', 'min:0', 'max:15'],

            'max_upload_size' => ['required', 'integer', 'min:1', 'max:20480'],
            'image_formats' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9,]+$/i'],
            'document_formats' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9,]+$/i'],

            'backup_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
        ];
    }

    /** @return array<string, mixed> */
    private function companyProfileRules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:150'],
            'pharmacy_clinic_name' => ['required', 'string', 'max:150'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'company_address' => ['nullable', 'string', 'max:1000'],
            'company_village' => ['nullable', 'string', 'max:100'],
            'company_district' => ['nullable', 'string', 'max:100'],
            'company_city' => ['nullable', 'string', 'max:100'],
            'company_province' => ['nullable', 'string', 'max:100'],
            'company_postal_code' => ['nullable', 'string', 'max:20'],
            'company_phone' => ['nullable', 'string', 'max:50'],
            'company_email' => ['nullable', 'email', 'max:150'],
            'company_website' => ['nullable', 'url', 'max:150'],
            'pharmacy_sia_number' => ['nullable', 'string', 'max:100'],
            'operational_letter_header' => ['nullable', 'string', 'max:250'],
            'operational_apj_degree' => ['nullable', 'string', 'max:100'],
            'operational_apj_position' => ['required', 'string', 'max:150'],
        ];
    }

    /** @return array<string, mixed> */
    private function documentNumberingRules(): array
    {
        return [
            'format' => ['required', 'string', 'min:8', 'max:50'],
            'number_length' => ['required', 'integer', 'min:1', 'max:12'],
            'reset_period' => ['required', Rule::in(['never', 'yearly'])],
            'last_number' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $booleanKeys = [
            'auto_number',
            'enable_purchase_tax',
            'enable_sales_tax',
            'enable_tax_override',
            'default_fefo',
            'allow_minus_stock',
            'block_expired_medicine',
            'require_batch',
            'require_expiry',
            'enable_reserved_stock',
            'batch_lifecycle_enabled',
            'auto_generate_product_code',
            'enable_internal_barcode',
            'enable_manufacturer_barcode',
            'enable_fraction_sale',
            'enable_multi_unit',
            'enable_multi_price',
            'dynamic_pricing_enabled',
            'dynamic_pricing_member_enabled',
            'dynamic_pricing_supplier_agreement_enabled',
            'dynamic_pricing_campaign_enabled',
            'dynamic_pricing_clearance_enabled',
            'dynamic_pricing_bundle_enabled',
            'enable_multi_supplier',
            'enable_supplier_comparison',
            'enable_purchase_return',
            'enable_partial_receiving',
            'enable_price_history',
            'purchase_request_requires_approval',
            'enable_multi_payment',
            'enable_split_payment',
            'enable_exchange_transaction',
            'enable_customer_type',
            'enable_sales_discount',
            'enable_keyboard_shortcut',
            'customer_return_same_day_only',
            'customer_return_requires_invoice',
            'customer_return_requires_receipt',
            'customer_return_requires_packaging',
            'customer_return_requires_seal',
            'customer_return_requires_box',
            'customer_return_requires_accessories',
            'customer_return_requires_pharmacist',
            'customer_return_requires_owner',
            'dashboard_show_stock_alert',
            'dashboard_show_expired_alert',
            'dashboard_show_sales',
            'dashboard_show_purchase',
            'dashboard_show_cash',
            'dashboard_show_activity',
            'notify_low_stock',
            'notify_out_of_stock',
            'notify_expired_product',
            'notify_pending_approval',
            'print_auto_print',
            'print_preview_before_print',
            'receipt_show_qr',
            'receipt_show_barcode',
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
        $normalized['locale'] = (string) $this->input('locale', 'id_ID');
        $normalized['image_formats'] = strtolower(str_replace(' ', '', (string) $this->input('image_formats')));
        $normalized['document_formats'] = strtolower(str_replace(' ', '', (string) $this->input('document_formats')));

        $this->merge($normalized);
    }
}
