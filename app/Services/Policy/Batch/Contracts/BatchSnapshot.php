<?php

namespace App\Services\Policy\Batch\Contracts;

use App\Enums\BatchHealth;
use App\Enums\BatchLifecycleState;
use App\Services\Policy\Support\PolicyPayloadHasher;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use RuntimeException;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class BatchSnapshot implements Arrayable, JsonSerializable
{
    private string $integrityHash;

    /**
     * @param  array<string, float>  $quantities
     * @param  array<string, mixed>  $price
     * @param  array<string, mixed>  $policy
     * @param  array<string, mixed>  $pricing
     * @param  array<string, mixed>  $lifecycle
     * @param  list<array<string, mixed>>  $risks
     * @param  array<string, mixed>  $traceability
     */
    public function __construct(
        public string $snapshotUid,
        public int $sequence,
        public BatchIdentity $identity,
        public BatchLifecycleState $state,
        public BatchHealth $health,
        public array $quantities,
        public array $price,
        public array $policy,
        public array $pricing,
        public array $lifecycle,
        public array $risks,
        public array $traceability,
        public BatchLifecycleEvent $event,
        public CarbonImmutable $capturedAt,
        ?string $integrityHash = null
    ) {
        $calculated = PolicyPayloadHasher::hash($this->hashPayload());
        if ($integrityHash !== null && ! hash_equals($integrityHash, $calculated)) {
            throw new RuntimeException('Batch lifecycle snapshot integrity verification failed.');
        }

        $this->integrityHash = $calculated;
    }

    /**
     * @param  array<string, float>  $quantities
     * @param  array<string, mixed>  $price
     * @param  array<string, mixed>  $policy
     * @param  array<string, mixed>  $pricing
     * @param  array<string, mixed>  $lifecycle
     * @param  list<array<string, mixed>>  $risks
     * @param  array<string, mixed>  $traceability
     */
    public static function capture(
        int $sequence,
        BatchIdentity $identity,
        BatchLifecycleState $state,
        BatchHealth $health,
        array $quantities,
        array $price,
        array $policy,
        array $pricing,
        array $lifecycle,
        array $risks,
        array $traceability,
        BatchLifecycleEvent $event
    ): self {
        $uid = PolicyPayloadHasher::hash([
            'stock_identity' => $identity->stockIdentity,
            'event_key' => $event->eventKey,
            'sequence' => $sequence,
        ]);

        return new self(
            snapshotUid: $uid,
            sequence: $sequence,
            identity: $identity,
            state: $state,
            health: $health,
            quantities: $quantities,
            price: $price,
            policy: $policy,
            pricing: $pricing,
            lifecycle: $lifecycle,
            risks: $risks,
            traceability: $traceability,
            event: $event,
            capturedAt: $event->occurredAt
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        $event = (array) ($payload['event'] ?? []);

        return new self(
            snapshotUid: (string) ($payload['snapshot_uid'] ?? ''),
            sequence: (int) ($payload['sequence'] ?? 0),
            identity: BatchIdentity::fromArray((array) ($payload['identity'] ?? [])),
            state: BatchLifecycleState::from((string) ($payload['state'] ?? '')),
            health: BatchHealth::from((string) ($payload['health'] ?? '')),
            quantities: (array) ($payload['quantities'] ?? []),
            price: (array) ($payload['price'] ?? []),
            policy: (array) ($payload['policy'] ?? []),
            pricing: (array) ($payload['pricing'] ?? []),
            lifecycle: (array) ($payload['lifecycle'] ?? []),
            risks: array_values((array) ($payload['risks'] ?? [])),
            traceability: (array) ($payload['traceability'] ?? []),
            event: new BatchLifecycleEvent(
                eventKey: (string) ($event['event_key'] ?? ''),
                eventType: (string) ($event['event_type'] ?? ''),
                fromState: BatchLifecycleState::from((string) ($event['from_state'] ?? '')),
                toState: BatchLifecycleState::from((string) ($event['to_state'] ?? '')),
                actorId: (int) ($event['actor_id'] ?? 0),
                module: (string) ($event['module'] ?? ''),
                reference: (array) ($event['reference'] ?? []),
                reason: (string) ($event['reason'] ?? ''),
                occurredAt: CarbonImmutable::parse($event['occurred_at'] ?? now())
            ),
            capturedAt: CarbonImmutable::parse($payload['captured_at'] ?? now()),
            integrityHash: isset($payload['integrity_hash']) ? (string) $payload['integrity_hash'] : null
        );
    }

    public function integrityHash(): string
    {
        return $this->integrityHash;
    }

    public function verify(): bool
    {
        return hash_equals($this->integrityHash, PolicyPayloadHasher::hash($this->hashPayload()));
    }

    /**
     * @return array<string, mixed>
     */
    public function replay(): array
    {
        if (! $this->verify()) {
            throw new RuntimeException('Batch lifecycle snapshot integrity verification failed.');
        }

        return $this->toArray() + [
            'replay' => [
                'snapshot_uid' => $this->snapshotUid,
                'reevaluated' => false,
                'integrity_verified' => true,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schema_version' => '1.0',
            'snapshot_uid' => $this->snapshotUid,
            'sequence' => $this->sequence,
            'identity' => $this->identity->toArray(),
            'state' => $this->state->value,
            'health' => $this->health->value,
            'quantities' => $this->quantities,
            'price' => $this->price,
            'policy' => $this->policy,
            'pricing' => $this->pricing,
            'lifecycle' => $this->lifecycle,
            'risks' => $this->risks,
            'traceability' => $this->traceability,
            'event' => $this->event->toArray(),
            'captured_at' => $this->capturedAt->toIso8601String(),
            'integrity_hash' => $this->integrityHash,
            'persistence' => 'batch_lifecycle_snapshots',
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
     * @return array<string, mixed>
     */
    private function hashPayload(): array
    {
        return $this->normalize([
            'snapshot_uid' => $this->snapshotUid,
            'sequence' => $this->sequence,
            'identity' => $this->identity->toArray(),
            'state' => $this->state->value,
            'health' => $this->health->value,
            'quantities' => $this->quantities,
            'price' => $this->price,
            'policy' => $this->policy,
            'pricing' => $this->pricing,
            'lifecycle' => $this->lifecycle,
            'risks' => $this->risks,
            'traceability' => $this->traceability,
            'event' => $this->event->toArray(),
            'captured_at' => $this->capturedAt->toIso8601String(),
        ]);
    }

    private function normalize(mixed $value): mixed
    {
        if (is_float($value) && floor($value) === $value) {
            return (int) $value;
        }

        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->normalize($item);
        }

        return $value;
    }
}
