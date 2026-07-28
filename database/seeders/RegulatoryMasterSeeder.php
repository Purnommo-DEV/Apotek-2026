<?php

namespace Database\Seeders;

use App\Enums\RegulatoryMasterStatus;
use App\Models\DocumentNumberSetting;
use App\Models\DocumentType;
use App\Models\RegulatoryCategory;
use App\Models\RegulatoryLegalSource;
use App\Models\RegulatoryRule;
use App\Services\Regulatory\Infrastructure\PurchaseOrderSnapshotProvider;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use RuntimeException;

class RegulatoryMasterSeeder extends Seeder
{
    private const BASELINE_DATE = '2026-07-24';

    public function run(): void
    {
        $sources = $this->legalSources();
        $documentTypes = $this->documentTypes();
        $categories = $this->categories($sources);

        $this->numbering($documentTypes);
        $this->rules($sources, $categories, $documentTypes);
    }

    /**
     * @return array<string, RegulatoryLegalSource>
     */
    private function legalSources(): array
    {
        $definitions = [
            'PERMENKES_5_2023' => [
                'version' => '2023',
                'title' => 'Permenkes Nomor 5 Tahun 2023 tentang Narkotika, Psikotropika, dan Prekursor Farmasi',
                'authority' => 'Kementerian Kesehatan Republik Indonesia',
                'reference_number' => 'Permenkes Nomor 5 Tahun 2023',
                'source_url' => 'https://jdih.kemkes.go.id/documents/peraturan-menteri-kesehatan-nomor-5-tahun-2023',
            ],
            'PERMENKES_5_2026' => [
                'version' => '2026',
                'title' => 'Permenkes Nomor 5 Tahun 2026 tentang Perbekalan Kesehatan',
                'authority' => 'Kementerian Kesehatan Republik Indonesia',
                'reference_number' => 'Permenkes Nomor 5 Tahun 2026',
                'source_url' => 'https://jdih.kemkes.go.id/documents/peraturan-menteri-kesehatan-nomor-5-tahun-2026',
            ],
            'PERBPOM_12_2025' => [
                'version' => '2025',
                'title' => 'PerBPOM Nomor 12 Tahun 2025 tentang Obat-Obat Tertentu',
                'authority' => 'Badan Pengawas Obat dan Makanan Republik Indonesia',
                'reference_number' => 'PerBPOM Nomor 12 Tahun 2025',
                'source_url' => 'https://jdih.pom.go.id/view/slide/1656/12/2025/e04f28465975be111cfca2c01ae98ae8',
            ],
            'PERBPOM_5_2026' => [
                'version' => '2026',
                'title' => 'PerBPOM Nomor 5 Tahun 2026 tentang Pengelolaan Obat di Fasilitas Pelayanan Kefarmasian',
                'authority' => 'Badan Pengawas Obat dan Makanan Republik Indonesia',
                'reference_number' => 'PerBPOM Nomor 5 Tahun 2026',
                'source_url' => 'https://jdih.pom.go.id/view/slide/1742/5/2026/34ce92086fac27b522596f814b3ea278',
            ],
            'ERP_V22_APPROVED_BASELINE' => [
                'version' => '1.0',
                'title' => 'ERP v2.2 Approved Regulatory Requirement and Architecture Baseline',
                'authority' => 'Enterprise Architecture Governance',
                'reference_number' => 'ERP-V22-001 / ERP-V22-002',
                'source_url' => null,
            ],
        ];
        $models = [];
        foreach ($definitions as $code => $definition) {
            $attributes = [
                'code' => $code,
                ...$definition,
                'effective_from' => self::BASELINE_DATE,
                'effective_until' => null,
                'status' => RegulatoryMasterStatus::Active->value,
                'notes' => 'Approved baseline from ERP-V22-001 and ERP-V22-002.',
                'metadata' => [
                    'provenance' => 'ERP-V22-001_ENTERPRISE_REGULATORY_REQUIREMENT_ANALYSIS.md',
                    'activation_basis' => 'approved_ssot_baseline',
                    'activation_actor' => 'SYSTEM_BASELINE',
                ],
                'created_by' => null,
                'approved_by' => null,
                'approved_at' => self::BASELINE_DATE.' 00:00:00',
            ];
            $attributes['content_hash'] = $this->hash($attributes, 'content_hash');
            /** @var RegulatoryLegalSource $source */
            $source = $this->ensureImmutable(
                RegulatoryLegalSource::class,
                ['code' => $code, 'version' => $definition['version']],
                $attributes,
                'content_hash'
            );
            $models[$code] = $source;
        }

        return $models;
    }

