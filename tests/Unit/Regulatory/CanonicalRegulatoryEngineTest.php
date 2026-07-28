<?php

namespace Tests\Unit\Regulatory;

use App\Services\Regulatory\Contracts\CanonicalSourceSnapshot;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Contracts\RegulatoryRuleDefinition;
use App\Services\Regulatory\Core\CanonicalRegulatorySnapshotFactory;
use App\Services\Regulatory\Core\DeclarativeRuleEvaluator;
use App\Services\Regulatory\Core\EnterpriseRegulatoryResolver;
use App\Services\Regulatory\Core\RegulatoryCoverageValidator;
use App\Services\Regulatory\Core\RegulatoryPackageBuilder;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class CanonicalRegulatoryEngineTest extends TestCase
{
    public function test_source_snapshot_defaults_optional_collections_and_keeps_integrity(): void
    {
        $payload = $this->sourcePayload([
            'lines' => [$this->line('POI-1', 'regular_drug', 'REGULAR_DRUG_ORDER')],
        ]);
        unset($payload['approved_at'], $payload['approvals'], $payload['policy_references'], $payload['evidence']);

        $snapshot = CanonicalSourceSnapshot::fromArray($payload);

        $this->assertTrue($snapshot->verifyIntegrity());
        $this->assertSame([], $snapshot->approvals);
        $this->assertSame([], $snapshot->policyReferences);
        $this->assertSame([], $snapshot->evidence);
    }

    public function test_tampered_source_snapshot_is_rejected(): void
    {
        $payload = $this->sourcePayload([
            'lines' => [$this->line('POI-1', 'regular_drug', 'REGULAR_DRUG_ORDER')],
        ]);
        $snapshot = CanonicalSourceSnapshot::fromArray($payload);
        $tampered = $snapshot->toArray();
        $tampered['lines'][0]['quantity'] = '99';
        $tampered['source_hash'] = $snapshot->sourceHash;

        $this->expectException(RegulatoryException::class);
        $this->expectExceptionMessage('hash does not match');

        CanonicalSourceSnapshot::fromArray($tampered);
    }

    public function test_declarative_evaluator_uses_exact_values_and_composed_predicates(): void
    {
        $evaluator = new DeclarativeRuleEvaluator;
        $facts = [
            'regulatory' => [
                'category_code' => 'regular_drug',
                'flags' => ['verified', 'licensed'],
            ],
            'line' => ['quantity' => 12],
        ];

        $this->assertTrue($evaluator->matches([
            'all' => [
                ['field' => 'regulatory.category_code', 'operator' => 'equals', 'value' => 'REGULAR_DRUG'],
                ['field' => 'regulatory.flags', 'operator' => 'contains_value', 'value' => 'licensed'],
                ['field' => 'line.quantity', 'operator' => 'greater_or_equal', 'value' => 10],
            ],
        ], $facts));
        $this->assertFalse($evaluator->matches([
            'field' => 'regulatory.category_code',
            'operator' => 'equals',
            'value' => 'drug',
        ], $facts));
        $this->assertTrue($evaluator->matches([
            'any' => [
                ['field' => 'regulatory.category_code', 'operator' => 'equals', 'value' => 'narcotic'],
                ['field' => 'regulatory.category_code', 'operator' => 'equals', 'value' => 'regular_drug'],
            ],
        ], $facts));
    }

    public function test_invalid_operator_is_fail_closed(): void
    {
        $this->expectException(RegulatoryException::class);
        $this->expectExceptionMessage('invalid declarative predicate');

        (new DeclarativeRuleEvaluator)->matches([
            'field' => 'regulatory.category_code',
            'operator' => 'contains',
            'value' => 'drug',
        ], ['regulatory' => ['category_code' => 'regular_drug']]);
    }

    public function test_missing_assignment_blocks_without_creating_a_document(): void
    {
        $snapshot = CanonicalSourceSnapshot::fromArray($this->sourcePayload([
            'lines' => [$this->line('POI-1', null, null, [])],
        ]));
        $resolution = $this->resolver()->resolve($snapshot, [$this->rule()]);

        $this->assertSame('blocked', $resolution->status);
        $this->assertSame('REG.PRODUCT.ASSIGNMENT_MISSING', $resolution->blockers[0]['code']);
        $this->assertSame([], $resolution->documentPlans);
        $this->assertSame(['POI-1'], $resolution->coverage['omissions']);
    }

    public function test_assignment_conflict_is_blocked_deterministically(): void
    {
        $line = $this->line('POI-1', 'regular_drug', 'REGULAR_DRUG_ORDER');
        $line['regulatory_assignments'][] = $this->assignment(
            id: 11,
            category: 'regular_drug',
            document: 'REGULAR_DRUG_ORDER',
            identity: 'MED-001',
            priority: 10
        );
        $snapshot = CanonicalSourceSnapshot::fromArray($this->sourcePayload(['lines' => [$line]]));

        $resolution = $this->resolver()->resolve($snapshot, [$this->rule()]);

        $this->assertSame('blocked', $resolution->status);
        $this->assertSame('REG.CLASSIFICATION.ASSIGNMENT_CONFLICT', $resolution->blockers[0]['code']);
        $this->assertSame($resolution->resolutionHash, $this->resolver()->resolve($snapshot, [$this->rule()])->resolutionHash);
    }

    public function test_mixed_standard_lines_share_one_package_document_and_preserve_quantity(): void
    {
        $snapshot = CanonicalSourceSnapshot::fromArray($this->sourcePayload([
            'lines' => [
                $this->line('POI-1', 'natural_medicine', 'STANDARD_PURCHASE_ORDER', [], 'NAT-001'),
                $this->line('POI-2', 'cosmetic', 'STANDARD_PURCHASE_ORDER', [], 'COS-001'),
            ],
        ]));
        $rules = [
            $this->rule(
                id: 101,
                code: 'REG.PURCHASE.NATURAL.STANDARD',
                category: 'natural_medicine',
                document: 'STANDARD_PURCHASE_ORDER'
            ),
            $this->rule(
                id: 102,
                code: 'REG.PURCHASE.COSMETIC.STANDARD',
                category: 'cosmetic',
                document: 'STANDARD_PURCHASE_ORDER'
            ),
        ];

        $resolution = $this->resolver()->resolve($snapshot, $rules);

        $this->assertSame('resolved', $resolution->status);
        $this->assertTrue($resolution->coverage['coverage_complete']);
        $this->assertCount(1, $resolution->documentPlans);
        $this->assertSame(['POI-1', 'POI-2'], $resolution->documentPlans[0]->sourceLineIds);
        $this->assertSame(['1', '1'], collect($resolution->lineDecisions)->pluck('quantity')->all());
    }

    public function test_mixed_regulatory_purchase_splits_documents_and_preserves_exact_coverage(): void
    {
        $lines = [
            $this->line('POI-1', 'regular_drug', 'REGULAR_DRUG_ORDER', [], 'REG-001'),
            $this->line('POI-2', 'regular_drug', 'REGULAR_DRUG_ORDER', [], 'REG-002'),
            $this->line('POI-3', 'precursor', 'PRECURSOR_ORDER', [], 'PRE-001'),
            $this->line('POI-4', 'precursor', 'PRECURSOR_ORDER', [], 'PRE-002'),
            $this->line('POI-5', 'psychotropic', 'PSYCHOTROPIC_ORDER', [], 'PSY-001'),
            $this->line('POI-6', 'psychotropic', 'PSYCHOTROPIC_ORDER', [], 'PSY-002'),
            $this->line('POI-7', 'narcotic', 'NARCOTIC_ORDER', [], 'NAR-001'),
            $this->line('POI-8', 'narcotic', 'NARCOTIC_ORDER', [], 'NAR-002'),
            $this->line('POI-9', 'medical_device', 'MEDICAL_DEVICE_ORDER', [], 'ALK-001'),
            $this->line('POI-10', 'medical_device', 'BMHP_ORDER', [], 'BMHP-001'),
        ];
        $snapshot = CanonicalSourceSnapshot::fromArray($this->sourcePayload([
            'lines' => $lines,
        ]));
        $rules = [
            $this->rule(201, 'REG.PURCHASE.REGULAR', 'regular_drug', 'REGULAR_DRUG_ORDER'),
            $this->rule(202, 'REG.PURCHASE.PRECURSOR', 'precursor', 'PRECURSOR_ORDER'),
            $this->rule(203, 'REG.PURCHASE.PSYCHOTROPIC', 'psychotropic', 'PSYCHOTROPIC_ORDER'),
            $this->rule(
                204,
                'REG.PURCHASE.NARCOTIC',
                'narcotic',
                'NARCOTIC_ORDER',
                maxDistinctProducts: 1
            ),
            $this->rule(205, 'REG.PURCHASE.MEDICAL_DEVICE', 'medical_device', 'MEDICAL_DEVICE_ORDER'),
            $this->rule(206, 'REG.PURCHASE.BMHP', 'medical_device', 'BMHP_ORDER'),
        ];

        $resolution = $this->resolver()->resolve($snapshot, $rules);
        $documentCounts = collect($resolution->documentPlans)
            ->countBy(fn ($plan): string => $plan->documentTypeCode)
            ->all();
        $coveredLines = collect($resolution->documentPlans)
            ->flatMap(fn ($plan): array => $plan->sourceLineIds)
            ->sort()
            ->values()
            ->all();
        $sourceLines = collect($lines)->pluck('line_id')->sort()->values()->all();

        $this->assertSame('resolved', $resolution->status);
        $this->assertTrue($resolution->coverage['coverage_complete']);
        $this->assertSame([
            'BMHP_ORDER' => 1,
            'MEDICAL_DEVICE_ORDER' => 1,
            'NARCOTIC_ORDER' => 2,
            'PRECURSOR_ORDER' => 1,
            'PSYCHOTROPIC_ORDER' => 1,
            'REGULAR_DRUG_ORDER' => 1,
        ], $documentCounts);
        $this->assertSame($sourceLines, $coveredLines);
        $this->assertCount(count($sourceLines), array_unique($coveredLines));
    }

    public function test_supplier_and_authority_requirements_fail_closed_independently(): void
    {
        $snapshot = CanonicalSourceSnapshot::fromArray($this->sourcePayload());
        $rule = $this->rule(
            supplierQualificationRequired: true,
            requiredAuthority: ['roles' => ['APJ']]
        );

        $supplierBlocked = $this->resolver()->resolve($snapshot, [$rule]);
        $this->assertSame('blocked', $supplierBlocked->status);
        $this->assertSame('REG.SUPPLIER.NOT_QUALIFIED', $supplierBlocked->blockers[0]['code']);

        $payload = $snapshot->toArray();
        unset($payload['source_hash']);
        $payload['parties']['supplier']['qualified_category_codes'] = ['regular_drug'];
        $qualifiedSupplierSnapshot = CanonicalSourceSnapshot::fromArray($payload);
        $authorityBlocked = $this->resolver()->resolve($qualifiedSupplierSnapshot, [$rule]);

        $this->assertSame('blocked', $authorityBlocked->status);
        $this->assertSame('REG.AUTHORITY.INVALID', $authorityBlocked->blockers[0]['code']);
    }

    public function test_package_and_canonical_snapshot_are_immutable_replay_inputs(): void
    {
        $source = CanonicalSourceSnapshot::fromArray($this->sourcePayload([
            'lines' => [$this->line('POI-1', 'regular_drug', 'REGULAR_DRUG_ORDER')],
        ]));
        $resolution = $this->resolver()->resolve($source, [$this->rule()]);
        $context = new RegulatoryOperationContext(
            mode: 'shadow',
            intent: 'purchase.regulatory_documents',
            requestId: 'REQ-REG-1',
            correlationId: 'CORR-REG-1',
            idempotencyKey: 'IDEMP-REG-1',
            requestedAt: CarbonImmutable::parse('2026-07-24 09:00:00'),
            effectiveAt: CarbonImmutable::parse('2026-07-24 09:00:00'),
            actor: ['type' => 'simulation', 'identifier' => 'SIMULATION'],
            permissions: ['regulatory.resolve'],
            scope: ['branch_ids' => [1]],
            options: ['persist' => false]
        );
        $package = (new RegulatoryPackageBuilder)->build($source, $resolution, $context);
        $canonical = (new CanonicalRegulatorySnapshotFactory)->make($source, $resolution, $package);

        $this->assertTrue($canonical->verifyIntegrity());
        $this->assertSame($source->sourceHash, $canonical->sourceLineage['source_hash']);
        $this->assertCount(1, $canonical->documents);
        $this->assertSame('POI-1', $canonical->documents[0]['items'][0]['line_id']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function sourcePayload(array $overrides = []): array
    {
        $payload = [
            'schema_version' => '1.0',
            'snapshot_id' => 'CPS-TEST-001',
            'snapshot_type' => 'canonical_purchase_snapshot',
            'source_type' => 'purchase_order',
            'source_id' => 1,
            'source_number' => 'PO-TEST-001',
            'source_version' => 'POV-TEST-001',
            'captured_at' => '2026-07-24T09:00:00+00:00',
            'effective_at' => '2026-07-24T09:00:00+00:00',
            'approved_at' => '2026-07-24T08:00:00+00:00',
            'source_status' => 'approved',
            'source_eligibility' => true,
            'request_id' => 'REQ-TEST-001',
            'correlation_id' => 'CORR-TEST-001',
            'idempotency_key' => 'IDEMP-TEST-001',
            'intent' => 'purchase.regulatory_documents',
            'actor' => ['type' => 'simulation', 'identifier' => 'SIMULATION'],
            'scope' => ['branch_id' => 1, 'locale' => 'id_ID', 'currency' => 'IDR'],
            'parties' => [
                'facility' => ['branch_id' => 1, 'verified' => true],
                'supplier' => ['id' => 5, 'active' => true],
                'responsible_professional' => null,
            ],
            'lines' => [$this->line('POI-1', 'regular_drug', 'REGULAR_DRUG_ORDER')],
            'approvals' => [],
            'policy_references' => [],
            'evidence' => [['type' => 'test', 'reference' => 'TEST-001']],
            'canonicalization_version' => '1',
        ];

        foreach ($overrides as $key => $value) {
            $payload[$key] = $value;
        }

        return $payload;
    }

    /**
     * @param  list<array<string, mixed>>  $assignments
     * @return array<string, mixed>
     */
    private function line(
        string $lineId,
        ?string $category,
        ?string $document,
        array $assignments = [],
        string $identity = 'MED-001'
    ): array {
        if ($assignments === [] && $category !== null && $document !== null) {
            $assignments = [$this->assignment(10, $category, $document, $identity)];
        }

        return [
            'line_id' => $lineId,
            'medicine_id' => (int) substr($lineId, 5),
            'product_code' => 'MED-'.$lineId,
            'product_name' => 'Medicine '.$lineId,
            'product_profile_verified' => true,
            'product_profile_id' => 20,
            'quantity' => '1',
            'regulatory_assignments' => $assignments,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function assignment(
        int $id,
        string $category,
        string $document,
        string $identity,
        int $priority = 10
    ): array {
        return [
            'assignment_id' => $id,
            'version' => '1.0',
            'category_id' => 1,
            'category_code' => $category,
            'expected_document_type_id' => 20,
            'expected_document_type_code' => $document,
            'regulatory_identity' => $identity,
            'priority' => $priority,
            'facts' => [],
            'evidence' => ['reference' => 'ASSIGN-'.$id],
            'assignment_hash' => 'HASH-'.$id,
        ];
    }

    private function rule(
        int $id = 100,
        string $code = 'REG.PURCHASE.REGULAR.STANDARD',
        string $category = 'regular_drug',
        string $document = 'REGULAR_DRUG_ORDER',
        ?int $maxDistinctProducts = null,
        bool $supplierQualificationRequired = false,
        array $requiredAuthority = []
    ): RegulatoryRuleDefinition {
        return new RegulatoryRuleDefinition(
            ruleId: $id,
            ruleCode: $code,
            version: '1.0',
            regulatoryCategoryId: 1,
            regulatoryCategoryCode: $category,
            documentTypeCode: $document,
            documentTypeId: 20,
            sourceIntent: 'purchase.regulatory_documents',
            effectiveFrom: CarbonImmutable::parse('2026-07-24'),
            effectiveUntil: null,
            predicate: [
                'all' => [
                    ['field' => 'regulatory.category_code', 'operator' => 'equals', 'value' => $category],
                    ['field' => 'regulatory.expected_document_type_code', 'operator' => 'equals', 'value' => $document],
                ],
            ],
            separationKey: $document === 'STANDARD_PURCHASE_ORDER'
                ? 'commercial-standard'
                : 'route:'.$category,
            groupingFields: ['source.id', 'parties.supplier.id', 'parties.facility.branch_id'],
            maxDistinctProducts: $maxDistinctProducts,
            requiredFacts: [],
            requiredAuthority: $requiredAuthority,
            supplierQualificationRequired: $supplierQualificationRequired,
            retentionDays: null,
            priority: 500,
            exclusivityGroup: 'purchase-regulatory-route',
            severity: 'error',
            reasonCode: 'REG.ROUTE.'.strtoupper($category),
            messageKey: 'regulatory.route.'.strtolower($category),
            ruleHash: 'RULE-HASH-'.$id,
            legalSource: ['code' => 'ERP_V22_APPROVED_BASELINE'],
        );
    }

    private function resolver(): EnterpriseRegulatoryResolver
    {
        return new EnterpriseRegulatoryResolver(
            new DeclarativeRuleEvaluator,
            new RegulatoryCoverageValidator
        );
    }
}
