<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use App\Services\DocumentPlatform\Contracts\DocumentProjection;
use App\Services\DocumentPlatform\Contracts\DocumentRenderContext;
use App\Services\DocumentPlatform\Contracts\DocumentTemplateProfile;
use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\StringHelper;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class AtlasFarmaOfficialWorkbookLayout
{
    public function __construct(
        private readonly AtlasFarmaOfficialTemplatePresenter $presenter = new AtlasFarmaOfficialTemplatePresenter
    ) {}

    public function supports(DocumentTemplateProfile $template): bool
    {
        return $this->presenter->supports($template);
    }

    public function build(
        DocumentProjection $projection,
        DocumentTemplateProfile $template,
        DocumentRenderContext $context
    ): Spreadsheet {
        $path = $this->presenter->workbookPath($template);
        if (! is_file($path)) {
            throw new DocumentPlatformException(
                'DOC.TEMPLATE.OFFICIAL_WORKBOOK_MISSING',
                'Master workbook resmi Apotek Atlas Farma tidak tersedia.',
                ['template_code' => $template->templateCode]
            );
        }

        $spreadsheet = IOFactory::load($path);
        $data = $this->presenter->present($projection, $template, $context);
        $pages = $data['pages'];
        $prototype = clone $spreadsheet->getSheet(0);
        for ($index = 1; $index < count($pages); $index++) {
            $sheet = clone $prototype;
            $sheet->setTitle($this->sheetTitle($data['variant'], $index + 1));
            $spreadsheet->addSheet($sheet);
        }

        foreach ($spreadsheet->getWorksheetIterator() as $index => $sheet) {
            $sheet->setTitle($this->sheetTitle($data['variant'], $index + 1));
            if ($data['variant'] === AtlasFarmaOfficialTemplatePresenter::REGULAR) {
                $this->retainFirstRegularCopy($sheet);
                $this->fillRegular($sheet, $data, $pages[$index]);
            } else {
                $this->fillPrecursor($sheet, $data, $pages[$index]);
            }
        }
        if ($data['render_format'] === 'pdf'
            && $data['variant'] === AtlasFarmaOfficialTemplatePresenter::PRECURSOR) {
            $this->scalePdfFonts($spreadsheet, 0.90);
        }

        $spreadsheet->setActiveSheetIndex(0);
        $spreadsheet->getProperties()
            ->setCreator(config('app.name', 'Enterprise ERP'))
            ->setLastModifiedBy(config('app.name', 'Enterprise ERP'))
            ->setTitle((string) $data['document_title'])
            ->setSubject('Dokumen Regulatory Apotek Atlas Farma')
            ->setDescription('Dihasilkan dari Canonical Regulatory Snapshot melalui Document Platform.');

        return $spreadsheet;
    }

    /** @param array<string, mixed> $data @param list<array<string, int|string>> $items */
    private function fillRegular(Worksheet $sheet, array $data, array $items): void
    {
        $title = ($data['sandbox'] ? '[SANDBOX - DUMMY] ' : '').$data['document_title'];
        $this->setText($sheet, 'B1', $data['facility_brand']);
        $this->setText($sheet, 'E1', 'L1');
        $this->setText($sheet, 'A2', $data['facility_address']);
        $this->setText($sheet, 'A3', $data['facility_header_contact']);
        $this->setText($sheet, 'A4', 'Apoteker : '.$data['authority_name']);
        $this->setText($sheet, 'A5', 'SIPA : '.$data['authority_license']);
        $this->setText($sheet, 'A6', 'Yang bertanda tangan di bawah ini :');
        $this->setText($sheet, 'A7', 'Nama                   : '.$data['authority_name']);
        $this->setText($sheet, 'A8', 'Jabatan                : '.$data['authority_position']);
        $this->setText($sheet, 'A9', 'Telp                     : '.$data['authority_phone']);
        $this->setText($sheet, 'A11', $data['intro']);
        $this->setText($sheet, 'A12', 'Nama Distributor   :  '.$data['supplier_name']);
        $this->setText($sheet, 'A13', 'Alamat                   :  '.$data['supplier_address']);
        $this->setText($sheet, 'A14', 'Telp                        :  '.$data['supplier_phone']);
        $this->setText($sheet, 'A16', $data['order_kind_label']);
        $this->setText($sheet, 'A17', $title);
        $this->setText($sheet, 'A18', 'No : '.$data['document_number']);
        $this->setText($sheet, 'A34', $data['purpose']);
        $this->setText($sheet, 'A35', 'Nama Sarana  : '.$data['facility_name']);
        $this->setText($sheet, 'A36', 'Alamat            : '.$data['facility_address_line_one']);
        $this->setText(
            $sheet,
            'A37',
            $data['facility_address_line_two'] === ''
                ? ''
                : '                          '.$data['facility_address_line_two']
        );

        $columns = ['A', 'B', 'C', 'D', 'E'];
        [$number, $name, $unit, $quantity, $words] = $columns;
        $this->setText($sheet, $number.'19', 'No.');
        $this->setText($sheet, $name.'19', $data['item_name_label']);
        $this->setText($sheet, $unit.'19', 'Satuan');
        $this->setText($sheet, $quantity.'19', 'Jumlah');
        $this->setText($sheet, $words.'19', 'Terbilang');
        foreach (range(0, 12) as $offset) {
            $row = 21 + $offset;
            $item = $items[$offset] ?? null;
            $this->fillRegularItemRow(
                $sheet,
                $columns,
                $row,
                $item,
                $data['render_format'] === 'xlsx'
            );
        }

        $this->setText($sheet, 'C38', ($data['facility_city'] === '-' ? '' : $data['facility_city'].', '));
        $this->setText($sheet, 'D38', $data['document_date']);
        $this->setText($sheet, 'C39', 'Homat saya,');
        $this->setText($sheet, 'C43', $data['authority_name']);
        $this->setText($sheet, 'C44', $data['authority_license']);
        $this->addSignatureDrawing($sheet, $data['authority_signature_data_uri'], 'C40', 48, 138, 20);

        $sheet->getPageSetup()
            ->setPaperSize(PageSetup::PAPERSIZE_FOLIO)
            ->setOrientation(PageSetup::ORIENTATION_PORTRAIT)
            ->setScale(100)
            ->setFitToWidth(1)
            ->setFitToHeight(1)
            ->setPrintArea('A1:E44')
            ->setHorizontalCentered(true);
        $sheet->getPageMargins()
            ->setTop(0)
            ->setRight(0)
            ->setBottom(0)
            ->setLeft(0)
            ->setHeader(0)
            ->setFooter(0);
        $sheet->setShowGridlines(true);
        $sheet->setPrintGridlines(true);
        if ($data['render_format'] === 'pdf') {
            // TCPDF fails on this source workbook when the rendered table has exactly five columns.
            // A non-printing sixth column preserves the official A:E layout while avoiding that vendor defect.
            $sheet->getPageSetup()->clearPrintArea();
            $this->addPdfCompatibilityColumn($sheet);
            $this->mergePdfOverflowAreas($sheet, [
                'A11:E11', 'A12:E12', 'A14:E14', 'A16:E16',
                'A34:E34', 'A35:E35', 'A36:E36', 'A37:E37',
            ]);
        }
    }

    /**
     * @param  array{string, string, string, string, string}  $columns
     * @param  array<string, int|string>|null  $item
     */
    private function fillRegularItemRow(
        Worksheet $sheet,
        array $columns,
        int $row,
        ?array $item,
        bool $numericQuantity
    ): void {
        [$number, $name, $unit, $quantity, $words] = $columns;
        if ($item === null) {
            foreach ($columns as $column) {
                $this->setText($sheet, $column.$row, '');
            }

            return;
        }

        $this->setNumber($sheet, $number.$row, $item['number']);
        $this->setText($sheet, $name.$row, $item['product_name']);
        $this->setText($sheet, $unit.$row, $item['unit']);
        $this->setQuantity($sheet, $quantity.$row, $item, $numericQuantity);
        $this->setText($sheet, $words.$row, $item['quantity_in_words']);
    }

    /** @param array<string, mixed> $data @param list<array<string, int|string>> $items */
    private function fillPrecursor(Worksheet $sheet, array $data, array $items): void
    {
        $title = ($data['sandbox'] ? '[SANDBOX - DUMMY] ' : '').$data['document_title'];
        $this->setText($sheet, 'A1', $data['facility_brand']);
        $this->setText($sheet, 'A2', $data['facility_address']);
        $this->setText($sheet, 'A3', $data['facility_header_contact']);
        $this->setText($sheet, 'A4', 'Apoteker : '.$data['authority_name']);
        $this->setText($sheet, 'A5', 'SIPA : '.$data['authority_license']);
        $this->setText($sheet, 'A6', $title);
        $this->setText($sheet, 'A7', 'No.  '.$data['document_number']);
        $this->setText($sheet, 'A8', 'Yang bertanda tangan di bawah ini :');
        $this->setText($sheet, 'A9', 'Nama                    : '.$data['authority_name']);
        $this->setText($sheet, 'A10', 'Jabatan                 : '.$data['authority_position']);
        $this->setText($sheet, 'A11', 'Telp                      : '.$data['authority_phone']);
        $this->setText($sheet, 'A13', $data['intro']);
        $this->setText($sheet, 'A14', 'Nama Distributor : '.$data['supplier_name']);
        $this->setText($sheet, 'A15', 'Alamat                 : '.$data['supplier_address']);
        $this->setText($sheet, 'A16', 'Telp                      : '.$data['supplier_phone']);
        $this->setText($sheet, 'A18', $data['order_kind_label']);
        foreach (['A' => 'No', 'B' => $data['item_name_label'], 'C' => 'Zat Aktif Prekursor',
            'D' => 'Bentuk, Kekuatan', 'E' => 'Satuan', 'F' => 'Jumlah', 'G' => 'Terbilang'] as $column => $label) {
            $this->setText($sheet, $column.'19', $label);
        }
        foreach (range(0, 1) as $offset) {
            $this->fillPrecursorItemRow(
                $sheet,
                21 + $offset,
                $items[$offset] ?? null,
                $data['render_format'] === 'xlsx'
            );
        }
        $this->setText($sheet, 'A23', $data['purpose']);
        $this->setText($sheet, 'A24', 'Nama Sarana  : '.$data['facility_name']);
        $this->setText($sheet, 'A25', 'Alamat            : '.$data['facility_address']);
        $this->setText($sheet, 'E26', $data['document_date_with_city']);
        $this->setText($sheet, 'E31', $data['authority_name']);
        $this->setText($sheet, 'E32', $data['authority_license']);
        $this->addSignatureDrawing($sheet, $data['authority_signature_data_uri'], 'E27', 44, 128, 10);

        $sheet->getPageSetup()
            ->setPaperSize(PageSetup::PAPERSIZE_LETTER)
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setScale(90)
            ->setFitToWidth(1)
            ->setFitToHeight(1)
            ->setPrintArea('A1:G32')
            ->setHorizontalCentered(false);
        $sheet->getPageMargins()
            ->setTop(1)
            ->setRight(1)
            ->setBottom(1)
            ->setLeft(1.3)
            ->setHeader(0)
            ->setFooter(0);
        $sheet->setShowGridlines(true);
        $sheet->setPrintGridlines(true);
        if ($data['render_format'] === 'pdf') {
            $sheet->getPageSetup()->setFitToPage(false);
            $this->mergePdfOverflowAreas($sheet, [
                'A8:B8', 'A9:C9', 'A10:C10', 'A13:C13',
                'A14:B14', 'A15:C15', 'A16:C16', 'A18:C18',
                'A23:C23', 'A24:B24', 'A25:F25',
            ]);
            foreach (range('A', 'G') as $column) {
                $sheet->unmergeCells($column.'19:'.$column.'20');
            }
            $sheet->getRowDimension(19)->setRowHeight(25.5);
            $sheet->getRowDimension(20)->setVisible(false);
            $this->scalePdfRowsAndDrawings($sheet, 32, 0.90);
        }
    }

    /** @param array<string, int|string>|null $item */
    private function fillPrecursorItemRow(
        Worksheet $sheet,
        int $row,
        ?array $item,
        bool $numericQuantity
    ): void {
        if ($item === null) {
            foreach (range('A', 'G') as $column) {
                $this->setText($sheet, $column.$row, '');
            }

            return;
        }

        $this->setNumber($sheet, 'A'.$row, $item['number']);
        $this->setText($sheet, 'B'.$row, $item['product_name']);
        $this->setText($sheet, 'C'.$row, $item['active_ingredient']);
        $this->setText($sheet, 'D'.$row, $item['form_strength']);
        $this->setText($sheet, 'E'.$row, $item['unit']);
        $this->setQuantity($sheet, 'F'.$row, $item, $numericQuantity);
        $this->setText($sheet, 'G'.$row, $item['quantity_in_words']);
    }

    /** @param array<string, int|string> $item */
    private function setQuantity(
        Worksheet $sheet,
        string $cell,
        array $item,
        bool $numeric
    ): void {
        if ($numeric && is_numeric($item['quantity'])) {
            $sheet->setCellValueExplicit($cell, (float) $item['quantity'], DataType::TYPE_NUMERIC);
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(
                str_contains((string) $item['quantity'], '.') ? '0.######' : '0'
            );
            $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            return;
        }

        $this->setText($sheet, $cell, $item['quantity_display']);
    }

    private function setNumber(Worksheet $sheet, string $cell, int|string $value): void
    {
        $sheet->setCellValueExplicit($cell, (int) $value, DataType::TYPE_NUMERIC);
        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('0');
    }

    private function setText(Worksheet $sheet, string $cell, int|string $value): void
    {
        $sheet->setCellValueExplicit(
            $cell,
            StringHelper::sanitizeUTF8((string) $value),
            DataType::TYPE_STRING
        );
    }

    private function sheetTitle(string $variant, int $page): string
    {
        $prefix = $variant === AtlasFarmaOfficialTemplatePresenter::REGULAR ? 'SP REG' : 'SP PRE';

        return $prefix.' '.str_pad((string) $page, 3, '0', STR_PAD_LEFT);
    }

    private function retainFirstRegularCopy(Worksheet $sheet): void
    {
        foreach (iterator_to_array($sheet->getDrawingCollection()) as $drawing) {
            $coordinate = $drawing->getCoordinates();
            preg_match('/^[A-Z]+/i', $coordinate, $matches);
            $column = strtoupper($matches[0] ?? 'A');
            if (Coordinate::columnIndexFromString($column) > 5) {
                $drawing->setWorksheet(null, true);
            }
        }

        $sheet->removeColumn('F', 8);
    }

    private function addSignatureDrawing(
        Worksheet $sheet,
        mixed $dataUri,
        string $coordinate,
        int $height,
        int $maxWidth,
        int $offsetX
    ): void {
        if (! is_string($dataUri)
            || preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUri, $matches) !== 1) {
            return;
        }

        $contents = base64_decode($matches[1], true);
        $resource = $contents === false ? false : @imagecreatefromstring($contents);
        if ($resource === false) {
            return;
        }

        $drawing = new MemoryDrawing;
        $drawing->setName('Tanda Tangan Digital APJ');
        $drawing->setDescription('Tanda tangan APJ dari Canonical Regulatory Snapshot');
        $drawing->setImageResource($resource);
        $drawing->setRenderingFunction(MemoryDrawing::RENDERING_PNG);
        $drawing->setMimeType(MemoryDrawing::MIMETYPE_PNG);
        $drawing->setResizeProportional(true);
        $drawing->setHeight($height);
        if ($drawing->getWidth() > $maxWidth) {
            $drawing->setWidth($maxWidth);
        }
        $drawing->setCoordinates($coordinate);
        $drawing->setOffsetX($offsetX);
        $drawing->setOffsetY(0);
        $drawing->setWorksheet($sheet);
    }

    private function addPdfCompatibilityColumn(Worksheet $sheet): void
    {
        $sheet->setCellValueExplicit('F44', ' ', DataType::TYPE_STRING);
        $sheet->getColumnDimension('F')->setWidth(10);
        $sheet->getPageMargins()->setLeft(1.2);
        foreach (range(1, 44) as $row) {
            $style = $sheet->getStyle('F'.$row);
            foreach ([
                $style->getBorders()->getTop(),
                $style->getBorders()->getRight(),
                $style->getBorders()->getBottom(),
                $style->getBorders()->getLeft(),
            ] as $border) {
                $border->setBorderStyle(Border::BORDER_NONE);
                $border->getColor()->setARGB('FFFFFFFF');
            }
            $style->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()
                ->setARGB('FFFFFFFF');
            $style->getFont()->setSize(1)->getColor()->setARGB('FFFFFFFF');
        }
    }

    /** @param list<string> $columns */
    private function scaleColumns(Worksheet $sheet, array $columns, float $factor): void
    {
        foreach ($columns as $column) {
            $dimension = $sheet->getColumnDimension($column);
            $dimension->setWidth($dimension->getWidth() * $factor);
        }
    }

    /** @param list<string> $ranges */
    private function mergePdfOverflowAreas(Worksheet $sheet, array $ranges): void
    {
        foreach ($ranges as $range) {
            $sheet->mergeCells($range);
        }
    }

    private function scalePdfRowsAndDrawings(Worksheet $sheet, int $lastRow, float $factor): void
    {
        $defaultHeight = $sheet->getDefaultRowDimension()->getRowHeight();
        if ($defaultHeight <= 0) {
            $defaultHeight = 15;
        }

        foreach (range(1, $lastRow) as $row) {
            $dimension = $sheet->getRowDimension($row);
            if (! $dimension->getVisible()) {
                continue;
            }

            $height = $dimension->getRowHeight();
            $dimension->setRowHeight(($height > 0 ? $height : $defaultHeight) * $factor);
        }

        foreach ($sheet->getDrawingCollection() as $drawing) {
            $drawing->setHeight((int) round($drawing->getHeight() * $factor));
        }
    }

    private function scalePdfFonts(Spreadsheet $spreadsheet, float $factor): void
    {
        $scaledFonts = [];
        foreach ($spreadsheet->getCellXfCollection() as $style) {
            $font = $style->getFont();
            $fontId = spl_object_id($font);
            if (isset($scaledFonts[$fontId])) {
                continue;
            }

            $font->setSize($font->getSize() * $factor);
            $scaledFonts[$fontId] = true;
        }
    }
}
