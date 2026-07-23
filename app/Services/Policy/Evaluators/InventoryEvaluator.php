<?php

namespace App\Services\Policy\Evaluators;

use App\Enums\PolicyEvaluationResult;
use App\Services\Policy\Adapters\InventoryPolicyAdapter;
use App\Services\Policy\Adapters\SystemSettingPolicyAdapter;
use App\Services\Policy\Contracts\PolicyCandidate;
use App\Services\Policy\Contracts\PolicyContext;
use App\Services\Policy\Contracts\PolicyEvaluator;
use App\Services\Policy\Contracts\PolicyReason;
use App\Services\Policy\Contracts\PolicyVersion;

final readonly class InventoryEvaluator implements PolicyEvaluator
{
    public function __construct(
        private InventoryPolicyAdapter $inventory,
        private SystemSettingPolicyAdapter $settings
    ) {}

    public function name(): string
    {
        return 'inventory';
    }

    public function evaluate(PolicyContext $context, array $candidates = []): PolicyCandidate
    {
        $branchId = (int) ($context->request->scope['branch_id'] ?? 0);
        $warehouseId = isset($context->request->scope['warehouse_id'])
            ? (int) $context->request->scope['warehouse_id']
            : null;
        $policy = $this->settings->compatibilityPolicy();
        $approvalContext = (bool) ($context->request->operationalContext['approval_context'] ?? false);
        $sourceSnapshot = (bool) ($context->request->operationalContext['source_snapshot'] ?? false)
            || (bool) ($context->request->operationalContext['simulation_snapshot'] ?? false);
        $result = PolicyEvaluationResult::Allowed;
        $lines = [];
        $reasons = [];
        $restrictions = [];

        foreach ($context->request->lines as $index => $line) {
            $medicineId = (int) ($line['medicine_id'] ?? 0);
            if ($medicineId <= 0 || $branchId <= 0) {
                continue;
            }

            $requested = round((float) ($line['base_quantity'] ?? $line['quantity'] ?? 0), 2);
            if ($sourceSnapshot) {
                $availability = [
                    'on_hand' => round((float) ($line['source_on_hand'] ?? $requested), 2),
                    'reserved' => 0.0,
                    'available' => round((float) ($line['source_available'] ?? $requested), 2),
                ];
            } else {
                $medicine = $this->inventory->medicine($medicineId);
                $availability = $this->inventory->availability($branchId, $medicine, $warehouseId);
            }
            $shortage = max(round($requested - (float) $availability['available'], 2), 0);
            $lineId = (string) ($line['line_id'] ?? $index);

            $lines[] = [
                'line_id' => $lineId,
                'medicine_id' => $medicineId,
                'requested' => $requested,
                'on_hand' => round((float) $availability['on_hand'], 2),
                'reserved' => round((float) $availability['reserved'], 2),
                'available' => round((float) $availability['available'], 2),
                'shortage' => $shortage,
            ];

            if ($shortage <= 0) {
                continue;
            }

            $stockMinusPolicy = (string) $policy['stock_minus_policy'];
            if ($stockMinusPolicy === 'allow' || ($stockMinusPolicy === 'approval' && $approvalContext)) {
                $reasons[] = new PolicyReason(
                    code: 'INVENTORY.STOCK_MINUS_COMPATIBILITY_ALLOWED',
                    severity: 'warning',
                    blocking: false,
                    messageKey: 'policy.inventory.stock_minus_compatibility_allowed',
                    subject: ['line_id' => $lineId, 'medicine_id' => $medicineId],
                    parameters: ['shortage' => $shortage],
                    policyId: 'ERP-V2-COMPATIBILITY.INVENTORY',
                    policyVersion: '2.0.0'
                );

                continue;
            }

            $result = $stockMinusPolicy === 'approval'
                ? PolicyEvaluationResult::RequiresApproval
                : PolicyEvaluationResult::Denied;
            $restriction = [
                'code' => $stockMinusPolicy === 'approval'
                    ? 'APPROVAL.STOCK_MINUS_REQUIRED'
                    : 'INVENTORY.INSUFFICIENT_AVAILABLE',
                'severity' => 'error',
                'blocking' => true,
                'message_key' => $stockMinusPolicy === 'approval'
                    ? 'policy.approval.stock_minus_required'
                    : 'policy.inventory.insufficient_available',
                'subject' => ['line_id' => $lineId, 'medicine_id' => $medicineId],
                'parameters' => [
                    'requested' => $requested,
                    'available' => $availability['available'],
                    'shortage' => $shortage,
                ],
                'policy_id' => 'ERP-V2-COMPATIBILITY.INVENTORY',
                'policy_version' => '2.0.0',
                'acknowledgement_required' => false,
            ];
            $restrictions[] = $restriction;
            $reasons[] = new PolicyReason(
                code: $restriction['code'],
                severity: 'error',
                blocking: true,
                messageKey: $restriction['message_key'],
                subject: $restriction['subject'],
                parameters: $restriction['parameters'],
                policyId: $restriction['policy_id'],
                policyVersion: $restriction['policy_version']
            );
        }

        if ($reasons === []) {
            $reasons[] = new PolicyReason(
                code: 'INVENTORY.V2_AVAILABILITY_EVALUATED',
                severity: 'info',
                blocking: false,
                messageKey: 'policy.inventory.v2_availability_evaluated',
                policyId: 'ERP-V2-COMPATIBILITY.INVENTORY',
                policyVersion: '2.0.0'
            );
        }

        return new PolicyCandidate(
            evaluator: $this->name(),
            domain: 'inventory',
            priority: 20,
            result: $result,
            effects: [
                'inventory_decision' => [
                    'lines' => $lines,
                    'stock_minus_policy' => $policy['stock_minus_policy'],
                    'revalidation_required' => $context->request->mode->isCommittable(),
                    'mutation_performed' => false,
                ],
            ],
            reasons: $reasons,
            versions: [PolicyVersion::compatibility('inventory')],
            restrictions: $restrictions
        );
    }
}
