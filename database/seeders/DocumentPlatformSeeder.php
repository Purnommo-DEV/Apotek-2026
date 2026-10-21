<?php

namespace Database\Seeders;

use App\Enums\DocumentPlatformTemplateStatus;
use App\Models\DocumentPlatformTemplate;
use App\Models\DocumentType;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Installs the approved, renderer-neutral baseline templates.
 *
 * A template is identified by code and version. Once active, its content hash
 * must remain stable; a changed layout requires a new explicit version.
 */
class DocumentPlatformSeeder extends Seeder
{
    private const EFFECTIVE_FROM = '2026-07-24';

    public function run(): void
    {
        foreach ($this->definitions() as $definition) {
            $documentType = DocumentType::query()
                ->where('code', $definition['document_type_code'])
                ->first();

            if (! $documentType instanceof DocumentType) {
                throw new RuntimeException(
                    'Document Type '.$definition['document_type_code']
                    .' belum tersedia. Jalankan RegulatoryMasterSeeder terlebih dahulu.'
                );
            }

            $identity = [
                'template_code' => $definition['template_code'],
                'template_version' => (string) ($definition['template_version'] ?? '1.0'),
            ];
            $attributes = [
                'document_type_id' => $documentType->id,
                'template_name' => $definition['template_name'],
                'template_type' => 'builtin',
                'status' => DocumentPlatformTemplateStatus::Active->value,
                'active' => true,
                'effective_from' => (string) ($definition['effective_from'] ?? self::EFFECTIVE_FROM),
                'effective_until' => null,
                'branch_scope' => null,
                'distributor_scope' => null,
                'regulatory_scope' => $definition['regulatory_scope'],
                'layout_version' => (string) ($definition['layout_version'] ?? '1.0'),
                'supported_formats' => ['pdf', 'xlsx', 'print_html'],
                'paper_size' => (string) ($definition['paper_size'] ?? 'A4'),
                'orientation' => $definition['orientation'],
                'layout_profile' => $definition['layout_profile'] ?? [
                    'header' => 'enterprise-default',
                    'table' => 'canonical-regulatory-snapshot',
                    'footer' => 'snapshot-and-content-hash',
                    'page_numbering' => true,
                    'qr_evidence' => true,
                ],
                'existing_template_key' => null,
                'existing_template_id' => null,
                'mapping' => $definition['mapping'] ?? [
                    'source' => 'canonical_regulatory_snapshot',
                    'renderer_contract' => 'DocumentRendererPort',
                ],
                'provenance' => (string) ($definition['provenance']
                    ?? 'ERP-V22-002 and ERP-V22-004 approved baseline.'),
                'notes' => (string) ($definition['notes']
                    ?? 'Built-in deterministic template. Content is immutable after activation.'),
                'created_by' => null,
                'approved_by' => null,
                'approved_at' => self::EFFECTIVE_FROM.' 00:00:00',
                'metadata' => [
                    'locales' => $definition['locales'],
                    'priority' => (int) ($definition['priority'] ?? 0),
                    'source_document_type_code' => $definition['document_type_code'],
                    'provenance' => 'ERP-V22-004_ENTERPRISE_DOCUMENT_PLATFORM.md',
                    'activation_actor' => 'SYSTEM_BASELINE',
                    ...($definition['metadata'] ?? []),
                ],
            ];
            $attributes['template_hash'] = $this->templateHash($identity, $attributes);

            $existing = DocumentPlatformTemplate::query()
                ->where($identity)
                ->first();
            if ($existing instanceof DocumentPlatformTemplate) {
                if (! hash_equals((string) $existing->template_hash, $attributes['template_hash'])) {
                    throw new RuntimeException(
                        'Template '.$definition['template_code'].' v'.$identity['template_version']
                        .' sudah ada dengan hash berbeda. Buat versi template baru.'
                    );
                }

                continue;
            }

            DocumentPlatformTemplate::query()->create([
                ...$identity,
                ...$attributes,
            ]);
        }
    }

