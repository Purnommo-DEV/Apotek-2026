<?php

namespace App\Services\Regulatory\Infrastructure;

use App\Services\Regulatory\Contracts\CanonicalSourceSnapshot;

final class LegacyProcurementLetterAdapter
{
    /**
     * @return array<string, mixed>
     */
    public function inspect(CanonicalSourceSnapshot $source): array
    {
        $letter = collect($source->policyReferences)
            ->first(fn (array $reference): bool => ($reference['type'] ?? null) === 'legacy_procurement_letter');
        if (! is_array($letter)) {
            return [
                'status' => 'blocked',
                'categories' => [],
                'documents' => [],
                'line_routes' => [],
                'document_count' => 0,
                'line_ids' => collect($source->lines)->pluck('line_id')->sort()->values()->all(),
                'blockers' => ['LEGACY.PROCUREMENT_LETTER.MISSING'],
            ];
        }

        $category = mb_strtolower(trim((string) ($letter['category'] ?? '')), 'UTF-8');
        $mapping = config("regulatory.legacy_category_map.{$category}");
        $categoryCode = is_array($mapping)
            ? (string) ($mapping['category_code'] ?? $category)
            : 'legacy:'.$category;
        $documentTypeCode = is_array($mapping)
            ? (string) ($mapping['document_type_code'] ?? $letter['code'])
            : 'legacy:'.(string) $letter['code'];
        $lineIds = collect($source->lines)->pluck('line_id')->sort()->values()->all();

        return [
            'status' => is_array($mapping) ? 'resolved' : 'unmapped',
            'categories' => [$categoryCode],
            'documents' => [$documentTypeCode],
            'line_routes' => collect($lineIds)
                ->mapWithKeys(fn (string $lineId): array => [$lineId => $categoryCode])
                ->all(),
            'document_count' => 1,
            'line_ids' => $lineIds,
            'blockers' => is_array($mapping) ? [] : ['LEGACY.CATEGORY.UNMAPPED'],
            'legacy_evidence' => [
                'procurement_letter_id' => $letter['id'] ?? null,
                'code' => $letter['code'] ?? null,
                'category' => $letter['category'] ?? null,
                'document_number_type' => $letter['document_number_type'] ?? null,
            ],
        ];
    }
}
