<?php

namespace App\Services\Policy\Contracts;

use App\Enums\PolicyEvaluationResult;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class PolicyCandidate implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $effects
     * @param  list<PolicyReason>  $reasons
     * @param  list<PolicyVersion>  $versions
     * @param  list<array<string, mixed>>  $restrictions
     * @param  list<array<string, mixed>>  $warnings
     */
    public function __construct(
        public string $evaluator,
        public string $domain,
        public int $priority,
        public PolicyEvaluationResult $result,
        public array $effects = [],
        public array $reasons = [],
        public array $versions = [],
        public array $restrictions = [],
        public array $warnings = []
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'evaluator' => $this->evaluator,
            'domain' => $this->domain,
            'priority' => $this->priority,
            'result' => $this->result->value,
            'effects' => $this->effects,
            'reasons' => array_map(
                fn (PolicyReason $reason): array => $reason->toArray(),
                $this->reasons
            ),
            'versions' => array_map(
                fn (PolicyVersion $version): array => $version->toArray(),
                $this->versions
            ),
            'restrictions' => $this->restrictions,
            'warnings' => $this->warnings,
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
