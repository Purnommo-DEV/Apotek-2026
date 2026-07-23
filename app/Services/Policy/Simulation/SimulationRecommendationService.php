<?php

namespace App\Services\Policy\Simulation;

use App\Enums\PolicyEvaluationResult;
use App\Enums\SimulationRecommendationVerdict;
use App\Services\Policy\Contracts\PolicyDecision;
use App\Services\Policy\Simulation\Contracts\SimulationComparison;
use App\Services\Policy\Simulation\Contracts\SimulationImpact;
use App\Services\Policy\Simulation\Contracts\SimulationRecommendation;
use App\Services\Policy\Simulation\Contracts\SimulationScenario;

final readonly class SimulationRecommendationService
{
    public function __construct(private SimulationConfiguration $configuration) {}

    public function recommend(
        SimulationScenario $scenario,
        PolicyDecision $decision,
        SimulationImpact $impact,
        SimulationComparison $comparison,
        string $parentPolicySetHash
    ): SimulationRecommendation {
        $risks = collect($impact->risks);
        $riskMessages = $risks->pluck('message')->filter()->map('strval')->values()->all();
        $profit = $impact->financial['simulated']['projected_profit'] ?? null;
        $profitDifference = $comparison->nominalDifferences['profit'] ?? null;
        $expirySaving = -((float) ($comparison->nominalDifferences['expiry_loss'] ?? 0));
        $highRisk = $risks->contains(
            fn (array $risk): bool => in_array($risk['severity'] ?? null, ['critical', 'high'], true)
        );

        if ($decision->outcome === PolicyEvaluationResult::Denied
            || (is_numeric($profit) && (float) $profit < 0)
            || (is_numeric($profitDifference) && (float) $profitDifference < 0 && $expirySaving <= 0)) {
            $verdict = SimulationRecommendationVerdict::NotRecommended;
        } elseif ($decision->outcome === PolicyEvaluationResult::RequiresApproval || $highRisk) {
            $verdict = SimulationRecommendationVerdict::ManagementReview;
        } else {
            $verdict = SimulationRecommendationVerdict::Recommended;
        }

        $reasons = match ($verdict) {
            SimulationRecommendationVerdict::Recommended => [
                'Skenario lolos evaluasi kebijakan resmi tanpa risiko tinggi yang memblokir.',
                'Dampak dapat dipertimbangkan sebagai kandidat perubahan kebijakan melalui governance formal.',
            ],
            SimulationRecommendationVerdict::ManagementReview => [
                'Skenario memerlukan penilaian manajemen atas approval, risiko, atau kelengkapan data.',
                'Hasil simulasi tidak boleh diaktifkan sebelum proses governance formal selesai.',
            ],
            SimulationRecommendationVerdict::NotRecommended => [
                'Skenario ditolak oleh guardrail atau menghasilkan dampak finansial yang tidak layak.',
                'Parameter perlu direvisi sebelum diajukan sebagai perubahan kebijakan.',
            ],
        };
        $opportunities = collect($comparison->impactDirections)
            ->filter(fn (string $direction): bool => $direction === 'favorable')
            ->keys()
            ->map(fn (string $metric): string => 'Perbaikan terukur pada '.$metric.'.')
            ->values()
            ->all();
        if ($opportunities === []) {
            $opportunities[] = 'Belum ada peningkatan material yang terukur dibanding baseline.';
        }

        return new SimulationRecommendation(
            verdict: $verdict,
            reasons: $reasons,
            risks: $riskMessages,
            opportunities: $opportunities,
            proposedPolicyVersion: $this->configuration->proposedPolicyVersion(
                $scenario,
                $parentPolicySetHash
            ),
            approvalRequirement: [
                'required' => $decision->outcome !== PolicyEvaluationResult::Allowed
                    || $scenario->policyOverrides !== [],
                'source' => $decision->approvalDecision,
                'management_review_required' => $verdict !== SimulationRecommendationVerdict::Recommended,
                'formal_policy_governance_required' => true,
                'request_created' => false,
                'approval_performed' => false,
            ]
        );
    }
}
