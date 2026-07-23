<?php

namespace App\Services\Policy;

use App\Services\Policy\Contracts\PolicyContext;
use App\Services\Policy\Contracts\PolicyDecision;
use App\Services\Policy\Contracts\PolicyEvaluationRequest;
use App\Services\Policy\Evaluators\ApprovalEvaluator;
use App\Services\Policy\Evaluators\BatchEvaluator;
use App\Services\Policy\Evaluators\EligibilityEvaluator;
use App\Services\Policy\Evaluators\FinancialEvaluator;
use App\Services\Policy\Evaluators\InventoryEvaluator;
use App\Services\Policy\Evaluators\PricingEvaluator;
use App\Services\Policy\Evaluators\PromotionEvaluator;
use App\Services\Policy\Support\PolicyFactCache;

final readonly class EnterprisePolicyOrchestrator
{
    public function __construct(
        private EligibilityEvaluator $eligibilityEvaluator,
        private InventoryEvaluator $inventoryEvaluator,
        private BatchEvaluator $batchEvaluator,
        private PricingEvaluator $pricingEvaluator,
        private PromotionEvaluator $promotionEvaluator,
        private ApprovalEvaluator $approvalEvaluator,
        private FinancialEvaluator $financialEvaluator,
        private PolicyResolver $resolver,
        private PolicyFactCache $factCache
    ) {}

    public function evaluate(PolicyEvaluationRequest $request): PolicyDecision
    {
        $this->factCache->clear();
        $context = PolicyContext::fromRequest($request);
        $candidates = [];

        foreach ($this->evaluators() as $evaluator) {
            $candidates[] = $evaluator->evaluate($context, $candidates);
        }

        return $this->resolver->resolve($context, $candidates);
    }

    /**
     * @return list<object>
     */
    private function evaluators(): array
    {
        return [
            $this->eligibilityEvaluator,
            $this->inventoryEvaluator,
            $this->batchEvaluator,
            $this->pricingEvaluator,
            $this->promotionEvaluator,
            $this->approvalEvaluator,
            $this->financialEvaluator,
        ];
    }
}
