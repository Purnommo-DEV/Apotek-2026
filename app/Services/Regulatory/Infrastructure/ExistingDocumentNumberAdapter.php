<?php

namespace App\Services\Regulatory\Infrastructure;

use App\Services\Foundation\DocumentNumberService;
use App\Services\Regulatory\Ports\RegulatoryDocumentNumberPort;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

final readonly class ExistingDocumentNumberAdapter implements RegulatoryDocumentNumberPort
{
    public function __construct(private DocumentNumberService $documentNumberService) {}

    public function preview(
        string $documentTypeCode,
        CarbonInterface $date,
        ?int $branchId = null
    ): string {
        return $this->documentNumberService->preview($this->numberType($documentTypeCode), $date);
    }

    public function allocate(
        string $documentTypeCode,
        CarbonInterface $date,
        ?int $branchId = null
    ): string {
        return $this->documentNumberService->generate($this->numberType($documentTypeCode), $date);
    }

    private function numberType(string $documentTypeCode): string
    {
        return 'regulatory.'.Str::of($documentTypeCode)
            ->lower()
            ->replace('_', '-')
            ->toString();
    }
}
