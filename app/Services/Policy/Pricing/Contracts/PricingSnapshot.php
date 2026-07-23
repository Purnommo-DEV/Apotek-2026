<?php

namespace App\Services\Policy\Pricing\Contracts;

use App\Services\Policy\Support\PolicyPayloadHasher;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use RuntimeException;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class PricingSnapshot implements Arrayable, JsonSerializable
{
    private string $integrityHash;

    /**
     * @param  array<string, mixed>  $decision
     * @param  array<string, mixed>  $source
     */
    public function __construct(
        public array $decision,
        public array $source,
        public CarbonImmutable $capturedAt,
        ?string $integrityHash = null
    ) {
        $calculated = PolicyPayloadHasher::hash($this->hashPayload());
        if ($integrityHash !== null && ! hash_equals($integrityHash, $calculated)) {
            throw new RuntimeException('Pricing snapshot integrity verification failed.');
        }

        $this->integrityHash = $calculated;
    }

    /**
     * @param  array<string, mixed>  $decision
     * @param  array<string, mixed>  $source
     */
    public static function capture(array $decision, array $source): self
    {
        return new self($decision, $source, CarbonImmutable::now());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            decision: (array) ($payload['decision'] ?? []),
            source: (array) ($payload['source'] ?? []),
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
            throw new RuntimeException('Pricing snapshot integrity verification failed.');
        }

        return $this->decision + [
            'replay' => [
                'reevaluated' => false,
                'snapshot_hash' => $this->integrityHash,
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
            'decision' => $this->decision,
            'source' => $this->source,
            'captured_at' => $this->capturedAt->toIso8601String(),
            'integrity_hash' => $this->integrityHash,
            'persistence' => 'audit_log',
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
        return [
            'decision' => $this->normalize($this->decision),
            'source' => $this->normalize($this->source),
            'captured_at' => $this->capturedAt->toIso8601String(),
        ];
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
