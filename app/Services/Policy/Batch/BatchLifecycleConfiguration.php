<?php

namespace App\Services\Policy\Batch;

use App\Services\Policy\Contracts\PolicyVersion;
use App\Services\Policy\Support\ReadOnlyPolicyEngine;
use Carbon\CarbonImmutable;

final readonly class BatchLifecycleConfiguration
{
    public function __construct(private ReadOnlyPolicyEngine $settings) {}

    public function enabled(CarbonImmutable $effectiveAt): bool
    {
        if (! $this->settings->bool('batch_lifecycle_enabled', true)) {
            return false;
        }

        return $effectiveAt->greaterThanOrEqualTo($this->effectiveFrom());
    }

    public function version(): string
    {
        return $this->settings->string('batch_lifecycle_version', '4.0.0');
    }

    public function effectiveFrom(): CarbonImmutable
    {
        return CarbonImmutable::parse(
            $this->settings->string('batch_lifecycle_effective_from', '2026-07-17 00:00:00'),
            config('app.timezone')
        );
    }

    public function policyVersion(CarbonImmutable $effectiveAt): PolicyVersion
    {
        return new PolicyVersion(
            policyId: 'ERP-V21-005.BATCH-LIFECYCLE',
            domain: 'batch',
            version: $this->version(),
            status: $this->enabled($effectiveAt) ? 'active' : 'inactive',
            effectiveFrom: $this->effectiveFrom(),
            scope: ['type' => 'global', 'identity_source' => 'medicine_stocks.stock_identity']
        );
    }
}
