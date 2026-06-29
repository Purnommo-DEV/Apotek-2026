<?php

namespace App\Services\System;

use App\Models\SystemSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class SystemSettingService
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        return [
            'company_name' => ['group' => 'company', 'label' => 'Nama Perusahaan', 'type' => 'text', 'default' => 'PT Apotek Klinik Nusantara', 'sort' => 10],
            'pharmacy_clinic_name' => ['group' => 'company', 'label' => 'Nama Apotek / Klinik', 'type' => 'text', 'default' => 'Apotek Klinik', 'sort' => 20],
            'logo' => ['group' => 'company', 'label' => 'Logo', 'type' => 'image', 'default' => null, 'sort' => 30],
            'favicon' => ['group' => 'company', 'label' => 'Favicon', 'type' => 'image', 'default' => null, 'sort' => 40],
            'company_address' => ['group' => 'company', 'label' => 'Alamat', 'type' => 'textarea', 'default' => null, 'sort' => 50],
            'company_city' => ['group' => 'company', 'label' => 'Kota', 'type' => 'text', 'default' => null, 'sort' => 60],
            'company_province' => ['group' => 'company', 'label' => 'Provinsi', 'type' => 'text', 'default' => null, 'sort' => 70],
            'company_postal_code' => ['group' => 'company', 'label' => 'Kode Pos', 'type' => 'text', 'default' => null, 'sort' => 80],
            'company_phone' => ['group' => 'company', 'label' => 'Telepon', 'type' => 'text', 'default' => null, 'sort' => 90],
            'company_email' => ['group' => 'company', 'label' => 'Email', 'type' => 'text', 'default' => null, 'sort' => 100],
            'company_website' => ['group' => 'company', 'label' => 'Website', 'type' => 'text', 'default' => null, 'sort' => 110],
            'company_tax_number' => ['group' => 'company', 'label' => 'NPWP', 'type' => 'text', 'default' => null, 'sort' => 120],

            'timezone' => ['group' => 'regional', 'label' => 'Zona Waktu', 'type' => 'select', 'default' => 'Asia/Jakarta', 'options' => ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura', 'Asia/Bangkok'], 'sort' => 10],
            'date_format' => ['group' => 'regional', 'label' => 'Format Tanggal', 'type' => 'select', 'default' => 'd/m/Y', 'options' => ['d/m/Y', 'Y-m-d', 'd-m-Y'], 'sort' => 20],
            'time_format' => ['group' => 'regional', 'label' => 'Format Jam', 'type' => 'select', 'default' => 'H:i', 'options' => ['H:i', 'H:i:s', 'h:i A'], 'sort' => 30],
            'currency' => ['group' => 'regional', 'label' => 'Mata Uang', 'type' => 'text', 'default' => 'IDR', 'sort' => 40],

            'sales_invoice_prefix' => ['group' => 'document', 'label' => 'Prefix Invoice Penjualan', 'type' => 'text', 'default' => 'INVJ', 'sort' => 10],
            'purchase_invoice_prefix' => ['group' => 'document', 'label' => 'Prefix Invoice Pembelian', 'type' => 'text', 'default' => 'INVB', 'sort' => 20],
            'prescription_prefix' => ['group' => 'document', 'label' => 'Prefix Resep', 'type' => 'text', 'default' => 'RSP', 'sort' => 30],
            'patient_prefix' => ['group' => 'document', 'label' => 'Prefix Pasien', 'type' => 'text', 'default' => 'PSN', 'sort' => 40],
            'doctor_prefix' => ['group' => 'document', 'label' => 'Prefix Dokter', 'type' => 'text', 'default' => 'DR', 'sort' => 50],
            'pharmacist_prefix' => ['group' => 'document', 'label' => 'Prefix Apoteker', 'type' => 'text', 'default' => 'APT', 'sort' => 60],
            'supplier_prefix' => ['group' => 'document', 'label' => 'Prefix Supplier', 'type' => 'text', 'default' => 'SUP', 'sort' => 70],
            'auto_number' => ['group' => 'document', 'label' => 'Auto Number', 'type' => 'boolean', 'default' => true, 'sort' => 80],

            'default_ppn' => ['group' => 'tax', 'label' => 'PPN Default (%)', 'type' => 'number', 'default' => '11', 'sort' => 10],
            'tax_calculation' => ['group' => 'tax', 'label' => 'Metode Pajak', 'type' => 'select', 'default' => 'exclude', 'options' => ['include', 'exclude'], 'sort' => 20],

            'default_cash_name' => ['group' => 'cash', 'label' => 'Kas Default', 'type' => 'text', 'default' => 'Kas Utama', 'sort' => 10],
            'transaction_rounding' => ['group' => 'cash', 'label' => 'Pembulatan Transaksi', 'type' => 'select', 'default' => 'nearest_100', 'options' => ['none', 'nearest_100', 'nearest_500', 'nearest_1000'], 'sort' => 20],

            'default_minimum_stock' => ['group' => 'inventory', 'label' => 'Minimum Stock Default', 'type' => 'number', 'default' => '10', 'sort' => 10],
            'default_fefo' => ['group' => 'inventory', 'label' => 'FEFO Default', 'type' => 'boolean', 'default' => true, 'sort' => 20],
            'allow_minus_stock' => ['group' => 'inventory', 'label' => 'Izinkan Minus Stock', 'type' => 'boolean', 'default' => false, 'sort' => 30],
            'block_expired_medicine' => ['group' => 'inventory', 'label' => 'Blokir Obat Expired', 'type' => 'boolean', 'default' => true, 'sort' => 40],

            'medical_record_prefix' => ['group' => 'clinic', 'label' => 'Prefix Nomor Rekam Medis', 'type' => 'text', 'default' => 'RM', 'sort' => 10],
            'default_exam_duration' => ['group' => 'clinic', 'label' => 'Durasi Pemeriksaan Default (menit)', 'type' => 'number', 'default' => '15', 'sort' => 20],

            'receipt_logo' => ['group' => 'print', 'label' => 'Logo Struk', 'type' => 'image', 'default' => null, 'sort' => 10],
            'receipt_footer' => ['group' => 'print', 'label' => 'Footer Struk', 'type' => 'textarea', 'default' => 'Terima kasih atas kunjungan Anda.', 'sort' => 20],
            'thermal_paper_size' => ['group' => 'print', 'label' => 'Ukuran Kertas Thermal', 'type' => 'select', 'default' => '80mm', 'options' => ['58mm', '80mm', 'A4'], 'sort' => 30],

            'max_upload_size' => ['group' => 'upload', 'label' => 'Maksimum Ukuran File (KB)', 'type' => 'number', 'default' => '2048', 'sort' => 10],
            'image_formats' => ['group' => 'upload', 'label' => 'Format Gambar', 'type' => 'text', 'default' => 'jpg,jpeg,png,webp', 'sort' => 20],
            'document_formats' => ['group' => 'upload', 'label' => 'Format Dokumen', 'type' => 'text', 'default' => 'pdf,doc,docx,xls,xlsx', 'sort' => 30],

            'backup_retention_days' => ['group' => 'backup', 'label' => 'Retensi Backup (hari)', 'type' => 'number', 'default' => '30', 'sort' => 10],
        ];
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
            'clinic' => 'Klinik',
            'print' => 'Cetak',
            'upload' => 'Upload',
            'backup' => 'Backup',
        ];
    }

    public function seedDefaults(): void
    {
        foreach ($this->definitions() as $key => $definition) {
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
    public function update(array $data): void
    {
        $this->seedDefaults();

        foreach ($this->definitions() as $key => $definition) {
            $setting = SystemSetting::query()->where('key', $key)->firstOrFail();

            if ($setting->type === 'image') {
                $this->updateFileSetting($setting, $data[$key] ?? null);

                continue;
            }

            $setting->forceFill([
                'value' => $this->stringValue($data[$key] ?? null),
            ])->save();
        }
    }

    private function updateFileSetting(SystemSetting $setting, mixed $value): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        if ($setting->value !== null && Storage::disk('public')->exists($setting->value)) {
            Storage::disk('public')->delete($setting->value);
        }

        $path = $value->store('settings', 'public');

        $setting->forceFill([
            'value' => $path,
        ])->save();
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
