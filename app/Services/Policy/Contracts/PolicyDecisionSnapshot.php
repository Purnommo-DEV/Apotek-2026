<?php

namespace App\Services\Policy\Contracts;

use App\Services\Policy\Support\PolicyPayloadHasher;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use RuntimeException;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class PolicyDecisionSnapshot implements Arrayable, JsonSerializable
{
    private string $integrityHash;

    public function __construct(
        private PolicyDecision $decision,
        public CarbonImmutable $capturedAt,
        public string $sourceFingerprint
    ) {
        $this->integrityHash = PolicyPayloadHasher::hash($this->hashPayload());
    }

    public static function capture(PolicyDecision $decision): self
    {
        return new self(
            decision: $decision,
            capturedAt: CarbonImmutable::now(),
            sourceFingerprint: $decision->factFingerprint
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

    public function replay(): PolicyDecision
    {
        if (! $this->verify()) {
            throw new RuntimeException('Policy decision snapshot integrity verification failed.');
        }

        return $this->decision->forReplay();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'decision' => $this->decision->toArray(),
            'captured_at' => $this->capturedAt->toIso8601String(),
            'source_fingerprint' => $this->sourceFingerprint,
            'integrity_hash' => $this->integrityHash,
            'persistence' => 'in_memory',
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
            'decision' => $this->decision->toArray(),
            'captured_at' => $this->capturedAt->toIso8601String(),
            'source_fingerprint' => $this->sourceFingerprint,
        ];
    }
}
