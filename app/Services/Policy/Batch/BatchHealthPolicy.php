<?php

namespace App\Services\Policy\Batch;

use App\Enums\BatchHealth;
use App\Services\Policy\Contracts\PolicyVersion;
use App\Services\Policy\Support\ReadOnlyPolicyEngine;
use Carbon\CarbonImmutable;

final readonly class BatchHealthPolicy
{
    public function __construct(
        private ReadOnlyPolicyEngine $settings,
        private BatchLifecycleConfiguration $configuration
    ) {}

    /**
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    public function decide(array $facts, CarbonImmutable $effectiveAt): array
    {
        $health = BatchHealth::Healthy;
        $reason = 'BATCH.HEALTHY';
        $expiredAt = filled($facts['expired_at'] ?? null)
            ? CarbonImmutable::parse($facts['expired_at'])->startOfDay()
            : null;

        if ((bool) ($facts['destroyed'] ?? false)) {
            $health = BatchHealth::Destroyed;
            $reason = 'BATCH.DESTROYED';
        } elseif ((bool) ($facts['damaged'] ?? false)) {
            $health = BatchHealth::Damaged;
            $reason = 'BATCH.DAMAGED';
        } elseif ($expiredAt !== null && $expiredAt->lessThan($effectiveAt->startOfDay())) {
            $health = BatchHealth::Expired;
            $reason = 'BATCH.EXPIRED';
        } elseif ((bool) ($facts['quarantined'] ?? false)) {
            $health = BatchHealth::Quarantine;
            $reason = 'BATCH.QUARANTINED';
        } elseif ((bool) ($facts['blocked'] ?? false)
            || ! (bool) ($facts['product_active'] ?? true)
            || ! (bool) ($facts['warehouse_active'] ?? true)) {
            $health = BatchHealth::Blocked;
            $reason = 'BATCH.BLOCKED';
        } elseif ((bool) ($facts['returned'] ?? false)) {
            $health = BatchHealth::Returned;
            $reason = 'BATCH.RETURNED';
        } elseif ((float) ($facts['reserved_quantity'] ?? 0) > 0) {
            $health = BatchHealth::Reserved;
            $reason = 'BATCH.RESERVED';
        } elseif ($expiredAt !== null) {
            $warningDays = max((int) $this->settings->number('expired_warning_days', 90), 0);
            $remainingDays = $effectiveAt->startOfDay()->diffInDays($expiredAt, false);
            if ($remainingDays >= 0 && $remainingDays <= $warningDays) {
                $health = BatchHealth::NearExpired;
                $reason = 'BATCH.NEAR_EXPIRED';
            }
        }

        $version = $this->configuration->policyVersion($effectiveAt);

        return [
            'health' => $health->value,
            'reason_code' => $reason,
            'policy_id' => $version->policyId,
            'policy_version' => $version->version,
            'effective_at' => $effectiveAt->toIso8601String(),
            'expired_warning_days' => max((int) $this->settings->number('expired_warning_days', 90), 0),
            'mutation_performed' => false,
        ];
    }

    public function version(CarbonImmutable $effectiveAt): PolicyVersion
    {
        return $this->configuration->policyVersion($effectiveAt);
    }
}
