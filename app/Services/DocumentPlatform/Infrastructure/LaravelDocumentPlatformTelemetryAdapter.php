<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use App\Models\RegulatoryOperationMetric;
use App\Services\DocumentPlatform\Ports\DocumentPlatformTelemetryPort;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use Illuminate\Support\Facades\Log;

final class LaravelDocumentPlatformTelemetryAdapter implements DocumentPlatformTelemetryPort
{
    public function record(
        string $operation,
        string $result,
        int $durationMs,
        RegulatoryOperationContext $context,
        array $payload = []
    ): void {
        $attributes = [
            'operation' => 'document_platform.'.$operation,
            'result' => $result,
            'duration_ms' => max(0, $durationMs),
            'source_type' => $payload['source_type'] ?? null,
            'source_id' => isset($payload['source_id']) ? (string) $payload['source_id'] : null,
            'package_uid' => $payload['package_uid'] ?? null,
            'document_type_code' => $payload['document_type_code'] ?? null,
            'error_code' => $payload['error_code'] ?? null,
            'correlation_id' => $context->correlationId,
            'actor_type' => $context->actorType(),
            'document_count' => (int) ($payload['document_count'] ?? 0),
            'line_count' => (int) ($payload['line_count'] ?? 0),
            'measured_at' => now(),
            'metadata' => [
                'request_id' => $context->requestId,
                'intent' => $context->intent,
                'mode' => $context->mode,
                ...($payload['metadata'] ?? []),
            ],
        ];

        RegulatoryOperationMetric::query()->create($attributes);
        Log::channel('regulatory')->info('document_platform.metric', $attributes);
    }
}
