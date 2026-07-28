<?php

namespace App\Services\Regulatory\Exceptions;

use RuntimeException;

class RegulatoryException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly string $reasonCode,
        string $message,
        public readonly array $context = []
    ) {
        parent::__construct($message);
    }
}
