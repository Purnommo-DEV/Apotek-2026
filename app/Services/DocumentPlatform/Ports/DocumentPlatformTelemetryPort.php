<?php

namespace App\Services\DocumentPlatform\Ports;

use App\Services\Regulatory\Contracts\RegulatoryOperationContext;

interface DocumentPlatformTelemetryPort
{
    /** @param array<string, mixed> $payload */
    public function record(
        string $operation,
        string $result,
        int $durationMs,
        RegulatoryOperationContext $context,
        array $payload = []
    ): void;
}
