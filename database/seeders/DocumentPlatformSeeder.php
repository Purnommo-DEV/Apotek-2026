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
                'effective_from' => self::EFFECTIVE_FROM,
                'effective_until' => null,
                'branch_scope' => null,
                'distributor_scope' => null,
                'regulatory_scope' => $definition['regulatory_scope'],
                'layout_version' => (string) ($definition['layout_version'] ?? '1.0'),
                'supported_formats' => ['pdf', 'xlsx', 'print_html'],
                'paper_size' => 'A4',
                'orientation' => $definition['orientation'],
                'layout_profile' => [
                    'header' => 'enterprise-default',
                    'table' => 'canonical-regulatory-snapshot',
                    'footer' => 'snapshot-and-content-hash',
                    'page_numbering' => true,
                    'qr_evidence' => true,
                ],
                'existing_template_key' => null,
                'existing_template_id' => null,
                'mapping' => [
                    'source' => 'canonical_regulatory_snapshot',
                    'renderer_contract' => 'DocumentRendererPort',
                ],
                'provenance' => 'ERP-V22-002 and ERP-V22-004 approved baseline.',
                'notes' => 'Built-in deterministic template. Content is immutable after activation.',
                'created_by' => null,
                'approved_by' => null,
                'approved_at' => self::EFFECTIVE_FROM.' 00:00:00',
                'metadata' => [
                    'locales' => $definition['locales'],
                    'priority' => (int) ($definition['priority'] ?? 0),
                    'source_document_type_code' => $definition['document_type_code'],
                    'provenance' => 'ERP-V22-004_ENTERPRISE_DOCUMENT_PLATFORM.md',
                    'activation_actor' => 'SYSTEM_BASELINE',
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

        return [...$baseline, ...$layoutV11];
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
