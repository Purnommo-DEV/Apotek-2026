<?php

namespace App\Services\Regulatory\Application;

use App\Enums\DocumentPlatformStatus;
use App\Models\DocumentPlatformArtifact;
use App\Models\DocumentPlatformDocument;
use App\Models\DocumentRegistry;
use App\Models\DocumentRegistryArtifact;
use App\Models\DocumentRegistryEvidence;
use App\Models\PurchaseOrder;
use App\Models\RegulatoryAssignment;
use App\Models\RegulatoryAuthorityAssignment;
use App\Models\RegulatoryCategory;
use App\Models\RegulatoryDocumentInstance;
use App\Models\RegulatoryFacilityProfile;
use App\Models\User;
use App\Services\DocumentPlatform\Application\DocumentPlatformAuthorizationService;
use App\Services\DocumentPlatform\Application\DocumentPlatformService;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Infrastructure\PurchaseOrderSnapshotProvider;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use App\Services\Regulatory\Support\RegulatorySandboxMarker;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

final readonly class RegulatorySandboxSimulationService
{
    public function __construct(
        private EnterpriseRegulatoryGateway $gateway,
        private RegulatoryShadowValidationService $shadowValidation,
        private DocumentPlatformService $documentPlatform,
        private DocumentPlatformAuthorizationService $documentAuthorization
    ) {}

    /**
     * @param  Closure(int, int, array<string, mixed>): void|null  $progress
     * @return array<string, mixed>
     */
    public function run(?Closure $progress = null, ?int $limit = null): array
    {
        RegulatorySandboxMarker::assertRuntime();
        set_time_limit(0);
        $previousConfiguration = [
            'regulatory.authoritative_enabled' => config('regulatory.authoritative_enabled'),
            'document_platform.authoritative_enabled' => config('document_platform.authoritative_enabled'),
            'document_platform.lock_store' => config('document_platform.lock_store'),
            'document_platform.issue_lock_wait_seconds' => config('document_platform.issue_lock_wait_seconds'),
        ];
        config([
            'regulatory.authoritative_enabled' => true,
            'document_platform.authoritative_enabled' => true,
            'document_platform.lock_store' => 'database',
            'document_platform.issue_lock_wait_seconds' => 30,
        ]);

        try {
            $personas = $this->personas();
            $purchaseOrderQuery = PurchaseOrder::query()
                ->withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->whereIn('status', config('regulatory.eligible_purchase_statuses', []))
                ->oldest('id');
            if ($limit !== null) {
                $purchaseOrderQuery->limit(max(1, $limit));
            }
            $purchaseOrders = $purchaseOrderQuery->get(['id', 'purchase_number', 'updated_at']);
            if ($purchaseOrders->isEmpty()) {
                throw new RegulatoryException(
                    'REG.SANDBOX.PURCHASE_ORDER_MISSING',
                    'The regulatory sandbox does not contain eligible Purchase Orders.'
                );
            }

            $startedAt = hrtime(true);
            $businessBefore = $this->businessFingerprint();
            $shadow = $this->shadowValidation->validate(persist: false, limit: $limit);
            if (! $shadow['parity_complete']) {
                throw new RegulatoryException(
                    'REG.SANDBOX.SHADOW_INCOMPLETE',
                    'Full document simulation requires complete sandbox shadow parity.',
                    ['shadow' => $shadow]
                );
            }

            $formats = ['pdf', 'xlsx', 'print_html'];
            $documentTypes = [];
            $checkpoints = [];
            $duplicateIssuePass = null;
            $generatedDocuments = 0;
            $formatChecks = ['pdf' => 0, 'xlsx' => 0, 'print_html' => 0];
            $formatBytes = ['pdf' => 0, 'xlsx' => 0, 'print_html' => 0];
            $total = $purchaseOrders->count();

            foreach ($purchaseOrders as $index => $purchaseOrder) {
                $sequence = $index + 1;
                $planningContext = $this->context(
                    $personas['purchasing'],
                    'generate',
                    PurchaseOrderSnapshotProvider::INTENT,
                    'plan-'.$purchaseOrder->id,
                    ['persist' => true]
                );
                $planning = $this->gateway->planPurchaseOrder(
                    (int) $purchaseOrder->id,
                    $planningContext
                );
                if ($planning->isBlocked()
                    || $planning->canonicalSnapshot === null
                    || ! $planning->canonicalSnapshot->verifyIntegrity()) {
                    throw new RegulatoryException(
                        'REG.SANDBOX.DOCUMENT_PLAN_BLOCKED',
                        'A sandbox Purchase Order failed canonical planning.',
                        [
                            'purchase_order_id' => (int) $purchaseOrder->id,
                            'blockers' => $planning->resolution->blockers,
                        ]
                    );
                }
                $marker = RegulatorySandboxMarker::fromEvidence(
                    $planning->canonicalSnapshot->evidence
                );
                if ($marker === null) {
                    throw new RegulatoryException(
                        'REG.SANDBOX.MARKER_MISSING',
                        'A canonical sandbox snapshot is missing its non-production marker.',
                        ['purchase_order_id' => (int) $purchaseOrder->id]
                    );
                }
                RegulatorySandboxMarker::assertExact($marker, 'simulation.snapshot');

                foreach ($planning->canonicalSnapshot->documents as $snapshotDocument) {
                    $documentUid = (string) $snapshotDocument['document_uid'];
                    $documentTypeCode = (string) $snapshotDocument['document_type_code'];
                    $instance = RegulatoryDocumentInstance::query()
                        ->where('document_uid', $documentUid)
                        ->firstOrFail();
                    $document = $this->documentPlatform->prepare(
                        $planning->canonicalSnapshot,
                        $documentUid,
                        $this->context(
                            $personas['purchasing'],
                            'generate',
                            'sandbox-document-prepare',
                            'prepare-'.$documentUid
                        ),
                        $instance
                    );
                    $generated = $this->documentPlatform->generate(
                        $document,
                        $this->context(
                            $personas['purchasing'],
                            'generate',
                            'sandbox-document-generate',
                            'generate-'.$documentUid
                        ),
                        $formats
                    );
                    $reviewed = $this->documentPlatform->submitForReview(
                        $generated['document'],
                        $this->context(
                            $personas['warehouse'],
                            'generate',
                            'sandbox-warehouse-review',
                            'review-'.$documentUid
                        ),
                        'SANDBOX warehouse review; dummy document only.'
                    );
                    $approved = $this->documentPlatform->approve(
                        $reviewed,
                        $this->context(
                            $personas['finance'],
                            'issue',
                            'sandbox-finance-approval',
                            'approve-'.$documentUid
                        ),
                        'SANDBOX finance approval; not legally valid.'
                    );
                    $issued = $this->documentPlatform->issue(
                        $approved,
                        $this->context(
                            $personas['apj'],
                            'issue',
                            'sandbox-apj-issue',
                            'issue-'.$documentUid
                        ),
                        $formats,
                        'SANDBOX APJ issue for ERP-V22-005B validation only.'
                    );
                    $issuedDocument = $issued['document'];
                    if ($duplicateIssuePass === null) {
                        $beforeDuplicate = [
                            'number' => $issuedDocument->official_document_number,
                            'registry_id' => $issuedDocument->document_registry_id,
                            'artifacts' => DocumentPlatformArtifact::query()
                                ->where('document_platform_document_id', $issuedDocument->id)
                                ->where('is_preview', false)
                                ->count(),
                        ];
                        $duplicate = $this->documentPlatform->issue(
                            $issuedDocument,
                            $this->context(
                                $personas['apj'],
                                'issue',
                                'negative-duplicate-issue',
                                'negative-duplicate-issue-'.$issuedDocument->id
                            ),
                            $formats
                        );
                        $afterDuplicate = [
                            'number' => $duplicate['document']->official_document_number,
                            'registry_id' => $duplicate['document']->document_registry_id,
                            'artifacts' => DocumentPlatformArtifact::query()
                                ->where('document_platform_document_id', $issuedDocument->id)
                                ->where('is_preview', false)
                                ->count(),
                        ];
                        $duplicateIssuePass = $beforeDuplicate === $afterDuplicate;
                    }
                    foreach ($formats as $format) {
                        $download = $this->documentPlatform->download(
                            $issuedDocument,
                            $format,
                            $this->context(
                                $personas['purchasing'],
                                'generate',
                                'sandbox-document-download',
                                'download-'.$format.'-'.$documentUid
                            )
                        );
                        $this->assertArtifact($format, (string) $download['contents'], $marker);
                        if (! hash_equals(
                            (string) $download['artifact']->checksum,
                            hash('sha256', (string) $download['contents'])
                        )) {
                            throw new RegulatoryException(
                                'REG.SANDBOX.ARTIFACT_CHECKSUM_MISMATCH',
                                'A generated sandbox artifact failed checksum verification.',
                                ['document_uid' => $documentUid, 'format' => $format]
                            );
                        }
                        $formatChecks[$format]++;
                        $formatBytes[$format] += strlen((string) $download['contents']);
                    }
                    $this->documentPlatform->recordPrintRequest(
                        $issuedDocument,
                        $this->context(
                            $personas['purchasing'],
                            'generate',
                            'sandbox-document-print',
                            'print-'.$documentUid
                        )
                    );
                    $archived = $this->documentPlatform->archive(
                        $issuedDocument,
                        $this->context(
                            $personas['finance'],
                            'issue',
                            'sandbox-finance-archive',
                            'archive-'.$documentUid
                        ),
                        'ERP-V22-005B sandbox archive.'
                    );
                    if ($archived->status !== DocumentPlatformStatus::Archived
                        || $archived->document_registry_id === null) {
                        throw new RegulatoryException(
                            'REG.SANDBOX.ARCHIVE_FAILED',
                            'A sandbox document did not reach the archived registry state.',
                            ['document_uid' => $documentUid]
                        );
                    }
                    $documentTypes[$documentTypeCode] = ($documentTypes[$documentTypeCode] ?? 0) + 1;
                    $generatedDocuments++;
                }

                if (in_array($sequence, [100, 500, 1000, $total], true)) {
                    $checkpoints[(string) $sequence] = [
                        'purchase_orders' => $sequence,
                        'documents' => $generatedDocuments,
                        'duration_seconds' => $this->durationSeconds($startedAt),
                        'peak_memory_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
                        'pdf' => $formatChecks['pdf'],
                        'xlsx' => $formatChecks['xlsx'],
                        'print_html' => $formatChecks['print_html'],
                        'registry' => DocumentRegistry::query()
                            ->where('source_module', 'document-platform')
                            ->count(),
                        'archive' => DocumentPlatformDocument::query()
                            ->where('status', DocumentPlatformStatus::Archived->value)
                            ->count(),
                    ];
                }
                if ($progress !== null && ($sequence % 25 === 0 || $sequence === $total)) {
                    $progress($sequence, $total, [
                        'documents' => $generatedDocuments,
                        'duration_seconds' => $this->durationSeconds($startedAt),
                    ]);
                }
            }

            ksort($documentTypes);
            $negative = $this->negativeTests(
                $personas,
                (int) $purchaseOrders->first()->id,
                $duplicateIssuePass === true
            );
            $personaValidation = $this->personaValidation($personas);
            $integrity = $this->integrity($generatedDocuments);
            $businessAfter = $this->businessFingerprint();
            $businessUnchanged = hash_equals($businessBefore['hash'], $businessAfter['hash']);
            $requiredTypes = [
                'REGULAR_DRUG_ORDER',
                'MEDICAL_DEVICE_ORDER',
                'BMHP_ORDER',
                'PRECURSOR_ORDER',
                'PSYCHOTROPIC_ORDER',
                'NARCOTIC_ORDER',
            ];
            $missingTypes = array_values(array_diff($requiredTypes, array_keys($documentTypes)));
            $status = $shadow['parity_complete']
                && $businessUnchanged
                && $missingTypes === []
                && ! in_array('FAIL', $negative, true)
                && ! in_array(false, $personaValidation, true)
                && collect($integrity)->every(fn (mixed $value): bool => $value === 0)
                ? 'PASS'
                : 'FAIL';
            $report = [
                'status' => $status,
                'dataset' => RegulatorySandboxMarker::expected(),
                'database' => DB::connection()->getDatabaseName(),
                'started_at' => CarbonImmutable::now()
                    ->subSeconds((int) $this->durationSeconds($startedAt))
                    ->toIso8601String(),
                'completed_at' => CarbonImmutable::now()->toIso8601String(),
                'duration_seconds' => $this->durationSeconds($startedAt),
                'purchase_orders' => $total,
                'documents' => $generatedDocuments,
                'document_types' => $documentTypes,
                'missing_required_document_types' => $missingTypes,
                'formats' => [
                    'checks' => $formatChecks,
                    'bytes' => $formatBytes,
                ],
                'shadow' => [
                    'processed' => $shadow['processed'],
                    'match' => $shadow['match'],
                    'blocked' => $shadow['blocked'],
                    'mismatch' => $shadow['mismatch'],
                    'error' => $shadow['error'],
                    'parity_complete' => $shadow['parity_complete'],
                    'business_data_unchanged' => $shadow['business_data_unchanged'],
                ],
                'stress_checkpoints' => $checkpoints,
                'negative_tests' => $negative,
                'persona_validation' => $personaValidation,
                'integrity' => $integrity,
                'business_data_unchanged' => $businessUnchanged,
                'business_fingerprint_before' => $businessBefore,
                'business_fingerprint_after' => $businessAfter,
                'defects' => [[
                    'id' => 'ERP-V22-005B-DEF-001',
                    'severity' => 'medium',
                    'root_cause' => 'RegulatoryMasterService validated raw JSON strings as empty arrays after database reload.',
                    'fix' => 'Normalize raw JSON predicate and grouping fields before immutable activation validation.',
                    'regression' => 'RegulatoryEngineTest::test_rule_lifecycle_validates_json_columns_after_database_reload',
                    'status' => 'fixed',
                ]],
            ];
            Storage::disk('local')->put(
                'regulatory-sandbox/erp-v22-005b-full-live-simulation.json',
                json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
            );

            return $report;
        } finally {
            config($previousConfiguration);
        }
    }

    /**
     * @return array<string, User>
     */
    private function personas(): array
    {
        $personas = [];
        foreach (['purchasing', 'warehouse', 'finance', 'apj', 'owner', 'auditor'] as $persona) {
            $user = User::query()
                ->with('roles.permissions')
                ->where('email', "sandbox.actor.{$persona}@example.invalid")
                ->first();
            if (! $user instanceof User) {
                throw new RegulatoryException(
                    'REG.SANDBOX.PERSONA_MISSING',
                    'A required sandbox simulation persona is missing.',
                    ['persona' => $persona]
                );
            }
            $personas[$persona] = $user;
        }

        return $personas;
    }

    /**
     * @param  array<string, User>  $personas
     * @return array<string, string>
     */
    private function negativeTests(
        array $personas,
        int $purchaseOrderId,
        bool $duplicateIssuePass
    ): array {
        $results = [];
        $assignmentId = (int) RegulatoryAssignment::query()->oldest('id')->value('id');
        $authorityId = (int) RegulatoryAuthorityAssignment::query()->oldest('id')->value('id');
        $categoryId = (int) RegulatoryCategory::query()->oldest('id')->value('id');
        $facilityId = (int) RegulatoryFacilityProfile::query()->oldest('id')->value('id');

        $results['missing_assignment'] = $this->expectFailure(function () use (
            $assignmentId,
            $personas,
            $purchaseOrderId
        ): void {
            DB::table('regulatory_assignments')->where('id', $assignmentId)->update(['status' => 'suspended']);
            $this->gateway->planPurchaseOrder(
                $purchaseOrderId,
                $this->context(
                    $personas['purchasing'],
                    'generate',
                    PurchaseOrderSnapshotProvider::INTENT,
                    'negative-missing-assignment',
                    ['persist' => false]
                )
            );
        });
        $results['missing_apj'] = $this->expectFailure(function () use (
            $authorityId,
            $personas,
            $purchaseOrderId
        ): void {
            DB::table('regulatory_authority_assignments')->where('id', $authorityId)->update(['status' => 'suspended']);
            $this->gateway->planPurchaseOrder(
                $purchaseOrderId,
                $this->context(
                    $personas['purchasing'],
                    'generate',
                    PurchaseOrderSnapshotProvider::INTENT,
                    'negative-missing-apj',
                    ['persist' => false]
                )
            );
        });
        $results['missing_supplier'] = $this->expectFailure(function () use (
            $personas,
            $purchaseOrderId
        ): void {
            $supplierId = (int) PurchaseOrder::query()
                ->withoutGlobalScopes()
                ->whereKey($purchaseOrderId)
                ->value('supplier_id');
            DB::table('suppliers')->where('id', $supplierId)->update(['status' => 'inactive']);
            $this->gateway->planPurchaseOrder(
                $purchaseOrderId,
                $this->context(
                    $personas['purchasing'],
                    'generate',
                    PurchaseOrderSnapshotProvider::INTENT,
                    'negative-missing-supplier',
                    ['persist' => false]
                )
            );
        });
        $results['invalid_category'] = $this->expectFailure(function () use (
            $categoryId,
            $personas,
            $purchaseOrderId
        ): void {
            DB::table('regulatory_categories')->where('id', $categoryId)->update(['status' => 'suspended']);
            $this->gateway->planPurchaseOrder(
                $purchaseOrderId,
                $this->context(
                    $personas['purchasing'],
                    'generate',
                    PurchaseOrderSnapshotProvider::INTENT,
                    'negative-invalid-category',
                    ['persist' => false]
                )
            );
        });
        $results['missing_facility'] = $this->expectFailure(function () use (
            $facilityId,
            $personas,
            $purchaseOrderId
        ): void {
            DB::table('regulatory_facility_profiles')->where('id', $facilityId)->update(['status' => 'suspended']);
            $this->gateway->planPurchaseOrder(
                $purchaseOrderId,
                $this->context(
                    $personas['purchasing'],
                    'generate',
                    PurchaseOrderSnapshotProvider::INTENT,
                    'negative-missing-facility',
                    ['persist' => false]
                )
            );
        });
        $results['unauthorized_access'] = $this->expectFailure(function () use ($purchaseOrderId): void {
            $at = CarbonImmutable::now();
            $this->gateway->planPurchaseOrder(
                $purchaseOrderId,
                new RegulatoryOperationContext(
                    mode: 'generate',
                    intent: PurchaseOrderSnapshotProvider::INTENT,
                    requestId: 'REQ-SBX-UNAUTHORIZED',
                    correlationId: 'CORR-SBX-UNAUTHORIZED',
                    idempotencyKey: 'IDEMP-SBX-UNAUTHORIZED',
                    requestedAt: $at,
                    effectiveAt: $at,
                    actor: [
                        'type' => 'system',
                        'identifier' => 'SANDBOX_UNAUTHORIZED',
                        'user_id' => null,
                    ],
                    permissions: [],
                    scope: []
                )
            );
        });
        $results['missing_template'] = $this->expectFailure(function () use (
            $personas,
            $purchaseOrderId
        ): void {
            $planning = $this->gateway->planPurchaseOrder(
                $purchaseOrderId,
                $this->context(
                    $personas['purchasing'],
                    'generate',
                    PurchaseOrderSnapshotProvider::INTENT,
                    'negative-missing-template-plan',
                    ['persist' => false]
                )
            );
            $snapshot = $planning->canonicalSnapshot;
            if ($snapshot === null) {
                throw new RegulatoryException(
                    'REG.SANDBOX.NEGATIVE_SETUP_FAILED',
                    'Missing-template negative test could not prepare a snapshot.'
                );
            }
            $documentUid = (string) $snapshot->documents[0]['document_uid'];
            $document = $this->documentPlatform->prepare(
                $snapshot,
                $documentUid,
                $this->context(
                    $personas['purchasing'],
                    'generate',
                    'negative-document-prepare',
                    'negative-missing-template-prepare'
                )
            );
            DB::table('document_platform_templates')->update(['active' => false]);
            $this->documentPlatform->generate(
                $document,
                $this->context(
                    $personas['purchasing'],
                    'generate',
                    'negative-document-generate',
                    'negative-missing-template-generate'
                ),
                ['pdf']
            );
        });

        $results['duplicate_issue'] = $duplicateIssuePass ? 'PASS' : 'FAIL';

        return $results;
    }

    /**
     * @param  Closure(): void  $operation
     */
    private function expectFailure(Closure $operation): string
    {
        DB::beginTransaction();
        try {
            $operation();
            DB::rollBack();

            return 'FAIL';
        } catch (Throwable) {
            DB::rollBack();

            return 'PASS';
        }
    }

    /**
     * @param  array<string, User>  $personas
     * @return array<string, bool>
     */
    private function personaValidation(array $personas): array
    {
        $ownerContext = $this->context(
            $personas['owner'],
            'preview',
            'sandbox-owner-review',
            'owner-review'
        );
        $auditorContext = $this->context(
            $personas['auditor'],
            'preview',
            'sandbox-auditor-review',
            'auditor-review'
        );
        $ownerAuthorized = true;
        $auditorAuthorized = true;
        try {
            $this->documentAuthorization->authorize(
                $ownerContext,
                (string) config('document_platform.permissions.view')
            );
        } catch (Throwable) {
            $ownerAuthorized = false;
        }
        try {
            $this->documentAuthorization->authorize(
                $auditorContext,
                (string) config('document_platform.permissions.audit')
            );
        } catch (Throwable) {
            $auditorAuthorized = false;
        }

        return [
            'purchasing_generated' => DB::table('document_platform_activities')
                ->where('actor_user_id', $personas['purchasing']->id)
                ->where('action', 'generated')
                ->exists(),
            'warehouse_reviewed' => DB::table('document_platform_activities')
                ->where('actor_user_id', $personas['warehouse']->id)
                ->where('action', 'review_requested')
                ->exists(),
            'finance_approved' => DB::table('document_platform_activities')
                ->where('actor_user_id', $personas['finance']->id)
                ->where('action', 'approved')
                ->exists(),
            'finance_archived' => DB::table('document_platform_activities')
                ->where('actor_user_id', $personas['finance']->id)
                ->where('action', 'archived')
                ->exists(),
            'apj_issued' => DB::table('document_platform_activities')
                ->where('actor_user_id', $personas['apj']->id)
                ->where('action', 'issued')
                ->exists(),
            'owner_read_authorized' => $ownerAuthorized,
            'auditor_trace_authorized' => $auditorAuthorized,
            'auditor_evidence_available' => DocumentRegistryEvidence::query()
                ->where('evidence_type', 'sandbox_dataset_marker')
                ->exists(),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function integrity(int $expectedDocuments): array
    {
        $documentIds = DocumentPlatformDocument::query()->pluck('id');
        $registryIds = DocumentRegistry::query()
            ->where('source_module', 'document-platform')
            ->pluck('id');

        return [
            'document_count_mismatch' => abs($expectedDocuments - $documentIds->count()),
            'archived_count_mismatch' => abs(
                $expectedDocuments
                - DocumentPlatformDocument::query()
                    ->where('status', DocumentPlatformStatus::Archived->value)
                    ->count()
            ),
            'registry_count_mismatch' => abs($expectedDocuments - $registryIds->count()),
            'artifact_count_mismatch' => abs(
                ($expectedDocuments * 3)
                - DocumentPlatformArtifact::query()
                    ->whereIn('document_platform_document_id', $documentIds)
                    ->where('is_preview', false)
                    ->count()
            ),
            'registry_artifact_count_mismatch' => abs(
                ($expectedDocuments * 3)
                - DocumentRegistryArtifact::query()
                    ->whereIn('document_registry_id', $registryIds)
                    ->count()
            ),
            'sandbox_evidence_count_mismatch' => abs(
                $expectedDocuments
                - DocumentRegistryEvidence::query()
                    ->whereIn('document_registry_id', $registryIds)
                    ->where('evidence_type', 'sandbox_dataset_marker')
                    ->count()
            ),
            'duplicate_document_number' => DB::query()->fromSub(
                DocumentPlatformDocument::query()
                    ->select('official_document_number')
                    ->whereNotNull('official_document_number')
                    ->groupBy('official_document_number')
                    ->havingRaw('COUNT(*) > 1'),
                'duplicate_document_numbers'
            )->count(),
            'duplicate_registry_source' => DB::query()->fromSub(
                DocumentRegistry::query()
                    ->where('source_module', 'document-platform')
                    ->select(['document_type', 'source_type', 'source_id', 'source_key', 'version'])
                    ->groupBy(['document_type', 'source_type', 'source_id', 'source_key', 'version'])
                    ->havingRaw('COUNT(*) > 1'),
                'duplicate_registry_sources'
            )->count(),
            'orphan_platform_artifact' => DocumentPlatformArtifact::query()
                ->whereDoesntHave('document')
                ->count(),
            'orphan_registry_artifact' => DocumentRegistryArtifact::query()
                ->whereDoesntHave('registry')
                ->count(),
            'orphan_registry_evidence' => DocumentRegistryEvidence::query()
                ->whereDoesntHave('registry')
                ->count(),
            'unmarked_platform_document' => DocumentPlatformDocument::query()
                ->where(function ($query): void {
                    $query->whereNull('metadata->sandbox->environment')
                        ->orWhere('metadata->sandbox->environment', '!=', 'sandbox');
                })
                ->count(),
            'unmarked_registry' => DocumentRegistry::query()
                ->where('source_module', 'document-platform')
                ->where(function ($query): void {
                    $query->whereNull('metadata->sandbox->environment')
                        ->orWhere('metadata->sandbox->environment', '!=', 'sandbox');
                })
                ->count(),
        ];
    }

    /**
     * @return array{hash: string, facts: array<string, mixed>}
     */
    private function businessFingerprint(): array
    {
        $facts = [];
        foreach ([
            'purchase_orders' => ['grand_total', 'paid_amount'],
            'purchase_order_items' => ['quantity', 'received_quantity', 'line_total'],
            'medicine_stocks' => ['quantity'],
            'stock_movements' => ['quantity'],
            'financial_records' => ['grand_total', 'paid_amount', 'outstanding_amount', 'inventory_amount'],
        ] as $table => $sumColumns) {
            if (! Schema::hasTable($table)) {
                $facts[$table] = ['exists' => false];

                continue;
            }
            $row = DB::table($table)->selectRaw('COUNT(*) AS row_count');
            foreach ($sumColumns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    $row->selectRaw("COALESCE(SUM({$column}), 0) AS sum_{$column}");
                }
            }
            $facts[$table] = (array) $row->first();
        }

        return [
            'hash' => RegulatoryPayloadHasher::hash($facts),
            'facts' => $facts,
        ];
    }

    /**
     * @param  array<string, mixed>  $marker
     */
    private function assertArtifact(string $format, string $contents, array $marker): void
    {
        if ($format === 'pdf' && (! str_starts_with($contents, '%PDF-') || strlen($contents) < 1000)) {
            throw new RegulatoryException(
                'REG.SANDBOX.PDF_INVALID',
                'A generated sandbox PDF is blank or structurally invalid.'
            );
        }
        if ($format === 'xlsx' && (! str_starts_with($contents, 'PK') || strlen($contents) < 1000)) {
            throw new RegulatoryException(
                'REG.SANDBOX.XLSX_INVALID',
                'A generated sandbox spreadsheet is blank or structurally invalid.'
            );
        }
        if ($format === 'print_html'
            && (! str_contains($contents, '[SANDBOX - DUMMY]')
                || ! str_contains($contents, (string) $marker['dataset']))) {
            throw new RegulatoryException(
                'REG.SANDBOX.PRINT_MARKER_MISSING',
                'A generated sandbox print document is missing its visible dummy marker.'
            );
        }
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function context(
        User $user,
        string $mode,
        string $intent,
        string $key,
        array $options = []
    ): RegulatoryOperationContext {
        $user->loadMissing('roles.permissions');
        $permissions = $user->isSuperAdmin()
            ? ['*']
            : $user->roles
                ->flatMap(fn ($role) => $role->permissions)
                ->pluck('name')
                ->unique()
                ->sort()
                ->values()
                ->all();
        $at = CarbonImmutable::now();

        return new RegulatoryOperationContext(
            mode: $mode,
            intent: $intent,
            requestId: 'REQ-SBX-'.strtoupper(substr(hash('sha256', $key.microtime()), 0, 20)),
            correlationId: 'CORR-ERP-V22-005B-LIVE',
            idempotencyKey: 'IDEMP-SBX-'.$key,
            requestedAt: $at,
            effectiveAt: $at,
            actor: [
                'type' => 'human',
                'identifier' => 'SANDBOX_USER:'.$user->id,
                'user_id' => (int) $user->id,
                'metadata' => RegulatorySandboxMarker::expected(),
            ],
            permissions: $permissions,
            scope: [
                'all_branches' => $user->canAccessAllBranches(),
                'branch_ids' => $user->accessibleBranchIds(),
                'environment' => 'sandbox',
            ],
            options: [
                ...$options,
                'sandbox' => RegulatorySandboxMarker::expected(),
            ]
        );
    }

    private function durationSeconds(int $startedAt): float
    {
        return round((hrtime(true) - $startedAt) / 1_000_000_000, 3);
    }
}
