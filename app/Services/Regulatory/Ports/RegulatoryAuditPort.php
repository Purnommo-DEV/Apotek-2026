<?php

namespace App\Services\Regulatory\Ports;

use App\Services\Regulatory\Contracts\RegulatoryOperationContext;

interface RegulatoryAuditPort
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function record(
        string $event,
        string $action,
        RegulatoryOperationContext $context,
        array $payload
    ): void;
}
