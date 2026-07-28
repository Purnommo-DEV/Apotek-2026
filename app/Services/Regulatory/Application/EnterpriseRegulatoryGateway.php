<?php

namespace App\Services\Regulatory\Application;

use App\Models\PurchaseOrder;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Contracts\RegulatoryPlanningResult;
use App\Services\Regulatory\Core\CanonicalRegulatorySnapshotFactory;
use App\Services\Regulatory\Core\EnterpriseRegulatoryResolver;
use App\Services\Regulatory\Core\RegulatoryPackageBuilder;
use App\Services\Regulatory\Core\SnapshotContractValidator;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Infrastructure\RegulatoryPackageRepository;
use App\Services\Regulatory\Ports\RegulatoryAuditPort;
use App\Services\Regulatory\Ports\RegulatoryRuleProvider;
use App\Services\Regulatory\Ports\RegulatorySourceSnapshotProvider;
use App\Services\Regulatory\Ports\RegulatoryTelemetryPort;
use Throwable;

final readonly class EnterpriseRegulatoryGateway
{
    public function __construct(
        private RegulatoryAuthorizationService $authorization,
        private RegulatorySourceSnapshotProvider $sourceProvider,
        private SnapshotContractValidator $snapshotValidator,
        private RegulatoryRuleProvider $ruleProvider,
        private EnterpriseRegulatoryResolver $resolver,
        private RegulatoryPackageBuilder $packageBuilder,
        private CanonicalRegulatorySnapshotFactory $snapshotFactory,
        private RegulatoryPackageRepository $packageRepository,
        private RegulatoryAuditPort $audit,
        private RegulatoryTelemetryPort $telemetry
    ) {}

    public function planPurchaseOrder(
        int $purchaseOrderId,
        RegulatoryOperationContext $context
    ): RegulatoryPlanningResult {
        $startedAt = hrtime(true);

        try {
            $this->authorization->authorize($context);
            $source = $this->sourceProvider->capture($purchaseOrderId, $context);
            $this->snapshotValidator->validate($source);
            $rules = $this->ruleProvider->forSnapshot($source);
            $resolution = $this->resolver->resolve($source, $rules);
            $package = null;
            $canonicalSnapshot = null;
            $storedPackage = null;

            if (! $resolution->isBlocked()) {
                $package = $this->packageBuilder->build($source, $resolution, $context);
                $canonicalSnapshot = $this->snapshotFactory->make($source, $resolution, $package);
                if (! $canonicalSnapshot->verifyIntegrity()) {
                    throw new RegulatoryException(
                        'REG.SNAPSHOT.INTEGRITY_FAILED',
                        'The canonical regulatory snapshot failed its integrity check.'
                    );
                }

                if ($this->shouldPersist($context)) {
                    $storedPackage = $this->packageRepository->persist(
                        $source,
                        $resolution,
                        $package,
                        $canonicalSnapshot,
                        $context
                    );
                }
            }

            $durationMs = $this->durationMs($startedAt);
            $result = $resolution->isBlocked() ? 'blocked' : 'success';
            $payload = [
                'source_type' => PurchaseOrder::class,
                'source_id' => $purchaseOrderId,
                'source_snapshot_hash' => $source->sourceHash,
                'resolution_id' => $resolution->resolutionId,
                'resolution_hash' => $resolution->resolutionHash,
                'rule_set_hash' => $resolution->ruleSetHash,
                'package_uid' => $package?->packageUid,
                'package_model_id' => $storedPackage?->id,
                'document_count' => count($resolution->documentPlans),
                'line_count' => count($source->lines),
                'blockers' => $resolution->blockers,
            ];
            $this->audit->record(
                $resolution->isBlocked()
                    ? 'regulatory.resolution.blocked'
                    : 'regulatory.package.planned',
                $result,
                $context,
                $payload
            );
            $this->telemetry->record('resolve_package_snapshot', $result, $durationMs, $context, $payload);

            return new RegulatoryPlanningResult(
                source: $source,
                resolution: $resolution,
                package: $package,
                canonicalSnapshot: $canonicalSnapshot
            );
        } catch (Throwable $exception) {
            $reasonCode = $exception instanceof RegulatoryException
                ? $exception->reasonCode
                : 'REG.RUNTIME.ERROR';
            $payload = [
                'source_type' => PurchaseOrder::class,
                'source_id' => $purchaseOrderId,
                'error_code' => $reasonCode,
                'metadata' => ['exception' => $exception::class],
            ];
            $this->audit->record('regulatory.operation.failed', 'failed', $context, $payload);
            $this->telemetry->record(
                'resolve_package_snapshot',
                'error',
                $this->durationMs($startedAt),
                $context,
                $payload
            );

            throw $exception;
        }
    }

    private function shouldPersist(RegulatoryOperationContext $context): bool
    {
        if (array_key_exists('persist', $context->options)) {
            return (bool) $context->options['persist'];
        }

        return in_array($context->mode, ['shadow', 'generate', 'replay'], true);
    }

    private function durationMs(int $startedAt): int
    {
        return max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }
}
