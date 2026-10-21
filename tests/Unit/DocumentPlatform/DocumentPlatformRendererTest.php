<?php

namespace Tests\Unit\DocumentPlatform;

use App\Services\DocumentPlatform\Core\CanonicalDocumentProjectionBuilder;
use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use App\Services\DocumentPlatform\Infrastructure\PrintFriendlyDocumentRenderer;
use App\Services\DocumentPlatform\Infrastructure\SpreadsheetDocumentRenderer;
use App\Services\DocumentPlatform\Infrastructure\SpreadsheetDocumentWorkbookBuilder;
use App\Services\DocumentPlatform\Infrastructure\SpreadsheetPdfDocumentRenderer;
use App\Services\Regulatory\Contracts\CanonicalRegulatorySnapshot;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DocumentPlatformFixture;
use Tests\TestCase;

class DocumentPlatformRendererTest extends TestCase
{
    use DocumentPlatformFixture;

    public function test_pdf_excel_and_print_use_one_semantic_projection(): void
    {
        $snapshot = $this->canonicalDocumentSnapshot();
        $projection = (new CanonicalDocumentProjectionBuilder)->build(
            $snapshot,
            'RDOC-TEST-001'
        );
        $template = $this->documentTemplateProfile();
        $builder = new SpreadsheetDocumentWorkbookBuilder;
        $pdfWorkbook = $builder->build(
            $projection,
            $template,
            $this->documentRenderContext('pdf')
        );
        $this->assertSame('20', $pdfWorkbook->getActiveSheet()->getCell('G9')->getValue());
        $this->assertSame('12,5', $pdfWorkbook->getActiveSheet()->getCell('G10')->getValue());
        $pdfWorkbook->disconnectWorksheets();
        $pdf = (new SpreadsheetPdfDocumentRenderer($builder))->render(
            $projection,
            $template,
            $this->documentRenderContext('pdf')
        );
        $excel = (new SpreadsheetDocumentRenderer($builder))->render(
            $projection,
            $template,
            $this->documentRenderContext('xlsx')
        );
        $print = (new PrintFriendlyDocumentRenderer)->render(
            $projection,
            $template,
            $this->documentRenderContext('print_html')
        );

        $this->assertStringStartsWith('%PDF-', $pdf->contents);
        $this->assertGreaterThan(1000, $pdf->fileSize);
        $this->assertGreaterThanOrEqual(1, $pdf->pageCount);
        $this->assertStringStartsWith('PK', $excel->contents);
        $this->assertGreaterThan(1000, $excel->fileSize);
        $this->assertSame(1, $excel->sheetCount);
        $this->assertStringContainsString('Paracetamol 500 mg Tablet', $print->contents);
        $this->assertStringContainsString($snapshot->snapshotHash, $print->contents);
        $this->assertSame($pdf->contentHash, $excel->contentHash);
        $this->assertSame($excel->contentHash, $print->contentHash);
        $this->assertSame($projection->documentUid, $pdf->documentUid);
        $this->assertSame($projection->documentUid, $excel->documentUid);
        $this->assertSame($projection->documentUid, $print->documentUid);
    }

    public function test_official_regular_template_preserves_master_layout_across_renderers(): void
    {
        $snapshot = $this->canonicalDocumentSnapshot();
        $projection = (new CanonicalDocumentProjectionBuilder)->build(
            $snapshot,
            'RDOC-TEST-001',
            '001/SP/REGULER/VIII/2026'
        );
        $template = $this->atlasFarmaOfficialTemplateProfile();
        $builder = new SpreadsheetDocumentWorkbookBuilder;
        $excel = (new SpreadsheetDocumentRenderer($builder))->render(
            $projection,
            $template,
            $this->documentRenderContext('xlsx')
        );
        $pdf = (new SpreadsheetPdfDocumentRenderer($builder))->render(
            $projection,
            $template,
            $this->documentRenderContext('pdf')
        );
        $print = (new PrintFriendlyDocumentRenderer)->render(
            $projection,
            $template,
            $this->documentRenderContext('print_html')
        );

        $temporary = tempnam(sys_get_temp_dir(), 'atlas-regular-').'.xlsx';
        File::put($temporary, $excel->contents);
        try {
            $workbook = IOFactory::load($temporary);
            $sheet = $workbook->getActiveSheet();
            $this->assertSame(PageSetup::PAPERSIZE_FOLIO, $sheet->getPageSetup()->getPaperSize());
            $this->assertSame(PageSetup::ORIENTATION_PORTRAIT, $sheet->getPageSetup()->getOrientation());
            $this->assertSame('A1:E44', $sheet->getPageSetup()->getPrintArea());
            $this->assertSame(0.0, $sheet->getPageMargins()->getLeft());
            $this->assertCount(2, $sheet->getDrawingCollection());
            $this->assertSame('E', $sheet->getHighestColumn());
            $this->assertSame('SURAT PESANAN OBAT REGULER', $sheet->getCell('A17')->getValue());
            $this->assertSame('No : 001/SP/REGULER/VIII/2026', $sheet->getCell('A18')->getValue());
            $this->assertSame('Paracetamol 500 mg Tablet', $sheet->getCell('B21')->getValue());
            $this->assertSame(20.0, $sheet->getCell('D21')->getValue());
            $this->assertSame('0', $sheet->getStyle('D21')->getNumberFormat()->getFormatCode());
            $this->assertSame('Dua puluh', $sheet->getCell('E21')->getValue());
            $this->assertNull($sheet->getCell('A37')->getValue());
            $this->assertStringNotContainsString('BODREXIN', $sheet->toArray(null, false, false, false)[20][1]);
            $workbook->disconnectWorksheets();
        } finally {
            File::delete($temporary);
        }

        $this->assertStringStartsWith('%PDF-', $pdf->contents);
        $this->assertSame(1, $pdf->pageCount);
        $this->assertSame(1, $excel->sheetCount);
        $this->assertSame(1, substr_count($print->contents, 'Paracetamol 500 mg Tablet'));
        $this->assertStringContainsString('size: 216mm 330mm', $print->contents);
        $this->assertStringContainsString('width: 148mm', $print->contents);
        $this->assertStringContainsString('class="signature-image"', $print->contents);
        $this->assertStringNotContainsString('grid-template-columns: minmax(0, 41.05%)', $print->contents);
        $this->assertSame($pdf->contentHash, $excel->contentHash);
        $this->assertSame($excel->contentHash, $print->contentHash);
    }

