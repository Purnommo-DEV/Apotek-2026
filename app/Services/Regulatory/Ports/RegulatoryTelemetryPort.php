<?php

namespace App\Services\Regulatory\Ports;

use App\Services\Regulatory\Contracts\RegulatoryOperationContext;

interface RegulatoryTelemetryPort
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function record(
        string $operation,
        string $result,
        int $durationMs,
        RegulatoryOperationContext $context,
        array $payload = []
    ): void;
}
