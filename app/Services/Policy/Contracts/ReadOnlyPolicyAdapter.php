<?php

namespace App\Services\Policy\Contracts;

interface ReadOnlyPolicyAdapter
{
    public function name(): string;
}