    public function test_official_precursor_template_maps_regulatory_columns_and_layout(): void
    {
        $uid = 'RDOC-PRECURSOR-OFFICIAL';
        $snapshot = $this->canonicalDocumentSnapshot('PRECURSOR_ORDER', null, $uid);
        $projection = (new CanonicalDocumentProjectionBuilder)->build(
            $snapshot,
            $uid,
            '001/OOT/ATLS/VIII/2026'
        );
        $template = $this->atlasFarmaOfficialTemplateProfile('PRECURSOR_ORDER');
        $builder = new SpreadsheetDocumentWorkbookBuilder;
        $workbook = $builder->build(
            $projection,
            $template,
            $this->documentRenderContext('xlsx')
        );
        $sheet = $workbook->getActiveSheet();

        $this->assertSame(PageSetup::PAPERSIZE_LETTER, $sheet->getPageSetup()->getPaperSize());
        $this->assertSame(90, $sheet->getPageSetup()->getScale());
        $this->assertSame('A1:G32', $sheet->getPageSetup()->getPrintArea());
        $this->assertCount(2, $sheet->getDrawingCollection());
        $this->assertSame('SURAT PESANAN OBAT MENGANDUNG PREKURSOR', $sheet->getCell('A6')->getValue());
        $this->assertSame('Paracetamol', $sheet->getCell('C21')->getValue());
        $this->assertSame('Tablet, 500 mg', $sheet->getCell('D21')->getValue());
        $this->assertSame(20.0, $sheet->getCell('F21')->getValue());
        $workbook->disconnectWorksheets();

        $pdf = (new SpreadsheetPdfDocumentRenderer($builder))->render(
            $projection,
            $template,
            $this->documentRenderContext('pdf')
        );
        $print = (new PrintFriendlyDocumentRenderer)->render(
            $projection,
            $template,
            $this->documentRenderContext('print_html')
        );
        $this->assertStringStartsWith('%PDF-', $pdf->contents);
        $this->assertSame(1, $pdf->pageCount);
        $this->assertStringContainsString('size: Letter landscape', $print->contents);
        $this->assertStringContainsString('width: 213.4mm', $print->contents);
        $this->assertStringContainsString('Zat Aktif Prekursor', $print->contents);
        $this->assertStringContainsString('Paracetamol', $print->contents);
        $this->assertStringContainsString('001/OOT/ATLS/VIII/2026', $print->contents);
        $this->assertStringContainsString('class="signature-image"', $print->contents);
    }

    public function test_official_templates_keep_signature_space_when_png_is_unavailable(): void
    {
        $snapshot = $this->canonicalDocumentSnapshot(withDigitalSignature: false);
        $projection = (new CanonicalDocumentProjectionBuilder)->build(
            $snapshot,
            'RDOC-TEST-001',
            '001/SP/REGULER/VIII/2026'
        );
        $template = $this->atlasFarmaOfficialTemplateProfile();
        $builder = new SpreadsheetDocumentWorkbookBuilder;
        $workbook = $builder->build(
            $projection,
            $template,
            $this->documentRenderContext('xlsx')
        );
        $this->assertCount(1, $workbook->getActiveSheet()->getDrawingCollection());
        $workbook->disconnectWorksheets();

        $print = (new PrintFriendlyDocumentRenderer)->render(
            $projection,
            $template,
            $this->documentRenderContext('print_html')
        );

        $this->assertStringContainsString('class="signature-space"', $print->contents);
        $this->assertStringNotContainsString('class="signature-image"', $print->contents);
        $this->assertStringContainsString('Apt. Siti Enterprise, S.Farm.', $print->contents);
    }

