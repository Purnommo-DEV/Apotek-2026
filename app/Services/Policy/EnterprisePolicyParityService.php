<?php

namespace App\Services\Policy;

use App\Enums\PolicyEvaluationMode;
use App\Models\Sale;
use App\Models\User;
use App\Services\Policy\Contracts\PolicyDecision;

final readonly class EnterprisePolicyParityService
{
    public function __construct(
        private PolicyEvaluationRequestFactory $requestFactory,
        private LegacyPolicyDecisionFactory $legacyDecisionFactory,
        private PolicyDecisionGateway $gateway
    ) {}

    public function shadowSale(Sale $sale, User $actor): PolicyDecision
    {
        $request = $this->requestFactory->fromSale($sale, $actor, PolicyEvaluationMode::Shadow);
        $legacy = $this->legacyDecisionFactory->fromSale($sale, $request);

        return $this->gateway->evaluate($request, $legacy);
    }
}
