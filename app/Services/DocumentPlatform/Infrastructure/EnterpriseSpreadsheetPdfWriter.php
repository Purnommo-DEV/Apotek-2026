<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Pdf\Tcpdf;

final class EnterpriseSpreadsheetPdfWriter extends Tcpdf
{
    private string $footerLabel = '';

    private string $pageLabel = 'Halaman';

    private string $ofLabel = 'dari';

    private float $cellHeightRatio = 1.25;

    public function __construct(Spreadsheet $spreadsheet)
    {
        parent::__construct($spreadsheet);
        $this->writeFooter = true;
    }

    public function configureFooter(string $footerLabel, string $pageLabel, string $ofLabel): self
    {
        $this->footerLabel = $footerLabel;
        $this->pageLabel = $pageLabel;
        $this->ofLabel = $ofLabel;

        return $this;
    }

    public function disableFooter(): self
    {
        $this->writeFooter = false;

        return $this;
    }

    public function configureCellHeightRatio(float $ratio): self
    {
        if ($ratio > 0) {
            $this->cellHeightRatio = $ratio;
        }

        return $this;
    }

    /**
     * @param  array<int, float>|string  $paperSize
     */
    protected function createExternalWriterInstance(
        string $orientation,
        string $unit,
        $paperSize
    ): \TCPDF {
        return new class($orientation, $unit, $paperSize, $this->footerLabel, $this->pageLabel, $this->ofLabel, $this->cellHeightRatio) extends \TCPDF
        {
            /**
             * @param  array<int, float>|string  $paperSize
             */
            public function __construct(
                string $orientation,
                string $unit,
                array|string $paperSize,
                private readonly string $footerLabel,
                private readonly string $pageLabel,
                private readonly string $ofLabel,
                float $cellHeightRatio
            ) {
                parent::__construct($orientation, $unit, $paperSize, true, 'UTF-8', false);
                $this->setCellHeightRatio($cellHeightRatio);
            }

            public function Footer(): void
            {
                $this->SetY(-18);
                $this->SetFont('dejavusans', '', 7);
                $this->SetTextColor(100, 116, 139);
                $this->Cell(0, 8, $this->footerLabel, 0, 0, 'L');
                $this->SetY(-18);
                $this->Cell(
                    0,
                    8,
                    $this->pageLabel.' '.$this->getAliasNumPage()
                        .' '.$this->ofLabel.' '.$this->getAliasNbPages(),
                    0,
                    0,
                    'R'
                );
            }
        };
    }
}
