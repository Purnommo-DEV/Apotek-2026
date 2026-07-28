<?php

namespace App\Services\DocumentPlatform\Core;

use App\Services\DocumentPlatform\Contracts\DocumentProjection;
use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use App\Services\Regulatory\Contracts\CanonicalRegulatorySnapshot;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use App\Services\Regulatory\Support\RegulatorySandboxMarker;

final class CanonicalDocumentProjectionBuilder
{
    /**
     * Build one presentation-neutral projection from the immutable snapshot.
     *
     * No Eloquent model, database query, current master, or business rule is
     * consulted here. All three renderers consume this same projection.
     *
     * @param  array<string, mixed>  $options
     */
    public function build(
        CanonicalRegulatorySnapshot $snapshot,
        string $documentUid,
        ?string $documentNumber = null,
        array $options = []
    ): DocumentProjection {
        if (! $snapshot->verifyIntegrity()) {
            throw new DocumentPlatformException(
                'DOC.SNAPSHOT.INTEGRITY_FAILED',
                'Canonical snapshot integrity verification failed.'
            );
        }

        $document = collect($snapshot->documents)
            ->first(fn (mixed $candidate): bool => is_array($candidate)
                && (string) ($candidate['document_uid'] ?? '') === $documentUid);

        if (! is_array($document)) {
            throw new DocumentPlatformException(
                'DOC.SNAPSHOT.DOCUMENT_NOT_FOUND',
                'Document instance is not present in the canonical snapshot.',
                ['document_uid' => $documentUid]
            );
        }

        $storedDocumentHash = (string) ($document['content_hash'] ?? '');
        $documentWithoutHash = $document;
        unset($documentWithoutHash['content_hash']);
        $computedDocumentHash = RegulatoryPayloadHasher::hash($documentWithoutHash);
        if ($storedDocumentHash === '' || ! hash_equals($storedDocumentHash, $computedDocumentHash)) {
            throw new DocumentPlatformException(
                'DOC.SNAPSHOT.DOCUMENT_HASH_FAILED',
                'Canonical document content hash verification failed.',
                ['document_uid' => $documentUid]
            );
        }

        $documentTypeCode = (string) ($document['document_type_code'] ?? 'DOCUMENT');
        $labels = $this->labels($snapshot->locale);
        $sandboxMarker = RegulatorySandboxMarker::fromEvidence($snapshot->evidence);
        if ($sandboxMarker !== null) {
            RegulatorySandboxMarker::assertExact($sandboxMarker, 'canonical_snapshot.evidence');
        }
        $number = filled($documentNumber)
            ? (string) $documentNumber
            : $labels['unnumbered'];
        $documentTypeName = $this->documentTypeName($documentTypeCode, $snapshot->locale, $options);
        $items = is_array($document['items'] ?? null) ? array_values($document['items']) : [];
        $headers = [
            $labels['row_number'],
            $labels['product_code'],
            $labels['product_name'],
            $labels['dosage_form'],
            $labels['strength'],
            $labels['regulatory_identity'],
            $labels['quantity'],
            $labels['unit'],
            $labels['package_content'],
        ];
        $rows = [];

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $rows[] = [
                $index + 1,
                (string) ($item['product']['code'] ?? '-'),
                (string) ($item['product']['name'] ?? '-'),
                (string) ($item['dosage_form'] ?? '-'),
                (string) ($item['strength'] ?? '-'),
                (string) ($item['regulatory_identity'] ?? $item['regulatory_category_code'] ?? '-'),
                (string) ($item['quantity'] ?? '0'),
                (string) ($item['unit'] ?? '-'),
                (string) ($item['package_content'] ?? '-'),
            ];
        }

