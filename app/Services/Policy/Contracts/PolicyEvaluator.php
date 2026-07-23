<?php

namespace App\Services\Policy\Contracts;

interface PolicyEvaluator
{
    public function name(): string;

    /**
     * @param  list<PolicyCandidate>  $candidates
     */
    public function evaluate(PolicyContext $context, array $candidates = []): PolicyCandidate;
}
