<?php

namespace App\Services\Policy\Contracts;

use App\Enums\PolicyDecisionState;
use App\Enums\PolicyEvaluationMode;
use App\Enums\PolicyEvaluationResult;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class PolicyDecision implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $scope
     * @param  list<array<string, mixed>>  $policyVersions
     * @param  array<string, mixed>  $eligibility
     * @param  list<array<string, mixed>>  $restrictions
     * @param  list<array<string, mixed>>  $warnings
     * @param  array<string, mixed>  $batchDecision
     * @param  array<string, mixed>  $pricingDecision
     * @param  array<string, mixed>  $inventoryDecision
     * @param  array<string, mixed>  $financialDecision
     * @param  array<string, mixed>  $approvalDecision
     * @param  array<string, mixed>  $explanation
     * @param  array<string, mixed>|null  $executionReceiptReference
     */
    public function __construct(
        public string $schemaVersion,
        public string $decisionId,
        public string $requestId,
        public string $correlationId,
        public string $idempotencyKey,
        public PolicyEvaluationMode $mode,
        public PolicyDecisionState $state,
        public PolicyEvaluationResult $outcome,
        public CarbonImmutable $evaluatedAt,
        public ?CarbonImmutable $validUntil,
        public array $scope,
        public string $contextHash,
        public string $factFingerprint,
        public string $policySetHash,
        public ?string $snapshotHash,
        public array $policyVersions,
        public array $eligibility,
        public array $restrictions,
        public array $warnings,
        public array $batchDecision,
        public array $pricingDecision,
        public array $inventoryDecision,
        public array $financialDecision,
        public array $approvalDecision,
        public array $explanation,
        public ?string $parentDecisionId = null,
        public ?string $originalDecisionId = null,
        public ?array $executionReceiptReference = null,
        public ?PolicyShadowComparison $shadowComparison = null
    ) {}

    public function withSnapshotHash(string $snapshotHash): self
    {
        return $this->copy(snapshotHash: $snapshotHash);
    }

    public function withShadowComparison(PolicyShadowComparison $comparison): self
    {
        return $this->copy(shadowComparison: $comparison);
    }

    public function forReplay(): self
    {
        return $this->copy(
            mode: PolicyEvaluationMode::Replay,
            state: PolicyDecisionState::NonCommittable,
            parentDecisionId: $this->decisionId,
            originalDecisionId: $this->originalDecisionId ?? $this->decisionId,
            explanation: array_replace_recursive($this->explanation, [
                'replay' => [
                    'source_decision_id' => $this->decisionId,
                    'reevaluated' => false,
                ],
            ])
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schema_version' => $this->schemaVersion,
            'decision_id' => $this->decisionId,
            'request_id' => $this->requestId,
            'correlation_id' => $this->correlationId,
            'idempotency_key' => $this->idempotencyKey,
            'mode' => $this->mode->value,
            'state' => $this->state->value,
            'outcome' => $this->outcome->value,
            'evaluated_at' => $this->evaluatedAt->toIso8601String(),
            'valid_until' => $this->validUntil?->toIso8601String(),
            'scope' => $this->scope,
            'context_hash' => $this->contextHash,
            'fact_fingerprint' => $this->factFingerprint,
            'policy_set_hash' => $this->policySetHash,
            'snapshot_hash' => $this->snapshotHash,
            'policy_versions' => $this->policyVersions,
            'eligibility' => $this->eligibility,
            'restrictions' => $this->restrictions,
            'warnings' => $this->warnings,
            'batch_decision' => $this->batchDecision,
            'pricing_decision' => $this->pricingDecision,
            'inventory_decision' => $this->inventoryDecision,
            'financial_decision' => $this->financialDecision,
            'approval_decision' => $this->approvalDecision,
            'explanation' => $this->explanation,
            'parent_decision_id' => $this->parentDecisionId,
            'original_decision_id' => $this->originalDecisionId,
            'execution_receipt_reference' => $this->executionReceiptReference,
            'shadow_comparison' => $this->shadowComparison?->toArray(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param  array<string, mixed>|null  $explanation
     */
    private function copy(
        ?PolicyEvaluationMode $mode = null,
        ?PolicyDecisionState $state = null,
        ?string $snapshotHash = null,
        ?string $parentDecisionId = null,
        ?string $originalDecisionId = null,
        ?array $explanation = null,
        ?PolicyShadowComparison $shadowComparison = null
    ): self {
        return new self(
            schemaVersion: $this->schemaVersion,
            decisionId: $this->decisionId,
            requestId: $this->requestId,
            correlationId: $this->correlationId,
            idempotencyKey: $this->idempotencyKey,
            mode: $mode ?? $this->mode,
            state: $state ?? $this->state,
            outcome: $this->outcome,
            evaluatedAt: $this->evaluatedAt,
            validUntil: $this->validUntil,
            scope: $this->scope,
            contextHash: $this->contextHash,
            factFingerprint: $this->factFingerprint,
            policySetHash: $this->policySetHash,
            snapshotHash: $snapshotHash ?? $this->snapshotHash,
            policyVersions: $this->policyVersions,
            eligibility: $this->eligibility,
            restrictions: $this->restrictions,
            warnings: $this->warnings,
            batchDecision: $this->batchDecision,
            pricingDecision: $this->pricingDecision,
            inventoryDecision: $this->inventoryDecision,
            financialDecision: $this->financialDecision,
            approvalDecision: $this->approvalDecision,
            explanation: $explanation ?? $this->explanation,
            parentDecisionId: $parentDecisionId ?? $this->parentDecisionId,
            originalDecisionId: $originalDecisionId ?? $this->originalDecisionId,
            executionReceiptReference: $this->executionReceiptReference,
            shadowComparison: $shadowComparison ?? $this->shadowComparison
        );
    }
}