        $facility = is_array($document['facility'] ?? null) && $document['facility'] !== []
            ? $document['facility']
            : $snapshot->facility;
        $supplier = is_array($document['supplier'] ?? null) && $document['supplier'] !== []
            ? $document['supplier']
            : (is_array($snapshot->parties['supplier'] ?? null) ? $snapshot->parties['supplier'] : []);
        $authority = is_array($document['authority'] ?? null) && $document['authority'] !== []
            ? $document['authority']
            : $snapshot->authority;
        $source = $snapshot->sourceLineage;
        $package = $snapshot->package;
        $totalQuantity = $this->sumQuantities($items);
        $summary = [
            ['label' => $labels['line_count'], 'value' => count($rows)],
            [
                'label' => $labels['total_quantity'],
                'value' => $this->formatDecimal($totalQuantity, $snapshot->locale),
            ],
            [
                'label' => $labels['quantity_in_words'],
                'value' => $this->quantityInWords($totalQuantity, $snapshot->locale),
            ],
            ['label' => $labels['po_reference'], 'value' => (string) ($source['source_number'] ?? '-')],
        ];
        $footer = [
            ['label' => $labels['snapshot_hash'], 'value' => $snapshot->snapshotHash],
            ['label' => $labels['content_hash'], 'value' => $storedDocumentHash],
            ['label' => $labels['package'], 'value' => (string) ($package['package_uid'] ?? '-')],
        ];
        if ($sandboxMarker !== null) {
            $summary[] = [
                'label' => $labels['sandbox_dataset'],
                'value' => (string) $sandboxMarker['dataset'],
            ];
            $footer = [
                ['label' => $labels['sandbox_warning'], 'value' => $labels['sandbox_warning_value']],
                ['label' => $labels['sandbox_environment'], 'value' => (string) $sandboxMarker['environment']],
                ['label' => $labels['sandbox_status'], 'value' => (string) $sandboxMarker['status']],
                ['label' => $labels['sandbox_verified'], 'value' => (string) $sandboxMarker['verified']],
                ...$footer,
            ];
        }
        $snapshotMeta = [
            'captured_at' => $snapshot->capturedAt->toIso8601String(),
            'effective_at' => $snapshot->effectiveAt->toIso8601String(),
            'source_type' => $source['source_type'] ?? null,
            'source_id' => $source['source_id'] ?? null,
            'source_number' => $source['source_number'] ?? null,
            'source_snapshot_hash' => $source['source_hash'] ?? null,
            'resolution_id' => $snapshot->resolutionLineage['resolution_id'] ?? null,
            'resolution_hash' => $snapshot->resolutionLineage['resolution_hash'] ?? null,
            'package_uid' => $package['package_uid'] ?? null,
            'sandbox' => $sandboxMarker,
        ];

        $renderDocument = $document;
        $renderDocument['document_number'] = $number;
        $renderDocument['sandbox'] = $sandboxMarker;
        $title = (string) ($options['title'] ?? $documentTypeName);
        if ($sandboxMarker !== null) {
            $title = '[SANDBOX - DUMMY] '.$title;
        }

