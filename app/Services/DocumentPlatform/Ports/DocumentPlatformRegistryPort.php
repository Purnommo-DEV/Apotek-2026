<?php

namespace App\Services\DocumentPlatform\Ports;

use App\Models\DocumentPlatformDocument;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;

interface DocumentPlatformRegistryPort
{
    /**
     * @param  array<int, array<string, mixed>>  $artifacts
     * @param  array<string, mixed>  $signatureEvidence
     */
    public function publish(
        DocumentPlatformDocument $document,
        array $artifacts,
        RegulatoryOperationContext $context,
        array $signatureEvidence
    ): int;

    public function recordActivity(
        int $registryId,
        string $action,
        string $format,
        RegulatoryOperationContext $context,
        array $metadata = []
    ): void;

    /** @param array<string, mixed> $payload */
    public function recordEvidence(
        int $registryId,
        string $evidenceType,
        array $payload,
        RegulatoryOperationContext $context
    ): void;

    public function archive(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context,
        ?string $reason = null
    ): void;
}
