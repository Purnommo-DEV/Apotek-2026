<?php

namespace App\Services\DocumentPlatform\Contracts;

use App\Services\Regulatory\Contracts\CanonicalRegulatorySnapshot;

final readonly class OperationalPurchaseOrderDocumentPlan
{
    /**
     * @param  array<string, mixed>  $resolution
     */
    public function __construct(
        public CanonicalRegulatorySnapshot $snapshot,
        public array $resolution
    ) {}
}
