<?php

namespace App\Services\Policy\Evaluators;

use App\Enums\PolicyEvaluationResult;
use App\Services\Policy\Adapters\SystemSettingPolicyAdapter;
use App\Services\Policy\Contracts\PolicyCandidate;
use App\Services\Policy\Contracts\PolicyContext;
use App\Services\Policy\Contracts\PolicyEvaluator;
use App\Services\Policy\Contracts\PolicyReason;
use App\Services\Policy\Contracts\PolicyVersion;

final readonly class EligibilityEvaluator implements PolicyEvaluator
{
    public function __construct(private SystemSettingPolicyAdapter $settings) {}

    public function name(): string
    {
        return 'eligibility';
    }

    public function evaluate(PolicyContext $context, array $candidates = []): PolicyCandidate
    {
        $policy = $this->settings->compatibilityPolicy();
        $result = PolicyEvaluationResult::Allowed;
        $restrictions = [];
        $warnings = [];
        $reasons = [];
        $prescriptionId = $context->request->sourceContext['prescription_id']
            ?? $context->request->operationalContext['prescription_id']
            ?? null;
        $approvalContext = (bool) ($context->request->operationalContext['approval_context'] ?? false);

        foreach ($context->request->lines as $index => $line) {
            $lineId = (string) ($line['line_id'] ?? $index);
            $medicineId = (int) ($line['medicine_id'] ?? 0);

            if (array_key_exists('product_active', $line) && ! (bool) $line['product_active']) {
                $result = PolicyEvaluationResult::Denied;
                $restriction = $this->effect(
                    code: 'ELIGIBILITY.PRODUCT_INACTIVE',
                    blocking: true,
                    lineId: $lineId,
                    medicineId: $medicineId
                );
                $restrictions[] = $restriction;
                $reasons[] = $this->reason($restriction);
            }

            $discount = round((float) ($line['discount_percent'] ?? 0), 2);
            if ($discount > 0 && ! (bool) $policy['sales_discount_enabled']) {
                $result = PolicyEvaluationResult::Denied;
                $restriction = $this->effect(
                    code: 'PRICING.MANUAL_DISCOUNT_DISABLED',
                    blocking: true,
                    lineId: $lineId,
                    medicineId: $medicineId,
                    parameters: ['discount_percent' => $discount]
                );
                $restrictions[] = $restriction;
                $reasons[] = $this->reason($restriction);
            }

            if (! (bool) ($line['requires_prescription'] ?? false) || $prescriptionId !== null) {
                continue;
            }

            $prescriptionPolicy = (string) $policy['prescription_policy'];
            if ($prescriptionPolicy === 'warning') {
                $warning = $this->effect(
                    code: 'ELIGIBILITY.PRESCRIPTION_WARNING',
                    blocking: false,
                    lineId: $lineId,
                    medicineId: $medicineId
                );
                $warnings[] = $warning;
                $reasons[] = $this->reason($warning);

                continue;
            }

            if ($prescriptionPolicy === 'approval' && $approvalContext) {
                $reasons[] = new PolicyReason(
                    code: 'ELIGIBILITY.PRESCRIPTION_APPROVED_CONTEXT',
                    severity: 'info',
                    blocking: false,
                    messageKey: 'policy.eligibility.prescription_approved_context',
                    subject: ['line_id' => $lineId, 'medicine_id' => $medicineId],
                    policyId: 'ERP-V2-COMPATIBILITY.ELIGIBILITY',
                    policyVersion: '2.0.0'
                );

                continue;
            }

            $result = $prescriptionPolicy === 'approval'
                ? PolicyEvaluationResult::RequiresApproval
                : PolicyEvaluationResult::Denied;
            $restriction = $this->effect(
                code: $prescriptionPolicy === 'approval'
                    ? 'APPROVAL.PRESCRIPTION_REQUIRED'
                    : 'ELIGIBILITY.PRESCRIPTION_REQUIRED',
                blocking: true,
                lineId: $lineId,
                medicineId: $medicineId
            );
            $restrictions[] = $restriction;
            $reasons[] = $this->reason($restriction);
        }

        if ($reasons === []) {
            $reasons[] = new PolicyReason(
                code: 'ELIGIBILITY.V2_COMPATIBILITY_ALLOWED',
                severity: 'info',
                blocking: false,
                messageKey: 'policy.eligibility.v2_compatibility_allowed',
                policyId: 'ERP-V2-COMPATIBILITY.ELIGIBILITY',
                policyVersion: '2.0.0'
            );
        }

        return new PolicyCandidate(
            evaluator: $this->name(),
            domain: 'eligibility',
            priority: 10,
            result: $result,
            effects: [
                'eligibility' => [
                    'result' => $result->value,
                    'prescription_policy' => $policy['prescription_policy'],
                    'sales_discount_enabled' => $policy['sales_discount_enabled'],
                ],
            ],
            reasons: $reasons,
            versions: [PolicyVersion::compatibility('eligibility')],
            restrictions: $restrictions,
            warnings: $warnings
        );
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function effect(
        string $code,
        bool $blocking,
        string $lineId,
        int $medicineId,
        array $parameters = []
    ): array {
        return [
            'code' => $code,
            'severity' => $blocking ? 'error' : 'warning',
            'blocking' => $blocking,
            'message_key' => 'policy.'.strtolower(str_replace('.', '_', $code)),
            'subject' => ['line_id' => $lineId, 'medicine_id' => $medicineId],
            'parameters' => $parameters,
            'policy_id' => 'ERP-V2-COMPATIBILITY.ELIGIBILITY',
            'policy_version' => '2.0.0',
            'acknowledgement_required' => ! $blocking,
        ];
    }

    /**
     * @param  array<string, mixed>  $effect
     */
    private function reason(array $effect): PolicyReason
    {
        return new PolicyReason(
            code: (string) $effect['code'],
            severity: (string) $effect['severity'],
            blocking: (bool) $effect['blocking'],
            messageKey: (string) $effect['message_key'],
            subject: $effect['subject'],
            parameters: $effect['parameters'],
            policyId: (string) $effect['policy_id'],
            policyVersion: (string) $effect['policy_version'],
            acknowledgementRequired: (bool) $effect['acknowledgement_required']
        );
    }
}
