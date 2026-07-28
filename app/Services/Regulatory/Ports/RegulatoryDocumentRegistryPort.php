<?php

namespace App\Services\Regulatory\Ports;

use App\Services\Regulatory\Contracts\RegulatoryOperationContext;

interface RegulatoryDocumentRegistryPort
{
    /**
     * @param  array<string, mixed>  $document
     */
    public function register(array $document, RegulatoryOperationContext $context): int;

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function recordActivity(
        int $registryId,
        string $action,
        string $status,
        RegulatoryOperationContext $context,
        array $metadata = []
    ): void;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordEvidence(
        int $registryId,
        string $evidenceType,
        array $payload,
        RegulatoryOperationContext $context
    ): void;
}
