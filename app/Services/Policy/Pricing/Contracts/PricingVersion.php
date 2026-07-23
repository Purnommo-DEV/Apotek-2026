<?php

namespace App\Services\Policy\Pricing\Contracts;

use App\Services\Policy\Contracts\PolicyVersion;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class PricingVersion implements Arrayable, JsonSerializable
{
    public function __construct(
        public string $version,
        public CarbonImmutable $effectiveFrom,
        public ?CarbonImmutable $effectiveTo,
        public string $mode,
        public bool $enabled,
        public string $configurationHash
    ) {}

    public function toPolicyVersion(): PolicyVersion
    {
        return new PolicyVersion(
            policyId: 'ERP-V21-004.DYNAMIC-PRICING',
            domain: 'pricing',
            version: $this->version,
            status: $this->enabled ? 'active' : 'inactive',
            effectiveFrom: $this->effectiveFrom,
            effectiveTo: $this->effectiveTo,
            scope: [
                'type' => 'global',
                'mode' => $this->mode,
                'configuration_hash' => $this->configurationHash,
            ],
            source: 'enterprise_dynamic_pricing'
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'policy_id' => 'ERP-V21-004.DYNAMIC-PRICING',
            'version' => $this->version,
            'effective_from' => $this->effectiveFrom->toIso8601String(),
            'effective_to' => $this->effectiveTo?->toIso8601String(),
            'mode' => $this->mode,
            'enabled' => $this->enabled,
            'configuration_hash' => $this->configurationHash,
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
