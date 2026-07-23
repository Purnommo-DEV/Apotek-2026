<?php

namespace App\Services\Policy\Contracts;

use App\Services\Policy\Support\PolicyPayloadHasher;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class PolicyContext implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $normalizedFacts
     */
    public function __construct(
        public PolicyEvaluationRequest $request,
        public array $normalizedFacts,
        public string $contextHash,
        public string $factFingerprint
    ) {}

    public static function fromRequest(PolicyEvaluationRequest $request): self
    {
        $normalizedFacts = [
            'actor' => $request->actor,
            'scope' => $request->scope,
            'source_context' => $request->sourceContext,
            'parties' => $request->parties,
            'lines' => $request->lines,
            'operational_context' => $request->operationalContext,
            'fact_evidence' => $request->factEvidence,
        ];
        $decisionContext = [
            'schema_version' => $request->schemaVersion,
            'intent' => $request->intent,
            'effective_at' => $request->effectiveAt->toIso8601String(),
            'facts' => $normalizedFacts,
        ];

        return new self(
            request: $request,
            normalizedFacts: $normalizedFacts,
            contextHash: PolicyPayloadHasher::hash($decisionContext),
            factFingerprint: PolicyPayloadHasher::hash($normalizedFacts)
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'request' => $this->request->toArray(),
            'normalized_facts' => $this->normalizedFacts,
            'context_hash' => $this->contextHash,
            'fact_fingerprint' => $this->factFingerprint,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