        return new DocumentProjection(
            snapshotHash: $snapshot->snapshotHash,
            documentUid: $documentUid,
            documentTypeCode: $documentTypeCode,
            documentTypeName: $documentTypeName,
            documentNumber: $number,
            title: $title,
            locale: $snapshot->locale,
            snapshotMeta: $snapshotMeta,
            document: $renderDocument,
            facility: $facility,
            supplier: $supplier,
            authority: $authority,
            labels: $labels,
            headers: $headers,
            rows: $rows,
            summary: $summary,
            footer: $footer
        );
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function documentTypeName(string $code, string $locale, array $options): string
    {
        if (filled($options['document_type_name'] ?? null)) {
            return (string) $options['document_type_name'];
        }

        $english = $this->isEnglish($locale);

        return match ($code) {
            'REGULAR_DRUG_ORDER' => $english ? 'Regular Medicine Order Letter' : 'Surat Pesanan Obat Reguler',
            'OOT_ORDER' => $english ? 'Certain Medicines Order Letter' : 'Surat Pesanan OOT',
            'PRECURSOR_ORDER' => $english ? 'Pharmaceutical Precursor Order Letter' : 'Surat Pesanan Prekursor',
            'PSYCHOTROPIC_ORDER' => $english ? 'Psychotropic Order Letter' : 'Surat Pesanan Psikotropika',
            'NARCOTIC_ORDER' => $english ? 'Narcotic Order Letter' : 'Surat Pesanan Narkotika',
            'MEDICAL_DEVICE_ORDER' => $english ? 'Medical Device Order Letter' : 'Surat Pesanan Alat Kesehatan',
            'BMHP_ORDER' => $english ? 'Medical Consumables Order Letter' : 'Surat Pesanan BMHP',
            'STANDARD_PURCHASE_ORDER' => $english ? 'Standard Purchase Order' : 'Purchase Order Standar',
            default => $code,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function sumQuantities(array $items): string
    {
        $total = '0';
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $total = $this->addDecimal($total, (string) ($item['quantity'] ?? '0'));
        }

        return $total;
    }

    private function addDecimal(string $left, string $right): string
    {
        if (function_exists('bcadd')) {
            return bcadd($left, $right, 6);
        }

        $scale = max(
            $this->decimalPlaces($left),
            $this->decimalPlaces($right)
        );
        $factor = 10 ** $scale;
        $sum = (int) round(((float) $left * $factor) + ((float) $right * $factor));
        $value = number_format($sum / $factor, $scale, '.', '');

        return rtrim(rtrim($value, '0'), '.') ?: '0';
    }

    private function decimalPlaces(string $value): int
    {
        $position = strpos($value, '.');

        return $position === false ? 0 : strlen($value) - $position - 1;
    }

    /** @return array<string, string> */
    private function labels(string $locale): array
    {
        if ($this->isEnglish($locale)) {
            return [
                'unnumbered' => 'UNNUMBERED',
                'row_number' => 'No.',
                'product_code' => 'Product Code',
                'product_name' => 'Product Name',
                'dosage_form' => 'Dosage Form',
                'strength' => 'Strength',
                'regulatory_identity' => 'Regulatory Identity',
                'quantity' => 'Quantity',
                'unit' => 'Unit',
                'package_content' => 'Package Content',
                'line_count' => 'Line Count',
                'total_quantity' => 'Total Quantity',
                'quantity_in_words' => 'Quantity in Words',
                'po_reference' => 'PO Reference',
                'snapshot_hash' => 'Snapshot Hash',
                'content_hash' => 'Content Hash',
                'package' => 'Package',
                'number' => 'Number',
                'generated_at' => 'Generated At',
                'facility' => 'Facility',
                'supplier' => 'Supplier',
                'authority' => 'Responsible Pharmacist',
                'template' => 'Template',
                'format' => 'Format',
                'no_items' => 'No items in the snapshot.',
                'page' => 'Page',
                'of' => 'of',
                'authorized_by' => 'Authorized By',
                'license_number' => 'License Number',
                'sandbox_dataset' => 'Sandbox Dataset',
                'sandbox_warning' => 'Usage Warning',
                'sandbox_warning_value' => 'DUMMY - NON-PRODUCTION - NOT LEGALLY VALID',
                'sandbox_environment' => 'Environment',
                'sandbox_status' => 'Data Status',
                'sandbox_verified' => 'Verification',
            ];
        }

        return [
            'unnumbered' => 'BELUM BERNOMOR',
            'row_number' => 'No',
            'product_code' => 'Kode Produk',
            'product_name' => 'Nama Produk',
            'dosage_form' => 'Bentuk',
            'strength' => 'Kekuatan',
            'regulatory_identity' => 'Identitas Regulasi',
            'quantity' => 'Jumlah',
            'unit' => 'Satuan',
            'package_content' => 'Isi Kemasan',
            'line_count' => 'Jumlah Baris',
            'total_quantity' => 'Total Kuantitas',
            'quantity_in_words' => 'Kuantitas Terbilang',
            'po_reference' => 'Referensi PO',
            'snapshot_hash' => 'Snapshot Hash',
            'content_hash' => 'Content Hash',
            'package' => 'Paket',
            'number' => 'Nomor',
            'generated_at' => 'Dibuat',
            'facility' => 'Sarana',
            'supplier' => 'Pemasok',
            'authority' => 'APJ',
            'template' => 'Template',
            'format' => 'Format',
            'no_items' => 'Tidak ada item pada snapshot.',
            'page' => 'Halaman',
            'of' => 'dari',
            'authorized_by' => 'Disahkan Oleh',
            'license_number' => 'Nomor Izin',
            'sandbox_dataset' => 'Dataset Sandbox',
            'sandbox_warning' => 'Peringatan Penggunaan',
            'sandbox_warning_value' => 'DUMMY - NON-PRODUCTION - TIDAK SAH SECARA HUKUM',
            'sandbox_environment' => 'Environment',
            'sandbox_status' => 'Status Data',
            'sandbox_verified' => 'Verifikasi',
        ];
    }

    private function formatDecimal(string $value, string $locale): string
    {
        $normalized = rtrim(rtrim($value, '0'), '.');
        $normalized = $normalized === '' ? '0' : $normalized;

        return $this->isEnglish($locale)
            ? $normalized
            : str_replace('.', ',', $normalized);
    }

    private function quantityInWords(string $value, string $locale): string
    {
        [$integer, $fraction] = array_pad(explode('.', ltrim($value, '+'), 2), 2, '');
        $integerValue = (int) ($integer === '' ? '0' : $integer);
        $words = $this->isEnglish($locale)
            ? $this->englishInteger($integerValue)
            : $this->indonesianInteger($integerValue);
        $fraction = rtrim($fraction, '0');
        if ($fraction === '') {
            return $words;
        }

        $digits = $this->isEnglish($locale)
            ? ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine']
            : ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];
        $separator = $this->isEnglish($locale) ? 'point' : 'koma';
        $fractionWords = implode(' ', array_map(
            static fn (string $digit): string => $digits[(int) $digit],
            str_split($fraction)
        ));

        return trim($words.' '.$separator.' '.$fractionWords);
    }

