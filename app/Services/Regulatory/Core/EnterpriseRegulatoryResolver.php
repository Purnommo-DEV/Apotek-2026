<?php

namespace App\Services\Regulatory\Core;

use App\Services\Regulatory\Contracts\CanonicalSourceSnapshot;
use App\Services\Regulatory\Contracts\RegulatoryDocumentPlan;
use App\Services\Regulatory\Contracts\RegulatoryLineDecision;
use App\Services\Regulatory\Contracts\RegulatoryResolutionPlan;
use App\Services\Regulatory\Contracts\RegulatoryRuleDefinition;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;

final readonly class EnterpriseRegulatoryResolver
{
    public function __construct(
        private DeclarativeRuleEvaluator $evaluator,
        private RegulatoryCoverageValidator $coverageValidator
    ) {}

    /**
     * @param  list<RegulatoryRuleDefinition>  $rules
     */
    public function resolve(
        CanonicalSourceSnapshot $snapshot,
        array $rules
    ): RegulatoryResolutionPlan {
        usort($rules, fn (RegulatoryRuleDefinition $left, RegulatoryRuleDefinition $right): int => [
            -$left->priority,
            $left->ruleCode,
            $left->version,
        ] <=> [
            -$right->priority,
            $right->ruleCode,
            $right->version,
        ]);

        $ruleVersions = array_map(
            fn (RegulatoryRuleDefinition $rule): array => [
                'rule_id' => $rule->ruleId,
                'rule_code' => $rule->ruleCode,
                'version' => $rule->version,
                'hash' => $rule->ruleHash,
                'legal_source' => $rule->legalSource,
            ],
            $rules
        );
        $ruleSetHash = RegulatoryPayloadHasher::hash($ruleVersions);
        $decisions = [];
        $blockers = [];
        $warnings = [];

        if ($rules === []) {
            $blockers[] = $this->reason(
                'REG.RULE.ACTIVE_SET_MISSING',
                null,
                'regulatory.rule.active_set_missing'
            );
        }

        foreach ($snapshot->lines as $line) {
            $lineId = (string) $line['line_id'];
            $assignments = is_array($line['regulatory_assignments'] ?? null)
                ? array_values($line['regulatory_assignments'])
                : [];

            if ($assignments === []) {
                $blockers[] = $this->reason(
                    'REG.PRODUCT.ASSIGNMENT_MISSING',
                    $lineId,
                    'regulatory.product.assignment_missing',
                    ['medicine_id' => $line['medicine_id'] ?? null]
                );

                continue;
            }

            $matches = [];
            $candidateFailures = [];
            foreach ($assignments as $assignment) {
                if (! is_array($assignment)) {
                    continue;
                }

                $facts = $this->facts($snapshot, $line, $assignment);
                foreach ($rules as $rule) {
                    if (! $this->evaluator->matches($rule->predicate, $facts)) {
                        continue;
                    }

                    $missingFacts = collect($rule->requiredFacts)
                        ->reject(fn (string $path): bool => $this->evaluator->hasPath($facts, $path)
                            && $this->evaluator->value($facts, $path) !== null
                            && $this->evaluator->value($facts, $path) !== '')
                        ->values()
                        ->all();

                    if ($missingFacts !== []) {
                        $candidateFailures[] = $this->reason(
                            'REG.MASTER.REQUIRED_MISSING',
                            $lineId,
                            'regulatory.master.required_missing',
                            ['missing_facts' => $missingFacts, 'rule_code' => $rule->ruleCode]
                        );

                        continue;
                    }

                    if ($rule->supplierQualificationRequired
                        && ! $this->supplierQualified($snapshot, $rule)) {
                        $candidateFailures[] = $this->reason(
                            'REG.SUPPLIER.NOT_QUALIFIED',
                            $lineId,
                            'regulatory.supplier.not_qualified',
                            ['category_code' => $rule->regulatoryCategoryCode]
                        );

                        continue;
                    }

                    if ($rule->requiredAuthority !== []
                        && ! $this->authorityValid($snapshot, $rule->requiredAuthority)) {
                        $candidateFailures[] = $this->reason(
                            'REG.AUTHORITY.INVALID',
                            $lineId,
                            'regulatory.authority.invalid',
                            ['requirement' => $rule->requiredAuthority]
                        );

                        continue;
                    }

                    $matches[] = [
                        'rule' => $rule,
                        'assignment' => $assignment,
                        'facts' => $facts,
                    ];
                }
            }

            if ($matches === []) {
                $blockers = [
                    ...$blockers,
                    ...($candidateFailures !== [] ? $candidateFailures : [
                        $this->reason(
                            'REG.CLASSIFICATION.NO_APPLICABLE_RULE',
                            $lineId,
                            'regulatory.classification.no_applicable_rule'
                        ),
                    ]),
                ];

                continue;
            }

            usort($matches, fn (array $left, array $right): int => [
                -$left['rule']->priority,
                $left['rule']->ruleCode,
                $left['rule']->version,
            ] <=> [
                -$right['rule']->priority,
                $right['rule']->ruleCode,
                $right['rule']->version,
            ]);
            $highestPriority = $matches[0]['rule']->priority;
            $topMatches = array_values(array_filter(
                $matches,
                fn (array $match): bool => $match['rule']->priority === $highestPriority
            ));
            $topRuleIds = array_values(array_unique(array_map(
                fn (array $match): int => $match['rule']->ruleId,
                $topMatches
            )));

            if (count($topRuleIds) > 1) {
                $blockers[] = $this->reason(
                    'REG.CLASSIFICATION.CONFLICT',
                    $lineId,
                    'regulatory.classification.conflict',
                    ['rule_ids' => $topRuleIds]
                );

                continue;
            }

            $topAssignmentIds = array_values(array_unique(array_map(
                fn (array $match): int => (int) ($match['assignment']['assignment_id'] ?? 0),
                $topMatches
            )));
            if (count($topAssignmentIds) > 1) {
                $assignmentPriorities = array_map(
                    fn (array $match): int => (int) ($match['assignment']['priority'] ?? 0),
                    $topMatches
                );
                $highestAssignmentPriority = max($assignmentPriorities);
                $topMatches = array_values(array_filter(
                    $topMatches,
                    fn (array $match): bool => (int) ($match['assignment']['priority'] ?? 0)
                        === $highestAssignmentPriority
                ));
                $topAssignmentIds = array_values(array_unique(array_map(
                    fn (array $match): int => (int) ($match['assignment']['assignment_id'] ?? 0),
                    $topMatches
                )));
                if (count($topAssignmentIds) > 1) {
                    $blockers[] = $this->reason(
                        'REG.CLASSIFICATION.ASSIGNMENT_CONFLICT',
                        $lineId,
                        'regulatory.classification.assignment_conflict',
                        ['assignment_ids' => $topAssignmentIds]
                    );

                    continue;
                }
            }

            $selected = $topMatches[0];
            $decisions[] = $this->decision(
                $snapshot,
                $line,
                $selected['assignment'],
                $selected['facts'],
                $selected['rule']
            );
        }

        $documentPlans = [];
        $coverage = [
            'source_line_count' => count($snapshot->lines),
            'decision_line_count' => count($decisions),
            'planned_line_count' => 0,
            'document_count' => 0,
            'duplicates' => [],
            'omissions' => collect($snapshot->lines)
                ->pluck('line_id')
                ->diff(collect($decisions)->map(fn (RegulatoryLineDecision $decision): string => $decision->lineId))
                ->values()
                ->all(),
            'quantity_preserved' => count($snapshot->lines) === count($decisions),
            'coverage_complete' => false,
        ];

        if ($blockers === []) {
            $documentPlans = $this->documentPlans($decisions, $rules);
            $coverage = $this->coverageValidator->validate($snapshot, $decisions, $documentPlans);
        }

        $status = $blockers === [] ? 'resolved' : 'blocked';
        $base = [
            'schema_version' => $snapshot->schemaVersion,
            'status' => $status,
            'source_snapshot_id' => $snapshot->snapshotId,
            'source_snapshot_hash' => $snapshot->sourceHash,
            'rule_set_hash' => $ruleSetHash,
            'rule_versions' => $ruleVersions,
            'line_decisions' => array_map(
                fn (RegulatoryLineDecision $decision): array => $decision->toArray(),
                $decisions
            ),
            'document_plans' => array_map(
                fn (RegulatoryDocumentPlan $plan): array => $plan->toArray(),
                $documentPlans
            ),
            'blockers' => $blockers,
            'warnings' => $warnings,
            'coverage' => $coverage,
            'resolved_at' => $snapshot->capturedAt->toIso8601String(),
        ];
        $resolutionHash = RegulatoryPayloadHasher::hash($base);

        return new RegulatoryResolutionPlan(
            schemaVersion: $snapshot->schemaVersion,
            resolutionId: 'RR-'.strtoupper(substr($resolutionHash, 0, 24)),
            status: $status,
            sourceSnapshotId: $snapshot->snapshotId,
            sourceSnapshotHash: $snapshot->sourceHash,
            ruleSetHash: $ruleSetHash,
            ruleVersions: $ruleVersions,
            lineDecisions: $decisions,
            documentPlans: $documentPlans,
            blockers: $blockers,
            warnings: $warnings,
            coverage: $coverage,
            resolutionHash: $resolutionHash,
            resolvedAt: $snapshot->capturedAt
        );
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $assignment
     * @return array<string, mixed>
     */
    private function facts(
        CanonicalSourceSnapshot $snapshot,
        array $line,
        array $assignment
    ): array {
        return [
            'source' => [
                'type' => $snapshot->sourceType,
                'id' => $snapshot->sourceId,
                'number' => $snapshot->sourceNumber,
                'status' => $snapshot->sourceStatus,
                'intent' => $snapshot->intent,
                'effective_at' => $snapshot->effectiveAt->toIso8601String(),
            ],
            'scope' => $snapshot->scope,
            'parties' => $snapshot->parties,
            'line' => $line,
            'regulatory' => $assignment,
        ];
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $assignment
     * @param  array<string, mixed>  $facts
     */
    private function decision(
        CanonicalSourceSnapshot $snapshot,
        array $line,
        array $assignment,
        array $facts,
        RegulatoryRuleDefinition $rule
    ): RegulatoryLineDecision {
        $groupValues = [];
        foreach ($rule->groupingFields as $path) {
            $groupValues[$path] = $this->evaluator->value($facts, $path);
        }
        $groupingKey = 'RG-'.strtoupper(substr(RegulatoryPayloadHasher::hash([
            'document_type_code' => $rule->documentTypeCode,
            'separation_key' => $rule->separationKey,
            'values' => $groupValues,
        ]), 0, 24));
        $identity = trim((string) ($assignment['regulatory_identity']
            ?? $line['regulatory_identity']
            ?? $line['medicine_id']
            ?? $line['line_id']));
        $decisionHash = RegulatoryPayloadHasher::hash([
            'source_snapshot_hash' => $snapshot->sourceHash,
            'line_id' => $line['line_id'],
            'assignment_hash' => $assignment['assignment_hash'] ?? null,
            'rule_hash' => $rule->ruleHash,
            'grouping_key' => $groupingKey,
        ]);

        return new RegulatoryLineDecision(
            decisionId: 'RD-'.strtoupper(substr($decisionHash, 0, 24)),
            lineId: (string) $line['line_id'],
            quantity: $this->quantity($line['quantity']),
            regulatoryCategoryId: $rule->regulatoryCategoryId,
            regulatoryCategoryCode: $rule->regulatoryCategoryCode,
            regulatoryRoute: $rule->regulatoryCategoryCode,
            ruleId: $rule->ruleId,
            ruleCode: $rule->ruleCode,
            ruleVersion: $rule->version,
            documentTypeId: $rule->documentTypeId,
            documentTypeCode: $rule->documentTypeCode,
            groupingKey: $groupingKey,
            separationKey: $rule->separationKey,
            maxDistinctProducts: $rule->maxDistinctProducts,
            regulatoryIdentity: $identity,
            priority: $rule->priority,
            reasonCode: $rule->reasonCode,
            facts: [
                'assignment_id' => $assignment['assignment_id'] ?? null,
                'assignment_version' => $assignment['version'] ?? null,
                'assignment_hash' => $assignment['assignment_hash'] ?? null,
                'category_id' => $rule->regulatoryCategoryId,
                'category_code' => $rule->regulatoryCategoryCode,
                'grouping_values' => $groupValues,
            ],
            evidence: array_values(array_filter([
                $assignment['evidence'] ?? null,
                $rule->legalSource !== [] ? $rule->legalSource : null,
            ])),
            explanation: [
                'rule' => [
                    'id' => $rule->ruleId,
                    'code' => $rule->ruleCode,
                    'version' => $rule->version,
                    'hash' => $rule->ruleHash,
                ],
                'fact' => [
                    'assignment_id' => $assignment['assignment_id'] ?? null,
                    'regulatory_identity' => $identity,
                    'grouping_values' => $groupValues,
                ],
                'evidence' => [
                    'assignment' => $assignment['evidence'] ?? null,
                    'legal_source' => $rule->legalSource,
                ],
                'reason_code' => $rule->reasonCode,
                'decision_id' => 'RD-'.strtoupper(substr($decisionHash, 0, 24)),
            ]
        );
    }

    /**
     * @param  list<RegulatoryLineDecision>  $decisions
     * @param  list<RegulatoryRuleDefinition>  $rules
     * @return list<RegulatoryDocumentPlan>
     */
    private function documentPlans(array $decisions, array $rules): array
    {
        $rulesById = collect($rules)->keyBy(fn (RegulatoryRuleDefinition $rule): int => $rule->ruleId);
        $groups = collect($decisions)->groupBy(
            fn (RegulatoryLineDecision $decision): string => $decision->documentTypeCode.'|'.$decision->groupingKey
        );
        $plans = [];

        foreach ($groups as $group) {
            $first = $group->first();
            if (! $first instanceof RegulatoryLineDecision) {
                continue;
            }

            $max = $first->maxDistinctProducts;
            $identityGroups = $group
                ->groupBy(fn (RegulatoryLineDecision $decision): string => $decision->regulatoryIdentity)
                ->values();
            $buckets = $max === null
                ? [$group->values()]
                : $identityGroups->chunk(max(1, $max))->map(fn ($chunk) => $chunk->flatten(1)->values())->all();

            foreach ($buckets as $bucketIndex => $bucket) {
                $bucketDecisions = $bucket->all();
                $ruleIds = collect($bucketDecisions)
                    ->map(fn (RegulatoryLineDecision $decision): int => $decision->ruleId)
                    ->unique()
                    ->values();
                $ruleReferences = $ruleIds
                    ->map(function (int $ruleId) use ($rulesById): array {
                        $rule = $rulesById->get($ruleId);

                        return [
                            'rule_id' => $rule?->ruleId,
                            'rule_code' => $rule?->ruleCode,
                            'version' => $rule?->version,
                            'hash' => $rule?->ruleHash,
                        ];
                    })
                    ->all();
                $bucketKey = 'RGP-'.strtoupper(substr(RegulatoryPayloadHasher::hash([
                    'base_grouping_key' => $first->groupingKey,
                    'bucket' => $bucketIndex,
                    'identities' => collect($bucketDecisions)
                        ->pluck('regulatoryIdentity')
                        ->unique()
                        ->sort()
                        ->values()
                        ->all(),
                ]), 0, 24));
                $documentHash = RegulatoryPayloadHasher::hash([
                    'document_type_code' => $first->documentTypeCode,
                    'grouping_key' => $bucketKey,
                    'line_ids' => collect($bucketDecisions)->pluck('lineId')->sort()->values()->all(),
                    'rule_references' => $ruleReferences,
                ]);
                $rule = $rulesById->get($first->ruleId);

                $plans[] = new RegulatoryDocumentPlan(
                    documentUid: 'RDI-'.strtoupper(substr($documentHash, 0, 24)),
                    documentTypeId: $first->documentTypeId,
                    documentTypeCode: $first->documentTypeCode,
                    groupingKey: $bucketKey,
                    sourceLineIds: collect($bucketDecisions)->pluck('lineId')->values()->all(),
                    regulatoryRoutes: collect($bucketDecisions)
                        ->pluck('regulatoryRoute')
                        ->unique()
                        ->values()
                        ->all(),
                    ruleReferences: $ruleReferences,
                    separationKey: $first->separationKey,
                    maxDistinctProducts: $max,
                    retentionDays: $rule?->retentionDays,
                    authorityRequirement: $rule?->requiredAuthority ?? []
                );
            }
        }

        usort($plans, fn (RegulatoryDocumentPlan $left, RegulatoryDocumentPlan $right): int => [
            $left->documentTypeCode,
            $left->groupingKey,
        ] <=> [
            $right->documentTypeCode,
            $right->groupingKey,
        ]);

        return $plans;
    }

    private function supplierQualified(
        CanonicalSourceSnapshot $snapshot,
        RegulatoryRuleDefinition $rule
    ): bool {
        $supplier = is_array($snapshot->parties['supplier'] ?? null)
            ? $snapshot->parties['supplier']
            : [];
        $categoryIds = is_array($supplier['qualified_category_ids'] ?? null)
            ? $supplier['qualified_category_ids']
            : [];
        $categoryCodes = is_array($supplier['qualified_category_codes'] ?? null)
            ? $supplier['qualified_category_codes']
            : [];

        return in_array($rule->regulatoryCategoryId, array_map('intval', $categoryIds), true)
            || in_array($rule->regulatoryCategoryCode, $categoryCodes, true);
    }

    /**
     * @param  array<string, mixed>  $requirement
     */
    private function authorityValid(
        CanonicalSourceSnapshot $snapshot,
        array $requirement
    ): bool {
        $authority = $snapshot->parties['responsible_professional'] ?? null;
        if (! is_array($authority) || $authority === []) {
            return false;
        }

        $roles = is_array($requirement['roles'] ?? null) ? $requirement['roles'] : [];
        if ($roles !== [] && ! in_array((string) ($authority['authority_role'] ?? ''), $roles, true)) {
            return false;
        }

        return (bool) ($authority['verified'] ?? false)
            && filled($authority['license_number'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function reason(
        string $code,
        ?string $lineId,
        string $messageKey,
        array $parameters = []
    ): array {
        return [
            'code' => $code,
            'severity' => 'error',
            'blocking' => true,
            'line_id' => $lineId,
            'message_key' => $messageKey,
            'parameters' => $parameters,
        ];
    }

    private function quantity(mixed $quantity): string
    {
        return rtrim(rtrim(number_format((float) $quantity, 6, '.', ''), '0'), '.') ?: '0';
    }
}
