<?php

namespace Tests\Support;

use App\Models\PurchaseOrder;
use App\Services\DocumentPlatform\Contracts\DocumentRenderContext;
use App\Services\DocumentPlatform\Contracts\DocumentTemplateProfile;
use App\Services\Regulatory\Contracts\CanonicalRegulatorySnapshot;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use Carbon\CarbonImmutable;

trait DocumentPlatformFixture
{
    protected function canonicalDocumentSnapshot(
        string $documentTypeCode = 'REGULAR_DRUG_ORDER',
        ?int $documentTypeId = null,
        string $documentUid = 'RDOC-TEST-001',
        ?int $branchId = null,
        string $locale = 'id-ID',
        ?int $authorityUserId = null
    ): CanonicalRegulatorySnapshot {
        $capturedAt = CarbonImmutable::parse('2026-07-25 09:15:00');
        $categoryCode = $this->categoryCode($documentTypeCode);
        $document = [
            'document_uid' => $documentUid,
            'document_type_id' => $documentTypeId,
            'document_type_code' => $documentTypeCode,
            'grouping_key' => 'fixture-'.$categoryCode,
            'source_line_ids' => [1, 2],
            'rule_references' => [[
                'rule_id' => 1,
                'rule_code' => 'REG.FIXTURE.'.$documentTypeCode,
                'rule_version' => '1.0',
                'reason_code' => 'REG.FIXTURE.MATCHED',
            ]],
            'items' => [
                [
                    'line_id' => 1,
                    'product' => [
                        'id' => 101,
                        'code' => 'MED-001',
                        'name' => 'Paracetamol 500 mg Tablet',
                    ],
                    'regulatory_category_code' => $categoryCode,
                    'regulatory_identity' => 'NIE-DBL1234567890A1',
                    'dosage_form' => 'Tablet',
                    'strength' => '500 mg',
                    'quantity' => '20',
                    'unit' => 'Box',
                    'package_content' => '10 strip x 10 tablet',
                ],
                [
                    'line_id' => 2,
                    'product' => [
                        'id' => 102,
                        'code' => 'MED-002',
                        'name' => 'Vitamin C 500 mg',
                    ],
                    'regulatory_category_code' => $categoryCode,
                    'regulatory_identity' => 'NIE-SD987654321A1',
                    'dosage_form' => 'Kaplet',
                    'strength' => '500 mg',
                    'quantity' => '12.5',
                    'unit' => 'Box',
                    'package_content' => '10 strip x 10 kaplet',
                ],
            ],
            'facility' => [
                'branch_id' => $branchId,
                'code' => 'BR-001',
                'name' => 'Apotek Enterprise',
                'legal_name' => 'Apotek Enterprise Indonesia',
                'legal_address' => 'Jl. Uji Enterprise No. 1, Jakarta',
                'city' => 'Jakarta',
                'license_number' => 'SIA-TEST-001',
                'phone' => '021-555-0101',
            ],
            'supplier' => [
                'id' => null,
                'code' => 'SUP-001',
                'name' => 'PBF Enterprise Sehat',
                'legal_name' => 'PT PBF Enterprise Sehat',
                'legal_address' => 'Jl. Distributor No. 2, Jakarta',
                'license_number' => 'PBF-TEST-001',
            ],
            'authority' => [
                'assignment_id' => 501,
                'assignment_version' => '1.0',
                'pharmacist_id' => 601,
                'user_id' => $authorityUserId,
                'name' => 'Apt. Siti Enterprise, S.Farm.',
                'role' => 'APJ',
                'authority_role' => 'APJ',
                'license_number' => 'SIPA-TEST-001',
                'verified' => true,
                'verified_at' => '2026-07-24T08:00:00+00:00',
                'effective_from' => '2026-07-24',
                'effective_until' => null,
                'evidence_reference' => 'AUTHORITY-EVIDENCE-TEST-001',
                'authority_hash' => hash('sha256', 'AUTHORITY-TEST-001'),
            ],
        ];
        $document['content_hash'] = RegulatoryPayloadHasher::hash($document);

        $arguments = [
            'schemaVersion' => '1.0',
            'canonicalizationVersion' => '1',
            'snapshotUid' => 'RSN-TEST-001',
            'state' => 'resolved',
            'capturedAt' => $capturedAt,
            'effectiveAt' => $capturedAt,
            'locale' => $locale,
            'sourceLineage' => [
                'source_type' => PurchaseOrder::class,
                'source_id' => 9001,
                'source_number' => 'PO/TEST/0001',
                'source_version' => 1,
                'source_hash' => hash('sha256', 'source-fixture-001'),
            ],
            'resolutionLineage' => [
                'resolution_id' => 'RSL-TEST-001',
                'resolution_hash' => hash('sha256', 'resolution-fixture-001'),
                'rule_set_hash' => hash('sha256', 'rule-set-fixture-001'),
            ],
            'package' => [
                'package_uid' => 'RPK-TEST-001',
                'version' => 1,
                'revision' => 1,
                'status' => 'planned',
            ],
            'facility' => $document['facility'],
            'parties' => ['supplier' => $document['supplier']],
            'authority' => $document['authority'],
            'documents' => [$document],
            'evidence' => [[
                'type' => 'fixture',
                'reference' => 'ERP-V22-004-TEST',
            ]],
            'integrity' => [
                'algorithm' => 'sha256',
                'document_hashes' => [$documentUid => $document['content_hash']],
            ],
        ];
        $draft = new CanonicalRegulatorySnapshot(...$arguments, snapshotHash: str_repeat('0', 64));
        $payload = $draft->toArray();
        unset($payload['snapshot_hash']);

        return new CanonicalRegulatorySnapshot(
            ...$arguments,
            snapshotHash: RegulatoryPayloadHasher::hash($payload)
        );
    }

