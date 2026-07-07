<?php

namespace App\Services\Master;

use App\Enums\MedicineStatus;
use App\Enums\PatientGender;
use App\Enums\PatientStatus;
use App\Enums\PurchaseStatus;
use App\Enums\SupplierStatus;
use App\Models\DosageForm;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineUnit;
use App\Models\Patient;
use App\Models\ProductPriceHistory;
use App\Models\Supplier;
use App\Services\Foundation\CodeGeneratorService;
use App\Services\Foundation\CostReferenceEngine;
use App\Services\Foundation\DocumentNumberService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class ImportExportService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly DocumentNumberService $documentNumberService,
        private readonly CostReferenceEngine $costReferenceEngine
    ) {
    }

    /**
     * @return array{success: int, failed: int, errors: array<int, string>}
     */
    public function import(string $target, UploadedFile $file): array
    {
        $rows = $this->csvRows($file->getRealPath());
        $success = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            try {
                match ($target) {
                    'patients' => $this->importPatient($row, $index),
                    'medicines' => $this->importMedicine($row, $index),
                    'suppliers' => $this->importSupplier($row, $index),
                };
                $success++;
            } catch (\Throwable $exception) {
                $errors[] = 'Baris '.($index + 2).': '.$exception->getMessage();
            }
        }

        return [
            'success' => $success,
            'failed' => count($errors),
            'errors' => $errors,
        ];
    }

    /**
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>, filename: string}
     */
    public function exportRows(string $target): array
    {
        return match ($target) {
            'patients' => [
                'headers' => ['patient_number', 'name', 'gender', 'birth_date', 'phone', 'email', 'city', 'status'],
                'rows' => Patient::query()->orderBy('id')->get()->map(fn (Patient $patient): array => [
                    $patient->patient_number,
                    $patient->name,
                    $patient->gender->value,
                    $patient->birth_date?->toDateString(),
                    $patient->phone,
                    $patient->email,
                    $patient->city,
                    $patient->status->value,
                ])->all(),
                'filename' => 'patients',
            ],
            'medicines' => [
                'headers' => ['barcode', 'name', 'generic_name', 'cost_reference', 'cost_reference_source', 'last_purchase_price', 'manual_cost_reference', 'selling_price', 'minimum_stock', 'status'],
                'rows' => Medicine::query()->orderBy('id')->get()->map(function (Medicine $medicine): array {
                    $reference = $this->costReferenceEngine->forMedicine($medicine);

                    return [
                        $medicine->barcode,
                        $medicine->name,
                        $medicine->generic_name,
                        $reference['value'] ?? 0,
                        $reference['source'],
                        $this->latestPurchasePrice($medicine),
                        $medicine->manual_cost_reference,
                        $medicine->selling_price,
                        $medicine->minimum_stock,
                        $medicine->status->value,
                    ];
                })->all(),
                'filename' => 'medicines',
            ],
            'suppliers' => [
                'headers' => ['code', 'name', 'pic_name', 'phone', 'email', 'city', 'payment_term_days', 'status'],
                'rows' => Supplier::query()->orderBy('id')->get()->map(fn (Supplier $supplier): array => [
                    $supplier->code,
                    $supplier->name,
                    $supplier->pic_name,
                    $supplier->phone,
                    $supplier->email,
                    $supplier->city,
                    $supplier->payment_term_days,
                    $supplier->status->value,
                ])->all(),
                'filename' => 'suppliers',
            ],
        };
    }

    public function csv(array $headers, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $contents = stream_get_contents($handle);
        fclose($handle);

        return $contents ?: '';
    }

    public function excelHtml(array $headers, array $rows): string
    {
        $html = '<table><thead><tr>';
        foreach ($headers as $header) {
            $html .= '<th>'.e($header).'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $value) {
                $html .= '<td>'.e((string) $value).'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</tbody></table>';
    }

    private function latestPurchasePrice(Medicine $medicine): float
    {
        $history = ProductPriceHistory::query()
            ->where('medicine_id', $medicine->id)
            ->whereNotNull('purchase_order_id')
            ->whereNotNull('purchase_order_item_id')
            ->whereHas('purchaseOrder', fn ($query) => $query->where('status', PurchaseStatus::Received->value))
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->first();

        return round((float) ($history?->new_purchase_price ?? 0), 2);
    }

    public function pdf(array $headers, array $rows): string
    {
        $lines = [implode(' | ', $headers)];
        foreach (array_slice($rows, 0, 40) as $row) {
            $lines[] = implode(' | ', array_map(fn ($value): string => (string) $value, $row));
        }

        $text = '';
        $y = 760;
        foreach ($lines as $line) {
            $text .= '50 '.$y.' Td ('.$this->pdfText(substr($line, 0, 110)).") Tj\n0 -16 Td ";
            $y -= 16;
        }

        $stream = "BT /F1 9 Tf {$text}ET";
        $objects = [
            '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj',
            '2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj',
            '3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >> endobj',
            '4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj',
            '5 0 obj << /Length '.strlen($stream).' >> stream '.$stream.' endstream endobj',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $object) {
            $offsets[] = strlen($pdf);
            $pdf .= $object."\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= str_pad((string) $offset, 10, '0', STR_PAD_LEFT)." 00000 n \n";
        }
        $pdf .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $pdf;
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function csvRows(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException('File tidak bisa dibaca.');
        }

        $headers = fgetcsv($handle);
        if ($headers === false) {
            fclose($handle);
            return [];
        }

        $headers = array_map(fn (string $header): string => Str::of($header)->trim()->snake()->toString(), $headers);
        $rows = [];

        while (($values = fgetcsv($handle)) !== false) {
            if ($values === [null] || $values === false) {
                continue;
            }

            $rows[] = array_combine($headers, array_pad($values, count($headers), '')) ?: [];
        }

        fclose($handle);

        return $rows;
    }

    private function importPatient(array $row, int $index): void
    {
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Nama pasien wajib diisi.');
        }

        $number = trim((string) ($row['patient_number'] ?? '')) ?: $this->documentNumberService->resolve('patient', null, 'patients', 'patient_number');

        Patient::query()->updateOrCreate(['patient_number' => $number], [
            'name' => $name,
            'gender' => trim((string) ($row['gender'] ?? '')) ?: PatientGender::Other->value,
            'birth_date' => $row['birth_date'] ?: null,
            'phone' => $row['phone'] ?? null,
            'email' => $row['email'] ?? null,
            'city' => $row['city'] ?? null,
            'status' => trim((string) ($row['status'] ?? '')) ?: PatientStatus::Active->value,
        ]);
    }

    private function importSupplier(array $row, int $index): void
    {
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Nama supplier wajib diisi.');
        }

        $code = trim((string) ($row['code'] ?? '')) ?: $this->codeGenerator->resolve('supplier', null, 'suppliers', 'code');

        Supplier::query()->updateOrCreate(['code' => $code], [
            'name' => $name,
            'pic_name' => $row['pic_name'] ?? null,
            'phone' => $row['phone'] ?? null,
            'email' => $row['email'] ?? null,
            'city' => $row['city'] ?? null,
            'payment_term_days' => (int) ($row['payment_term_days'] ?? 0),
            'status' => trim((string) ($row['status'] ?? '')) ?: SupplierStatus::Active->value,
        ]);
    }

    private function importMedicine(array $row, int $index): void
    {
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Nama obat wajib diisi.');
        }

        $defaults = $this->medicineDefaults();
        $barcode = trim((string) ($row['barcode'] ?? '')) ?: $this->codeGenerator->barcode('product', null, 'medicines', 'internal_barcode');
        $existingMedicine = Medicine::query()->where('barcode', $barcode)->first();
        $code = trim((string) ($row['code'] ?? '')) ?: ($existingMedicine?->code ?: $this->codeGenerator->resolve('product', null, 'medicines', 'code'));

        Medicine::query()->updateOrCreate(['barcode' => $barcode], [
            'code' => $code,
            'internal_barcode' => $barcode,
            'product_type' => $row['product_type'] ?? 'medicine',
            'name' => $name,
            'generic_name' => $row['generic_name'] ?? null,
            'brand' => $row['brand'] ?? null,
            'manufacturer_barcode' => $row['manufacturer_barcode'] ?? null,
            'medicine_category_id' => $row['medicine_category_id'] ?? $defaults['category_id'],
            'medicine_group_id' => $row['medicine_group_id'] ?? $defaults['group_id'],
            'dosage_form_id' => $row['dosage_form_id'] ?? $defaults['dosage_form_id'],
            'medicine_unit_id' => $row['medicine_unit_id'] ?? $defaults['unit_id'],
            'base_unit_id' => $row['base_unit_id'] ?? ($row['medicine_unit_id'] ?? $defaults['unit_id']),
            'purchase_unit_id' => $row['purchase_unit_id'] ?? ($row['medicine_unit_id'] ?? $defaults['unit_id']),
            'selling_unit_id' => $row['selling_unit_id'] ?? ($row['medicine_unit_id'] ?? $defaults['unit_id']),
            'allow_fraction_sale' => filter_var($row['allow_fraction_sale'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'medicine_manufacturer_id' => $row['medicine_manufacturer_id'] ?? $defaults['manufacturer_id'],
            'purchase_price' => $existingMedicine?->purchase_price ?? 0,
            'manual_cost_reference' => $this->numericValue($row['manual_cost_reference'] ?? null, $existingMedicine?->manual_cost_reference),
            'manual_cost_reference_notes' => $row['manual_cost_reference_notes'] ?? $existingMedicine?->manual_cost_reference_notes,
            'selling_price' => $this->numericValue($row['selling_price'] ?? null, 0),
            'margin_percent' => $this->numericValue($row['margin_percent'] ?? null, 0),
            'tax_percent' => 0,
            'tax_class' => $row['tax_class'] ?? $existingMedicine?->tax_class?->value ?? 'taxable',
            'minimum_stock' => (int) ($row['minimum_stock'] ?? 0),
            'status' => trim((string) ($row['status'] ?? '')) ?: MedicineStatus::Active->value,
        ]);
    }

    /**
     * @return array<string, int|null>
     */
    private function medicineDefaults(): array
    {
        return [
            'category_id' => MedicineCategory::query()->value('id') ?? MedicineCategory::query()->create(['code' => 'IMP', 'name' => 'Import', 'status' => MedicineStatus::Active])->id,
            'group_id' => MedicineGroup::query()->value('id') ?? MedicineGroup::query()->create(['code' => 'IMP', 'name' => 'Import', 'requires_prescription' => false, 'status' => MedicineStatus::Active])->id,
            'dosage_form_id' => DosageForm::query()->value('id') ?? DosageForm::query()->create(['code' => 'IMP', 'name' => 'Import', 'status' => MedicineStatus::Active])->id,
            'unit_id' => MedicineUnit::query()->value('id') ?? MedicineUnit::query()->create(['code' => 'PCS', 'name' => 'Pieces', 'symbol' => 'pcs', 'status' => MedicineStatus::Active])->id,
            'manufacturer_id' => MedicineManufacturer::query()->value('id'),
        ];
    }

    private function numericValue(mixed $value, mixed $fallback = null): ?float
    {
        if ($value === null || $value === '') {
            return $fallback === null ? null : (float) $fallback;
        }

        $text = trim((string) $value);

        if (str_contains($text, ',')) {
            $text = str_replace('.', '', $text);
            $text = str_replace(',', '.', $text);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $text) === 1) {
            $text = str_replace('.', '', $text);
        }

        $text = preg_replace('/[^0-9.-]/', '', $text) ?? '';

        return $text === '' ? ($fallback === null ? null : (float) $fallback) : (float) $text;
    }

    private function pdfText(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}
