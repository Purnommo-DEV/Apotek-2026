<?php

namespace App\Services\Regulatory\Infrastructure;

use App\Enums\RegulatoryMasterStatus;
use App\Models\DocumentSignature;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatusHistory;
use App\Models\RegulatoryAssignment;
use App\Models\RegulatoryAuthorityAssignment;
use App\Models\RegulatoryFacilityProfile;
use App\Models\RegulatoryProductProfile;
use App\Models\RegulatorySupplierQualification;
use App\Services\Regulatory\Application\RegulatoryAuthorizationService;
use App\Services\Regulatory\Contracts\CanonicalSourceSnapshot;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Ports\RegulatorySourceSnapshotProvider;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use App\Services\Regulatory\Support\RegulatorySandboxMarker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

final readonly class PurchaseOrderSnapshotProvider implements RegulatorySourceSnapshotProvider
{
    public const INTENT = 'purchase.regulatory_documents';

    public function __construct(private RegulatoryAuthorizationService $authorization) {}

    public function supports(string $sourceType, string $intent): bool
    {
        return in_array($sourceType, [PurchaseOrder::class, 'purchase_order', 'purchase'], true)
            && $intent === self::INTENT;
    }

    public function capture(
        int|string $sourceIdentity,
        RegulatoryOperationContext $context
    ): CanonicalSourceSnapshot {
        if (! $this->supports(PurchaseOrder::class, $context->intent)) {
            throw new RegulatoryException(
                'REG.SOURCE.INTENT_UNSUPPORTED',
                'The Purchase Order snapshot provider does not support this intent.',
                ['intent' => $context->intent]
            );
        }

        $effectiveDate = $context->effectiveAt->toDateString();
        $activeAt = fn ($query) => $query
            ->where('status', RegulatoryMasterStatus::Active->value)
            ->whereDate('effective_from', '<=', $effectiveDate)
            ->where(function (Builder $period) use ($effectiveDate): void {
                $period->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $effectiveDate);
            });
        $purchaseOrder = PurchaseOrder::query()
            ->withoutGlobalScopes()
            ->whereNull('purchase_orders.deleted_at')
            ->with([
                'branch' => fn ($query) => $query
                    ->where('status', 'active')
                    ->whereNull('branches.deleted_at'),
                'branch.regulatoryFacilityProfiles' => fn ($query) => $activeAt($query)
                    ->whereNotNull('verified_at')
                    ->whereHas('legalSource', fn (Builder $source): Builder => $activeAt($source))
                    ->with('legalSource'),
                'supplier' => fn ($query) => $query
                    ->where('status', 'active')
                    ->whereNull('suppliers.deleted_at'),
                'supplier.regulatoryQualifications' => fn ($query) => $activeAt($query)
                    ->whereNotNull('verified_at')
                    ->whereHas('category', fn (Builder $category): Builder => $activeAt($category))
                    ->whereHas('legalSource', fn (Builder $source): Builder => $activeAt($source))
                    ->with(['category', 'legalSource']),
                'procurementLetter',
                'statusHistories' => fn ($query) => $query
                    ->withoutGlobalScopes()
                    ->with('user:id,name,email')
                    ->oldest('changed_at')
                    ->oldest('id'),
                'items' => fn ($query) => $query
                    ->withoutGlobalScopes()
                    ->with([
                        'unit',
                        'medicine.dosageForm',
                        'medicine.regulatoryProfiles' => fn ($profile) => $activeAt($profile)
                            ->whereNotNull('verified_at')
                            ->whereHas('legalSource', fn (Builder $source): Builder => $activeAt($source))
                            ->with('legalSource'),
                        'medicine.regulatoryAssignments' => fn ($assignment) => $activeAt($assignment)
                            ->whereNotNull('verified_at')
                            ->whereNotNull('evidence_reference')
                            ->whereHas('category', fn (Builder $category): Builder => $activeAt($category))
                            ->whereHas('legalSource', fn (Builder $source): Builder => $activeAt($source))
                            ->with(['category', 'expectedDocumentType', 'legalSource']),
                    ])
                    ->orderBy('id'),
            ])
            ->findOrFail((int) $sourceIdentity);

        if ($purchaseOrder->branch === null) {
            throw new RegulatoryException(
                'REG.SOURCE.BRANCH_INACTIVE',
                'Purchase Order branch is missing, inactive, or deleted.',
                ['purchase_order_id' => (int) $purchaseOrder->id, 'branch_id' => $purchaseOrder->branch_id]
            );
        }

        if ($purchaseOrder->supplier === null) {
            throw new RegulatoryException(
                'REG.SOURCE.SUPPLIER_INACTIVE',
                'Purchase Order supplier is missing, inactive, or deleted.',
                ['purchase_order_id' => (int) $purchaseOrder->id, 'supplier_id' => $purchaseOrder->supplier_id]
            );
        }

        if ($purchaseOrder->items->contains(fn (PurchaseOrderItem $item): bool => $item->medicine === null)) {
            throw new RegulatoryException(
                'REG.SOURCE.PRODUCT_MISSING',
                'Purchase Order contains an item whose product is missing.',
                ['purchase_order_id' => (int) $purchaseOrder->id]
            );
        }

        $this->authorization->authorize($context, (int) $purchaseOrder->branch_id);
        $authority = RegulatoryAuthorityAssignment::query()
            ->with(['pharmacist' => fn ($query) => $query
                ->withoutGlobalScopes()
                ->where('status', 'active'), 'legalSource'])
            ->where('branch_id', $purchaseOrder->branch_id)
            ->where('status', RegulatoryMasterStatus::Active->value)
            ->whereDate('effective_from', '<=', $effectiveDate)
            ->where(function (Builder $query) use ($effectiveDate): void {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $effectiveDate);
            })
            ->whereNotNull('verified_at')
            ->whereHas('pharmacist', fn ($query) => $query
                ->withoutGlobalScopes()
                ->where('status', 'active'))
            ->whereHas('legalSource', fn (Builder $source): Builder => $activeAt($source))
            ->orderByDesc('verified_at')
            ->orderByDesc('id')
            ->first();

        $sandboxMarker = $this->sandboxMarker($purchaseOrder, $authority);
        $sourceVersion = $this->sourceVersion($purchaseOrder);
        $scope = [
            'branch_id' => (int) $purchaseOrder->branch_id,
            'locale' => 'id_ID',
            'currency' => 'IDR',
        ];
        $evidence = [[
            'type' => 'purchase_order_state',
            'reference' => $purchaseOrder->purchase_number,
            'source_version' => $sourceVersion,
        ]];
        if ($sandboxMarker !== null) {
            $scope['environment'] = 'sandbox';
            $scope['production_eligible'] = false;
            $evidence[] = [
                'type' => 'sandbox_dataset_marker',
                'reference' => RegulatorySandboxMarker::reference(
                    'purchase-order',
                    (int) $purchaseOrder->id
                ),
                'marker' => $sandboxMarker,
            ];
        }
        $payload = [
            'schema_version' => (string) config('regulatory.schema_version', '1.0'),
            'snapshot_id' => 'CPS-'.strtoupper(substr(RegulatoryPayloadHasher::hash([
                'source_type' => PurchaseOrder::class,
                'source_id' => (int) $purchaseOrder->id,
                'source_version' => $sourceVersion,
                'effective_at' => $context->effectiveAt->toIso8601String(),
                'idempotency_key' => $context->idempotencyKey,
            ]), 0, 24)),
            'snapshot_type' => 'canonical_purchase_snapshot',
            'source_type' => PurchaseOrder::class,
            'source_id' => (int) $purchaseOrder->id,
            'source_number' => (string) ($purchaseOrder->purchase_number ?: 'PO-'.$purchaseOrder->id),
            'source_version' => $sourceVersion,
            'captured_at' => $context->requestedAt->toIso8601String(),
            'effective_at' => $context->effectiveAt->toIso8601String(),
            'approved_at' => $this->approvedAt($purchaseOrder),
            'source_status' => $purchaseOrder->status->value,
            'source_eligibility' => in_array(
                $purchaseOrder->status->value,
                config('regulatory.eligible_purchase_statuses', []),
                true
            ),
            'request_id' => $context->requestId,
            'correlation_id' => $context->correlationId,
            'idempotency_key' => $context->idempotencyKey,
            'intent' => $context->intent,
            'actor' => $context->actor,
            'scope' => $scope,
            'parties' => [
                'facility' => $this->facility($purchaseOrder),
                'supplier' => $this->supplier($purchaseOrder),
                'responsible_professional' => $this->authority($authority, $effectiveDate),
            ],
            'lines' => $purchaseOrder->items
                ->map(fn (PurchaseOrderItem $item): array => $this->line($item))
                ->values()
                ->all(),
            'approvals' => $purchaseOrder->statusHistories
                ->map(fn (PurchaseOrderStatusHistory $history): array => [
                    'history_id' => (int) $history->id,
                    'from_status' => $history->from_status,
                    'to_status' => $history->to_status,
                    'action' => $history->action,
                    'actor_user_id' => $history->user_id,
                    'actor_name' => $history->user?->name,
                    'reason' => $history->notes,
                    'occurred_at' => $history->changed_at?->toIso8601String(),
                ])
                ->all(),
            'policy_references' => array_values(array_filter([
                $purchaseOrder->procurementLetter === null ? null : [
                    'type' => 'legacy_procurement_letter',
                    'id' => (int) $purchaseOrder->procurementLetter->id,
                    'code' => $purchaseOrder->procurementLetter->code,
                    'name' => $purchaseOrder->procurementLetter->name,
                    'category' => $purchaseOrder->procurementLetter->letter_category,
                    'document_number_type' => $purchaseOrder->procurementLetter->document_number_type,
                ],
            ])),
            'evidence' => $evidence,
            'canonicalization_version' => (string) config('regulatory.canonicalization_version', '1'),
        ];
        $payload['source_hash'] = RegulatoryPayloadHasher::hash($payload);

        return CanonicalSourceSnapshot::fromArray($payload);
    }

    /**
     * Sandbox data is accepted only when every regulatory component carries
     * the exact same non-production marker. A partial marker fails closed.
     *
     * @return array<string, mixed>|null
     */
    private function sandboxMarker(
        PurchaseOrder $purchaseOrder,
        ?RegulatoryAuthorityAssignment $authority
    ): ?array {
        /** @var array<string, array<string, mixed>|null> $components */
        $components = [];
        /** @var RegulatoryFacilityProfile|null $facility */
        $facility = $purchaseOrder->branch->regulatoryFacilityProfiles->first();
        $components['facility.profile'] = RegulatorySandboxMarker::fromContainer($facility?->metadata);
        $components['facility.legal_source'] = RegulatorySandboxMarker::fromContainer(
            $facility?->legalSource?->metadata
        );
        $components['authority.assignment'] = RegulatorySandboxMarker::fromContainer($authority?->metadata);
        $components['authority.legal_source'] = RegulatorySandboxMarker::fromContainer(
            $authority?->legalSource?->metadata
        );

        foreach ($purchaseOrder->supplier->regulatoryQualifications as $qualification) {
            $prefix = 'supplier.qualification.'.$qualification->id;
            $components[$prefix] = RegulatorySandboxMarker::fromContainer(
                $qualification->qualification_scope
            );
            $components[$prefix.'.category'] = RegulatorySandboxMarker::fromContainer(
                $qualification->category?->metadata
            );
            $components[$prefix.'.legal_source'] = RegulatorySandboxMarker::fromContainer(
                $qualification->legalSource?->metadata
            );
        }
        if ($purchaseOrder->supplier->regulatoryQualifications->isEmpty()) {
            $components['supplier.qualification'] = null;
        }

        foreach ($purchaseOrder->items as $item) {
            $prefix = 'line.'.$item->id;
            /** @var RegulatoryProductProfile|null $profile */
            $profile = $item->medicine->regulatoryProfiles->first();
            $components[$prefix.'.profile'] = RegulatorySandboxMarker::fromContainer($profile?->metadata);
            $components[$prefix.'.profile_legal_source'] = RegulatorySandboxMarker::fromContainer(
                $profile?->legalSource?->metadata
            );
            foreach ($item->medicine->regulatoryAssignments as $assignment) {
                $assignmentPrefix = $prefix.'.assignment.'.$assignment->id;
                $components[$assignmentPrefix] = RegulatorySandboxMarker::fromContainer($assignment->facts);
                $components[$assignmentPrefix.'.category'] = RegulatorySandboxMarker::fromContainer(
                    $assignment->category?->metadata
                );
                $components[$assignmentPrefix.'.legal_source'] = RegulatorySandboxMarker::fromContainer(
                    $assignment->legalSource?->metadata
                );
            }
            if ($item->medicine->regulatoryAssignments->isEmpty()) {
                $components[$prefix.'.assignment'] = null;
            }
        }

        if (collect($components)->filter(fn (?array $marker): bool => $marker !== null)->isEmpty()) {
            return null;
        }

        $missing = collect($components)
            ->filter(fn (?array $marker): bool => $marker === null)
            ->keys()
            ->values()
            ->all();
        if ($missing !== []) {
            throw new RegulatoryException(
                'REG.SANDBOX.MARKER_INCOMPLETE',
                'Sandbox regulatory data is incomplete or mixed with non-sandbox master data.',
                ['missing_components' => $missing]
            );
        }

        foreach ($components as $component => $marker) {
            RegulatorySandboxMarker::assertExact((array) $marker, $component);
        }

        return RegulatorySandboxMarker::expected();
    }

    private function sourceVersion(PurchaseOrder $purchaseOrder): string
    {
        return 'POV-'.strtoupper(substr(RegulatoryPayloadHasher::hash([
            'id' => (int) $purchaseOrder->id,
            'updated_at' => $purchaseOrder->updated_at?->toIso8601String(),
            'status' => $purchaseOrder->status->value,
            'branch_id' => (int) $purchaseOrder->branch_id,
            'supplier_id' => (int) $purchaseOrder->supplier_id,
            'procurement_letter_id' => $purchaseOrder->procurement_letter_id,
            'purchase_number' => $purchaseOrder->purchase_number,
            'purchase_date' => $purchaseOrder->purchase_date?->toDateString(),
            'items' => $purchaseOrder->items->map(fn (PurchaseOrderItem $item): array => [
                'id' => (int) $item->id,
                'updated_at' => $item->updated_at?->toIso8601String(),
                'medicine_id' => (int) $item->medicine_id,
                'unit_id' => $item->unit_id,
                'quantity' => (string) $item->quantity,
                'conversion_factor' => (string) $item->conversion_factor,
            ])->all(),
        ]), 0, 24));
    }

    private function approvedAt(PurchaseOrder $purchaseOrder): ?string
    {
        return $purchaseOrder->statusHistories
            ->first(fn (PurchaseOrderStatusHistory $history): bool => $history->to_status === 'approved')
            ?->changed_at
            ?->toIso8601String();
    }

    /**
     * @return array<string, mixed>
     */
    private function facility(PurchaseOrder $purchaseOrder): array
    {
        /** @var RegulatoryFacilityProfile|null $profile */
        $profile = $purchaseOrder->branch->regulatoryFacilityProfiles->first();

        return [
            'branch_id' => (int) $purchaseOrder->branch->id,
            'branch_code' => $purchaseOrder->branch->code,
            'profile_id' => $profile?->id,
            'profile_version' => $profile?->version,
            'verified' => $profile !== null,
            'legal_name' => $profile?->legal_name ?? $purchaseOrder->branch->name,
            'license_number' => $profile?->license_number,
            'legal_address' => $profile?->legal_address ?? $purchaseOrder->branch->address,
            'city' => $profile?->city ?? $purchaseOrder->branch->city,
            'phone' => $profile?->phone ?? $purchaseOrder->branch->phone,
            'email' => $profile?->email,
            'profile_hash' => $profile?->profile_hash,
            'evidence_reference' => $profile?->evidence_reference,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function supplier(PurchaseOrder $purchaseOrder): array
    {
        $qualifications = $purchaseOrder->supplier->regulatoryQualifications;

        return [
            'id' => (int) $purchaseOrder->supplier->id,
            'code' => $purchaseOrder->supplier->code,
            'name' => $purchaseOrder->supplier->name,
            'address' => $purchaseOrder->supplier->address,
            'city' => $purchaseOrder->supplier->city,
            'phone' => $purchaseOrder->supplier->phone,
            'email' => $purchaseOrder->supplier->email,
            'tax_number' => $purchaseOrder->supplier->tax_number,
            'active' => $purchaseOrder->supplier->status?->value === 'active'
                || $purchaseOrder->supplier->status === 'active',
            'qualified_category_ids' => $qualifications
                ->pluck('regulatory_category_id')
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all(),
            'qualified_category_codes' => $qualifications
                ->map(fn (RegulatorySupplierQualification $qualification): ?string => $qualification->category?->code)
                ->filter()
                ->unique()
                ->values()
                ->all(),
            'qualifications' => $qualifications
                ->map(fn (RegulatorySupplierQualification $qualification): array => [
                    'id' => (int) $qualification->id,
                    'version' => $qualification->version,
                    'category_id' => (int) $qualification->regulatory_category_id,
                    'category_code' => $qualification->category?->code,
                    'license_number' => $qualification->license_number,
                    'mixed_po_policy' => $qualification->mixed_po_policy,
                    'document_profile' => $qualification->document_profile ?? [],
                    'evidence_reference' => $qualification->evidence_reference,
                    'qualification_hash' => $qualification->qualification_hash,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function authority(?RegulatoryAuthorityAssignment $authority, string $effectiveDate): ?array
    {
        if ($authority === null) {
            return null;
        }

        $userId = $authority->pharmacist?->user_id;

        return [
            'assignment_id' => (int) $authority->id,
            'assignment_version' => $authority->version,
            'authority_role' => $authority->authority_role,
            'pharmacist_id' => $authority->pharmacist_id,
            'user_id' => $userId,
            'name' => $authority->pharmacist?->name,
            'license_number' => $authority->license_number,
            'str_number' => $authority->pharmacist?->str_number,
            'phone' => $authority->pharmacist?->phone,
            'verified' => $authority->verified_at !== null,
            'verified_at' => $authority->verified_at?->toIso8601String(),
            'effective_from' => $authority->effective_from?->toDateString(),
            'effective_until' => $authority->effective_until?->toDateString(),
            'evidence_reference' => $authority->evidence_reference,
            'authority_hash' => $authority->authority_hash,
            'digital_signature' => $this->digitalSignature($userId, $effectiveDate),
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
                $query->whereNull('valid_from')
                    ->orWhereDate('valid_from', '<=', $effectiveDate);
            })
            ->where(function (Builder $query) use ($effectiveDate): void {
                $query->whereNull('valid_until')
                    ->orWhereDate('valid_until', '>=', $effectiveDate);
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
            || strtolower((string) ($image['mime'] ?? '')) !== 'image/png'
            || ! $this->hasTransparentBackground($contents)) {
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

    private function hasTransparentBackground(string $contents): bool
    {
        if (! function_exists('imagecreatefromstring')) {
            return false;
        }

        $image = @imagecreatefromstring($contents);
        if ($image === false) {
            return false;
        }

        try {
            if (imagecolortransparent($image) >= 0) {
                return true;
            }

            $width = imagesx($image);
            $height = imagesy($image);
            $stepX = max(1, intdiv(max(1, $width - 1), 16));
            $stepY = max(1, intdiv(max(1, $height - 1), 16));
            for ($y = 0; $y < $height; $y += $stepY) {
                for ($x = 0; $x < $width; $x += $stepX) {
                    $color = imagecolorsforindex($image, imagecolorat($image, $x, $y));
                    if (($color['alpha'] ?? 0) > 0) {
                        return true;
                    }
                }
            }

            $lastColor = imagecolorsforindex(
                $image,
                imagecolorat($image, max(0, $width - 1), max(0, $height - 1))
            );

            return ($lastColor['alpha'] ?? 0) > 0;
        } finally {
            imagedestroy($image);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function line(PurchaseOrderItem $item): array
    {
        /** @var RegulatoryProductProfile|null $profile */
        $profile = $item->medicine->regulatoryProfiles->first();

        return [
            'line_id' => 'POI-'.$item->id,
            'purchase_order_item_id' => (int) $item->id,
            'medicine_id' => (int) $item->medicine_id,
            'product_code' => $item->medicine->code,
            'product_name' => $item->medicine->name,
            'generic_name' => $item->medicine->generic_name,
            'legal_product_family' => $profile?->legal_product_family,
            'registration_number' => $profile?->registration_number,
            'active_ingredients' => $profile?->active_ingredients ?? [],
            'dosage_form' => $profile?->dosage_form ?? $item->medicine->dosageForm?->name,
            'strength' => $profile?->strength,
            'strength_unit' => $profile?->strength_unit,
            'package_content' => $profile?->package_content,
            'product_profile_id' => $profile?->id,
            'product_profile_version' => $profile?->version,
            'product_profile_hash' => $profile?->profile_hash,
            'product_profile_verified' => $profile !== null,
            'quantity' => (string) $item->quantity,
            'unit' => $item->unit?->symbol ?? $item->unit?->name,
            'unit_id' => $item->unit_id,
            'conversion_factor' => (string) $item->conversion_factor,
            'regulatory_assignments' => $item->medicine->regulatoryAssignments
                ->map(fn (RegulatoryAssignment $assignment): array => [
                    'assignment_id' => (int) $assignment->id,
                    'version' => $assignment->version,
                    'category_id' => (int) $assignment->regulatory_category_id,
                    'category_code' => $assignment->category?->code,
                    'expected_document_type_id' => $assignment->expected_document_type_id,
                    'expected_document_type_code' => $assignment->expectedDocumentType?->code,
                    'regulatory_identity' => $assignment->regulatory_identity,
                    'priority' => (int) $assignment->priority,
                    'exclusivity_group' => $assignment->exclusivity_group,
                    'facts' => $assignment->facts ?? [],
                    'evidence' => [
                        'reference' => $assignment->evidence_reference,
                        'legal_source_id' => $assignment->legal_source_id,
                        'legal_source_code' => $assignment->legalSource?->code,
                    ],
                    'assignment_hash' => $assignment->assignment_hash,
                ])
                ->values()
                ->all(),
        ];
    }
}