    protected function documentTemplateProfile(
        int $id = 1,
        ?int $documentTypeId = null
    ): DocumentTemplateProfile {
        return new DocumentTemplateProfile(
            id: $id,
            documentTypeId: $documentTypeId,
            templateCode: 'ERP.REGULAR_DRUG_ORDER.DEFAULT',
            templateName: 'Surat Pesanan Obat Reguler - Baseline',
            templateVersion: '1.0',
            templateType: 'builtin',
            active: true,
            effectiveFrom: CarbonImmutable::parse('2026-07-24'),
            effectiveUntil: null,
            branchScope: null,
            distributorScope: null,
            regulatoryScope: null,
            layoutVersion: '1.0',
            supportedFormats: ['pdf', 'xlsx', 'print_html'],
            paperSize: 'A4',
            orientation: 'landscape',
            layoutProfile: ['qr_evidence' => true],
            existingTemplateKey: null,
            existingTemplateId: null,
            mapping: ['source' => 'canonical_regulatory_snapshot'],
            templateHash: hash('sha256', 'document-template-fixture-1.0'),
            metadata: ['locales' => ['id-ID']]
        );
    }

    protected function documentRenderContext(
        string $format,
        string $state = 'previewed',
        array $metadata = []
    ): DocumentRenderContext {
        return new DocumentRenderContext(
            format: $format,
            documentNumber: null,
            state: $state,
            generatedAt: CarbonImmutable::parse('2026-07-25 09:30:00'),
            actor: ['type' => 'system', 'identifier' => 'TEST_RENDERER'],
            metadata: $metadata
        );
    }

    protected function documentOperationContext(
        int $userId,
        string $intent,
        string $mode = 'generate'
    ): RegulatoryOperationContext {
        $at = CarbonImmutable::parse('2026-07-25 10:00:00');

        return new RegulatoryOperationContext(
            mode: $mode,
            intent: $intent,
            requestId: 'REQ-'.strtoupper(substr(hash('sha256', $intent.$userId), 0, 16)),
            correlationId: 'CORR-DOC-PLATFORM-001',
            idempotencyKey: 'IDEMP-'.$intent.'-'.$userId,
            requestedAt: $at,
            effectiveAt: $at,
            actor: [
                'type' => 'human',
                'identifier' => 'USER:'.$userId,
                'user_id' => $userId,
            ],
            permissions: ['*'],
            scope: ['all_branches' => true]
        );
    }

    private function categoryCode(string $documentTypeCode): string
    {
        return match ($documentTypeCode) {
            'REGULAR_DRUG_ORDER' => 'regular_drug',
            'OOT_ORDER' => 'oot',
            'PRECURSOR_ORDER' => 'precursor',
            'PSYCHOTROPIC_ORDER' => 'psychotropic',
            'NARCOTIC_ORDER' => 'narcotic',
            'MEDICAL_DEVICE_ORDER', 'BMHP_ORDER' => 'medical_device',
            default => 'non_regulated_procurement',
        };
    }
}
