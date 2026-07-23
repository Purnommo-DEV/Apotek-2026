<?php

namespace App\Services\Policy\Pricing;

use App\Services\Policy\Pricing\Contracts\PricingCandidate;

final readonly class PricingPriority
{
    public function __construct(private PricingConfiguration $configuration) {}

    public function rank(string $strategy): int
    {
        $rank = array_search($strategy, $this->configuration->priorities(), true);

        return $rank === false ? PHP_INT_MAX : (int) $rank;
    }

    /**
     * @param  list<PricingCandidate>  $candidates
     * @return list<PricingCandidate>
     */
    public function sort(array $candidates): array
    {
        usort($candidates, fn (PricingCandidate $left, PricingCandidate $right): int => [
            $this->rank($left->strategy),
            $left->priority,
            $left->strategy,
        ] <=> [
            $this->rank($right->strategy),
            $right->priority,
            $right->strategy,
        ]);

        return $candidates;
    }
}
