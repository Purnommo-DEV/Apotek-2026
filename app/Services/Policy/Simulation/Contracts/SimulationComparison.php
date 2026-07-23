<?php

namespace App\Services\Policy\Simulation\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class SimulationComparison implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $simulated
     * @param  array<string, mixed>  $nominalDifferences
     * @param  array<string, mixed>  $percentageDifferences
     * @param  array<string, string>  $impactDirections
     */
    public function __construct(
        public bool $matches,
        public array $current,
        public array $simulated,
        public array $nominalDifferences,
        public array $percentageDifferences,
        public array $impactDirections
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'matches' => $this->matches,
            'current' => $this->current,
            'simulation' => $this->simulated,
            'nominal_difference' => $this->nominalDifferences,
            'percentage_difference' => $this->percentageDifferences,
            'impact' => $this->impactDirections,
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
