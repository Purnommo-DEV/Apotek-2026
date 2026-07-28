<?php

namespace App\Services\Regulatory\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class RegulatoryLineDecision implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $facts
     * @param  list<array<string, mixed>>  $evidence
     * @param  array<string, mixed>  $explanation
     */
    public function __construct(
        public string $decisionId,
        public string $lineId,
        public string $quantity,
        public int $regulatoryCategoryId,
        public string $regulatoryCategoryCode,
        public string $regulatoryRoute,
        public int $ruleId,
        public string $ruleCode,
        public string $ruleVersion,
        public ?int $documentTypeId,
        public string $documentTypeCode,
        public string $groupingKey,
        public ?string $separationKey,
        public ?int $maxDistinctProducts,
        public string $regulatoryIdentity,
        public int $priority,
        public string $reasonCode,
        public array $facts,
        public array $evidence,
        public array $explanation
    ) {}

    public function toArray(): array
    {
        return [
            'decision_id' => $this->decisionId,
            'line_id' => $this->lineId,
            'quantity' => $this->quantity,
            'regulatory_category_id' => $this->regulatoryCategoryId,
            'regulatory_category_code' => $this->regulatoryCategoryCode,
            'regulatory_route' => $this->regulatoryRoute,
            'rule_id' => $this->ruleId,
            'rule_code' => $this->ruleCode,
            'rule_version' => $this->ruleVersion,
            'document_type_id' => $this->documentTypeId,
            'document_type_code' => $this->documentTypeCode,
            'grouping_key' => $this->groupingKey,
            'separation_key' => $this->separationKey,
            'max_distinct_products' => $this->maxDistinctProducts,
            'regulatory_identity' => $this->regulatoryIdentity,
            'priority' => $this->priority,
            'reason_code' => $this->reasonCode,
            'facts' => $this->facts,
            'evidence' => $this->evidence,
            'explanation' => $this->explanation,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
