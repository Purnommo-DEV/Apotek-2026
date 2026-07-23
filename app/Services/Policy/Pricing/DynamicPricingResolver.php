<?php

namespace App\Services\Policy\Pricing;

use App\Services\Policy\Pricing\Contracts\PricingCandidate;
use App\Services\Policy\Pricing\Contracts\PricingComparison;
use App\Services\Policy\Pricing\Contracts\PricingContext;
use App\Services\Policy\Pricing\Contracts\PricingDecision;
use App\Services\Policy\Pricing\Contracts\PricingVersion;

final readonly class DynamicPricingResolver
{
    public function __construct(private PricingCalculator $calculator) {}

    /**
     * @param  list<PricingCandidate>  $candidates
     */
    public function resolve(
        PricingContext $context,
        array $candidates,
        PricingVersion $version
    ): PricingDecision {
        $compatibilityCandidates = array_values(array_filter(
            $candidates,
            fn (PricingCandidate $candidate): bool => in_array(
                $candidate->strategy,
                ['standard', 'manual_discount', 'promotion'],
                true
            )
        ));
        $reference = $this->calculator->calculate($context, $compatibilityCandidates, false);
        $dynamic = $version->enabled
            ? $this->calculator->calculate($context, $candidates, true)
            : $reference;
        $authority = $version->enabled
            && $version->mode === 'authority'
            && ! $context->sourceSnapshot;
        $selected = $authority ? $dynamic : $reference;
        $comparison = PricingComparison::compare($reference['line'], $dynamic['line']);

        return new PricingDecision(
            result: $selected['result'],
            line: $selected['line'],
            appliedCandidates: $selected['applied'],
            rejectedCandidates: $selected['rejected'],
            reasonCodes: $selected['reason_codes'],
            approval: $selected['approval'],
            comparison: $comparison,
            version: $version,
            shadowDecision: $version->enabled && ! $authority
                ? [
                    'result' => $dynamic['result']->value,
                    'line' => $dynamic['line'],
                    'applied_modifiers' => $dynamic['applied'],
                    'rejected_modifiers' => $dynamic['rejected'],
                    'reason_codes' => $dynamic['reason_codes'],
                    'approval' => $dynamic['approval'],
                ]
                : null
        );
    }
}
