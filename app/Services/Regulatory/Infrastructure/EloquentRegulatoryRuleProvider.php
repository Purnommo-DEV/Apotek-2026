<?php

namespace App\Services\Regulatory\Infrastructure;

use App\Enums\RegulatoryMasterStatus;
use App\Models\RegulatoryRule;
use App\Services\Regulatory\Contracts\CanonicalSourceSnapshot;
use App\Services\Regulatory\Contracts\RegulatoryRuleDefinition;
use App\Services\Regulatory\Ports\RegulatoryRuleProvider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class EloquentRegulatoryRuleProvider implements RegulatoryRuleProvider
{
    public function forSnapshot(CanonicalSourceSnapshot $snapshot): array
    {
        $effectiveDate = $snapshot->effectiveAt->toDateString();

        return RegulatoryRule::query()
            ->with(['category', 'documentType', 'legalSource'])
            ->where('status', RegulatoryMasterStatus::Active->value)
            ->where('source_intent', $snapshot->intent)
            ->whereDate('effective_from', '<=', $effectiveDate)
            ->where(function (Builder $query) use ($effectiveDate): void {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $effectiveDate);
            })
            ->whereHas('category', function (Builder $query) use ($effectiveDate): void {
                $query->where('status', RegulatoryMasterStatus::Active->value)
                    ->whereDate('effective_from', '<=', $effectiveDate)
                    ->where(function (Builder $period) use ($effectiveDate): void {
                        $period->whereNull('effective_until')
                            ->orWhereDate('effective_until', '>=', $effectiveDate);
                    });
            })
            ->whereHas('legalSource', function (Builder $query) use ($effectiveDate): void {
                $query->where('status', RegulatoryMasterStatus::Active->value)
                    ->whereDate('effective_from', '<=', $effectiveDate)
                    ->where(function (Builder $period) use ($effectiveDate): void {
                        $period->whereNull('effective_until')
                            ->orWhereDate('effective_until', '>=', $effectiveDate);
                    });
            })
            ->whereHas('documentType', fn (Builder $query): Builder => $query->where('is_active', true))
            ->orderByDesc('priority')
            ->orderBy('rule_code')
            ->orderBy('version')
            ->get()
            ->map(fn (RegulatoryRule $rule): RegulatoryRuleDefinition => new RegulatoryRuleDefinition(
                ruleId: (int) $rule->id,
                ruleCode: $rule->rule_code,
                version: $rule->version,
                regulatoryCategoryId: (int) $rule->regulatory_category_id,
                regulatoryCategoryCode: $rule->category->code,
                documentTypeCode: $rule->document_type_code,
                documentTypeId: $rule->document_type_id === null
                    ? null
                    : (int) $rule->document_type_id,
                sourceIntent: $rule->source_intent,
                effectiveFrom: CarbonImmutable::instance($rule->effective_from),
                effectiveUntil: $rule->effective_until === null
                    ? null
                    : CarbonImmutable::instance($rule->effective_until),
                predicate: $rule->predicate ?? [],
                separationKey: $rule->separation_key,
                groupingFields: $rule->grouping_fields ?? [],
                maxDistinctProducts: $rule->max_distinct_products,
                requiredFacts: $rule->required_facts ?? [],
                requiredAuthority: $rule->required_authority ?? [],
                supplierQualificationRequired: (bool) $rule->supplier_qualification_required,
                retentionDays: $rule->retention_days,
                priority: (int) $rule->priority,
                exclusivityGroup: $rule->exclusivity_group,
                severity: $rule->severity,
                reasonCode: $rule->reason_code,
                messageKey: $rule->message_key,
                ruleHash: $rule->rule_hash,
                legalSource: [
                    'id' => (int) $rule->legalSource->id,
                    'code' => $rule->legalSource->code,
                    'version' => $rule->legalSource->version,
                    'reference_number' => $rule->legalSource->reference_number,
                    'content_hash' => $rule->legalSource->content_hash,
                ],
                metadata: $rule->metadata ?? []
            ))
            ->values()
            ->all();
    }
}
