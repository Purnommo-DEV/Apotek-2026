<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use App\Services\DocumentPlatform\Contracts\DocumentProjection;
use App\Services\DocumentPlatform\Contracts\DocumentRenderContext;
use App\Services\DocumentPlatform\Contracts\DocumentTemplateProfile;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\StringHelper;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class SpreadsheetDocumentWorkbookBuilder
{
    public function __construct(
        private readonly ?AtlasFarmaOfficialWorkbookLayout $officialLayout = null
    ) {}

    public function build(
        DocumentProjection $projection,
        DocumentTemplateProfile $template,
        DocumentRenderContext $context
    ): Spreadsheet {
        $officialLayout = $this->officialLayout ?? new AtlasFarmaOfficialWorkbookLayout;
        if ($officialLayout->supports($template)) {
            return $officialLayout->build($projection, $template, $context);
        }

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setCreator(config('app.name', 'Enterprise ERP'))
            ->setTitle($projection->title)
            ->setSubject('Enterprise Regulatory Document')
            ->setDescription('Dihasilkan dari Canonical Regulatory Snapshot.');
        $spreadsheet->getDefaultStyle()->getFont()->setName('DejaVu Sans')->setSize(9);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($this->sheetTitle($projection->documentTypeCode));
        $sheet->setShowGridlines(false);
        $sheet->getDefaultRowDimension()->setRowHeight(16);

        $columnCount = max(1, count($projection->headers));
        $lastColumn = Coordinate::stringFromColumnIndex($columnCount);
        $headerRow = 8;
        $firstDataRow = $headerRow + 1;
        $exportedAt = $context->generatedAt;
        $dateFormat = $this->isEnglish($projection->locale) ? 'm/d/Y h:i:s A' : 'd/m/Y H:i:s';
        $brandName = (string) (
            $template->layoutProfile['brand_name']
            ?? $projection->facility['legal_name']
            ?? $projection->facility['name']
            ?? config('app.name', 'Enterprise ERP')
        );
        $primaryColor = $this->color($template->layoutProfile['primary_color'] ?? null, '0F766E');
        $headerColor = $this->color($template->layoutProfile['header_color'] ?? null, '115E59');
        $accentColor = $this->color($template->layoutProfile['accent_color'] ?? null, 'CCFBF1');
        $logoDataUri = $template->layoutProfile['logo_data_uri']
            ?? $projection->facility['logo_data_uri']
            ?? null;
        $qrDataUri = $context->metadata['qr_code_data_uri'] ?? null;
        $hasLogo = $this->isSupportedDataUri($logoDataUri);
        $hasQr = $this->isSupportedDataUri($qrDataUri);
        $headerStartColumn = $hasLogo ? 'B' : 'A';
        $headerEndColumn = $hasQr && $columnCount > 1
            ? Coordinate::stringFromColumnIndex($columnCount - 1)
            : $lastColumn;

        $this->mergeValue($sheet, "{$headerStartColumn}1:{$headerEndColumn}1", $brandName);
        $this->mergeValue(
            $sheet,
            "{$headerStartColumn}2:{$headerEndColumn}2",
            $brandName.' | '.$projection->title
        );
        $this->mergeValue(
            $sheet,
            "{$headerStartColumn}3:{$headerEndColumn}3",
            $projection->label('number', 'Nomor').': '.$projection->documentNumber
                .' | '.$projection->label('generated_at', 'Dibuat').': '.$exportedAt->format($dateFormat)
        );
        $this->mergeValue(
            $sheet,
            "{$headerStartColumn}4:{$headerEndColumn}4",
            $projection->label('facility', 'Sarana').': '.$this->partyLabel($projection->facility)
                .' | '.$projection->label('supplier', 'Pemasok').': '.$this->partyLabel($projection->supplier)
        );
        $this->mergeValue(
            $sheet,
            "{$headerStartColumn}5:{$headerEndColumn}5",
            $projection->label('authority', 'APJ').': '.$this->authorityLabel($projection->authority)
        );
        $this->mergeValue(
            $sheet,
            "A6:{$lastColumn}6",
            $projection->label('snapshot_hash', 'Snapshot Hash').': '.$projection->snapshotHash
        );
        $this->mergeValue(
            $sheet,
            "A7:{$lastColumn}7",
            $projection->label('format', 'Format').': '.$context->format
                .' | '.$projection->label('template', 'Template').': '
                .$template->templateCode.' v'.$template->templateVersion
        );
        $this->addDataUriDrawing(
            $sheet,
            $logoDataUri,
            'A1',
            'Logo Dokumen',
            34
        );
        $this->addDataUriDrawing(
            $sheet,
            $qrDataUri,
            "{$lastColumn}1",
            'QR Verifikasi Dokumen',
            68
        );

        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 14],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $primaryColor]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);
        $sheet->getStyle("A2:{$lastColumn}2")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '0F172A'], 'size' => 12],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $accentColor]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(23);
        $sheet->getStyle("A3:{$lastColumn}7")->applyFromArray([
            'font' => ['color' => ['rgb' => '475569'], 'size' => 8],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        foreach ($projection->headers as $index => $header) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $this->setText($sheet, "{$column}{$headerRow}", (string) $header);
        }
        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 9],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $headerColor]],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(30);

        foreach ($projection->rows as $rowIndex => $row) {
            $excelRow = $firstDataRow + $rowIndex;
            foreach ($projection->headers as $columnIndex => $header) {
                $column = Coordinate::stringFromColumnIndex($columnIndex + 1);
                $value = $row[$columnIndex] ?? '-';
                $this->setSafeValue(
                    $sheet,
                    "{$column}{$excelRow}",
                    $value,
                    (string) $header,
                    $context->format,
                    $projection->locale
                );
            }
            $sheet->getStyle("A{$excelRow}:{$lastColumn}{$excelRow}")->applyFromArray([
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $rowIndex % 2 === 1 ? 'F8FAFC' : 'FFFFFF'],
                ],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_TOP,
                    'wrapText' => true,
                ],
            ]);
        }

        $lastDataRow = max($headerRow, $firstDataRow + count($projection->rows) - 1);
        if ($projection->rows === []) {
            $sheet->mergeCells("A{$firstDataRow}:{$lastColumn}{$firstDataRow}");
            $this->setText(
                $sheet,
                "A{$firstDataRow}",
                $projection->label('no_items', 'Tidak ada item pada snapshot.')
            );
            $sheet->getStyle("A{$firstDataRow}:{$lastColumn}{$firstDataRow}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lastDataRow = $firstDataRow;
        }

        $summaryStart = $lastDataRow + 2;
        $summaryLabelEndIndex = min(3, max(1, $columnCount - 1));
        $summaryValueStartIndex = min($columnCount, $summaryLabelEndIndex + 1);
        $summaryLabelEnd = Coordinate::stringFromColumnIndex($summaryLabelEndIndex);
        $summaryValueStart = Coordinate::stringFromColumnIndex($summaryValueStartIndex);
        foreach ($projection->summary as $summaryIndex => $summary) {
            $row = $summaryStart + $summaryIndex;
            $sheet->mergeCells("A{$row}:{$summaryLabelEnd}{$row}");
            $this->setText($sheet, "A{$row}", (string) ($summary['label'] ?? '-'));
            $sheet->mergeCells("{$summaryValueStart}{$row}:{$lastColumn}{$row}");
            $this->setText($sheet, "{$summaryValueStart}{$row}", (string) ($summary['value'] ?? '-'));
        }
        $summaryEnd = max($summaryStart, $summaryStart + count($projection->summary) - 1);
        $sheet->getStyle("A{$summaryStart}:{$lastColumn}{$summaryEnd}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '0F172A'], 'size' => 8],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
            ],
        ]);

        $signatureStart = $summaryEnd + 2;
        $signatureStartIndex = max(1, $columnCount - 2);
        $signatureColumn = Coordinate::stringFromColumnIndex($signatureStartIndex);
        $signatureDate = $context->generatedAt->format(
            $this->isEnglish($projection->locale) ? 'F j, Y' : 'd/m/Y'
        );
        $signatureCity = (string) (
            $projection->facility['city']
            ?? $projection->facility['legal_city']
            ?? '-'
        );
        $signatureRows = [
            $projection->label('authorized_by', 'Disahkan Oleh'),
            $signatureCity.', '.$signatureDate,
            '',
            '',
            (string) ($projection->authority['name'] ?? '-'),
            $projection->label('license_number', 'Nomor Izin').': '
                .(string) ($projection->authority['license_number'] ?? '-'),
        ];
        foreach ($signatureRows as $offset => $value) {
            $row = $signatureStart + $offset;
            $sheet->mergeCells("{$signatureColumn}{$row}:{$lastColumn}{$row}");
            $this->setText($sheet, "{$signatureColumn}{$row}", $value);
            $sheet->getStyle("{$signatureColumn}{$row}:{$lastColumn}{$row}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $sheet->getStyle("{$signatureColumn}{$signatureStart}:{$lastColumn}{$signatureStart}")
            ->getFont()
            ->setBold(true);
        $signatureEnd = $signatureStart + count($signatureRows) - 1;

        $footerStart = $signatureEnd + 2;
        foreach ($projection->footer as $footerIndex => $footer) {
            $row = $footerStart + $footerIndex;
            $this->mergeValue(
                $sheet,
                "A{$row}:{$lastColumn}{$row}",
                (string) ($footer['label'] ?? '-').': '.(string) ($footer['value'] ?? '-')
            );
        }
        $footerEnd = max($footerStart, $footerStart + count($projection->footer) - 1);
        $profileFooter = trim((string) ($template->layoutProfile['footer_text'] ?? ''));
        if ($profileFooter !== '') {
            $footerEnd++;
            $this->mergeValue($sheet, "A{$footerEnd}:{$lastColumn}{$footerEnd}", $profileFooter);
        }
        $sheet->getStyle("A{$footerStart}:{$lastColumn}{$footerEnd}")->applyFromArray([
            'font' => ['italic' => true, 'color' => ['rgb' => '64748B'], 'size' => 7],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
        ]);

        $this->setColumnWidths($sheet, $columnCount, $template->orientation);
        $sheet->freezePane("A{$firstDataRow}");
        $sheet->setAutoFilter("A{$headerRow}:{$lastColumn}{$lastDataRow}");
        $sheet->getPageSetup()
            ->setPaperSize($this->paperSize($template->paperSize))
            ->setOrientation($this->orientation($template->orientation))
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(1, $headerRow)
            ->setPrintArea("A1:{$lastColumn}{$footerEnd}")
            ->setHorizontalCentered(true);
        $sheet->getPageMargins()
            ->setTop(0.35)
            ->setRight(0.3)
            ->setBottom(0.5)
            ->setLeft(0.3)
            ->setHeader(0.15)
            ->setFooter(0.2);
        $sheet->getHeaderFooter()
            ->setOddHeader('&L&B'.$projection->title.'&R'.$exportedAt->format($dateFormat))
            ->setOddFooter(
                '&L'.$brandName.'&C'.$projection->label('page', 'Halaman')
                .' &P '.$projection->label('of', 'dari').' &N'
            );

        return $spreadsheet;
    }

    private function mergeValue(Worksheet $sheet, string $range, string $value): void
    {
        $sheet->mergeCells($range);
        $cell = explode(':', $range)[0];
        $this->setText($sheet, $cell, $value);
    }

    private function setText(Worksheet $sheet, string $cell, string $value): void
    {
        $sheet->setCellValueExplicit(
            $cell,
            StringHelper::sanitizeUTF8($value),
            DataType::TYPE_STRING
        );
    }

    private function setSafeValue(
        Worksheet $sheet,
        string $cell,
        mixed $value,
        string $header,
        string $format,
        string $locale
    ): void {
        if (is_numeric($value) && ! $this->isTextColumn($header)) {
            if ($format === 'pdf') {
                $this->setText($sheet, $cell, $this->formatNumericText((string) $value, $locale));
                $sheet->getStyle($cell)->getAlignment()->setHorizontal(
                    in_array(strtolower($header), ['no', 'no.'], true)
                        ? Alignment::HORIZONTAL_CENTER
                        : Alignment::HORIZONTAL_RIGHT
                );

                return;
            }

            $sheet->setCellValueExplicit($cell, (float) $value, DataType::TYPE_NUMERIC);
            $normalizedHeader = strtolower($header);
            $numberFormat = in_array($normalizedHeader, ['no', 'no.'], true)
                ? '0'
                : '0.######';
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($numberFormat);
            $sheet->getStyle($cell)->getAlignment()->setHorizontal(
                in_array($normalizedHeader, ['no', 'no.'], true)
                    ? Alignment::HORIZONTAL_CENTER
                    : Alignment::HORIZONTAL_RIGHT
            );

            return;
        }

        $this->setText($sheet, $cell, $value === null || $value === '' ? '-' : (string) $value);
        if (in_array(strtolower($header), ['satuan', 'unit'], true)) {
            $sheet->getStyle($cell)
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
    }

    private function isTextColumn(string $header): bool
    {
        return ! in_array(
            $header,
            ['No', 'No.', 'Jumlah', 'Kuantitas', 'Qty', 'Quantity'],
            true
        );
    }

    private function formatNumericText(string $value, string $locale): string
    {
        if (str_contains($value, '.')) {
            $value = rtrim(rtrim($value, '0'), '.');
        }
        $value = $value === '' ? '0' : $value;

        return $this->isEnglish($locale) ? $value : str_replace('.', ',', $value);
    }

    private function setColumnWidths(Worksheet $sheet, int $columnCount, string $orientation): void
    {
        $widths = strtolower($orientation) === 'landscape'
            ? [6, 16, 40, 16, 16, 25, 16, 14, 22]
            : [4, 10, 22, 9, 9, 13, 8, 8, 11];
        for ($index = 1; $index <= $columnCount; $index++) {
            $column = Coordinate::stringFromColumnIndex($index);
            $sheet->getColumnDimension($column)
                ->setAutoSize(false)
                ->setWidth($widths[$index - 1] ?? 18);
        }
    }

    private function addDataUriDrawing(
        Worksheet $sheet,
        mixed $dataUri,
        string $coordinate,
        string $name,
        int $height
    ): void {
        if (! is_string($dataUri)
            || ! preg_match('#^data:image/(png|jpe?g);base64,(.+)$#is', $dataUri, $matches)) {
            return;
        }

        $binary = base64_decode($matches[2], true);
        $resource = is_string($binary) ? @imagecreatefromstring($binary) : false;
        if ($resource === false) {
            return;
        }

        $drawing = new MemoryDrawing;
        $drawing->setName($name);
        $drawing->setDescription($name);
        $drawing->setImageResource($resource);
        $isPng = strtolower($matches[1]) === 'png';
        $drawing->setRenderingFunction(
            $isPng ? MemoryDrawing::RENDERING_PNG : MemoryDrawing::RENDERING_JPEG
        );
        $drawing->setMimeType($isPng ? MemoryDrawing::MIMETYPE_PNG : MemoryDrawing::MIMETYPE_JPEG);
        $drawing->setHeight($height);
        $drawing->setCoordinates($coordinate);
        $drawing->setOffsetX(-4);
        $drawing->setOffsetY(2);
        $drawing->setWorksheet($sheet);
    }

    private function isSupportedDataUri(mixed $dataUri): bool
    {
        return is_string($dataUri)
            && preg_match('#^data:image/(png|jpe?g);base64,#i', $dataUri) === 1;
    }

    private function paperSize(string $paperSize): int
    {
        return match (strtoupper($paperSize)) {
            'LETTER' => PageSetup::PAPERSIZE_LETTER,
            'LEGAL' => PageSetup::PAPERSIZE_LEGAL,
            default => PageSetup::PAPERSIZE_A4,
        };
    }

    private function orientation(string $orientation): string
    {
        return strtolower($orientation) === 'landscape'
            ? PageSetup::ORIENTATION_LANDSCAPE
            : PageSetup::ORIENTATION_PORTRAIT;
    }

    private function color(mixed $value, string $fallback): string
    {
        $color = strtoupper(ltrim((string) $value, '#'));

        return preg_match('/^[A-F0-9]{6}$/', $color) === 1 ? $color : $fallback;
    }

    private function isEnglish(string $locale): bool
    {
        return str_starts_with(strtolower(str_replace('_', '-', $locale)), 'en');
    }

    private function sheetTitle(string $code): string
    {
        $title = preg_replace('/[^A-Za-z0-9 ]+/', ' ', $code) ?: 'Document';

        return substr(trim($title), 0, 31) ?: 'Document';
    }

    /** @param array<string, mixed> $party */
    private function partyLabel(array $party): string
    {
        $name = (string) ($party['legal_name'] ?? $party['name'] ?? '-');
        $address = (string) ($party['legal_address'] ?? $party['address'] ?? '');

        return $address === '' ? $name : $name.' - '.$address;
    }

    /** @param array<string, mixed>|null $authority */
    private function authorityLabel(?array $authority): string
    {
        if (! is_array($authority) || $authority === []) {
            return '-';
        }

        return (string) ($authority['name'] ?? $authority['license_number'] ?? '-')
            .' ('.(string) ($authority['license_number'] ?? '-').')';
    }
}