    /**
     * @return list<array{
     *     document_type_code: string,
     *     template_code: string,
     *     template_name: string,
     *     regulatory_scope: array<string, list<string>>,
     *     orientation: string,
     *     locales: list<string>,
     *     template_version?: string,
     *     layout_version?: string,
     *     priority?: int
     * }>
     */
    private function definitions(): array
    {
        $indonesian = [
            [
                'document_type_code' => 'REGULAR_DRUG_ORDER',
                'template_code' => 'ERP.REGULAR_DRUG_ORDER.DEFAULT',
                'template_name' => 'Surat Pesanan Obat Reguler - Baseline',
                'regulatory_scope' => ['category_codes' => ['regular_drug']],
                'orientation' => 'portrait',
            ],
            [
                'document_type_code' => 'OOT_ORDER',
                'template_code' => 'ERP.OOT_ORDER.DEFAULT',
                'template_name' => 'Surat Pesanan OOT - Baseline',
                'regulatory_scope' => ['category_codes' => ['oot']],
                'orientation' => 'portrait',
            ],
            [
                'document_type_code' => 'PRECURSOR_ORDER',
                'template_code' => 'ERP.PRECURSOR_ORDER.DEFAULT',
                'template_name' => 'Surat Pesanan Prekursor - Baseline',
                'regulatory_scope' => ['category_codes' => ['precursor']],
                'orientation' => 'portrait',
            ],
            [
                'document_type_code' => 'PSYCHOTROPIC_ORDER',
                'template_code' => 'ERP.PSYCHOTROPIC_ORDER.DEFAULT',
                'template_name' => 'Surat Pesanan Psikotropika - Baseline',
                'regulatory_scope' => ['category_codes' => ['psychotropic']],
                'orientation' => 'portrait',
            ],
            [
                'document_type_code' => 'NARCOTIC_ORDER',
                'template_code' => 'ERP.NARCOTIC_ORDER.DEFAULT',
                'template_name' => 'Surat Pesanan Narkotika - Baseline',
                'regulatory_scope' => ['category_codes' => ['narcotic']],
                'orientation' => 'portrait',
            ],
            [
                'document_type_code' => 'MEDICAL_DEVICE_ORDER',
                'template_code' => 'ERP.MEDICAL_DEVICE_ORDER.DEFAULT',
                'template_name' => 'Surat Pesanan Alat Kesehatan - Baseline',
                'regulatory_scope' => ['category_codes' => ['medical_device']],
                'orientation' => 'landscape',
            ],
            [
                'document_type_code' => 'BMHP_ORDER',
                'template_code' => 'ERP.BMHP_ORDER.DEFAULT',
                'template_name' => 'Surat Pesanan BMHP - Baseline',
                'regulatory_scope' => ['category_codes' => ['medical_device']],
                'orientation' => 'landscape',
            ],
            [
                'document_type_code' => 'STANDARD_PURCHASE_ORDER',
                'template_code' => 'ERP.STANDARD_PURCHASE_ORDER.DEFAULT',
                'template_name' => 'Purchase Order Standar - Baseline',
                'regulatory_scope' => [],
                'orientation' => 'landscape',
            ],
        ];
        $indonesian = array_map(
            static fn (array $definition): array => [
                ...$definition,
                'locales' => ['id-ID'],
            ],
            $indonesian
        );
        $englishNames = [
            'REGULAR_DRUG_ORDER' => 'Regular Medicine Order Letter - Baseline',
            'OOT_ORDER' => 'Certain Medicines Order Letter - Baseline',
            'PRECURSOR_ORDER' => 'Pharmaceutical Precursor Order Letter - Baseline',
            'PSYCHOTROPIC_ORDER' => 'Psychotropic Order Letter - Baseline',
            'NARCOTIC_ORDER' => 'Narcotic Order Letter - Baseline',
            'MEDICAL_DEVICE_ORDER' => 'Medical Device Order Letter - Baseline',
            'BMHP_ORDER' => 'Medical Consumables Order Letter - Baseline',
            'STANDARD_PURCHASE_ORDER' => 'Standard Purchase Order - Baseline',
        ];
        $english = array_map(
            static fn (array $definition): array => [
                ...$definition,
                'template_code' => str_replace('.DEFAULT', '.EN', $definition['template_code']),
                'template_name' => $englishNames[$definition['document_type_code']],
                'locales' => ['en-US'],
            ],
            $indonesian
        );

        $baseline = [...$indonesian, ...$english];
        $layoutV11 = array_map(
            static fn (array $definition): array => [
                ...$definition,
                'template_version' => '1.1',
                'template_name' => $definition['template_name'].' Layout 1.1',
                'layout_version' => '1.1',
                'orientation' => 'landscape',
                'priority' => 10,
            ],
            $baseline
        );

        $officialMapping = [
            'source' => 'canonical_regulatory_snapshot',
            'renderer_contract' => 'DocumentRendererPort',
            'placeholders' => [
                'facility_name',
                'facility_address',
                'facility_phone',
                'authority_name',
                'authority_license',
                'supplier_name',
                'supplier_address',
                'supplier_phone',
                'document_number',
                'document_date',
                'items',
                'quantity_in_words',
            ],
        ];
        $regularProfile = [
            'profile' => 'atlas-farma-official-v1',
            'variant' => 'regular',
            'official_master' => 'atlas-farma-regular-order-v1.xlsx',
            'browser_view' => 'document-platform.templates.atlas-farma.regular-order',
            'item_capacity' => 13,
            'two_copies_per_page' => true,
            'multi_sheet_pdf' => true,
            'page_numbering' => false,
            'qr_evidence' => false,
            'pdf_font' => 'times',
            'pdf_cell_height_ratio' => 0.8,
        ];
        $precursorProfile = [
            'profile' => 'atlas-farma-official-v1',
            'variant' => 'precursor',
            'official_master' => 'atlas-farma-precursor-order-v1.xlsx',
            'browser_view' => 'document-platform.templates.atlas-farma.precursor-order',
            'item_capacity' => 2,
            'two_copies_per_page' => false,
            'multi_sheet_pdf' => true,
            'page_numbering' => false,
            'qr_evidence' => false,
            'pdf_font' => 'times',
            'pdf_cell_height_ratio' => 0.8,
        ];
        $regularSourceHash = '87830ea87bad424016bf4c9833a4c00c663748324829268334094f19f3831d1f';
        $precursorSourceHash = 'c16379b8dd05b3834c6986814172398caac42af95cce71af7abce95009cee50f';
        $official = [
            [
                'document_type_code' => 'REGULAR_DRUG_ORDER',
                'template_code' => 'ERP.REGULAR_DRUG_ORDER.DEFAULT',
                'template_name' => 'Surat Pesanan Obat Reguler - Template Resmi Atlas Farma',
                'regulatory_scope' => ['category_codes' => ['regular_drug']],
                'orientation' => 'landscape',
                'paper_size' => 'Folio',
                'layout_profile' => $regularProfile,
                'source_template_sha256' => $regularSourceHash,
            ],
            [
                'document_type_code' => 'PRECURSOR_ORDER',
                'template_code' => 'ERP.PRECURSOR_ORDER.DEFAULT',
                'template_name' => 'Surat Pesanan Prekursor - Template Resmi Atlas Farma',
                'regulatory_scope' => ['category_codes' => ['precursor']],
                'orientation' => 'landscape',
                'paper_size' => 'Letter',
                'layout_profile' => $precursorProfile,
                'source_template_sha256' => $precursorSourceHash,
            ],
            [
                'document_type_code' => 'MEDICAL_DEVICE_ORDER',
                'template_code' => 'ERP.MEDICAL_DEVICE_ORDER.DEFAULT',
                'template_name' => 'Surat Pesanan Alat Kesehatan - Template Resmi Atlas Farma',
                'regulatory_scope' => ['category_codes' => ['medical_device']],
                'orientation' => 'landscape',
                'paper_size' => 'Folio',
                'layout_profile' => $regularProfile,
                'source_template_sha256' => $regularSourceHash,
            ],
            [
                'document_type_code' => 'BMHP_ORDER',
                'template_code' => 'ERP.BMHP_ORDER.DEFAULT',
                'template_name' => 'Surat Pesanan BMHP - Template Resmi Atlas Farma',
                'regulatory_scope' => ['category_codes' => ['medical_device']],
                'orientation' => 'landscape',
                'paper_size' => 'Folio',
                'layout_profile' => $regularProfile,
                'source_template_sha256' => $regularSourceHash,
            ],
        ];
        $official = array_map(
            static fn (array $definition): array => [
                ...$definition,
                'template_version' => '2.3.0',
                'layout_version' => 'atlas-farma-official-v1',
                'effective_from' => '2026-08-01',
                'locales' => ['id-ID'],
                'priority' => 230,
                'mapping' => $officialMapping,
                'provenance' => 'ERP-V23-001 official workbook supplied by Apotek Atlas Farma.',
                'notes' => 'Layout-only implementation. Canonical snapshot, workflow, numbering, and business rules remain unchanged.',
                'metadata' => [
                    'provenance' => 'ERP-V23-001_ENTERPRISE_REGULATORY_DOCUMENT_TEMPLATES.md',
                    'activation_actor' => 'SYSTEM_TEMPLATE_BASELINE',
                    'official_template_owner' => 'Apotek Atlas Farma',
                    'source_template_sha256' => $definition['source_template_sha256'],
                ],
            ],
            $official
        );

        $refinedOfficialMapping = $officialMapping;
        $refinedOfficialMapping['placeholders'][] = 'authority_digital_signature';
        $officialRefined = array_map(
            static function (array $definition) use ($refinedOfficialMapping): array {
                $regular = ($definition['layout_profile']['variant'] ?? null) === 'regular';

                return [
                    ...$definition,
                    'template_name' => $definition['template_name'].' - Refinement 1A',
                    'template_version' => '2.3.1',
                    'layout_version' => 'atlas-farma-official-v1.1',
                    'orientation' => $regular ? 'portrait' : 'landscape',
                    'priority' => 231,
                    'mapping' => $refinedOfficialMapping,
                    'layout_profile' => [
                        ...$definition['layout_profile'],
                        'two_copies_per_page' => false,
                        'single_official_document' => true,
                        'digital_apj_signature' => true,
                    ],
                    'provenance' => 'ERP-V23-001 Part 1A official template refinement.',
                    'notes' => 'Single official document and snapshot-bound transparent PNG APJ signature. Business rules and workflows remain unchanged.',
                    'metadata' => [
                        ...$definition['metadata'],
                        'provenance' => 'ERP-V23-001_ENTERPRISE_REGULATORY_DOCUMENT_TEMPLATES.md#part-1a',
                        'activation_actor' => 'SYSTEM_TEMPLATE_REFINEMENT',
                    ],
                ];
            },
            $official
        );

        return [...$baseline, ...$layoutV11, ...$official, ...$officialRefined];
    }

    /**
     * @param  array<string, mixed>  $identity
     * @param  array<string, mixed>  $attributes
     */
    private function templateHash(array $identity, array $attributes): string
    {
        unset(
            $attributes['template_hash'],
            $attributes['created_by'],
            $attributes['approved_by'],
            $attributes['approved_at'],
            $attributes['status'],
            $attributes['active']
        );

        return RegulatoryPayloadHasher::hash([
            'identity' => $identity,
            'attributes' => $attributes,
        ]);
    }
}
