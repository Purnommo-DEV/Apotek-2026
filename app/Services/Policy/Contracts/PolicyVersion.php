<?php

namespace App\Services\Policy\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class PolicyVersion implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $scope
     */
    public function __construct(
        public string $policyId,
        public string $domain,
        public string $version,
        public string $status,
        public CarbonImmutable $effectiveFrom,
        public ?CarbonImmutable $effectiveTo = null,
        public array $scope = [],
        public string $source = 'enterprise_policy'
    ) {}

    public static function compatibility(string $domain): self
    {
        return new self(
            policyId: 'ERP-V2-COMPATIBILITY.'.strtoupper($domain),
            domain: $domain,
            version: '2.0.0',
            status: 'active',
            effectiveFrom: CarbonImmutable::create(2026, 1, 1, 0, 0, 0, config('app.timezone')),
            scope: ['type' => 'global'],
            source: 'erp_v2_compatibility'
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'policy_id' => $this->policyId,
            'domain' => $this->domain,
            'version' => $this->version,
            'status' => $this->status,
            'effective_from' => $this->effectiveFrom->toIso8601String(),
            'effective_to' => $this->effectiveTo?->toIso8601String(),
            'scope' => $this->scope,
            'source' => $this->source,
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
