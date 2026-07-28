<?php

namespace App\Services\Regulatory\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class RegulatoryRuleDefinition implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $predicate
     * @param  list<string>  $groupingFields
     * @param  list<string>  $requiredFacts
     * @param  array<string, mixed>  $requiredAuthority
     * @param  array<string, mixed>  $legalSource
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public int $ruleId,
        public string $ruleCode,
        public string $version,
        public int $regulatoryCategoryId,
        public string $regulatoryCategoryCode,
        public string $documentTypeCode,
        public ?int $documentTypeId,
        public string $sourceIntent,
        public CarbonImmutable $effectiveFrom,
        public ?CarbonImmutable $effectiveUntil,
        public array $predicate,
        public ?string $separationKey,
        public array $groupingFields,
        public ?int $maxDistinctProducts,
        public array $requiredFacts,
        public array $requiredAuthority,
        public bool $supplierQualificationRequired,
        public ?int $retentionDays,
        public int $priority,
        public ?string $exclusivityGroup,
        public string $severity,
        public string $reasonCode,
        public string $messageKey,
        public string $ruleHash,
        public array $legalSource = [],
        public array $metadata = []
    ) {}

    public function toArray(): array
    {
        return [
            'rule_id' => $this->ruleId,
            'rule_code' => $this->ruleCode,
            'version' => $this->version,
            'regulatory_category_id' => $this->regulatoryCategoryId,
            'regulatory_category_code' => $this->regulatoryCategoryCode,
            'document_type_id' => $this->documentTypeId,
            'document_type_code' => $this->documentTypeCode,
            'source_intent' => $this->sourceIntent,
            'effective_from' => $this->effectiveFrom->toDateString(),
            'effective_until' => $this->effectiveUntil?->toDateString(),
            'predicate' => $this->predicate,
            'separation_key' => $this->separationKey,
            'grouping_fields' => $this->groupingFields,
            'max_distinct_products' => $this->maxDistinctProducts,
            'required_facts' => $this->requiredFacts,
            'required_authority' => $this->requiredAuthority,
            'supplier_qualification_required' => $this->supplierQualificationRequired,
            'retention_days' => $this->retentionDays,
            'priority' => $this->priority,
            'exclusivity_group' => $this->exclusivityGroup,
            'severity' => $this->severity,
            'reason_code' => $this->reasonCode,
            'message_key' => $this->messageKey,
            'rule_hash' => $this->ruleHash,
            'legal_source' => $this->legalSource,
            'metadata' => $this->metadata,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