    private function indonesianInteger(int $value): string
    {
        if ($value < 0) {
            return 'minus '.$this->indonesianInteger(abs($value));
        }
        $basic = ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
        if ($value < 12) {
            return $basic[$value];
        }
        if ($value < 20) {
            return $this->indonesianInteger($value - 10).' belas';
        }
        if ($value < 100) {
            return trim($this->indonesianInteger(intdiv($value, 10)).' puluh '
                .$this->indonesianIntegerRemainder($value % 10, false));
        }
        if ($value < 200) {
            return trim('seratus '.$this->indonesianIntegerRemainder($value - 100, false));
        }
        if ($value < 1000) {
            return trim($this->indonesianInteger(intdiv($value, 100)).' ratus '
                .$this->indonesianIntegerRemainder($value % 100, false));
        }
        if ($value < 2000) {
            return trim('seribu '.$this->indonesianIntegerRemainder($value - 1000, false));
        }
        foreach ([[1_000_000_000_000, 'triliun'], [1_000_000_000, 'miliar'], [1_000_000, 'juta'], [1000, 'ribu']] as [$unit, $name]) {
            if ($value >= $unit) {
                return trim($this->indonesianInteger(intdiv($value, $unit)).' '.$name.' '
                    .$this->indonesianIntegerRemainder($value % $unit, false));
            }
        }

        return 'nol';
    }

    private function indonesianIntegerRemainder(int $value, bool $zero): string
    {
        return $value === 0 && ! $zero ? '' : $this->indonesianInteger($value);
    }

    private function englishInteger(int $value): string
    {
        if ($value < 0) {
            return 'minus '.$this->englishInteger(abs($value));
        }
        $small = [
            'zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine',
            'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen',
            'seventeen', 'eighteen', 'nineteen',
        ];
        if ($value < 20) {
            return $small[$value];
        }
        if ($value < 100) {
            $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

            return trim($tens[intdiv($value, 10)].' '.$this->englishIntegerRemainder($value % 10));
        }
        if ($value < 1000) {
            return trim($this->englishInteger(intdiv($value, 100)).' hundred '
                .$this->englishIntegerRemainder($value % 100));
        }
        foreach ([[1_000_000_000_000, 'trillion'], [1_000_000_000, 'billion'], [1_000_000, 'million'], [1000, 'thousand']] as [$unit, $name]) {
            if ($value >= $unit) {
                return trim($this->englishInteger(intdiv($value, $unit)).' '.$name.' '
                    .$this->englishIntegerRemainder($value % $unit));
            }
        }

        return 'zero';
    }

    private function englishIntegerRemainder(int $value): string
    {
        return $value === 0 ? '' : $this->englishInteger($value);
    }

    private function isEnglish(string $locale): bool
    {
        return str_starts_with(strtolower(str_replace('_', '-', $locale)), 'en');
    }
}
