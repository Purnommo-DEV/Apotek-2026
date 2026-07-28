<?php

namespace App\Services\Regulatory\Core;

use App\Services\Regulatory\Contracts\CanonicalSourceSnapshot;
use App\Services\Regulatory\Contracts\RegulatoryDocumentPlan;
use App\Services\Regulatory\Contracts\RegulatoryLineDecision;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;

final class RegulatoryCoverageValidator
{
    /**
     * @param  list<RegulatoryLineDecision>  $decisions
     * @param  list<RegulatoryDocumentPlan>  $plans
     * @return array<string, mixed>
     */
    public function validate(
        CanonicalSourceSnapshot $snapshot,
        array $decisions,
        array $plans
    ): array {
        $sourceQuantities = collect($snapshot->lines)
            ->mapWithKeys(fn (array $line): array => [
                (string) $line['line_id'] => $this->quantity($line['quantity']),
            ])
            ->all();
        $decisionQuantities = collect($decisions)
            ->mapWithKeys(fn (RegulatoryLineDecision $decision): array => [
                $decision->lineId => $this->quantity($decision->quantity),
            ])
            ->all();
        ksort($sourceQuantities);
        ksort($decisionQuantities);

        $plannedLineIds = collect($plans)
            ->flatMap(fn (RegulatoryDocumentPlan $plan): array => $plan->sourceLineIds)
            ->values()
            ->all();
        $duplicates = collect($plannedLineIds)->duplicates()->values()->all();
        $sourceIds = array_keys($sourceQuantities);
        $decisionIds = array_keys($decisionQuantities);
        sort($sourceIds);
        sort($decisionIds);
        $plannedUnique = array_values(array_unique($plannedLineIds));
        sort($plannedUnique);

        if ($sourceIds !== $decisionIds || $sourceQuantities !== $decisionQuantities) {
            throw new RegulatoryException(
                'REG.COVERAGE.DECISION_MISMATCH',
                'Regulatory line decisions do not preserve source coverage and quantity.',
                [
                    'source_line_ids' => $sourceIds,
                    'decision_line_ids' => $decisionIds,
                ]
            );
        }

        if ($sourceIds !== $plannedUnique || $duplicates !== []) {
            throw new RegulatoryException(
                'REG.COVERAGE.MISMATCH',
                'Regulatory document plans contain missing or duplicate source lines.',
                [
                    'source_line_ids' => $sourceIds,
                    'planned_line_ids' => $plannedUnique,
                    'duplicates' => $duplicates,
                ]
            );
        }

        return [
            'source_line_count' => count($sourceIds),
            'decision_line_count' => count($decisionIds),
            'planned_line_count' => count($plannedLineIds),
            'document_count' => count($plans),
            'duplicates' => [],
            'omissions' => [],
            'source_line_hash' => RegulatoryPayloadHasher::hash($sourceQuantities),
            'planned_line_hash' => RegulatoryPayloadHasher::hash($decisionQuantities),
            'quantity_preserved' => true,
            'coverage_complete' => true,
        ];
    }

    private function quantity(mixed $quantity): string
    {
        return rtrim(rtrim(number_format((float) $quantity, 6, '.', ''), '0'), '.') ?: '0';
    }
}
