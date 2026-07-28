<?php

namespace App\Services\Regulatory\Ports;

use Carbon\CarbonInterface;

interface RegulatoryDocumentNumberPort
{
    public function preview(
        string $documentTypeCode,
        CarbonInterface $date,
        ?int $branchId = null
    ): string;

    public function allocate(
        string $documentTypeCode,
        CarbonInterface $date,
        ?int $branchId = null
    ): string;
}
