<?php

namespace App\Services\Policy\Simulation\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class SimulationImpact implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $financial
     * @param  array<string, mixed>  $operational
     * @param  array<string, mixed>  $inventory
     * @param  array<string, mixed>  $batch
     * @param  array<string, mixed>  $ownerDashboard
     * @param  list<array<string, mixed>>  $risks
     */
    public function __construct(
        public array $financial,
        public array $operational,
        public array $inventory,
        public array $batch,
        public array $ownerDashboard,
        public array $risks
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'financial' => $this->financial,
            'operational' => $this->operational,
            'inventory' => $this->inventory,
            'batch' => $this->batch,
            'owner_dashboard' => $this->ownerDashboard,
            'risks' => $this->risks,
            'mutation_performed' => false,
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
