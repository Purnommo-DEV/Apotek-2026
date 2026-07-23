<?php

namespace App\Services\Policy\Simulation\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class SimulationSummary implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $bestCase
     * @param  array<string, mixed>  $worstCase
     * @param  array<string, mixed>  $averageCase
     * @param  array<string, mixed>  $executiveSummary
     * @param  list<string>  $topRisks
     * @param  list<string>  $topOpportunities
     * @param  list<string>  $topRecommendations
     */
    public function __construct(
        public int $scenarioCount,
        public array $bestCase,
        public array $worstCase,
        public array $averageCase,
        public array $executiveSummary,
        public array $topRisks,
        public array $topOpportunities,
        public array $topRecommendations
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'scenario_count' => $this->scenarioCount,
            'best_case' => $this->bestCase,
            'worst_case' => $this->worstCase,
            'average_case' => $this->averageCase,
            'executive_summary' => $this->executiveSummary,
            'top_risks' => $this->topRisks,
            'top_opportunities' => $this->topOpportunities,
            'top_recommendations' => $this->topRecommendations,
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
