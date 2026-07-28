<?php

namespace App\Services\Regulatory\Infrastructure;

use App\Models\RegulatoryOperationMetric;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Ports\RegulatoryTelemetryPort;
use Illuminate\Support\Facades\Log;

final class LaravelRegulatoryTelemetryAdapter implements RegulatoryTelemetryPort
{
    public function record(
        string $operation,
        string $result,
        int $durationMs,
        RegulatoryOperationContext $context,
        array $payload = []
    ): void {
        $attributes = [
            'operation' => $operation,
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
                'warning_threshold_exceeded' => $durationMs > (int) config(
                    'regulatory.performance.warning_duration_ms',
                    500
                ),
                ...($payload['metadata'] ?? []),
            ],
        ];

        RegulatoryOperationMetric::query()->create($attributes);
        Log::channel('regulatory')->info('regulatory.metric', $attributes);
    }
}
