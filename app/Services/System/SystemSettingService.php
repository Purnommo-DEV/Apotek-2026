<?php

namespace App\Services\System;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Foundation\AttachmentLifecycleService;
use App\Services\Master\AuditTrailService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class SystemSettingService
{
    public function __construct(
        private readonly AuditTrailService $auditTrailService,
        private readonly AttachmentLifecycleService $attachmentLifecycleService
    ) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        $definitions = [
            'company_name' => ['group' => 'company', 'label' => 'Nama Perusahaan', 'type' => 'text', 'default' => 'PT Apotek Klinik Nusantara', 'sort' => 10],
            'pharmacy_clinic_name' => ['group' => 'company', 'label' => 'Nama Apotek / Klinik', 'type' => 'text', 'default' => 'Apotek Klinik', 'sort' => 20],
            'logo' => ['group' => 'company', 'label' => 'Logo', 'type' => 'image', 'default' => null, 'sort' => 30],
            'favicon' => ['group' => 'company', 'label' => 'Favicon', 'type' => 'image', 'default' => null, 'sort' => 40],
            'company_address' => ['group' => 'company', 'label' => 'Alamat', 'type' => 'textarea', 'default' => null, 'sort' => 50],
            'company_village' => ['group' => 'company', 'label' => 'Kelurahan', 'type' => 'text', 'default' => null, 'sort' => 55],
            'company_district' => ['group' => 'company', 'label' => 'Kecamatan', 'type' => 'text', 'default' => null, 'sort' => 57],
            'company_city' => ['group' => 'company', 'label' => 'Kota', 'type' => 'text', 'default' => null, 'sort' => 60],
            'company_province' => ['group' => 'company', 'label' => 'Provinsi', 'type' => 'text', 'default' => null, 'sort' => 70],
            'company_postal_code' => ['group' => 'company', 'label' => 'Kode Pos', 'type' => 'text', 'default' => null, 'sort' => 80],
            'company_phone' => ['group' => 'company', 'label' => 'Telepon', 'type' => 'text', 'default' => null, 'sort' => 90],
            'company_email' => ['group' => 'company', 'label' => 'Email', 'type' => 'text', 'default' => null, 'sort' => 100],
            'company_website' => ['group' => 'company', 'label' => 'Website', 'type' => 'text', 'default' => null, 'sort' => 110],
            'company_tax_number' => ['group' => 'company', 'label' => 'NPWP', 'type' => 'text', 'default' => null, 'sort' => 120],
            'pharmacy_sia_number' => ['group' => 'company', 'label' => 'Nomor SIA Apotek', 'type' => 'text', 'default' => null, 'sort' => 130],
            'operational_letter_header' => ['group' => 'company', 'label' => 'Header Surat Operasional', 'type' => 'textarea', 'default' => null, 'sort' => 140],
            'operational_apj_degree' => ['group' => 'company', 'label' => 'Gelar APJ', 'type' => 'text', 'default' => null, 'sort' => 150],
            'operational_apj_position' => ['group' => 'company', 'label' => 'Jabatan APJ pada Surat', 'type' => 'text', 'default' => 'Apoteker Pengelola Apotek', 'sort' => 160],

            'locale' => ['group' => 'regional', 'label' => 'Locale', 'type' => 'select', 'default' => 'id_ID', 'options' => ['id_ID', 'en_US'], 'sort' => 5],
            'timezone' => ['group' => 'regional', 'label' => 'Zona Waktu', 'type' => 'select', 'default' => 'Asia/Jakarta', 'options' => ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura', 'Asia/Bangkok'], 'sort' => 10],
            'date_format' => ['group' => 'regional', 'label' => 'Format Tanggal', 'type' => 'select', 'default' => 'd/m/Y', 'options' => ['d/m/Y', 'Y-m-d', 'd-m-Y'], 'sort' => 20],
            'time_format' => ['group' => 'regional', 'label' => 'Format Jam', 'type' => 'select', 'default' => 'H:i', 'options' => ['H:i', 'H:i:s', 'h:i A'], 'sort' => 30],
            'datetime_format' => ['group' => 'regional', 'label' => 'Format Tanggal & Jam', 'type' => 'select', 'default' => 'd/m/Y H:i', 'options' => ['d/m/Y H:i', 'Y-m-d H:i', 'd-m-Y H:i', 'd/m/Y H:i:s'], 'sort' => 35],
            'currency' => ['group' => 'regional', 'label' => 'Mata Uang', 'type' => 'text', 'default' => 'IDR', 'sort' => 40],
            'currency_symbol' => ['group' => 'regional', 'label' => 'Simbol Mata Uang', 'type' => 'text', 'default' => 'Rp', 'sort' => 50],
            'currency_position' => ['group' => 'regional', 'label' => 'Posisi Simbol', 'type' => 'select', 'default' => 'before', 'options' => ['before', 'after'], 'sort' => 60],
            'decimal_digits' => ['group' => 'regional', 'label' => 'Digit Desimal', 'type' => 'number', 'default' => '0', 'sort' => 70],
            'thousands_separator' => ['group' => 'regional', 'label' => 'Pemisah Ribuan', 'type' => 'text', 'default' => '.', 'sort' => 80],
            'decimal_separator' => ['group' => 'regional', 'label' => 'Pemisah Desimal', 'type' => 'text', 'default' => ',', 'sort' => 90],

            'sales_invoice_prefix' => ['group' => 'document', 'label' => 'Prefix Invoice Penjualan', 'type' => 'text', 'default' => 'INVJ', 'sort' => 10],
            'purchase_invoice_prefix' => ['group' => 'document', 'label' => 'Prefix Invoice Pembelian', 'type' => 'text', 'default' => 'INVB', 'sort' => 20],
            'prescription_prefix' => ['group' => 'document', 'label' => 'Prefix Resep', 'type' => 'text', 'default' => 'RSP', 'sort' => 30],
            'patient_prefix' => ['group' => 'document', 'label' => 'Prefix Pasien', 'type' => 'text', 'default' => 'PSN', 'sort' => 40],
            'doctor_prefix' => ['group' => 'document', 'label' => 'Prefix Dokter', 'type' => 'text', 'default' => 'DR', 'sort' => 50],
            'pharmacist_prefix' => ['group' => 'document', 'label' => 'Prefix Apoteker', 'type' => 'text', 'default' => 'APT', 'sort' => 60],
            'supplier_prefix' => ['group' => 'document', 'label' => 'Prefix Supplier', 'type' => 'text', 'default' => 'SUP', 'sort' => 70],
            'auto_number' => ['group' => 'document', 'label' => 'Auto Number', 'type' => 'boolean', 'default' => true, 'sort' => 80],

            'default_tax_rate' => ['group' => 'tax', 'label' => 'Default Tax Rate (%)', 'type' => 'number', 'default' => '11', 'sort' => 5],
            'default_ppn' => ['group' => 'tax', 'label' => 'PPN Default Legacy (%)', 'type' => 'number', 'default' => '11', 'sort' => 10],
            'enable_purchase_tax' => ['group' => 'tax', 'label' => 'Aktifkan Pajak Pembelian', 'type' => 'boolean', 'default' => true, 'sort' => 15],
            'enable_sales_tax' => ['group' => 'tax', 'label' => 'Aktifkan Pajak Penjualan', 'type' => 'boolean', 'default' => true, 'sort' => 16],
            'enable_tax_override' => ['group' => 'tax', 'label' => 'Aktifkan Tax Override', 'type' => 'boolean', 'default' => true, 'sort' => 17],
            'tax_calculation' => ['group' => 'tax', 'label' => 'Metode Pajak Legacy', 'type' => 'select', 'default' => 'exclude', 'options' => ['include', 'exclude'], 'sort' => 20],
            'default_purchase_tax_policy' => ['group' => 'tax', 'label' => 'Policy Pajak Pembelian', 'type' => 'select', 'default' => 'exclude', 'options' => ['include', 'exclude', 'none'], 'sort' => 30],
            'default_purchase_tax_percent' => ['group' => 'tax', 'label' => 'PPN Pembelian Default Legacy (%)', 'type' => 'number', 'default' => '11', 'sort' => 40],
            'default_sales_tax_policy' => ['group' => 'tax', 'label' => 'Policy Pajak Penjualan', 'type' => 'select', 'default' => 'exclude', 'options' => ['include', 'exclude', 'none'], 'sort' => 50],
            'default_sales_tax_percent' => ['group' => 'tax', 'label' => 'PPN Penjualan Default Legacy (%)', 'type' => 'number', 'default' => '11', 'sort' => 60],
            'tax_rounding_method' => ['group' => 'tax', 'label' => 'Pembulatan Pajak', 'type' => 'select', 'default' => 'round', 'options' => ['round', 'floor', 'ceil'], 'sort' => 70],
            'tax_decimal_precision' => ['group' => 'tax', 'label' => 'Presisi Desimal Pajak', 'type' => 'select', 'default' => '2', 'options' => ['0', '2', '4'], 'sort' => 75],
            'default_supplier_is_pkp' => ['group' => 'tax', 'label' => 'Supplier Baru PKP Default', 'type' => 'boolean', 'default' => false, 'sort' => 80],

            'default_cash_name' => ['group' => 'cash', 'label' => 'Kas Default', 'type' => 'text', 'default' => 'Kas Utama', 'sort' => 10],
            'transaction_rounding' => ['group' => 'cash', 'label' => 'Pembulatan Transaksi', 'type' => 'select', 'default' => 'nearest_100', 'options' => ['none', 'nearest_100', 'nearest_500', 'nearest_1000'], 'sort' => 20],

            'default_minimum_stock' => ['group' => 'inventory', 'label' => 'Minimum Stock Default', 'type' => 'number', 'default' => '10', 'sort' => 10],
            'default_fefo' => ['group' => 'inventory', 'label' => 'FEFO Default', 'type' => 'boolean', 'default' => true, 'sort' => 20],
            'allow_minus_stock' => ['group' => 'inventory', 'label' => 'Izinkan Minus Stock', 'type' => 'boolean', 'default' => false, 'sort' => 30],
            'block_expired_medicine' => ['group' => 'inventory', 'label' => 'Blokir Produk Expired', 'type' => 'boolean', 'default' => true, 'sort' => 40],
            'stock_minus_policy' => ['group' => 'inventory', 'label' => 'Policy Stock Minus', 'type' => 'select', 'default' => 'approval', 'options' => ['deny', 'approval', 'allow'], 'sort' => 50],
            'require_batch' => ['group' => 'inventory', 'label' => 'Batch Wajib', 'type' => 'boolean', 'default' => true, 'sort' => 60],
            'require_expiry' => ['group' => 'inventory', 'label' => 'Expired Wajib', 'type' => 'boolean', 'default' => true, 'sort' => 70],
            'enable_reserved_stock' => ['group' => 'inventory', 'label' => 'Reserved Stock', 'type' => 'boolean', 'default' => true, 'sort' => 80],
            'expired_warning_days' => ['group' => 'inventory', 'label' => 'Peringatan Expired (hari)', 'type' => 'number', 'default' => '90', 'sort' => 90],
            'critical_stock_percent' => ['group' => 'inventory', 'label' => 'Critical Stock (%)', 'type' => 'number', 'default' => '25', 'sort' => 100],
            'batch_lifecycle_enabled' => ['group' => 'inventory', 'label' => 'Enterprise Batch Lifecycle Aktif', 'type' => 'boolean', 'default' => true, 'sort' => 110],
            'batch_lifecycle_version' => ['group' => 'inventory', 'label' => 'Versi Batch Lifecycle', 'type' => 'text', 'default' => '4.0.0', 'sort' => 120],
            'batch_lifecycle_effective_from' => ['group' => 'inventory', 'label' => 'Batch Lifecycle Berlaku Mulai', 'type' => 'text', 'default' => '2026-07-17 00:00:00', 'sort' => 130],

            'auto_generate_product_code' => ['group' => 'product_policy', 'label' => 'Auto Generate Kode Produk', 'type' => 'boolean', 'default' => true, 'sort' => 10],
            'enable_internal_barcode' => ['group' => 'product_policy', 'label' => 'Barcode Internal', 'type' => 'boolean', 'default' => true, 'sort' => 20],
            'enable_manufacturer_barcode' => ['group' => 'product_policy', 'label' => 'Barcode Pabrik', 'type' => 'boolean', 'default' => true, 'sort' => 30],
            'enable_fraction_sale' => ['group' => 'product_policy', 'label' => 'Penjualan Pecahan', 'type' => 'boolean', 'default' => true, 'sort' => 40],
            'enable_multi_unit' => ['group' => 'product_policy', 'label' => 'Multi Unit', 'type' => 'boolean', 'default' => true, 'sort' => 50],
            'enable_multi_price' => ['group' => 'product_policy', 'label' => 'Multi Price', 'type' => 'boolean', 'default' => true, 'sort' => 60],

            'medical_record_prefix' => ['group' => 'clinic', 'label' => 'Prefix Nomor Rekam Medis', 'type' => 'text', 'default' => 'RM', 'sort' => 10],
            'default_exam_duration' => ['group' => 'clinic', 'label' => 'Durasi Pemeriksaan Default (menit)', 'type' => 'number', 'default' => '15', 'sort' => 20],
            'prescription_policy' => ['group' => 'clinic', 'label' => 'Policy Produk Wajib Resep', 'type' => 'select', 'default' => 'approval', 'options' => ['reject', 'warning', 'approval'], 'sort' => 30],

            'enable_multi_supplier' => ['group' => 'purchase_policy', 'label' => 'Multi Supplier', 'type' => 'boolean', 'default' => true, 'sort' => 10],
            'enable_supplier_comparison' => ['group' => 'purchase_policy', 'label' => 'Supplier Comparison', 'type' => 'boolean', 'default' => true, 'sort' => 20],
            'enable_purchase_return' => ['group' => 'purchase_policy', 'label' => 'Retur Pembelian', 'type' => 'boolean', 'default' => true, 'sort' => 30],
            'enable_partial_receiving' => ['group' => 'purchase_policy', 'label' => 'Partial Receiving', 'type' => 'boolean', 'default' => false, 'sort' => 40],
            'enable_price_history' => ['group' => 'purchase_policy', 'label' => 'Price History', 'type' => 'boolean', 'default' => true, 'sort' => 50],
            'purchase_request_requires_approval' => ['group' => 'purchase_policy', 'label' => 'Purchase Request Wajib Approval', 'type' => 'boolean', 'default' => true, 'sort' => 55],

            'credit_note_validity_days' => ['group' => 'purchase_policy', 'label' => 'Masa Berlaku Credit Note (hari)', 'type' => 'number', 'default' => '365', 'sort' => 60],
            'credit_note_reminder_days' => ['group' => 'purchase_policy', 'label' => 'Reminder Credit Note (hari)', 'type' => 'text', 'default' => '90,60,30,7', 'sort' => 70],

            'selling_price_policy' => ['group' => 'pricing_policy', 'label' => 'Mode Harga Jual', 'type' => 'select', 'default' => 'recommendation', 'options' => ['manual', 'recommendation', 'automatic'], 'sort' => 10],
            'default_markup_type' => ['group' => 'pricing_policy', 'label' => 'Jenis Markup Default', 'type' => 'select', 'default' => 'percent', 'options' => ['percent', 'nominal'], 'sort' => 20],
            'default_markup_value' => ['group' => 'pricing_policy', 'label' => 'Nilai Markup Default', 'type' => 'number', 'default' => '25', 'sort' => 30],
            'default_margin_obat_bebas' => ['group' => 'pricing_policy', 'label' => 'Margin Obat Bebas (%)', 'type' => 'number', 'default' => '20', 'sort' => 31],
            'default_margin_obat_bebas_terbatas' => ['group' => 'pricing_policy', 'label' => 'Margin Obat Bebas Terbatas (%)', 'type' => 'number', 'default' => '20', 'sort' => 32],
            'default_margin_antibiotik' => ['group' => 'pricing_policy', 'label' => 'Margin Obat Keras/Antibiotik (%)', 'type' => 'number', 'default' => '25', 'sort' => 33],
            'default_margin_oot' => ['group' => 'pricing_policy', 'label' => 'Margin OOT (%)', 'type' => 'number', 'default' => '25', 'sort' => 34],
            'default_margin_prekursor' => ['group' => 'pricing_policy', 'label' => 'Margin Prekursor (%)', 'type' => 'number', 'default' => '25', 'sort' => 35],
            'default_margin_psikotropika' => ['group' => 'pricing_policy', 'label' => 'Margin Psikotropika (%)', 'type' => 'number', 'default' => '25', 'sort' => 36],
            'default_margin_narkotika' => ['group' => 'pricing_policy', 'label' => 'Margin Narkotika (%)', 'type' => 'number', 'default' => '25', 'sort' => 37],
            'default_margin_alkes' => ['group' => 'pricing_policy', 'label' => 'Margin Alkes (%)', 'type' => 'number', 'default' => '30', 'sort' => 38],
            'default_margin_bmhp' => ['group' => 'pricing_policy', 'label' => 'Margin BMHP (%)', 'type' => 'number', 'default' => '30', 'sort' => 39],
            'default_margin_herbal' => ['group' => 'pricing_policy', 'label' => 'Margin Herbal (%)', 'type' => 'number', 'default' => '35', 'sort' => 40],
            'default_margin_vitamin' => ['group' => 'pricing_policy', 'label' => 'Margin Vitamin (%)', 'type' => 'number', 'default' => '35', 'sort' => 41],
            'default_margin_kosmetik' => ['group' => 'pricing_policy', 'label' => 'Margin Kosmetik (%)', 'type' => 'number', 'default' => '40', 'sort' => 42],
            'default_margin_produk_lainnya' => ['group' => 'pricing_policy', 'label' => 'Margin Produk Lainnya (%)', 'type' => 'number', 'default' => '25', 'sort' => 43],
            'price_rounding_policy' => ['group' => 'pricing_policy', 'label' => 'Policy Pembulatan Harga', 'type' => 'select', 'default' => 'nearest_100', 'options' => ['none', 'nearest_50', 'nearest_100', 'nearest_500', 'nearest_1000'], 'sort' => 60],
            'price_rounding_method' => ['group' => 'pricing_policy', 'label' => 'Metode Pembulatan Harga', 'type' => 'select', 'default' => 'math', 'options' => ['up', 'down', 'math'], 'sort' => 70],
            'dynamic_pricing_enabled' => ['group' => 'pricing_policy', 'label' => 'Dynamic Pricing Aktif', 'type' => 'boolean', 'default' => true, 'sort' => 100],
            'dynamic_pricing_mode' => ['group' => 'pricing_policy', 'label' => 'Mode Dynamic Pricing', 'type' => 'select', 'default' => 'authority', 'options' => ['shadow', 'authority'], 'sort' => 110],
            'dynamic_pricing_version' => ['group' => 'pricing_policy', 'label' => 'Versi Dynamic Pricing', 'type' => 'text', 'default' => '3.0.0', 'sort' => 120],
            'dynamic_pricing_effective_from' => ['group' => 'pricing_policy', 'label' => 'Dynamic Pricing Berlaku Mulai', 'type' => 'text', 'default' => '2026-07-17 00:00:00', 'sort' => 130],
            'dynamic_pricing_effective_to' => ['group' => 'pricing_policy', 'label' => 'Dynamic Pricing Berlaku Sampai', 'type' => 'text', 'default' => null, 'sort' => 140],
            'dynamic_pricing_priority' => ['group' => 'pricing_policy', 'label' => 'Prioritas Strategi Dynamic Pricing (JSON)', 'type' => 'textarea', 'default' => '["standard","supplier_agreement","campaign","clearance","bundle","near_expired","member","manual_discount","promotion","future_extension"]', 'sort' => 150],
            'dynamic_pricing_near_expiry_tiers' => ['group' => 'pricing_policy', 'label' => 'Tier Harga Near Expired (JSON)', 'type' => 'textarea', 'default' => '[]', 'sort' => 160],
            'dynamic_pricing_batch_rules' => ['group' => 'pricing_policy', 'label' => 'Aturan Harga per Batch (JSON)', 'type' => 'textarea', 'default' => '[]', 'sort' => 170],
            'dynamic_pricing_min_margin_percent' => ['group' => 'pricing_policy', 'label' => 'Margin Minimum Dynamic Pricing (%)', 'type' => 'number', 'default' => '0', 'sort' => 180],
            'dynamic_pricing_minimum_unit_price' => ['group' => 'pricing_policy', 'label' => 'Harga Jual Minimum', 'type' => 'number', 'default' => '0', 'sort' => 190],
            'dynamic_pricing_max_discount_percent' => ['group' => 'pricing_policy', 'label' => 'Diskon Maksimum Dynamic Pricing (%)', 'type' => 'number', 'default' => '100', 'sort' => 200],
            'dynamic_pricing_guardrail_action' => ['group' => 'pricing_policy', 'label' => 'Aksi Pelanggaran Guardrail', 'type' => 'select', 'default' => 'approval', 'options' => ['approval', 'deny'], 'sort' => 210],
            'dynamic_pricing_approval_thresholds' => ['group' => 'pricing_policy', 'label' => 'Threshold Approval Harga (JSON)', 'type' => 'textarea', 'default' => '[]', 'sort' => 220],
            'dynamic_pricing_member_enabled' => ['group' => 'pricing_policy', 'label' => 'Strategi Harga Member', 'type' => 'boolean', 'default' => false, 'sort' => 230],
            'dynamic_pricing_supplier_agreement_enabled' => ['group' => 'pricing_policy', 'label' => 'Strategi Supplier Agreement', 'type' => 'boolean', 'default' => false, 'sort' => 240],
            'dynamic_pricing_campaign_enabled' => ['group' => 'pricing_policy', 'label' => 'Strategi Campaign', 'type' => 'boolean', 'default' => false, 'sort' => 250],
            'dynamic_pricing_clearance_enabled' => ['group' => 'pricing_policy', 'label' => 'Strategi Clearance', 'type' => 'boolean', 'default' => false, 'sort' => 260],
            'dynamic_pricing_bundle_enabled' => ['group' => 'pricing_policy', 'label' => 'Strategi Bundle', 'type' => 'boolean', 'default' => false, 'sort' => 270],

            'enable_multi_payment' => ['group' => 'sales_policy', 'label' => 'Multi Payment', 'type' => 'boolean', 'default' => true, 'sort' => 10],
            'enable_split_payment' => ['group' => 'sales_policy', 'label' => 'Split Payment', 'type' => 'boolean', 'default' => true, 'sort' => 20],
            'enable_exchange_transaction' => ['group' => 'sales_policy', 'label' => 'Exchange Transaction', 'type' => 'boolean', 'default' => true, 'sort' => 30],
            'enable_customer_type' => ['group' => 'sales_policy', 'label' => 'Customer Type', 'type' => 'boolean', 'default' => true, 'sort' => 40],
            'health_worker_default_discount_percent' => ['group' => 'sales_policy', 'label' => 'Diskon Default Tenaga Kesehatan (%)', 'type' => 'number', 'default' => '5', 'sort' => 45],
            'enable_sales_discount' => ['group' => 'sales_policy', 'label' => 'Diskon Penjualan', 'type' => 'boolean', 'default' => true, 'sort' => 50],
            'enable_keyboard_shortcut' => ['group' => 'sales_policy', 'label' => 'Shortcut Keyboard POS', 'type' => 'boolean', 'default' => true, 'sort' => 60],

            'customer_return_same_day_only' => ['group' => 'customer_return_policy', 'label' => 'Customer Return Same Day Only', 'type' => 'boolean', 'default' => true, 'sort' => 10],
            'customer_return_window_days' => ['group' => 'customer_return_policy', 'label' => 'Customer Return Window (hari)', 'type' => 'number', 'default' => '1', 'sort' => 20],
            'customer_return_requires_invoice' => ['group' => 'customer_return_policy', 'label' => 'Wajib Invoice', 'type' => 'boolean', 'default' => true, 'sort' => 30],
            'customer_return_requires_receipt' => ['group' => 'customer_return_policy', 'label' => 'Wajib Struk', 'type' => 'boolean', 'default' => true, 'sort' => 40],
            'customer_return_requires_packaging' => ['group' => 'customer_return_policy', 'label' => 'Wajib Kemasan', 'type' => 'boolean', 'default' => true, 'sort' => 50],
            'customer_return_requires_seal' => ['group' => 'customer_return_policy', 'label' => 'Wajib Segel', 'type' => 'boolean', 'default' => true, 'sort' => 60],
            'customer_return_requires_box' => ['group' => 'customer_return_policy', 'label' => 'Wajib Kotak', 'type' => 'boolean', 'default' => true, 'sort' => 70],
            'customer_return_requires_accessories' => ['group' => 'customer_return_policy', 'label' => 'Wajib Seluruh Komponen', 'type' => 'boolean', 'default' => true, 'sort' => 80],
            'customer_return_requires_pharmacist' => ['group' => 'customer_return_policy', 'label' => 'Wajib Approval Apoteker', 'type' => 'boolean', 'default' => true, 'sort' => 90],
            'customer_return_requires_owner' => ['group' => 'customer_return_policy', 'label' => 'Wajib Persetujuan Pemilik', 'type' => 'boolean', 'default' => true, 'sort' => 100],
            'customer_return_owner_threshold' => ['group' => 'customer_return_policy', 'label' => 'Batas Persetujuan Pemilik', 'type' => 'number', 'default' => '1000000', 'sort' => 110],

            'dashboard_show_stock_alert' => ['group' => 'dashboard_policy', 'label' => 'Widget Stock Alert', 'type' => 'boolean', 'default' => true, 'sort' => 10],
            'dashboard_show_expired_alert' => ['group' => 'dashboard_policy', 'label' => 'Widget Expired', 'type' => 'boolean', 'default' => true, 'sort' => 20],
            'dashboard_show_sales' => ['group' => 'dashboard_policy', 'label' => 'Widget Penjualan', 'type' => 'boolean', 'default' => true, 'sort' => 30],
            'dashboard_show_purchase' => ['group' => 'dashboard_policy', 'label' => 'Widget Pembelian', 'type' => 'boolean', 'default' => true, 'sort' => 40],
            'dashboard_show_cash' => ['group' => 'dashboard_policy', 'label' => 'Widget Kas', 'type' => 'boolean', 'default' => true, 'sort' => 50],
            'dashboard_show_activity' => ['group' => 'dashboard_policy', 'label' => 'Widget Aktivitas', 'type' => 'boolean', 'default' => true, 'sort' => 60],

            'notify_low_stock' => ['group' => 'notification_policy', 'label' => 'Notifikasi Stock Menipis', 'type' => 'boolean', 'default' => true, 'sort' => 10],
            'notify_out_of_stock' => ['group' => 'notification_policy', 'label' => 'Notifikasi Produk Habis', 'type' => 'boolean', 'default' => true, 'sort' => 20],
            'notify_expired_product' => ['group' => 'notification_policy', 'label' => 'Notifikasi Produk Expired', 'type' => 'boolean', 'default' => true, 'sort' => 30],
            'notify_pending_approval' => ['group' => 'notification_policy', 'label' => 'Notifikasi Approval Pending', 'type' => 'boolean', 'default' => true, 'sort' => 40],

            'print_default_printer' => ['group' => 'print', 'label' => 'Default Printer', 'type' => 'text', 'default' => 'Browser Print', 'sort' => 5],
            'receipt_logo' => ['group' => 'print', 'label' => 'Logo Struk', 'type' => 'image', 'default' => null, 'sort' => 10],
            'receipt_header' => ['group' => 'print', 'label' => 'Header Struk', 'type' => 'textarea', 'default' => null, 'sort' => 15],
            'receipt_footer' => ['group' => 'print', 'label' => 'Footer Struk', 'type' => 'textarea', 'default' => 'Terima kasih atas kunjungan Anda.', 'sort' => 20],
            'thermal_paper_size' => ['group' => 'print', 'label' => 'Ukuran Kertas Thermal', 'type' => 'select', 'default' => '80mm', 'options' => ['58mm', '80mm', 'A4'], 'sort' => 30],
            'receipt_template' => ['group' => 'print', 'label' => 'Template Struk', 'type' => 'select', 'default' => 'thermal-80', 'options' => ['thermal-58', 'thermal-80', 'a4'], 'sort' => 35],
            'receipt_paper_size' => ['group' => 'print', 'label' => 'Ukuran Kertas', 'type' => 'select', 'default' => '80mm', 'options' => ['58mm', '80mm', 'A4'], 'sort' => 40],
            'print_auto_print' => ['group' => 'print', 'label' => 'Auto Print', 'type' => 'boolean', 'default' => false, 'sort' => 45],
            'print_preview_before_print' => ['group' => 'print', 'label' => 'Preview Sebelum Print', 'type' => 'boolean', 'default' => true, 'sort' => 50],
            'receipt_margin_mm' => ['group' => 'print', 'label' => 'Margin Print (mm)', 'type' => 'number', 'default' => '4', 'sort' => 55],
            'receipt_copy_count' => ['group' => 'print', 'label' => 'Jumlah Copy', 'type' => 'number', 'default' => '1', 'sort' => 60],
            'receipt_show_qr' => ['group' => 'print', 'label' => 'Tampilkan QR Faktur', 'type' => 'boolean', 'default' => true, 'sort' => 65],
            'receipt_show_barcode' => ['group' => 'print', 'label' => 'Tampilkan Barcode Faktur', 'type' => 'boolean', 'default' => true, 'sort' => 70],
            'network_printer_host' => ['group' => 'print', 'label' => 'Host Printer Jaringan', 'type' => 'text', 'default' => null, 'sort' => 75],
            'label_width_mm' => ['group' => 'print', 'label' => 'Lebar Label Produk (mm)', 'type' => 'number', 'default' => '50', 'sort' => 80],
            'label_height_mm' => ['group' => 'print', 'label' => 'Tinggi Label Produk (mm)', 'type' => 'number', 'default' => '30', 'sort' => 85],
            'label_margin_mm' => ['group' => 'print', 'label' => 'Margin Label Produk (mm)', 'type' => 'number', 'default' => '2', 'sort' => 90],

            'max_upload_size' => ['group' => 'upload', 'label' => 'Maksimum Ukuran File (KB)', 'type' => 'number', 'default' => '2048', 'sort' => 10],
            'image_formats' => ['group' => 'upload', 'label' => 'Format Gambar', 'type' => 'text', 'default' => 'jpg,jpeg,png,webp', 'sort' => 20],
            'document_formats' => ['group' => 'upload', 'label' => 'Format Dokumen', 'type' => 'text', 'default' => 'pdf,doc,docx,xls,xlsx', 'sort' => 30],

            'backup_retention_days' => ['group' => 'backup', 'label' => 'Retensi Backup (hari)', 'type' => 'number', 'default' => '30', 'sort' => 10],
        ];

        return $this->withDescriptions($definitions);
    }

    /**
     * @param  array<string, array<string, mixed>>  $definitions
     * @return array<string, array<string, mixed>>
     */
    private function withDescriptions(array $definitions): array
    {
        $groupLabels = $this->groupLabels();
        $overrides = $this->descriptionOverrides();

        foreach ($definitions as $key => $definition) {
            $type = $definition['type'] ?? 'text';
            $options = $definition['options'] ?? [];
            $groupLabel = $groupLabels[$definition['group']] ?? str($definition['group'])->headline()->toString();

            $definitions[$key] = array_merge([
                'description' => 'Mengatur '.$definition['label'].' pada grup '.$groupLabel.'.',
                'example' => $this->defaultExample($type, $options),
                'impact' => 'Perubahan akan dipakai modul terkait setelah pengaturan disimpan.',
            ], $definition, $overrides[$key] ?? []);
        }

        return $definitions;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function descriptionOverrides(): array
    {
        return [
            'default_tax_rate' => [
                'description' => 'Tarif pajak default utama yang dipakai Tax Engine sebagai pusat konfigurasi tarif.',
                'example' => 'Isi 11 untuk tarif pajak 11 persen.',
                'impact' => 'Menjadi satu-satunya sumber tarif PPN untuk transaksi baru pembelian dan penjualan.',
            ],
            'default_ppn' => [
                'description' => 'Tarif PPN legacy yang tetap tersedia untuk kompatibilitas konfigurasi lama.',
                'example' => 'Isi 11 untuk PPN 11 persen.',
                'impact' => 'Dipakai hanya sebagai fallback bila Default Tax Rate belum tersedia.',
            ],
            'enable_purchase_tax' => [
                'description' => 'Mengaktifkan atau mematikan perhitungan pajak pembelian secara global.',
                'example' => 'Nonaktifkan bila perusahaan tidak mencatat PPN masukan.',
                'impact' => 'Jika nonaktif, Tax Engine mengembalikan Non Tax untuk seluruh pembelian.',
            ],
            'enable_sales_tax' => [
                'description' => 'Mengaktifkan atau mematikan perhitungan pajak penjualan secara global.',
                'example' => 'Nonaktifkan bila perusahaan belum memungut PPN keluaran.',
                'impact' => 'Jika nonaktif, Tax Engine mengembalikan Non Tax untuk seluruh penjualan.',
            ],
            'enable_tax_override' => [
                'description' => 'Mengizinkan default tax mode dari master supplier dipakai oleh Tax Engine.',
                'example' => 'Nonaktifkan bila semua transaksi harus selalu mengikuti policy pajak global.',
                'impact' => 'Jika nonaktif, Tax Engine mengabaikan default tax mode supplier dan memakai policy System Setting.',
            ],
            'tax_calculation' => [
                'description' => 'Metode pajak lama yang tetap dipertahankan sebagai fallback kompatibilitas.',
                'example' => 'exclude berarti pajak ditambahkan di atas harga; include berarti harga sudah termasuk pajak.',
                'impact' => 'Dipakai sebagai fallback bila policy pajak penjualan belum diset.',
            ],
            'stock_minus_policy' => [
                'description' => 'Menentukan apakah POS boleh memproses penjualan saat stok aktif tidak cukup.',
                'example' => 'deny menolak, approval membuat request approval, allow langsung memakai stok minus.',
                'impact' => 'Berpengaruh langsung pada POS, Approval Engine, stok minus, dan audit stok.',
            ],
            'prescription_policy' => [
                'description' => 'Menentukan perlakuan POS untuk produk wajib resep saat transaksi tidak memilih resep.',
                'example' => 'reject menolak, warning mengizinkan dengan peringatan, approval meminta approval.',
                'impact' => 'Berpengaruh pada produk antibiotik, OOT, prekursor, psikotropika, narkotika, dan flag wajib resep produk.',
            ],
            'enable_sales_discount' => [
                'description' => 'Mengaktifkan atau mematikan diskon manual per item di POS.',
                'example' => 'Nonaktifkan bila diskon hanya boleh berasal dari promo atau customer type.',
                'impact' => 'Jika nonaktif, field diskon POS dikunci dan request diskon manual ditolak backend.',
            ],
            'health_worker_default_discount_percent' => [
                'description' => 'Nilai default diskon untuk tipe pelanggan tenaga kesehatan.',
                'example' => 'Isi 5 untuk diskon 5 persen.',
                'impact' => 'Jangan duplikasi dengan policy diskon manual; nilai ini dipakai oleh aturan customer type.',
            ],
            'selling_price_policy' => [
                'description' => 'Menentukan mode penentuan harga jual setelah pembelian atau perubahan harga modal.',
                'example' => 'manual, recommendation, atau automatic.',
                'impact' => 'Berpengaruh ke pricing engine, price history, dan rekomendasi margin.',
            ],
            'default_purchase_tax_policy' => [
                'description' => 'Menentukan cara Tax Engine menghitung PPN pembelian ketika supplier tidak punya override default tax mode.',
                'example' => 'include untuk harga beli sudah termasuk pajak, exclude untuk pajak ditambahkan, none tanpa pajak.',
                'impact' => 'Berpengaruh pada DPP, PPN masukan, grand total pembelian, harga modal, dan histori harga.',
            ],
            'default_purchase_tax_percent' => [
                'description' => 'Tarif PPN pembelian legacy yang dipertahankan untuk kompatibilitas data lama.',
                'example' => 'Isi 11 untuk PPN masukan 11 persen.',
                'impact' => 'Tidak menjadi sumber tarif aktif. Tax Engine memakai Default Tax Rate sebagai rate kanonis.',
            ],
            'default_sales_tax_policy' => [
                'description' => 'Menentukan cara Tax Engine menghitung PPN penjualan untuk produk taxable di POS.',
                'example' => 'include untuk harga jual sudah termasuk pajak, exclude untuk pajak ditambahkan, none tanpa pajak.',
                'impact' => 'Berpengaruh pada total POS, invoice, receipt, dan laporan PPN keluaran.',
            ],
            'default_sales_tax_percent' => [
                'description' => 'Tarif PPN penjualan legacy yang dipertahankan untuk kompatibilitas data lama.',
                'example' => 'Isi 11 untuk PPN keluaran 11 persen.',
                'impact' => 'Tidak menjadi sumber tarif aktif. Tax Engine memakai Default Tax Rate sebagai rate kanonis.',
            ],
            'tax_rounding_method' => [
                'description' => 'Menentukan metode pembulatan nominal pajak per item transaksi.',
                'example' => 'round matematis, floor turun, ceil naik.',
                'impact' => 'Berpengaruh pada DPP, PPN masukan, PPN keluaran, dan total transaksi.',
            ],
            'tax_decimal_precision' => [
                'description' => 'Menentukan jumlah digit desimal yang dipakai Tax Engine saat menghitung snapshot pajak transaksi baru.',
                'example' => 'Gunakan 2 untuk standar uang, 4 jika membutuhkan presisi audit lebih tinggi.',
                'impact' => 'Perubahan hanya berlaku untuk transaksi baru dan tidak mengubah snapshot pajak transaksi lama.',
            ],
            'default_supplier_is_pkp' => [
                'description' => 'Menentukan nilai awal checkbox PKP saat membuat supplier baru.',
                'example' => 'Aktifkan bila mayoritas supplier perusahaan adalah PKP.',
                'impact' => 'Membantu input supplier baru; supplier tetap bisa diubah manual jika punya status pajak khusus.',
            ],
            'price_rounding_policy' => [
                'description' => 'Menentukan kelipatan pembulatan harga jual.',
                'example' => 'nearest_100 membulatkan ke kelipatan 100.',
                'impact' => 'Berpengaruh pada harga rekomendasi dan harga otomatis.',
            ],
            'price_rounding_method' => [
                'description' => 'Menentukan arah pembulatan harga jual.',
                'example' => 'up naik, down turun, math mengikuti pembulatan matematis.',
                'impact' => 'Berpengaruh pada hasil akhir pricing engine.',
            ],
            'expired_warning_days' => [
                'description' => 'Menentukan jumlah hari sebelum tanggal ED yang diklasifikasikan sebagai Near Expired.',
                'example' => 'Gunakan 90, 60, atau 30 hari sesuai SOP rotasi stok.',
                'impact' => 'Berpengaruh pada Monitoring ED, label status batch, dan laporan stok dekat expired tanpa mengubah stok atau transaksi.',
            ],
            'customer_return_same_day_only' => [
                'description' => 'Membatasi Customer Return hanya pada tanggal yang sama dengan invoice penjualan.',
                'example' => 'Aktifkan untuk SOP same-day. Nonaktifkan bila memakai window beberapa hari.',
                'impact' => 'Berpengaruh langsung pada validasi Customer Return dan tidak mengubah Supplier Return.',
            ],
            'customer_return_window_days' => [
                'description' => 'Jumlah hari maksimal Customer Return sejak tanggal penjualan ketika Same Day Only dinonaktifkan.',
                'example' => 'Isi 3 atau 7 bila owner memperpanjang window Customer Return.',
                'impact' => 'Dipakai Policy Engine sebagai batas eligibility Customer Return.',
            ],
        ];
    }

    /**
     * @param  list<string>  $options
     */
    private function defaultExample(string $type, array $options = []): string
    {
        if ($type === 'boolean') {
            return 'Aktifkan bila SOP operasional membutuhkan aturan ini.';
        }

        if ($type === 'select' && $options !== []) {
            return 'Pilihan: '.implode(', ', $options).'.';
        }

        if ($type === 'number') {
            return 'Gunakan angka murni tanpa format ribuan.';
        }

        if ($type === 'image') {
            return 'Unggah file gambar sesuai kebutuhan branding atau cetak.';
        }

        return 'Isi sesuai standar operasional cabang/perusahaan.';
    }

    /**
     * @return array<string, string>
     */
    public function groupLabels(): array
    {
        return [
            'company' => 'Profil Perusahaan',
            'regional' => 'Regional',
            'document' => 'Dokumen',
            'tax' => 'Pajak',
            'cash' => 'Kas',
            'inventory' => 'Persediaan',
            'product_policy' => 'Policy Produk',
            'clinic' => 'Klinik',
            'purchase_policy' => 'Policy Pembelian',
            'pricing_policy' => 'Policy Harga',
            'sales_policy' => 'Policy Penjualan',
            'customer_return_policy' => 'Policy Customer Return',
            'dashboard_policy' => 'Policy Dashboard',
            'notification_policy' => 'Policy Notifikasi',
            'print' => 'Cetak',
            'upload' => 'Upload',
            'backup' => 'Backup',
        ];
    }

    public function seedDefaults(): void
    {
        $definitions = $this->definitions();
        $existingKeys = SystemSetting::query()
            ->whereIn('key', array_keys($definitions))
            ->pluck('key')
            ->flip();

        foreach ($definitions as $key => $definition) {
            if ($existingKeys->has($key)) {
                continue;
            }

            SystemSetting::query()->firstOrCreate([
                'key' => $key,
            ], [
                'group' => $definition['group'],
                'label' => $definition['label'],
                'type' => $definition['type'],
                'value' => $this->stringValue($definition['default'] ?? null),
                'options' => $definition['options'] ?? null,
                'sort_order' => $definition['sort'],
            ]);
        }
    }

    /**
     * @return Collection<string, Collection<int, SystemSetting>>
     */
    public function groupedSettings(): Collection
    {
        $this->seedDefaults();

        return SystemSetting::query()
            ->orderBy('sort_order')
            ->get()
            ->groupBy('group');
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $this->seedDefaults();

        return SystemSetting::query()
            ->pluck('value', 'key')
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(array $data, User $actor): void
    {
        if (! $actor->hasPermission('settings.edit')) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengubah pengaturan sistem.');
        }

        $this->seedDefaults();

        foreach ($this->definitions() as $key => $definition) {
            $setting = SystemSetting::query()->where('key', $key)->firstOrFail();

            if ($setting->type === 'image') {
                $this->updateFileSetting($setting, $data[$key] ?? null);

                continue;
            }

            if (! array_key_exists($key, $data)) {
                continue;
            }

            $before = $setting->value;

            $setting->forceFill([
                'value' => $this->stringValue($data[$key]),
            ])->save();

            if ($key === 'expired_warning_days' && $before !== $setting->value) {
                $this->auditTrailService->record(
                    'system.expired_warning_days.updated',
                    'updated',
                    $actor->id,
                    'system-settings',
                    $setting,
                    ['expired_warning_days' => $before],
                    ['expired_warning_days' => $setting->value],
                    'Konfigurasi Hari menuju Near Expired diperbarui.'
                );
            }
        }
    }

    private function updateFileSetting(SystemSetting $setting, mixed $value): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        $extension = strtolower($value->getClientOriginalExtension());
        $mimeType = strtolower((string) $value->getMimeType());
        $isFavicon = $setting->key === 'favicon';
        $allowedExtensions = $isFavicon ? ['ico', 'png'] : ['jpg', 'jpeg', 'png', 'webp'];
        $allowedMimeTypes = $isFavicon
            ? ['application/octet-stream', 'image/png', 'image/vnd.microsoft.icon', 'image/x-icon']
            : ['image/jpeg', 'image/png', 'image/webp'];
        $maxSize = $isFavicon ? 512 * 1024 : 2 * 1024 * 1024;

        if (! in_array($extension, $allowedExtensions, true)
            || ! in_array($mimeType, $allowedMimeTypes, true)
            || $value->getSize() > $maxSize) {
            throw ValidationException::withMessages([
                $setting->key => 'File pengaturan tidak memiliki format atau ukuran yang diizinkan.',
            ]);
        }

        $pendingFiles = [];
        $deletions = [];
        try {
            $pending = $this->attachmentLifecycleService->stage($value, 'settings', 'public', $setting->key);
            $pendingFiles[] = $pending;
            DB::transaction(function () use ($setting, &$pendingFiles, &$deletions): void {
                $oldPath = $setting->value;
                $setting->forceFill(['value' => $pendingFiles[0]['temporary_path']])->save();
                $pendingFiles[0] = $this->attachmentLifecycleService->bind($pendingFiles[0], $setting, 'value');
                if (is_string($oldPath) && $oldPath !== '') {
                    $deletions[] = $this->attachmentLifecycleService->prepareDeletion(
                        $setting,
                        'value',
                        'public',
                        $oldPath,
                        false,
                        $setting->key
                    );
                }
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            $this->attachmentLifecycleService->cancelDeletions($deletions);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);
        $this->attachmentLifecycleService->commitDeletions($deletions);
    }

    private function stringValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return (string) $value;
    }
}
