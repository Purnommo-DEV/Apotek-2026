<?php

namespace App\Services\Regulatory\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class RegulatoryDocumentPlan implements Arrayable, JsonSerializable
{
    /**
     * @param  list<string>  $sourceLineIds
     * @param  list<string>  $regulatoryRoutes
     * @param  list<array<string, mixed>>  $ruleReferences
     * @param  array<string, mixed>  $authorityRequirement
     */
    public function __construct(
        public string $documentUid,
        public ?int $documentTypeId,
        public string $documentTypeCode,
        public string $groupingKey,
        public array $sourceLineIds,
        public array $regulatoryRoutes,
        public array $ruleReferences,
        public ?string $separationKey,
        public ?int $maxDistinctProducts,
        public ?int $retentionDays,
        public array $authorityRequirement
    ) {}

    public function toArray(): array
    {
        return [
            'document_uid' => $this->documentUid,
            'document_type_id' => $this->documentTypeId,
            'document_type_code' => $this->documentTypeCode,
            'grouping_key' => $this->groupingKey,
            'source_line_ids' => $this->sourceLineIds,
            'regulatory_routes' => $this->regulatoryRoutes,
            'rule_references' => $this->ruleReferences,
            'separation_key' => $this->separationKey,
            'max_distinct_products' => $this->maxDistinctProducts,
            'retention_days' => $this->retentionDays,
            'authority_requirement' => $this->authorityRequirement,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
