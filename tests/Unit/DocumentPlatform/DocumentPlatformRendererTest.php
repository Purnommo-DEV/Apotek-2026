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
}