    #[DataProvider('officialTemplateTitleProvider')]
    public function test_official_templates_cover_the_four_requested_document_types(
        string $documentTypeCode,
        string $expectedTitle,
        string $expectedItemLabel
    ): void {
        $uid = 'RDOC-OFFICIAL-'.$documentTypeCode;
        $snapshot = $this->canonicalDocumentSnapshot($documentTypeCode, null, $uid);
        $projection = (new CanonicalDocumentProjectionBuilder)->build($snapshot, $uid, 'DOC-001');
        $artifact = (new PrintFriendlyDocumentRenderer)->render(
            $projection,
            $this->atlasFarmaOfficialTemplateProfile($documentTypeCode),
            $this->documentRenderContext('print_html')
        );

        $this->assertStringContainsString($expectedTitle, $artifact->contents);
        $this->assertStringContainsString($expectedItemLabel, $artifact->contents);
    }

    public function test_official_regular_template_paginates_without_losing_items(): void
    {
        $payload = $this->canonicalDocumentSnapshot()->toArray();
        $document = $payload['documents'][0];
        $sourceItems = $document['items'];
        $items = [];
        foreach (range(1, 14) as $lineId) {
            $item = $sourceItems[($lineId - 1) % count($sourceItems)];
            $item['line_id'] = $lineId;
            $item['product']['name'] = 'Produk Resmi '.$lineId;
            $items[] = $item;
        }
        $document['source_line_ids'] = range(1, 14);
        $document['items'] = $items;
        unset($document['content_hash']);
        $document['content_hash'] = RegulatoryPayloadHasher::hash($document);
        $payload['documents'] = [$document];
        $payload['integrity']['document_hashes'] = [
            $document['document_uid'] => $document['content_hash'],
        ];
        unset($payload['snapshot_hash']);
        $payload['snapshot_hash'] = RegulatoryPayloadHasher::hash($payload);
        $snapshot = CanonicalRegulatorySnapshot::fromArray($payload);
        $projection = (new CanonicalDocumentProjectionBuilder)->build(
            $snapshot,
            'RDOC-TEST-001',
            '001/SP/REGULER/VIII/2026'
        );
        $template = $this->atlasFarmaOfficialTemplateProfile();
        $builder = new SpreadsheetDocumentWorkbookBuilder;
        $excel = (new SpreadsheetDocumentRenderer($builder))->render(
            $projection,
            $template,
            $this->documentRenderContext('xlsx')
        );
        $pdf = (new SpreadsheetPdfDocumentRenderer($builder))->render(
            $projection,
            $template,
            $this->documentRenderContext('pdf')
        );
        $print = (new PrintFriendlyDocumentRenderer)->render(
            $projection,
            $template,
            $this->documentRenderContext('print_html')
        );

        $this->assertSame(2, $excel->sheetCount);
        $this->assertSame(2, $pdf->pageCount);
        $this->assertSame(2, substr_count($print->contents, '<section class="official-sheet">'));
        $this->assertStringContainsString('Produk Resmi 14', $print->contents);
    }

    #[DataProvider('documentTypeProvider')]
    public function test_print_layout_supports_all_approved_document_types(
        string $documentTypeCode,
        string $expectedTitle
    ): void {
        $uid = 'RDOC-'.$documentTypeCode;
        $snapshot = $this->canonicalDocumentSnapshot($documentTypeCode, null, $uid);
        $projection = (new CanonicalDocumentProjectionBuilder)->build($snapshot, $uid);
        $artifact = (new PrintFriendlyDocumentRenderer)->render(
            $projection,
            $this->documentTemplateProfile(),
            $this->documentRenderContext('print_html')
        );

        $this->assertStringContainsString($expectedTitle, $artifact->contents);
        $this->assertStringContainsString('data-document-uid="'.$uid.'"', $artifact->contents);
        $this->assertNotSame('', $artifact->checksum);
    }

