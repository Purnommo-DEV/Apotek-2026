<?php

namespace App\Services\Regulatory\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class RegulatoryPlanningResult implements Arrayable, JsonSerializable
{
    public function __construct(
        public CanonicalSourceSnapshot $source,
        public RegulatoryResolutionPlan $resolution,
        public ?RegulatoryDocumentPackage $package,
        public ?CanonicalRegulatorySnapshot $canonicalSnapshot
    ) {}

    public function isBlocked(): bool
    {
        return $this->resolution->isBlocked();
    }

    public function toArray(): array
    {
        return [
            'source' => $this->source->toArray(),
            'resolution' => $this->resolution->toArray(),
            'package' => $this->package?->toArray(),
            'canonical_snapshot' => $this->canonicalSnapshot?->toArray(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
