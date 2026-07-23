<?php

namespace App\Services\Policy\Simulation;

use App\Services\Policy\Simulation\Contracts\SimulationDecision;
use App\Services\Policy\Simulation\Contracts\SimulationSummary;

final class SimulationSummaryService
{
    /** @param list<SimulationDecision> $decisions */
    public function summarize(array $decisions): SimulationSummary
    {
        $ranked = collect($decisions)->map(function (SimulationDecision $decision): array {
            $profit = $decision->comparison->nominalDifferences['profit'] ?? null;
            $expirySaving = -((float) ($decision->comparison->nominalDifferences['expiry_loss'] ?? 0));
            $score = (is_numeric($profit) ? (float) $profit : 0.0) + $expirySaving;

            return [
                'scenario_id' => $decision->scenario->scenarioId,
                'scenario_name' => $decision->scenario->name,
                'scenario_type' => $decision->scenario->type->value,
                'verdict' => $decision->recommendation->verdict->value,
                'policy_outcome' => $decision->policyDecision->outcome->value,
                'projected_profit_difference' => is_numeric($profit) ? round((float) $profit, 2) : null,
                'projected_expiry_loss_saving' => round($expirySaving, 2),
                'net_benefit_score' => round($score, 2),
            ];
        })->sortByDesc('net_benefit_score')->values();
        $scores = $ranked->pluck('net_benefit_score')->map(fn (mixed $score): float => (float) $score);
        $verdictCounts = collect($decisions)
            ->countBy(fn (SimulationDecision $decision): string => $decision->recommendation->verdict->value)
            ->sortKeys()
            ->all();
        $topRisks = collect($decisions)
            ->flatMap(fn (SimulationDecision $decision): array => $decision->recommendation->risks)
            ->filter()
            ->countBy()
            ->sortDesc()
            ->keys()
            ->take(5)
            ->values()
            ->all();
        $topOpportunities = collect($decisions)
            ->flatMap(fn (SimulationDecision $decision): array => $decision->recommendation->opportunities)
            ->filter(fn (string $item): bool => ! str_starts_with($item, 'Belum ada'))
            ->unique()
            ->take(5)
            ->values()
            ->all();
        $topRecommendations = $ranked->take(3)->map(
            fn (array $item): string => $item['scenario_name'].' - '.$item['verdict']
        )->all();

        return new SimulationSummary(
            scenarioCount: count($decisions),
            bestCase: $ranked->first() ?? [],
            worstCase: $ranked->last() ?? [],
            averageCase: [
                'net_benefit_score' => $scores->isEmpty() ? 0.0 : round((float) $scores->average(), 2),
                'minimum_net_benefit_score' => $scores->isEmpty() ? 0.0 : round((float) $scores->min(), 2),
                'maximum_net_benefit_score' => $scores->isEmpty() ? 0.0 : round((float) $scores->max(), 2),
            ],
            executiveSummary: [
                'scenario_count' => count($decisions),
                'verdict_counts' => $verdictCounts,
                'recommended_scenario_id' => $ranked->first()['scenario_id'] ?? null,
                'all_results_advisory_only' => true,
                'policy_activation_performed' => false,
                'business_mutation_performed' => false,
            ],
            topRisks: $topRisks,
            topOpportunities: $topOpportunities,
            topRecommendations: $topRecommendations
        );
    }
}
