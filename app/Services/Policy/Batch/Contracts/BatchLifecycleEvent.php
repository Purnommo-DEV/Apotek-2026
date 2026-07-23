<?php

namespace App\Services\Policy\Batch\Contracts;

use App\Enums\BatchLifecycleState;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class BatchLifecycleEvent implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $reference
     */
    public function __construct(
        public string $eventKey,
        public string $eventType,
        public BatchLifecycleState $fromState,
        public BatchLifecycleState $toState,
        public int $actorId,
        public string $module,
        public array $reference,
        public string $reason,
        public CarbonImmutable $occurredAt
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'event_key' => $this->eventKey,
            'event_type' => $this->eventType,
            'from_state' => $this->fromState->value,
            'to_state' => $this->toState->value,
            'actor_id' => $this->actorId,
            'module' => $this->module,
            'reference' => $this->reference,
            'reason' => $this->reason,
            'occurred_at' => $this->occurredAt->toIso8601String(),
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
