<?php

namespace App\Services\Policy\Pricing;

use App\Models\AuditLog;
use App\Models\Sale;
use App\Models\User;
use App\Services\Master\AuditTrailService;
use App\Services\Policy\Contracts\PolicyDecision;
use App\Services\Policy\Pricing\Contracts\PricingSnapshot;

final readonly class PricingSnapshotStore
{
    public function __construct(private AuditTrailService $auditTrail) {}

    public function commit(Sale $sale, PolicyDecision $decision, User $actor): PricingSnapshot
    {
        $snapshot = PricingSnapshot::capture(
            decision: $decision->pricingDecision,
            source: [
                'policy_decision_id' => $decision->decisionId,
                'policy_snapshot_hash' => $decision->snapshotHash,
                'sale_id' => (int) $sale->id,
                'sale_number' => $sale->sale_number,
                'sale_updated_at' => $sale->updated_at?->toIso8601String(),
            ]
        );
        $this->auditTrail->record(
            event: 'pricing.decision.committed',
            action: 'committed',
            userId: (int) $actor->id,
            module: 'sales',
            auditable: $sale,
            before: null,
            after: ['pricing_snapshot' => $snapshot->toArray()],
            description: 'Immutable dynamic pricing decision snapshot committed.'
        );

        return $snapshot;
    }

    public function forSale(Sale $sale): ?PricingSnapshot
    {
        $audit = AuditLog::query()
            ->withoutGlobalScopes()
            ->where('event', 'pricing.decision.committed')
            ->where('auditable_type', Sale::class)
            ->where('auditable_id', $sale->id)
            ->latest('id')
            ->first();
        $payload = $audit?->after['pricing_snapshot'] ?? null;

        return is_array($payload) ? PricingSnapshot::fromArray($payload) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function replay(Sale $sale): ?array
    {
        return $this->forSale($sale)?->replay();
    }
}
