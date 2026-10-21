<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use App\Enums\PharmacistStatus;
use App\Enums\ProcurementLetterType;
use App\Models\DocumentSignature;
use App\Models\DocumentType;
use App\Models\Pharmacist;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SystemSetting;
use App\Services\DocumentPlatform\Contracts\OperationalPurchaseOrderDocumentPlan;
use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use App\Services\Regulatory\Contracts\CanonicalRegulatorySnapshot;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class OperationalPurchaseOrderDocumentAdapter
{
    public const INTENT = 'document_platform.operational_purchase_order';

    /**
     * Build a presentation snapshot directly from operational Purchase Order data.
     * Regulatory rules, assignments, packages, and validation are intentionally absent.
     */
    public function plan(
        PurchaseOrder $purchaseOrder,
        RegulatoryOperationContext $context
    ): OperationalPurchaseOrderDocumentPlan {
        $purchaseOrder->loadMissing([
            'branch',
            'supplier',
            'items.unit',
            'items.medicine.dosageForm',
        ]);
        $purchaseOrder->setRelation('items', $purchaseOrder->items->sortBy('id')->values());

        $this->assertSourceComplete($purchaseOrder);

        $groups = $this->documentGroups($purchaseOrder);
        $documentTypes = DocumentType::query()
            ->where('is_active', true)
            ->whereIn('code', array_keys($groups))
            ->get(['id', 'code', 'name'])
            ->keyBy('code');
        $missingTypes = collect(array_keys($groups))
            ->reject(fn (string $code): bool => $documentTypes->has($code))
            ->values()
            ->all();
        if ($missingTypes !== []) {
            throw new DocumentPlatformException(
                'DOC.OPERATIONAL.DOCUMENT_TYPE_MISSING',
                'Document Type operasional untuk Surat Pesanan belum tersedia atau tidak aktif.',
                ['document_type_codes' => $missingTypes]
            );
        }

        $facility = $this->facility($purchaseOrder);
        $supplier = $this->supplier($purchaseOrder);
        $authority = $this->authority($purchaseOrder, $context);
        $companyProfile = $this->companyProfile();
        $sourceFingerprint = $this->sourceFingerprint(
            $purchaseOrder,
            $groups,
            $facility,
            $supplier,
            $authority,
            $companyProfile
        );
        $sourceVersion = 'OPV-'.strtoupper(substr($sourceFingerprint, 0, 24));
        $sourceLineage = [
            'snapshot_id' => 'OPS-'.strtoupper(substr(RegulatoryPayloadHasher::hash([
                'purchase_order_id' => (int) $purchaseOrder->id,
                'source_version' => $sourceVersion,
            ]), 0, 24)),
            'source_type' => PurchaseOrder::class,
            'source_id' => (int) $purchaseOrder->id,
            'source_number' => (string) ($purchaseOrder->purchase_number ?: 'PO-'.$purchaseOrder->id),
            'source_version' => $sourceVersion,
            'source_hash' => $sourceFingerprint,
            'document_classification' => 'operational',
        ];

        $documents = [];
        foreach ($groups as $documentTypeCode => $group) {
            $documentType = $documentTypes->get($documentTypeCode);
            $documentUid = 'OPD-'.strtoupper(substr(RegulatoryPayloadHasher::hash([
                'source_hash' => $sourceFingerprint,
                'document_type_code' => $documentTypeCode,
                'line_ids' => $group['items']->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            ]), 0, 32));
            $document = [
                'document_uid' => $documentUid,
                'state' => 'planned',
                'document_classification' => 'operational',
                'document_type_id' => (int) $documentType->id,
                'document_type_code' => $documentTypeCode,
                'document_number' => null,
                'grouping_key' => 'operational:'.$group['route_key'],
                'source_line_ids' => $group['items']->pluck('id')->map(fn ($id): int => (int) $id)->all(),
                'source_reference' => [
                    'source_type' => PurchaseOrder::class,
                    'source_id' => (int) $purchaseOrder->id,
                    'source_number' => $sourceLineage['source_number'],
                ],
                'facility' => $facility,
                'supplier' => $supplier,
                'authority' => $authority,
                'company_profile' => $companyProfile,
                'items' => $group['items']
                    ->map(fn (PurchaseOrderItem $item): array => $this->item($item, $group['template_scope_code']))
                    ->values()
                    ->all(),
                'operational_route' => [
                    'source' => 'purchase_order.procurement_letter_type',
                    'procurement_letter_type' => $group['route_key'],
                    'template_scope_code' => $group['template_scope_code'],
                    'resolver' => 'document_platform_template_resolver',
                ],
                'regulatory_routes' => [],
                'rule_references' => [],
                'retention_days' => null,
                'template_pins' => [],
                'artifacts' => [],
            ];
            $document['content_hash'] = RegulatoryPayloadHasher::hash($document);
            $documents[] = $document;
        }

        $resolutionSeed = [
            'source_hash' => $sourceFingerprint,
            'document_classification' => 'operational',
            'resolver' => 'document_platform_template_resolver',
            'documents' => array_map(
                static fn (array $document): array => [
                    'document_uid' => $document['document_uid'],
                    'document_type_code' => $document['document_type_code'],
                    'source_line_ids' => $document['source_line_ids'],
                ],
                $documents
            ),
        ];
        $resolutionId = 'ODR-'.strtoupper(substr(RegulatoryPayloadHasher::hash($resolutionSeed), 0, 24));
        $ruleSetHash = RegulatoryPayloadHasher::hash([
            'document_classification' => 'operational',
            'regulatory_rules' => 'not_applicable',
        ]);
        $resolution = [
            'schema_version' => (string) config('document_platform.schema_version', '1.0'),
            'resolution_id' => $resolutionId,
            'status' => 'resolved',
            'mode' => 'operational',
            'source_snapshot_id' => $sourceLineage['snapshot_id'],
            'source_snapshot_hash' => $sourceFingerprint,
            'rule_set_hash' => $ruleSetHash,
            'rule_versions' => [],
            'line_decisions' => [],
            'document_plans' => $resolutionSeed['documents'],
            'blockers' => [],
            'warnings' => [],
            'coverage' => [
                'source_line_count' => $purchaseOrder->items->count(),
                'covered_line_count' => $purchaseOrder->items->count(),
                'uncovered_line_ids' => [],
                'duplicate_line_ids' => [],
                'complete' => true,
            ],
            'resolution_hash' => '',
            'resolved_at' => $context->requestedAt->toIso8601String(),
        ];
        $resolution['resolution_hash'] = RegulatoryPayloadHasher::hash(
            collect($resolution)->except('resolution_hash')->all()
        );
        $packageHash = RegulatoryPayloadHasher::hash([
            'source_hash' => $sourceFingerprint,
            'resolution_hash' => $resolution['resolution_hash'],
            'document_hashes' => array_column($documents, 'content_hash', 'document_uid'),
        ]);
        $package = [
            'package_uid' => 'ODP-'.strtoupper(substr($packageHash, 0, 24)),
            'version' => 1,
            'revision' => 1,
            'status' => 'planned',
            'package_hash' => $packageHash,
            'document_classification' => 'operational',
        ];
        $resolutionLineage = [
            'resolution_id' => $resolutionId,
            'resolution_hash' => $resolution['resolution_hash'],
            'rule_set_hash' => $ruleSetHash,
            'rule_versions' => [],
            'document_classification' => 'operational',
            'resolver' => 'document_platform_template_resolver',
        ];
        $evidence = [[
            'type' => 'operational_purchase_order',
            'reference' => $sourceLineage['source_number'],
            'source_version' => $sourceVersion,
            'procurement_letter_id' => $purchaseOrder->procurement_letter_id,
            'procurement_letter_type' => $purchaseOrder->procurement_letter_type?->value,
        ]];
        $integrity = [
            'source_snapshot_hash' => $sourceFingerprint,
            'resolution_hash' => $resolution['resolution_hash'],
            'package_hash' => $packageHash,
            'document_content_hashes' => array_column($documents, 'content_hash', 'document_uid'),
            'document_classification' => 'operational',
        ];
        $snapshotUid = 'ODS-'.strtoupper(substr(RegulatoryPayloadHasher::hash([
            'source_hash' => $sourceFingerprint,
            'resolution_hash' => $resolution['resolution_hash'],
            'package_hash' => $packageHash,
        ]), 0, 24));
        $snapshotPayload = [
            'schema_version' => (string) config('document_platform.schema_version', '1.0'),
            'canonicalization_version' => '1',
            'snapshot_uid' => $snapshotUid,
            'state' => 'planned',
            'captured_at' => $context->requestedAt->toIso8601String(),
            'effective_at' => $context->effectiveAt->toIso8601String(),
            'locale' => 'id-ID',
            'source_lineage' => $sourceLineage,
            'resolution_lineage' => $resolutionLineage,
            'package' => $package,
            'facility' => $facility,
            'parties' => ['supplier' => $supplier],
            'authority' => $authority,
            'documents' => $documents,
            'evidence' => $evidence,
            'integrity' => $integrity,
        ];

        $snapshot = new CanonicalRegulatorySnapshot(
            schemaVersion: $snapshotPayload['schema_version'],
            canonicalizationVersion: $snapshotPayload['canonicalization_version'],
            snapshotUid: $snapshotUid,
            state: 'planned',
            capturedAt: $context->requestedAt,
            effectiveAt: $context->effectiveAt,
            locale: 'id-ID',
            sourceLineage: $sourceLineage,
            resolutionLineage: $resolutionLineage,
            package: $package,
            facility: $facility,
            parties: ['supplier' => $supplier],
            authority: $authority,
            documents: $documents,
            evidence: $evidence,
            integrity: $integrity,
            snapshotHash: RegulatoryPayloadHasher::hash($snapshotPayload)
        );

        return new OperationalPurchaseOrderDocumentPlan($snapshot, $resolution);
    }

    private function assertSourceComplete(PurchaseOrder $purchaseOrder): void
    {
        if (! $purchaseOrder->procurement_letter_type instanceof ProcurementLetterType) {
            throw ValidationException::withMessages([
                'procurement_letter_type' => 'Silakan pilih Jenis Surat Pesanan terlebih dahulu.',
            ]);
        }
        if ($purchaseOrder->branch === null || $purchaseOrder->supplier === null) {
            throw new DocumentPlatformException(
                'DOC.OPERATIONAL.SOURCE_INCOMPLETE',
                'Purchase Order tidak memiliki cabang atau supplier yang dapat digunakan untuk dokumen.',
                ['purchase_order_id' => (int) $purchaseOrder->id]
            );
        }
        if ($purchaseOrder->items->isEmpty()
            || $purchaseOrder->items->contains(fn (PurchaseOrderItem $item): bool => $item->medicine === null)) {
            throw new DocumentPlatformException(
                'DOC.OPERATIONAL.ITEMS_INCOMPLETE',
                'Purchase Order belum memiliki item produk yang lengkap untuk dicetak.',
                ['purchase_order_id' => (int) $purchaseOrder->id]
            );
        }
    }

    /**
     * @return array<string, array{route_key: string, template_scope_code: string, items: Collection<int, PurchaseOrderItem>}>
     */
    private function documentGroups(PurchaseOrder $purchaseOrder): array
    {
        $letterType = $purchaseOrder->procurement_letter_type;
        if (! $letterType instanceof ProcurementLetterType) {
            throw ValidationException::withMessages([
                'procurement_letter_type' => 'Silakan pilih Jenis Surat Pesanan terlebih dahulu.',
            ]);
        }

        $documentTypeCode = $letterType->documentTypeCode();

        return [
            $documentTypeCode => [
                'route_key' => $letterType->value,
                'template_scope_code' => $letterType->templateScopeCode(),
                'items' => $purchaseOrder->items,
            ],
        ];
    }

    /**
     * @param  array<string, array{route_key: string, template_scope_code: string, items: Collection<int, PurchaseOrderItem>}>  $groups
     * @param  array<string, mixed>  $facility
     * @param  array<string, mixed>  $supplier
     * @param  array<string, mixed>|null  $authority
     * @param  array<string, mixed>  $companyProfile
     */
    private function sourceFingerprint(
        PurchaseOrder $purchaseOrder,
        array $groups,
        array $facility,
        array $supplier,
        ?array $authority,
        array $companyProfile
    ): string {
        return RegulatoryPayloadHasher::hash([
            'purchase_order_id' => (int) $purchaseOrder->id,
            'updated_at' => $purchaseOrder->updated_at?->toIso8601String(),
            'status' => $purchaseOrder->status?->value ?? (string) $purchaseOrder->status,
            'branch_id' => (int) $purchaseOrder->branch_id,
            'supplier_id' => (int) $purchaseOrder->supplier_id,
            'procurement_letter_id' => $purchaseOrder->procurement_letter_id,
            'procurement_letter_type' => $purchaseOrder->procurement_letter_type?->value,
            'purchase_number' => $purchaseOrder->purchase_number,
            'purchase_date' => $purchaseOrder->purchase_date?->toDateString(),
            'facility' => $facility,
            'supplier' => $supplier,
            'authority' => $authority,
            'company_profile' => $companyProfile,
            'document_types' => array_keys($groups),
            'items' => $purchaseOrder->items->map(fn (PurchaseOrderItem $item): array => [
                'id' => (int) $item->id,
                'updated_at' => $item->updated_at?->toIso8601String(),
                'medicine_id' => (int) $item->medicine_id,
                'product_type' => $item->medicine?->product_type?->value
                    ?? (string) $item->medicine?->product_type,
                'unit_id' => $item->unit_id,
                'quantity' => (string) $item->quantity,
                'conversion_factor' => (string) $item->conversion_factor,
            ])->values()->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function facility(PurchaseOrder $purchaseOrder): array
    {
        return [
            'branch_id' => (int) $purchaseOrder->branch->id,
            'code' => $purchaseOrder->branch->code,
            'branch_code' => $purchaseOrder->branch->code,
            'name' => $purchaseOrder->branch->name,
            'legal_name' => $purchaseOrder->branch->name,
            'legal_address' => $purchaseOrder->branch->address,
            'city' => $purchaseOrder->branch->city,
            'phone' => $purchaseOrder->branch->phone,
        ];
    }

    /** @return array<string, mixed> */
    private function companyProfile(): array
    {
        $settings = SystemSetting::query()
            ->whereIn('key', [
                'operational_letter_header',
                'operational_apj_degree',
                'operational_apj_position',
                'company_address',
                'company_village',
                'company_district',
                'company_city',
                'company_province',
                'company_postal_code',
                'company_phone',
                'company_email',
                'company_website',
                'pharmacy_sia_number',
                'logo',
            ])
            ->pluck('value', 'key');

        $address = implode(', ', array_filter([
            $settings->get('company_address'),
            $settings->get('company_village'),
            $settings->get('company_district'),
        ], fn (mixed $value): bool => is_string($value) && trim($value) !== ''));

        return [
            'source' => 'system_settings',
            'letter_header' => $settings->get('operational_letter_header'),
            'apj_degree' => $settings->get('operational_apj_degree'),
            'apj_position' => $settings->get('operational_apj_position'),
            'address' => $address === '' ? null : $address,
            'city' => $settings->get('company_city'),
            'province' => $settings->get('company_province'),
            'postal_code' => $settings->get('company_postal_code'),
            'phone' => $settings->get('company_phone'),
            'email' => $settings->get('company_email'),
            'website' => $settings->get('company_website'),
            'sia_number' => $settings->get('pharmacy_sia_number'),
            'logo' => $this->companyLogo($settings->get('logo')),
        ];
    }

    /** @return array<string, mixed>|null */
    private function companyLogo(mixed $path): ?array
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        try {
            $disk = Storage::disk('public');
            if (! $disk->exists($path)) {
                return null;
            }
            $contents = $disk->get($path);
        } catch (\Throwable) {
            return null;
        }

        $image = @getimagesizefromstring($contents);
        if (! is_array($image)) {
            return null;
        }
        $mimeType = strtolower((string) ($image['mime'] ?? ''));
        if (! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }

        return [
            'mime_type' => $mimeType,
            'content_hash' => hash('sha256', $contents),
            'content_data_uri' => 'data:'.$mimeType.';base64,'.base64_encode($contents),
            'width' => (int) $image[0],
            'height' => (int) $image[1],
        ];
    }

    /** @return array<string, mixed> */
    private function supplier(PurchaseOrder $purchaseOrder): array
    {
        return [
            'id' => (int) $purchaseOrder->supplier->id,
            'code' => $purchaseOrder->supplier->code,
            'name' => $purchaseOrder->supplier->name,
            'legal_name' => $purchaseOrder->supplier->name,
            'address' => $purchaseOrder->supplier->address,
            'legal_address' => $purchaseOrder->supplier->address,
            'city' => $purchaseOrder->supplier->city,
            'phone' => $purchaseOrder->supplier->phone,
            'email' => $purchaseOrder->supplier->email,
            'tax_number' => $purchaseOrder->supplier->tax_number,
        ];
    }

    /** @return array<string, mixed>|null */
    private function authority(
        PurchaseOrder $purchaseOrder,
        RegulatoryOperationContext $context
    ): ?array {
        $pharmacist = Pharmacist::query()
            ->withoutGlobalScopes()
            ->where('status', PharmacistStatus::Active->value)
            ->whereNotNull('user_id')
            ->whereHas('user.branches', fn (Builder $query): Builder => $query
                ->where('branches.id', $purchaseOrder->branch_id)
                ->where('branch_user.status', 'active'))
            ->with('user:id,name')
            ->orderBy('id')
            ->first();
        if (! $pharmacist instanceof Pharmacist) {
            return null;
        }

        return [
            'source' => 'operational_pharmacist_master',
            'pharmacist_id' => (int) $pharmacist->id,
            'user_id' => $pharmacist->user_id === null ? null : (int) $pharmacist->user_id,
            'name' => $pharmacist->name,
            'role' => 'Apoteker Pengelola Apotek',
            'authority_role' => 'OPERATIONAL_APJ',
            'license_number' => $pharmacist->sip_number,
            'str_number' => $pharmacist->str_number,
            'phone' => $pharmacist->phone,
            'digital_signature' => $this->digitalSignature(
                $pharmacist->user_id === null ? null : (int) $pharmacist->user_id,
                $context->effectiveAt->toDateString()
            ),
        ];
    }

    /** @return array<string, mixed>|null */
    private function digitalSignature(?int $userId, string $effectiveDate): ?array
    {
        if ($userId === null) {
            return null;
        }

        $signature = DocumentSignature::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->whereNotNull('signature_path')
            ->where(function (Builder $query) use ($effectiveDate): void {
                $query->whereNull('valid_from')->orWhereDate('valid_from', '<=', $effectiveDate);
            })
            ->where(function (Builder $query) use ($effectiveDate): void {
                $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', $effectiveDate);
            })
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->first();
        $path = $signature?->signature_path;
        if (! is_string($path) || $path === '') {
            return null;
        }

        try {
            $disk = Storage::disk('public');
            if (! $disk->exists($path)) {
                return null;
            }
            $contents = $disk->get($path);
        } catch (\Throwable) {
            return null;
        }

        $image = @getimagesizefromstring($contents);
        if (! is_array($image)
            || ($image[2] ?? null) !== IMAGETYPE_PNG
            || strtolower((string) ($image['mime'] ?? '')) !== 'image/png') {
            return null;
        }

        return [
            'signature_id' => (int) $signature->id,
            'mime_type' => 'image/png',
            'content_hash' => hash('sha256', $contents),
            'content_data_uri' => 'data:image/png;base64,'.base64_encode($contents),
            'width' => (int) $image[0],
            'height' => (int) $image[1],
            'valid_from' => $signature->valid_from?->toDateString(),
            'valid_until' => $signature->valid_until?->toDateString(),
            'source_updated_at' => $signature->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function item(PurchaseOrderItem $item, string $templateScopeCode): array
    {
        return [
            'line_id' => 'POI-'.$item->id,
            'purchase_order_item_id' => (int) $item->id,
            'product' => [
                'medicine_id' => (int) $item->medicine_id,
                'code' => $item->medicine->code,
                'name' => $item->medicine->name,
                'generic_name' => $item->medicine->generic_name,
                'product_type' => $item->medicine->product_type?->value
                    ?? (string) $item->medicine->product_type,
            ],
            'template_scope_code' => $templateScopeCode,
            'dosage_form' => $item->medicine->dosageForm?->name,
            'strength' => null,
            'quantity' => (string) $item->quantity,
            'unit' => $item->unit?->symbol ?? $item->unit?->name,
            'conversion_factor' => (string) $item->conversion_factor,
            'package_content' => null,
            'routing_basis' => 'purchase_order.procurement_letter_type',
        ];
    }
}
