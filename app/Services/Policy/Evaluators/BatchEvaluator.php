<?php

namespace App\Services\Policy\Evaluators;

use App\Enums\PolicyEvaluationResult;
use App\Services\Policy\Adapters\InventoryPolicyAdapter;
use App\Services\Policy\Adapters\SystemSettingPolicyAdapter;
use App\Services\Policy\Batch\BatchHealthPolicy;
use App\Services\Policy\Contracts\PolicyCandidate;
use App\Services\Policy\Contracts\PolicyContext;
use App\Services\Policy\Contracts\PolicyEvaluator;
use App\Services\Policy\Contracts\PolicyReason;
use App\Services\Policy\Contracts\PolicyVersion;

final readonly class BatchEvaluator implements PolicyEvaluator
{
    public function __construct(
        private InventoryPolicyAdapter $inventory,
        private SystemSettingPolicyAdapter $settings,
        private BatchHealthPolicy $healthPolicy
    ) {}

    public function name(): string
    {
        return 'batch';
    }

    public function evaluate(PolicyContext $context, array $candidates = []): PolicyCandidate
    {
        $branchId = (int) ($context->request->scope['branch_id'] ?? 0);
        $warehouseId = isset($context->request->scope['warehouse_id'])
            ? (int) $context->request->scope['warehouse_id']
            : null;
        $policy = $this->settings->compatibilityPolicy();
        $approvalContext = (bool) ($context->request->operationalContext['approval_context'] ?? false);
        $lines = [];
        $reasons = [];
        $healthDecisions = [];

        foreach ($context->request->lines as $index => $line) {
            $lineId = (string) ($line['line_id'] ?? $index);
            $medicineId = (int) ($line['medicine_id'] ?? 0);
            $requested = round((float) ($line['base_quantity'] ?? $line['quantity'] ?? 0), 2);

            if ($medicineId <= 0 || $requested <= 0) {
                continue;
            }

            if ($this->usesExplicitSource($context->request->intent, $line)) {
                $health = $this->healthPolicy->decide(
                    array_replace($line, (array) ($line['lifecycle_facts'] ?? [])),
                    $context->request->effectiveAt
                );
                $allocation = [
                    'medicine_stock_id' => isset($line['medicine_stock_id']) ? (int) $line['medicine_stock_id'] : null,
                    'stock_identity' => $line['stock_identity'] ?? null,
                    'batch_number' => $line['batch_number'] ?? null,
                    'expired_at' => $line['expired_at'] ?? null,
                    'warehouse_id' => $line['warehouse_id'] ?? $warehouseId,
                    'base_quantity' => $requested,
                    'synthetic' => false,
                    'health' => $health,
                ];
                $lines[] = [
                    'line_id' => $lineId,
                    'medicine_id' => $medicineId,
                    'strategy' => 'explicit_source',
                    'explicit_source' => true,
                    'requested_base_quantity' => $requested,
                    'allocated_base_quantity' => $requested,
                    'shortage' => 0.0,
                    'allocations' => [$allocation],
                    'eligible_candidates' => [$allocation],
                    'rejected_candidates' => [],
                    'reservation_token' => null,
                    'revalidation_token' => $context->factFingerprint,
                ];
                $reasons[] = new PolicyReason(
                    code: 'BATCH.EXPLICIT_SOURCE_PRESERVED',
                    severity: 'info',
                    blocking: false,
                    messageKey: 'policy.batch.explicit_source_preserved',
                    subject: ['line_id' => $lineId, 'medicine_id' => $medicineId],
                    policyId: 'ERP-V2-COMPATIBILITY.BATCH',
                    policyVersion: '2.0.0'
                );
                $healthDecisions[$lineId] = [$health];

                continue;
            }

            $medicine = $this->inventory->medicine($medicineId);
            $eligible = $this->inventory->fefoCandidates($branchId, $medicine, $warehouseId);
            $remaining = $requested;
            $allocations = [];

            foreach ($eligible as $stock) {
                if ($remaining <= 0) {
                    break;
                }

                $taken = min((float) $stock['quantity'], $remaining);
                if ($taken <= 0) {
                    continue;
                }

                $allocation = $stock;
                $allocation['base_quantity'] = round($taken, 2);
                $allocation['synthetic'] = false;
                $allocation['health'] = $this->healthPolicy->decide(
                    $allocation,
                    $context->request->effectiveAt
                );
                $allocations[] = $allocation;
                $remaining = round($remaining - $taken, 2);
            }

            if ($remaining > 0 && (
                $policy['stock_minus_policy'] === 'allow'
                || ($policy['stock_minus_policy'] === 'approval' && $approvalContext)
            )) {
                $allocation = $this->inventory->stockMinusCandidate($branchId, $medicine, $remaining);
                $allocation['base_quantity'] = $remaining;
                $allocations[] = $allocation;
                $remaining = 0.0;
            }

            $allocated = round(array_sum(array_map(
                fn (array $allocation): float => (float) $allocation['base_quantity'],
                $allocations
            )), 2);
            $lines[] = [
                'line_id' => $lineId,
                'medicine_id' => $medicineId,
                'strategy' => 'fefo',
                'explicit_source' => false,
                'requested_base_quantity' => $requested,
                'allocated_base_quantity' => $allocated,
                'shortage' => max(round($requested - $allocated, 2), 0),
                'allocations' => $allocations,
                'eligible_candidates' => $eligible,
                'rejected_candidates' => [],
                'reservation_token' => null,
                'revalidation_token' => $context->factFingerprint,
            ];
            $healthDecisions[$lineId] = array_values(array_map(
                static fn (array $allocation): array => (array) ($allocation['health'] ?? []),
                $allocations
            ));
            $reasons[] = new PolicyReason(
                code: 'BATCH.FEFO_SELECTED',
                severity: 'info',
                blocking: false,
                messageKey: 'policy.batch.fefo_selected',
                subject: ['line_id' => $lineId, 'medicine_id' => $medicineId],
                parameters: ['allocation_count' => count($allocations)],
                policyId: 'ERP-V2-COMPATIBILITY.BATCH',
                policyVersion: '2.0.0'
            );
        }

        return new PolicyCandidate(
            evaluator: $this->name(),
            domain: 'batch',
            priority: 30,
            result: PolicyEvaluationResult::Allowed,
            effects: [
                'batch_decision' => [
                    'strategy' => 'erp_v2_compatible',
                    'strategy_version' => '2.0.0',
                    'lines' => $lines,
                    'fact_fingerprint' => $context->factFingerprint,
                    'expired_stock_allowed' => false,
                    'automatic_near_expiry_discount' => false,
                    'mutation_performed' => false,
                    'health_decisions' => $healthDecisions,
                    'lifecycle_version' => $this->healthPolicy
                        ->version($context->request->effectiveAt)
                        ->toArray(),
                ],
            ],
            reasons: $reasons,
            versions: [
                PolicyVersion::compatibility('batch'),
                $this->healthPolicy->version($context->request->effectiveAt),
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private function usesExplicitSource(string $intent, array $line): bool
    {
        return (bool) ($line['explicit_source'] ?? false)
            || isset($line['medicine_stock_id'])
            || in_array($intent, [
                'transfer',
                'receive',
                'supplier_return',
                'sales_return',
                'stock_adjustment',
                'stock_opname',
            ], true);
    }
}
