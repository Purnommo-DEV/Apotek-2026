<?php

namespace App\Services\Regulatory\Ports;

use App\Services\Regulatory\Contracts\CanonicalSourceSnapshot;
use App\Services\Regulatory\Contracts\RegulatoryRuleDefinition;

interface RegulatoryRuleProvider
{
    /**
     * @return list<RegulatoryRuleDefinition>
     */
    public function forSnapshot(CanonicalSourceSnapshot $snapshot): array;
}
