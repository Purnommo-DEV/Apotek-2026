<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use App\Enums\DocumentOutputFormat;
use App\Services\DocumentPlatform\Contracts\DocumentArtifactResult;
use App\Services\DocumentPlatform\Contracts\DocumentProjection;
use App\Services\DocumentPlatform\Contracts\DocumentRenderContext;
use App\Services\DocumentPlatform\Contracts\DocumentTemplateProfile;
use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use App\Services\DocumentPlatform\Ports\DocumentRendererPort;
use RuntimeException;

final readonly class SpreadsheetPdfDocumentRenderer implements DocumentRendererPort
{
    public function __construct(private SpreadsheetDocumentWorkbookBuilder $workbookBuilder) {}

    public function supports(string $format): bool
    {
        return $format === DocumentOutputFormat::Pdf->value;
    }

    public function render(
        DocumentProjection $projection,
        DocumentTemplateProfile $template,
        DocumentRenderContext $context
    ): DocumentArtifactResult {
        $startedAt = hrtime(true);
        $spreadsheet = $this->workbookBuilder->build($projection, $template, $context);
        $path = tempnam(sys_get_temp_dir(), 'document-platform-pdf-');
        if ($path === false) {
            throw new RuntimeException('File sementara PDF tidak dapat dibuat.');
        }
        $target = $path.'.pdf';
        @unlink($path);

        try {
            $footerLabel = (string) (
                $template->layoutProfile['brand_name']
                ?? $projection->facility['legal_name']
                ?? $projection->facility['name']
                ?? config('app.name', 'Enterprise ERP')
            );
            $writer = (new EnterpriseSpreadsheetPdfWriter($spreadsheet))->configureFooter(
                $footerLabel,
                $projection->label('page', 'Halaman'),
                $projection->label('of', 'dari')
            )->configureCellHeightRatio(
                (float) ($template->layoutProfile['pdf_cell_height_ratio'] ?? 1.25)
            );
            if (($template->layoutProfile['page_numbering'] ?? true) === false) {
                $writer->disableFooter();
            }
            if (($template->layoutProfile['multi_sheet_pdf'] ?? false) === true) {
                $writer->writeAllSheets();
            } else {
                $writer->setSheetIndex(0);
            }
            $writer->setFont((string) ($template->layoutProfile['pdf_font'] ?? 'dejavusans'));
            $writer->setPreCalculateFormulas(false);
            $writer->save($target);
            $contents = file_get_contents($target);
            if ($contents === false
                || $contents === ''
                || ! str_starts_with($contents, '%PDF-')
                || strlen($contents) < 1000) {
                throw new DocumentPlatformException(
                    'DOC.RENDER.PDF_INVALID',
                    'Hasil PDF kosong atau tidak valid.'
                );
            }

            $pageCount = (int) preg_match_all('/\/Type\s*\/Page\b/', $contents, $matches);
            if ($pageCount < 1) {
                throw new DocumentPlatformException(
                    'DOC.RENDER.PDF_NO_PAGE',
                    'Hasil PDF tidak memiliki halaman.'
                );
            }

            $durationMs = max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));

            return new DocumentArtifactResult(
                artifactUid: DocumentArtifactIdentity::artifactUid($projection, $template, $context),
                documentUid: $projection->documentUid,
                format: DocumentOutputFormat::Pdf->value,
                mimeType: DocumentOutputFormat::Pdf->mimeType(),
                extension: DocumentOutputFormat::Pdf->extension(),
                contents: $contents,
                checksum: hash('sha256', $contents),
                contentHash: DocumentArtifactIdentity::contentHash($projection, $context),
                template: $template,
                generatedAt: $context->generatedAt,
                durationMs: $durationMs,
                fileSize: strlen($contents),
                pageCount: $pageCount,
                sheetCount: null,
                rendererVersion: (string) config('document_platform.renderer_versions.pdf'),
                warnings: $durationMs > (int) config('document_platform.performance.render_warning_ms', 500)
                    ? ['Rendering melebihi ambang observability.']
                    : [],
                metadata: [
                    'semantic_parity_hash' => DocumentArtifactIdentity::contentHash($projection, $context),
                    'blank_page_guard' => true,
                ]
            );
        } finally {
            @unlink($target);
            $spreadsheet->disconnectWorksheets();
            gc_collect_cycles();
        }
    }
}
