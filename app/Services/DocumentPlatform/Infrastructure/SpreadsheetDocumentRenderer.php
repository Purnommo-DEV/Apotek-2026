<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use App\Enums\DocumentOutputFormat;
use App\Services\DocumentPlatform\Contracts\DocumentArtifactResult;
use App\Services\DocumentPlatform\Contracts\DocumentProjection;
use App\Services\DocumentPlatform\Contracts\DocumentRenderContext;
use App\Services\DocumentPlatform\Contracts\DocumentTemplateProfile;
use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use App\Services\DocumentPlatform\Ports\DocumentRendererPort;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

final readonly class SpreadsheetDocumentRenderer implements DocumentRendererPort
{
    public function __construct(private SpreadsheetDocumentWorkbookBuilder $workbookBuilder) {}

    public function supports(string $format): bool
    {
        return $format === DocumentOutputFormat::Excel->value;
    }

    public function render(
        DocumentProjection $projection,
        DocumentTemplateProfile $template,
        DocumentRenderContext $context
    ): DocumentArtifactResult {
        $startedAt = hrtime(true);
        $spreadsheet = $this->workbookBuilder->build($projection, $template, $context);
        $path = tempnam(sys_get_temp_dir(), 'document-platform-xlsx-');
        if ($path === false) {
            throw new RuntimeException('File sementara Excel tidak dapat dibuat.');
        }
        $target = $path.'.xlsx';
        @unlink($path);

        try {
            $writer = new Xlsx($spreadsheet);
            $writer->setPreCalculateFormulas(false);
            $writer->save($target);
            $contents = file_get_contents($target);
            if ($contents === false || $contents === '' || ! str_starts_with($contents, 'PK')) {
                throw new DocumentPlatformException(
                    'DOC.RENDER.XLSX_INVALID',
                    'Hasil Excel kosong atau bukan arsip XLSX yang valid.'
                );
            }

            return $this->result(
                $projection,
                $template,
                $context,
                $contents,
                $startedAt,
                $spreadsheet->getSheetCount()
            );
        } finally {
            @unlink($target);
            $spreadsheet->disconnectWorksheets();
            gc_collect_cycles();
        }
    }

    private function result(
        DocumentProjection $projection,
        DocumentTemplateProfile $template,
        DocumentRenderContext $context,
        string $contents,
        int $startedAt,
        int $sheetCount
    ): DocumentArtifactResult {
        $durationMs = max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));

        return new DocumentArtifactResult(
            artifactUid: DocumentArtifactIdentity::artifactUid($projection, $template, $context),
            documentUid: $projection->documentUid,
            format: DocumentOutputFormat::Excel->value,
            mimeType: DocumentOutputFormat::Excel->mimeType(),
            extension: DocumentOutputFormat::Excel->extension(),
            contents: $contents,
            checksum: hash('sha256', $contents),
            contentHash: DocumentArtifactIdentity::contentHash($projection, $context),
            template: $template,
            generatedAt: $context->generatedAt instanceof CarbonImmutable
                ? $context->generatedAt
                : CarbonImmutable::now(),
            durationMs: $durationMs,
            fileSize: strlen($contents),
            pageCount: null,
            sheetCount: $sheetCount,
            rendererVersion: (string) config('document_platform.renderer_versions.spreadsheet'),
            warnings: $durationMs > (int) config('document_platform.performance.render_warning_ms', 500)
                ? ['Rendering melebihi ambang observability.']
                : [],
            metadata: ['semantic_parity_hash' => DocumentArtifactIdentity::contentHash($projection, $context)]
        );
    }
}