    /**
     * @return array<string, DocumentType>
     */
    private function documentTypes(): array
    {
        $definitions = [
            'REGULAR_DRUG_ORDER' => ['Surat Pesanan Obat Reguler', 'SP-OBT'],
            'OOT_ORDER' => ['Surat Pesanan OOT', 'SP-OOT'],
            'PRECURSOR_ORDER' => ['Surat Pesanan Prekursor', 'SP-PRE'],
            'PSYCHOTROPIC_ORDER' => ['Surat Pesanan Psikotropika', 'SP-PSI'],
            'NARCOTIC_ORDER' => ['Surat Pesanan Narkotika', 'SP-NAR'],
            'MEDICAL_DEVICE_ORDER' => ['Surat Pesanan Alat Kesehatan', 'SP-ALK'],
            'BMHP_ORDER' => ['Surat Pesanan BMHP', 'SP-BMHP'],
            'STANDARD_PURCHASE_ORDER' => ['Purchase Order Standar', 'PO-STD'],
        ];
        $models = [];
        foreach ($definitions as $code => [$name, $prefix]) {
            $documentType = DocumentType::withTrashed()->firstOrNew(['code' => $code]);
            if (! $documentType->exists) {
                $documentType->fill([
                    'name' => $name,
                    'source_module' => 'regulatory',
                    'print_type' => 'regulatory.'.strtolower(str_replace('_', '-', $code)),
                    'default_template' => null,
                    'retention_days' => null,
                    'description' => 'Document Type regulatory approved by ERP-V22-001.',
                    'is_active' => true,
                    'meta' => [
                        'classification' => $code === 'STANDARD_PURCHASE_ORDER'
                            ? 'commercial'
                            : 'regulatory',
                        'supported_formats' => ['pdf', 'xlsx', 'print'],
                        'renderer_phase' => 'ERP v2.2 Part 4',
                        'number_prefix_baseline' => $prefix,
                    ],
                ])->save();
            }
            if ($documentType->trashed()) {
                $documentType->restore();
            }
            $models[$code] = $documentType->refresh();
        }

        return $models;
    }

    /**
     * @param  array<string, RegulatoryLegalSource>  $sources
     * @return array<string, RegulatoryCategory>
     */
    private function categories(array $sources): array
    {
        $definitions = [
            'regular_drug' => ['Obat Reguler', false, 'PERBPOM_5_2026'],
            'oot' => ['Obat-Obat Tertentu', true, 'PERBPOM_12_2025'],
            'precursor' => ['Prekursor Farmasi', true, 'PERMENKES_5_2023'],
            'psychotropic' => ['Psikotropika', true, 'PERMENKES_5_2023'],
            'narcotic' => ['Narkotika', true, 'PERMENKES_5_2023'],
            'medical_device' => ['Alat Kesehatan', false, 'PERMENKES_5_2026'],
            'natural_medicine' => ['Obat Bahan Alam', false, 'PERMENKES_5_2026'],
            'cosmetic' => ['Kosmetik', false, 'PERMENKES_5_2026'],
            'health_supplement' => ['Suplemen Kesehatan', false, 'PERMENKES_5_2026'],
            'quasi_drug' => ['Obat Kuasi', false, 'PERMENKES_5_2026'],
            'pkrt' => ['Perbekalan Kesehatan Rumah Tangga', false, 'PERMENKES_5_2026'],
            'non_regulated_procurement' => ['Procurement Non-Regulasi Khusus', false, 'ERP_V22_APPROVED_BASELINE'],
        ];
        $models = [];
        foreach ($definitions as $code => [$name, $controlled, $sourceCode]) {
            $attributes = [
                'legal_source_id' => $sources[$sourceCode]->id,
                'code' => $code,
                'version' => '1.0',
                'name' => $name,
                'description' => 'Regulatory category approved by ERP-V22-001.',
                'exclusivity_group' => 'purchase-regulatory-route',
                'is_controlled' => $controlled,
                'effective_from' => self::BASELINE_DATE,
                'effective_until' => null,
                'status' => RegulatoryMasterStatus::Active->value,
                'legal_reference' => $sources[$sourceCode]->reference_number,
                'notes' => $code === 'medical_device'
                    ? 'BMHP remains an operational Product Category; routing requires explicit legal identity.'
                    : null,
                'metadata' => [
                    'provenance' => 'ERP-V22-001 section 8.1',
                    'activation_actor' => 'SYSTEM_BASELINE',
                ],
            ];
            $attributes['definition_hash'] = $this->hash($attributes, 'definition_hash');
            /** @var RegulatoryCategory $category */
            $category = $this->ensureImmutable(
                RegulatoryCategory::class,
                ['code' => $code, 'version' => '1.0'],
                $attributes,
                'definition_hash'
            );
            $models[$code] = $category;
        }

        return $models;
    }

