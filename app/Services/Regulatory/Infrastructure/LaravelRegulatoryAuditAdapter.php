<?php

namespace App\Services\Regulatory\Infrastructure;

use App\Models\RegulatoryDocumentPackage as RegulatoryDocumentPackageModel;
use App\Services\Master\AuditTrailService;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Ports\RegulatoryAuditPort;
use Illuminate\Support\Facades\Log;

final readonly class LaravelRegulatoryAuditAdapter implements RegulatoryAuditPort
{
    public function __construct(private AuditTrailService $auditTrailService) {}

    public function record(
        string $event,
        string $action,
        RegulatoryOperationContext $context,
        array $payload
    ): void {
        $auditable = isset($payload['package_model_id'])
            ? RegulatoryDocumentPackageModel::query()->find($payload['package_model_id'])
            : null;
        $after = [
            ...$payload,
            'actor' => $context->actor,
            'request_id' => $context->requestId,
            'correlation_id' => $context->correlationId,
            'intent' => $context->intent,
            'mode' => $context->mode,
        ];

        $this->auditTrailService->record(
            $event,
            $action,
            $context->actorUserId(),
            'regulatory',
            $auditable,
            null,
            $after,
            'Regulatory '.$action.' ['.$context->correlationId.']'
        );
        Log::channel('regulatory')->info($event, $after);
    }
}
