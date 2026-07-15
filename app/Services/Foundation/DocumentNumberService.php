<?php

namespace App\Services\Foundation;

use App\Models\DocumentNumberSequence;
use App\Models\DocumentNumberSetting;
use App\Support\TransactionRetry;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DocumentNumberService
{
    public function __construct(private readonly TransactionRetry $transactionRetry) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public function defaults(): array
    {
        return [
            'sale' => ['label' => 'Penjualan', 'prefix' => 'INV', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'purchase' => ['label' => 'Pembelian', 'prefix' => 'PO', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'purchase-request' => ['label' => 'Permintaan Pembelian', 'prefix' => 'PR', 'include_date' => true, 'reset_period' => 'monthly', 'date_format' => 'Y/m', 'separator' => '/', 'number_length' => 6],
            'invoice' => ['label' => 'Invoice', 'prefix' => 'INV', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'purchase-receipt' => ['label' => 'Penerimaan Barang', 'prefix' => 'GRN', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'sale-return' => ['label' => 'Retur Penjualan', 'prefix' => 'RTS', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'purchase-return' => ['label' => 'Retur Pembelian', 'prefix' => 'RTP', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'customer-return-note' => ['label' => 'Customer Return Note', 'prefix' => 'CRN', 'include_date' => true, 'reset_period' => 'monthly', 'date_format' => 'Y/m', 'separator' => '/', 'number_length' => 6],
            'exchange-settlement-note' => ['label' => 'Exchange Settlement Note', 'prefix' => 'ESN', 'include_date' => true, 'reset_period' => 'monthly', 'date_format' => 'Y/m', 'separator' => '/', 'number_length' => 6],
            'warehouse-transfer' => ['label' => 'Mutasi Gudang', 'prefix' => 'TRF', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'stock-opname' => ['label' => 'Stock Opname', 'prefix' => 'OPN', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'opening-stock' => ['label' => 'Opening Stock', 'prefix' => 'OPS', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'cash-in' => ['label' => 'Kas Masuk', 'prefix' => 'KIN', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'cash-out' => ['label' => 'Kas Keluar', 'prefix' => 'KOT', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'medical-examination' => ['label' => 'Pemeriksaan', 'prefix' => 'EX', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 6],
            'medical-record' => ['label' => 'Rekam Medis', 'prefix' => 'RM', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 6],
            'patient' => ['label' => 'Pasien', 'prefix' => 'RM', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 6],
            'patient-visit' => ['label' => 'Kunjungan Pasien', 'prefix' => 'VIS', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 6],
            'prescription' => ['label' => 'Resep', 'prefix' => 'RSP', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'patient-receivable' => ['label' => 'Piutang Pasien', 'prefix' => 'ARP', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'supplier-debt' => ['label' => 'Hutang Supplier', 'prefix' => 'APS', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'financial-record' => ['label' => 'Pencatatan Keuangan', 'prefix' => 'FIN', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],
            'membership-member' => ['label' => 'Nomor Member', 'prefix' => 'MEM', 'include_date' => true, 'reset_period' => 'daily', 'number_length' => 6],

            'code.product' => ['label' => 'Kode Produk', 'prefix' => 'PRD', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 6],
            'barcode.product' => ['label' => 'Barcode Internal Produk', 'prefix' => 'BC', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 10, 'separator' => ''],
            'code.category' => ['label' => 'Kode Kategori', 'prefix' => 'CAT', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 4],
            'code.group' => ['label' => 'Kode Golongan', 'prefix' => 'GRP', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 4],
            'code.dosage-form' => ['label' => 'Kode Bentuk Sediaan', 'prefix' => 'BNT', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 4],
            'code.unit' => ['label' => 'Kode Satuan', 'prefix' => 'SAT', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 4],
            'code.manufacturer' => ['label' => 'Kode Produsen', 'prefix' => 'MNF', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 4],
            'code.supplier' => ['label' => 'Kode Supplier', 'prefix' => 'SUP', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 4],
            'code.branch' => ['label' => 'Kode Cabang', 'prefix' => 'CBG', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 4],
            'code.warehouse' => ['label' => 'Kode Gudang', 'prefix' => 'GDG', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 4],
            'code.doctor' => ['label' => 'Kode Dokter', 'prefix' => 'DR', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 4],
            'code.pharmacist' => ['label' => 'Kode Apoteker', 'prefix' => 'APT', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 4],
            'code.shift' => ['label' => 'Kode Shift', 'prefix' => 'SHF', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 4],
            'code.promotion' => ['label' => 'Kode Promo', 'prefix' => 'PRM', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 6],
            'code.membership' => ['label' => 'Kode Membership', 'prefix' => 'MBR', 'include_date' => false, 'reset_period' => 'never', 'number_length' => 4],
        ];
    }

    public function generate(string $type, ?CarbonInterface $date = null): string
    {
        $date ??= now();
        $setting = $this->setting($type);
        $periodKey = $this->periodKey($setting, $date);
        $next = $this->nextSequence($setting, $periodKey);

        return $this->format($setting, $next, $date);
    }

    public function preview(string $type, ?CarbonInterface $date = null): string
    {
        $date ??= now();
        $setting = $this->setting($type);
        $periodKey = $this->periodKey($setting, $date);
        $lastNumber = (int) (DocumentNumberSequence::query()
            ->where('type', $setting->type)
            ->where('period_key', $periodKey)
            ->value('last_number') ?? max((int) $setting->start_number - 1, 0));

        return $this->format($setting, max($lastNumber + 1, (int) $setting->start_number), $date);
    }

    public function resolve(
        string $type,
        mixed $manualValue,
        string $table,
        string $column,
        ?int $ignoreId = null,
        ?CarbonInterface $date = null,
        ?string $field = null
    ): string {
        $manual = $this->normalize($manualValue);
        $field ??= $column;

        if ($manual !== null) {
            $this->ensureUnique($table, $column, $manual, $ignoreId, $field);

            return $manual;
        }

        $setting = $this->setting($type);

        if (! $setting->auto_generate) {
            throw ValidationException::withMessages([
                $field => "Nomor {$setting->label} wajib diisi karena auto generate nonaktif.",
            ]);
        }

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $generated = $this->generate($type, $date);

            if ($this->isUnique($table, $column, $generated, $ignoreId)) {
                return $generated;
            }
        }

        throw ValidationException::withMessages([
            $field => "Gagal membuat nomor unik untuk {$setting->label}.",
        ]);
    }

    public function ensureDefaults(): void
    {
        if (! Schema::hasTable('document_number_settings')) {
            return;
        }

        foreach ($this->defaults() as $type => $definition) {
            $this->setting($type, $definition);
        }
    }

    /**
     * @param  array<string, mixed>|null  $override
     */
    private function setting(string $type, ?array $override = null): DocumentNumberSetting
    {
        $existing = DocumentNumberSetting::query()->where('type', $type)->first();
        if ($existing instanceof DocumentNumberSetting) {
            return $existing;
        }

        $definition = $override ?? $this->defaults()[$type] ?? $this->fallbackDefinition($type);
        $now = now();

        DB::table('document_number_settings')->upsert([[
            'type' => $type,
            'label' => $definition['label'] ?? Str::headline($type),
            'prefix' => $definition['prefix'] ?? Str::upper(Str::substr(Str::slug($type, ''), 0, 5)),
            'suffix' => $definition['suffix'] ?? null,
            'separator' => $definition['separator'] ?? '-',
            'number_length' => $definition['number_length'] ?? 6,
            'start_number' => $definition['start_number'] ?? 1,
            'reset_period' => $definition['reset_period'] ?? 'daily',
            'include_date' => $definition['include_date'] ?? true,
            'date_format' => $definition['date_format'] ?? 'Ymd',
            'auto_generate' => $definition['auto_generate'] ?? true,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['type'], ['type']);

        return DocumentNumberSetting::query()
            ->where('type', $type)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function fallbackDefinition(string $type): array
    {
        return [
            'label' => Str::headline($type),
            'prefix' => Str::upper(Str::substr(Str::slug($type, ''), 0, 5)),
        ];
    }

    private function nextSequence(DocumentNumberSetting $setting, string $periodKey): int
    {
        return $this->transactionRetry->run(function () use ($setting, $periodKey): int {
            $now = now();
            DB::table('document_number_sequences')->upsert([[
                'type' => $setting->type,
                'period_key' => $periodKey,
                'last_number' => max($setting->start_number - 1, 0),
                'created_at' => $now,
                'updated_at' => $now,
            ]], ['type', 'period_key'], ['type']);

            $sequence = DocumentNumberSequence::query()
                ->where('type', $setting->type)
                ->where('period_key', $periodKey)
                ->lockForUpdate()
                ->firstOrFail();

            $next = max((int) $sequence->last_number + 1, (int) $setting->start_number);
            $sequence->forceFill(['last_number' => $next])->save();

            return $next;
        }, 'number');
    }

    private function periodKey(DocumentNumberSetting $setting, CarbonInterface $date): string
    {
        return match ($setting->reset_period) {
            'daily' => $date->format('Ymd'),
            'monthly' => $date->format('Ym'),
            'yearly' => $date->format('Y'),
            default => 'default',
        };
    }

    private function format(DocumentNumberSetting $setting, int $number, CarbonInterface $date): string
    {
        $parts = array_filter([
            $setting->prefix,
            $setting->include_date ? $date->format($setting->date_format ?: 'Ymd') : null,
            str_pad((string) $number, max((int) $setting->number_length, 1), '0', STR_PAD_LEFT),
            $setting->suffix,
        ], fn (?string $part): bool => $part !== null && $part !== '');

        return implode($setting->separator ?? '-', $parts);
    }

    private function normalize(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Str::of((string) $value)
            ->trim()
            ->upper()
            ->replaceMatches('/\s+/', '-')
            ->toString();
    }

    private function ensureUnique(string $table, string $column, string $value, ?int $ignoreId, string $field): void
    {
        if (! $this->isUnique($table, $column, $value, $ignoreId)) {
            throw ValidationException::withMessages([
                $field => 'Nomor atau kode sudah digunakan.',
            ]);
        }
    }

    private function isUnique(string $table, string $column, string $value, ?int $ignoreId): bool
    {
        $query = DB::table($table)->where($column, $value);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        return ! $query->exists();
    }
}