    /**
     * @param  array<string, DocumentType>  $documentTypes
     */
    private function numbering(array $documentTypes): void
    {
        foreach ($documentTypes as $code => $documentType) {
            $prefix = (string) ($documentType->meta['number_prefix_baseline'] ?? 'REG');
            DocumentNumberSetting::query()->firstOrCreate([
                'type' => 'regulatory.'.strtolower(str_replace('_', '-', $code)),
            ], [
                'label' => $documentType->name,
                'prefix' => $prefix,
                'suffix' => null,
                'separator' => '-',
                'number_length' => 6,
                'start_number' => 1,
                'reset_period' => 'monthly',
                'include_date' => true,
                'date_format' => 'Ym',
                'auto_generate' => true,
                'notes' => 'Independent regulatory sequence baseline; configurable before authoritative activation.',
            ]);
        }
    }

    /**
     * @param  array<string, RegulatoryLegalSource>  $sources
     * @param  array<string, RegulatoryCategory>  $categories
     * @param  array<string, DocumentType>  $documentTypes
     */
    private function rules(array $sources, array $categories, array $documentTypes): void
    {
        $definitions = [
            ['regular_drug', 'REGULAR_DRUG_ORDER', 'PERBPOM_5_2026', true, true],
            ['oot', 'OOT_ORDER', 'PERBPOM_12_2025', true, true],
            ['precursor', 'PRECURSOR_ORDER', 'PERMENKES_5_2023', true, true],
            ['psychotropic', 'PSYCHOTROPIC_ORDER', 'PERMENKES_5_2023', true, true],
            ['narcotic', 'NARCOTIC_ORDER', 'PERMENKES_5_2023', true, true],
            ['medical_device', 'MEDICAL_DEVICE_ORDER', 'PERMENKES_5_2026', false, true],
            ['medical_device', 'BMHP_ORDER', 'ERP_V22_APPROVED_BASELINE', false, true],
            ['natural_medicine', 'STANDARD_PURCHASE_ORDER', 'PERMENKES_5_2026', false, true],
            ['cosmetic', 'STANDARD_PURCHASE_ORDER', 'PERMENKES_5_2026', false, true],
            ['health_supplement', 'STANDARD_PURCHASE_ORDER', 'PERMENKES_5_2026', false, true],
            ['quasi_drug', 'STANDARD_PURCHASE_ORDER', 'PERMENKES_5_2026', false, true],
            ['pkrt', 'STANDARD_PURCHASE_ORDER', 'PERMENKES_5_2026', false, true],
            ['non_regulated_procurement', 'STANDARD_PURCHASE_ORDER', 'ERP_V22_APPROVED_BASELINE', false, true],
        ];

        foreach ($definitions as [$categoryCode, $documentCode, $sourceCode, $requiresApj, $requiresSupplier]) {
            $isStandard = $documentCode === 'STANDARD_PURCHASE_ORDER';
            $isNarcotic = $categoryCode === 'narcotic';
            $groupingFields = [
                'source.id',
                'parties.supplier.id',
                'parties.facility.branch_id',
            ];
            if (! $isStandard) {
                $groupingFields[] = 'regulatory.category_code';
            }
            if ($isNarcotic) {
                $groupingFields[] = 'regulatory.regulatory_identity';
            }

            $ruleCode = 'REG.PURCHASE.'.strtoupper($categoryCode).'.'.$documentCode;
            $attributes = [
                'rule_code' => $ruleCode,
                'version' => '1.0',
                'regulatory_category_id' => $categories[$categoryCode]->id,
                'document_type_id' => $documentTypes[$documentCode]->id,
                'document_type_code' => $documentCode,
                'legal_source_id' => $sources[$sourceCode]->id,
                'source_intent' => PurchaseOrderSnapshotProvider::INTENT,
                'effective_from' => self::BASELINE_DATE,
                'effective_until' => null,
                'status' => RegulatoryMasterStatus::Active->value,
                'predicate' => [
                    'all' => [
                        [
                            'field' => 'regulatory.category_code',
                            'operator' => 'equals',
                            'value' => $categoryCode,
                        ],
                        [
                            'field' => 'regulatory.expected_document_type_code',
                            'operator' => 'equals',
                            'value' => $documentCode,
                        ],
                        [
                            'field' => 'line.product_profile_verified',
                            'operator' => 'equals',
                            'value' => true,
                        ],
                        [
                            'field' => 'parties.facility.verified',
                            'operator' => 'equals',
                            'value' => true,
                        ],
                    ],
                ],
                'separation_key' => $isStandard ? 'commercial-standard' : 'route:'.$categoryCode,
                'grouping_fields' => $groupingFields,
                'max_distinct_products' => $isNarcotic ? 1 : null,
                'required_facts' => [
                    'parties.facility.profile_id',
                    'parties.facility.license_number',
                    'parties.supplier.id',
                    'line.product_profile_id',
                    'regulatory.assignment_id',
                    'regulatory.evidence.reference',
                ],
                'required_authority' => $requiresApj ? ['roles' => ['APJ']] : [],
                'supplier_qualification_required' => $requiresSupplier,
                'retention_days' => null,
                'priority' => 500,
                'exclusivity_group' => 'purchase-regulatory-route',
                'severity' => 'error',
                'reason_code' => 'REG.ROUTE.'.strtoupper($categoryCode).'.'.$documentCode,
                'message_key' => 'regulatory.route.'.strtolower($categoryCode).'.'.strtolower($documentCode),
                'notes' => 'Declarative baseline rule. No ProductType, substring, switch, or renderer dependency.',
                'created_by' => null,
                'approved_by' => null,
                'approved_at' => self::BASELINE_DATE.' 00:00:00',
                'metadata' => [
                    'provenance' => 'ERP-V22-001 section 5.1 and ERP-V22-002',
                    'activation_actor' => 'SYSTEM_BASELINE',
                    'authoritative_enabled' => false,
                ],
            ];
            $attributes['rule_hash'] = $this->hash($attributes, 'rule_hash');
            $this->ensureImmutable(
                RegulatoryRule::class,
                ['rule_code' => $ruleCode, 'version' => '1.0'],
                $attributes,
                'rule_hash'
            );
        }
    }

    /**
     * @template TModel of Model
     * @param  class-string<TModel>  $modelClass
     * @param  array<string, mixed>  $identity
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    private function ensureImmutable(
        string $modelClass,
        array $identity,
        array $attributes,
        string $hashField
    ): Model {
        /** @var TModel|null $existing */
        $existing = $modelClass::query()->where($identity)->first();
        if ($existing !== null) {
            if (! hash_equals((string) $existing->getAttribute($hashField), (string) $attributes[$hashField])) {
                throw new RuntimeException(
                    "{$modelClass} {$hashField} differs from active baseline; create an explicit new version."
                );
            }

            return $existing;
        }

        /** @var TModel $created */
        $created = $modelClass::query()->create($attributes);

        return $created;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function hash(array $attributes, string $hashField): string
    {
        unset(
            $attributes[$hashField],
            $attributes['status'],
            $attributes['created_by'],
            $attributes['approved_by'],
            $attributes['approved_at'],
            $attributes['verified_by'],
            $attributes['verified_at']
        );

        return RegulatoryPayloadHasher::hash($attributes);
    }
}
