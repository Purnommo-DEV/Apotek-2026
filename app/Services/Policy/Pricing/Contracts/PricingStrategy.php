<?php

namespace App\Services\Policy\Pricing\Contracts;

interface PricingStrategy
{
    public function name(): string;

    public function candidate(PricingContext $context): ?PricingCandidate;
}
