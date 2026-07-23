<?php

namespace App\Services\Policy\Evaluators;

use App\Enums\PolicyEvaluationResult;
use App\Services\Policy\Adapters\ApprovalPolicyAdapter;
use App\Services\Policy\Contracts\PolicyCandidate;
use App\Services\Policy\Contracts\PolicyContext;
use App\Services\Policy\Contracts\PolicyEvaluator;
use App\Services\Policy\Contracts\PolicyReason;
use App\Services\Policy\Contracts\PolicyVersion;

final readonly class ApprovalEvaluator implements PolicyEvaluator
{
    public function __construct(private ApprovalPolicyAdapter $approval) {}

    public function name(): string
    {
        return 'approval';
    }

    public function evaluate(PolicyContext $context, array $candidates = []): PolicyCandidate
    {
        $requiresApproval = collect($candidates)->contains(
            fn (PolicyCandidate $candidate): bool => $candidate->result === PolicyEvaluationResult::RequiresApproval
        );
        $approvalContext = (bool) ($context->request->operationalContext['approval_context'] ?? false);
        [$module, $action] = $this->approvalTarget($context, $candidates);
        $requirement = $this->approval->requirement(
            $module,
            $action,
            isset($context->request->actor['id']) ? (int) $context->request->actor['id'] : null
        );
        $directPermission = $this->hasDirectApprovalPermission($context, $module);
        $requirement['required'] = $requiresApproval;
        $requirement['approval_context'] = $approvalContext;
        $requirement['actor_can_approve'] = (bool) $requirement['actor_can_approve'] || $directPermission;
        $requirement['request_created'] = false;

        $result = $requiresApproval && ! $approvalContext
            ? PolicyEvaluationResult::RequiresApproval
            : PolicyEvaluationResult::Allowed;

        return new PolicyCandidate(
            evaluator: $this->name(),
            domain: 'approval',
            priority: 70,
            result: $result,
            effects: ['approval_decision' => $requirement],
            reasons: [
                new PolicyReason(
                    code: $requiresApproval
                        ? 'APPROVAL.EXISTING_MATRIX_REQUIRED'
                        : 'APPROVAL.NOT_REQUIRED',
                    severity: $requiresApproval ? 'warning' : 'info',
                    blocking: $requiresApproval && ! $approvalContext,
                    messageKey: $requiresApproval
                        ? 'policy.approval.existing_matrix_required'
                        : 'policy.approval.not_required',
                    parameters: ['module' => $module, 'action' => $action],
                    policyId: 'ERP-V2-COMPATIBILITY.APPROVAL',
                    policyVersion: '2.0.0'
                ),
            ],
            versions: [PolicyVersion::compatibility('approval')]
        );
    }

    /**
     * @param  list<PolicyCandidate>  $candidates
     * @return array{0: string|null, 1: string|null}
     */
    private function approvalTarget(PolicyContext $context, array $candidates): array
    {
        $module = $context->request->operationalContext['approval_module'] ?? null;
        $action = $context->request->operationalContext['approval_action'] ?? null;

        if ($module !== null && $action !== null) {
            return [(string) $module, (string) $action];
        }

        foreach ($candidates as $candidate) {
            foreach ($candidate->reasons as $reason) {
                if ($reason->code === 'APPROVAL.STOCK_MINUS_REQUIRED') {
                    return ['inventory', 'stock-minus'];
                }

                if ($reason->code === 'APPROVAL.PRESCRIPTION_REQUIRED') {
                    return ['sales', 'prescription-product'];
                }

                if ($reason->code === 'APPROVAL.PRICING_REQUIRED') {
                    $approval = collect($candidate->effects['pricing_decision']['lines'] ?? [])
                        ->first(fn (array $line): bool => (bool) ($line['approval']['required'] ?? false))['approval']
                        ?? [];

                    return [
                        (string) ($approval['module'] ?? 'sales'),
                        (string) ($approval['action'] ?? 'large-discount'),
                    ];
                }
            }
        }

        return [null, null];
    }

    private function hasDirectApprovalPermission(PolicyContext $context, ?string $module): bool
    {
        $permissions = array_map('strval', $context->request->actor['permissions'] ?? []);

        return match ($module) {
            'inventory' => in_array('stocks.approve', $permissions, true),
            'sales' => in_array('sales.approve', $permissions, true),
            default => false,
        };
    }
}