    public function test_tampered_snapshot_and_document_are_rejected(): void
    {
        $snapshot = $this->canonicalDocumentSnapshot();
        $payload = $snapshot->toArray();
        $payload['documents'][0]['items'][0]['quantity'] = '999';

        try {
            CanonicalRegulatorySnapshot::fromArray($payload);
            $this->fail('Snapshot tampering must be rejected.');
        } catch (RegulatoryException $exception) {
            $this->assertSame('REG.SNAPSHOT.INTEGRITY_FAILED', $exception->reasonCode);
        }

        $document = $snapshot->documents[0];
        $document['items'][0]['quantity'] = '999';
        $tampered = new CanonicalRegulatorySnapshot(
            schemaVersion: $snapshot->schemaVersion,
            canonicalizationVersion: $snapshot->canonicalizationVersion,
            snapshotUid: $snapshot->snapshotUid,
            state: $snapshot->state,
            capturedAt: $snapshot->capturedAt,
            effectiveAt: $snapshot->effectiveAt,
            locale: $snapshot->locale,
            sourceLineage: $snapshot->sourceLineage,
            resolutionLineage: $snapshot->resolutionLineage,
            package: $snapshot->package,
            facility: $snapshot->facility,
            parties: $snapshot->parties,
            authority: $snapshot->authority,
            documents: [$document],
            evidence: $snapshot->evidence,
            integrity: $snapshot->integrity,
            snapshotHash: $snapshot->snapshotHash
        );

        $this->expectException(DocumentPlatformException::class);
        (new CanonicalDocumentProjectionBuilder)->build($tampered, 'RDOC-TEST-001');
    }

    public function test_multi_page_document_preserves_cross_format_semantics(): void
    {
        $payload = $this->canonicalDocumentSnapshot()->toArray();
        $document = $payload['documents'][0];
        $sourceItems = $document['items'];
        $items = [];
        foreach (range(1, 80) as $lineId) {
            $item = $sourceItems[($lineId - 1) % count($sourceItems)];
            $item['line_id'] = $lineId;
            $item['product']['id'] = 1000 + $lineId;
            $item['product']['code'] = 'MED-'.str_pad((string) $lineId, 4, '0', STR_PAD_LEFT);
            $item['product']['name'] .= ' - Baris uji layout multi halaman '.$lineId;
            $items[] = $item;
        }
        $document['source_line_ids'] = range(1, 80);
        $document['items'] = $items;
        unset($document['content_hash']);
        $document['content_hash'] = RegulatoryPayloadHasher::hash($document);
        $payload['documents'] = [$document];
        $payload['integrity']['document_hashes'] = [
            $document['document_uid'] => $document['content_hash'],
        ];
        unset($payload['snapshot_hash']);
        $payload['snapshot_hash'] = RegulatoryPayloadHasher::hash($payload);

        $snapshot = CanonicalRegulatorySnapshot::fromArray($payload);
        $projection = (new CanonicalDocumentProjectionBuilder)->build(
            $snapshot,
            'RDOC-TEST-001'
        );
        $template = $this->documentTemplateProfile();
        $builder = new SpreadsheetDocumentWorkbookBuilder;
        $pdf = (new SpreadsheetPdfDocumentRenderer($builder))->render(
            $projection,
            $template,
            $this->documentRenderContext('pdf')
        );
        $excel = (new SpreadsheetDocumentRenderer($builder))->render(
            $projection,
            $template,
            $this->documentRenderContext('xlsx')
        );
        $print = (new PrintFriendlyDocumentRenderer)->render(
            $projection,
            $template,
            $this->documentRenderContext('print_html')
        );

        $this->assertGreaterThan(1, $pdf->pageCount);
        $this->assertSame(80, count($projection->rows));
        $this->assertSame($pdf->contentHash, $excel->contentHash);
        $this->assertSame($excel->contentHash, $print->contentHash);
    }

    public static function documentTypeProvider(): array
    {
        return [
            ['REGULAR_DRUG_ORDER', 'Surat Pesanan Obat Reguler'],
            ['OOT_ORDER', 'Surat Pesanan OOT'],
            ['PRECURSOR_ORDER', 'Surat Pesanan Prekursor'],
            ['PSYCHOTROPIC_ORDER', 'Surat Pesanan Psikotropika'],
            ['NARCOTIC_ORDER', 'Surat Pesanan Narkotika'],
            ['MEDICAL_DEVICE_ORDER', 'Surat Pesanan Alat Kesehatan'],
            ['BMHP_ORDER', 'Surat Pesanan BMHP'],
            ['STANDARD_PURCHASE_ORDER', 'Purchase Order Standar'],
        ];
    }

    public static function officialTemplateTitleProvider(): array
    {
        return [
            ['REGULAR_DRUG_ORDER', 'SURAT PESANAN OBAT REGULER', 'Nama Obat'],
            ['PRECURSOR_ORDER', 'SURAT PESANAN OBAT MENGANDUNG PREKURSOR', 'Zat Aktif Prekursor'],
            ['MEDICAL_DEVICE_ORDER', 'SURAT PESANAN ALAT KESEHATAN', 'Nama Alat Kesehatan'],
            ['BMHP_ORDER', 'SURAT PESANAN BMHP', 'Nama BMHP'],
        ];
    }
}
