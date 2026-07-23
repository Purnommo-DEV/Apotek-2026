<?php

namespace App\Services\Policy\Pricing\Contracts;

use App\Enums\PolicyEvaluationResult;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class PricingDecision implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $line
     * @param  list<array<string, mixed>>  $appliedCandidates
     * @param  list<array<string, mixed>>  $rejectedCandidates
     * @param  list<string>  $reasonCodes
     * @param  array<string, mixed>  $approval
     * @param  array<string, mixed>|null  $shadowDecision
     */
    public function __construct(
        public PolicyEvaluationResult $result,
        public array $line,
        public array $appliedCandidates,
        public array $rejectedCandidates,
        public array $reasonCodes,
        public array $approval,
        public PricingComparison $comparison,
        public PricingVersion $version,
        public ?array $shadowDecision = null
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->line + [
            'result' => $this->result->value,
            'applied_modifiers' => $this->appliedCandidates,
            'rejected_modifiers' => $this->rejectedCandidates,
            'reason_codes' => $this->reasonCodes,
            'approval' => $this->approval,
            'pricing_comparison' => $this->comparison->toArray(),
            'pricing_version' => $this->version->toArray(),
            'shadow_decision' => $this->shadowDecision,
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
