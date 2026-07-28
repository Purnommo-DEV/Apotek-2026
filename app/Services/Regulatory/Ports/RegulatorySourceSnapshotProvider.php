<?php

namespace App\Services\Regulatory\Ports;

use App\Services\Regulatory\Contracts\CanonicalSourceSnapshot;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;

interface RegulatorySourceSnapshotProvider
{
    public function supports(string $sourceType, string $intent): bool;

    public function capture(
        int|string $sourceIdentity,
        RegulatoryOperationContext $context
    ): CanonicalSourceSnapshot;
}
