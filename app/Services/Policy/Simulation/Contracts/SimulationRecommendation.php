<?php

namespace App\Services\Policy\Simulation\Contracts;

use App\Enums\SimulationRecommendationVerdict;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class SimulationRecommendation implements Arrayable, JsonSerializable
{
    /**
     * @param  list<string>  $reasons
     * @param  list<string>  $risks
     * @param  list<string>  $opportunities
     * @param  array<string, mixed>  $proposedPolicyVersion
     * @param  array<string, mixed>  $approvalRequirement
     */
    public function __construct(
        public SimulationRecommendationVerdict $verdict,
        public array $reasons,
        public array $risks,
        public array $opportunities,
        public array $proposedPolicyVersion,
        public array $approvalRequirement
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'verdict' => $this->verdict->value,
            'reasons' => $this->reasons,
            'risks' => $this->risks,
            'opportunities' => $this->opportunities,
            'proposed_policy_version' => $this->proposedPolicyVersion,
            'approval_requirement' => $this->approvalRequirement,
            'advisory_only' => true,
            'activation_performed' => false,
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
