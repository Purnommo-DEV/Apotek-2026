<?php

namespace App\Services\Regulatory\Application;

use App\Enums\RegulatoryShadowStatus;
use App\Models\RegulatoryShadowComparison;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Contracts\RegulatoryPlanningResult;
use App\Services\Regulatory\Contracts\RegulatoryShadowResult;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Infrastructure\LegacyProcurementLetterAdapter;
use App\Services\Regulatory\Ports\RegulatoryAuditPort;
use App\Services\Regulatory\Ports\RegulatoryTelemetryPort;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;

final readonly class RegulatoryShadowService
{
    public function __construct(
        private EnterpriseRegulatoryGateway $gateway,
        private LegacyProcurementLetterAdapter $legacyAdapter,
        private RegulatoryAuditPort $audit,
        private RegulatoryTelemetryPort $telemetry
    ) {}

    public function comparePurchaseOrder(
        int $purchaseOrderId,
        RegulatoryOperationContext $context
    ): RegulatoryShadowResult {
        if ($context->mode !== 'shadow' || ! config('regulatory.shadow_enabled', true)) {
            throw new RegulatoryException(
                'REG.SHADOW.DISABLED',
                'Regulatory shadow comparison is not enabled for this operation.'
            );
        }

        $startedAt = hrtime(true);
        $planning = $this->gateway->planPurchaseOrder($purchaseOrderId, $context);
        $legacy = $this->legacyAdapter->inspect($planning->source);
        $target = $this->targetProjection($planning);
        $differences = $this->differences($legacy, $target);
        $status = $planning->isBlocked()
            ? RegulatoryShadowStatus::Blocked
            : ($differences === [] ? RegulatoryShadowStatus::Match : RegulatoryShadowStatus::Mismatch);
        $durationMs = max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));
        $legacyFingerprint = RegulatoryPayloadHasher::hash($legacy);
        $targetFingerprint = RegulatoryPayloadHasher::hash($target);
        $comparisonUid = 'RSC-'.strtoupper(substr(RegulatoryPayloadHasher::hash([
            'source_snapshot_hash' => $planning->source->sourceHash,
            'legacy_fingerprint' => $legacyFingerprint,
            'target_fingerprint' => $targetFingerprint,
        ]), 0, 24));

        if ((bool) ($context->options['persist_shadow'] ?? true)) {
            RegulatoryShadowComparison::query()->firstOrCreate([
                'source_snapshot_hash' => $planning->source->sourceHash,
                'legacy_fingerprint' => $legacyFingerprint,
                'target_fingerprint' => $targetFingerprint,
            ], [
                'comparison_uid' => $comparisonUid,
                'source_type' => $planning->source->sourceType,
                'source_id' => $planning->source->sourceId,
                'source_number' => $planning->source->sourceNumber,
                'rule_set_hash' => $planning->resolution->ruleSetHash,
                'status' => $status->value,
                'legacy_result' => $legacy,
                'target_result' => $target,
                'differences' => $differences,
                'correlation_id' => $context->correlationId,
                'actor_type' => $context->actorType(),
                'actor_identifier' => $context->actorIdentifier(),
                'actor_user_id' => $context->actorUserId(),
                'duration_ms' => $durationMs,
                'compared_at' => now(),
                'metadata' => [
                    'authoritative' => false,
                    'official_number_allocated' => false,
                    'artifact_created' => false,
                ],
            ]);
        }

        $payload = [
            'source_type' => $planning->source->sourceType,
            'source_id' => $planning->source->sourceId,
            'package_uid' => $planning->package?->packageUid,
            'document_count' => count($planning->resolution->documentPlans),
            'line_count' => count($planning->source->lines),
            'metadata' => [
                'comparison_uid' => $comparisonUid,
                'difference_count' => count($differences),
                'shadow_status' => $status->value,
            ],
        ];
        $this->audit->record('regulatory.shadow.compared', 'compared', $context, $payload);
        $this->telemetry->record('shadow_compare', $status->value, $durationMs, $context, $payload);

        return new RegulatoryShadowResult(
            comparisonUid: $comparisonUid,
            status: $status->value,
            legacy: $legacy,
            target: $target,
            differences: $differences,
            durationMs: $durationMs
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function targetProjection(RegulatoryPlanningResult $planning): array
    {
        $lineIds = collect($planning->source->lines)->pluck('line_id')->sort()->values()->all();

        return [
            'status' => $planning->resolution->status,
            'categories' => collect($planning->resolution->lineDecisions)
                ->pluck('regulatoryCategoryCode')
                ->unique()
                ->sort()
                ->values()
                ->all(),
            'documents' => collect($planning->resolution->documentPlans)
                ->pluck('documentTypeCode')
                ->sort()
                ->values()
                ->all(),
            'line_routes' => collect($planning->resolution->lineDecisions)
                ->mapWithKeys(fn ($decision): array => [
                    $decision->lineId => $decision->regulatoryCategoryCode,
                ])
                ->sortKeys()
                ->all(),
            'document_count' => count($planning->resolution->documentPlans),
            'line_ids' => $lineIds,
            'blockers' => collect($planning->resolution->blockers)
                ->pluck('code')
                ->filter()
                ->sort()
                ->values()
                ->all(),
            'coverage' => $planning->resolution->coverage,
            'resolution_id' => $planning->resolution->resolutionId,
            'package_uid' => $planning->package?->packageUid,
            'snapshot_uid' => $planning->canonicalSnapshot?->snapshotUid,
        ];
    }

    /**
     * @param  array<string, mixed>  $legacy
     * @param  array<string, mixed>  $target
     * @return list<array{path: string, legacy: mixed, target: mixed}>
     */
    private function differences(array $legacy, array $target): array
    {
        $differences = [];
        foreach (['status', 'categories', 'documents', 'line_routes', 'document_count', 'line_ids'] as $path) {
            $legacyValue = RegulatoryPayloadHasher::canonicalize($legacy[$path] ?? null);
            $targetValue = RegulatoryPayloadHasher::canonicalize($target[$path] ?? null);
            if ($legacyValue !== $targetValue) {
                $differences[] = [
                    'path' => $path,
                    'legacy' => $legacyValue,
                    'target' => $targetValue,
                ];
            }
        }

        return $differences;
    }
}
