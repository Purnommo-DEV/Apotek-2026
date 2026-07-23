<?php

namespace App\Enums;

enum PolicyEvaluationResult: string
{
    case Allowed = 'allowed';
    case Denied = 'denied';
    case RequiresApproval = 'requires_approval';

    public function priority(): int
    {
        return match ($this) {
            self::Allowed => 0,
            self::RequiresApproval => 10,
            self::Denied => 20,
        };
    }
}
