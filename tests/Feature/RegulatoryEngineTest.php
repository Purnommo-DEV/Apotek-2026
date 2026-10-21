<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Enums\RegulatoryMasterStatus;
use App\Models\Branch;
use App\Models\DocumentPlatformArtifact;
use App\Models\DocumentPlatformDocument;
use App\Models\DocumentRegistry;
use App\Models\DocumentRegistryActivity;
use App\Models\DocumentRegistryArtifact;
use App\Models\DocumentRegistryEvidence;
use App\Models\DocumentSignature;
use App\Models\DocumentType;
use App\Models\Medicine;
use App\Models\Pharmacist;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\RegulatoryAssignment;
use App\Models\RegulatoryAuthorityAssignment;
use App\Models\RegulatoryCategory;
use App\Models\RegulatoryDocumentPackage;
use App\Models\RegulatoryFacilityProfile;
use App\Models\RegulatoryLegalSource;
use App\Models\RegulatoryOperationMetric;
use App\Models\RegulatoryProductProfile;
use App\Models\RegulatoryRule;
use App\Models\RegulatorySupplierQualification;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DocumentPlatform\Application\DocumentPlatformService;
use App\Services\DocumentPlatform\Core\CanonicalDocumentProjectionBuilder;
use App\Services\Regulatory\Application\EnterpriseRegulatoryGateway;
use App\Services\Regulatory\Application\RegulatoryAuthorizationService;
use App\Services\Regulatory\Application\RegulatoryMasterService;
use App\Services\Regulatory\Application\RegulatoryOperationContextFactory;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Infrastructure\PurchaseOrderSnapshotProvider;
use App\Services\Regulatory\Support\RegulatorySandboxMarker;
use App\Support\Audit\EnterpriseActor;
use App\Support\Audit\EnterpriseActorContext;
use Carbon\CarbonImmutable;
use Database\Seeders\DocumentPlatformSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RegulatoryMasterSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class RegulatoryEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_regulatory_baseline_is_complete_and_idempotent(): void
    {
        $this->seed(RegulatoryMasterSeeder::class);
        $firstCounts = $this->masterCounts();

        $this->seed(RegulatoryMasterSeeder::class);

        $this->assertSame([
            'legal_sources' => 5,
            'categories' => 12,
            'rules' => 13,
            'document_types' => 8,
        ], $firstCounts);
        $this->assertSame($firstCounts, $this->masterCounts());
        $this->assertFalse((bool) config('regulatory.authoritative_enabled'));
    }

    public function test_activated_master_definition_cannot_be_mutated_or_deleted(): void
    {
        $this->seed(RegulatoryMasterSeeder::class);
        $category = RegulatoryCategory::query()->where('code', 'regular_drug')->firstOrFail();

        try {
            $category->forceFill(['name' => 'Mutated Name'])->save();
            $this->fail('An active regulatory category must be immutable.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('immutable fields', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        $category->delete();
    }

    public function test_authoritative_issuance_remains_guarded_until_document_platform_certification(): void
    {
        $context = new RegulatoryOperationContext(
            mode: 'issue',
            intent: PurchaseOrderSnapshotProvider::INTENT,
            requestId: 'REQ-ISSUE-GUARD',
            correlationId: 'CORR-ISSUE-GUARD',
            idempotencyKey: 'IDEMP-ISSUE-GUARD',
            requestedAt: CarbonImmutable::parse('2026-07-25 09:00:00'),
            effectiveAt: CarbonImmutable::parse('2026-07-25 09:00:00'),
            actor: ['type' => 'human', 'identifier' => 'USER:1', 'user_id' => 1],
            permissions: ['regulatory.issue'],
            scope: ['all_branches' => true]
        );

        try {
            app(RegulatoryAuthorizationService::class)->authorize($context, branchId: 1);
            $this->fail('Authoritative issuance must remain disabled in Part 3.');
        } catch (RegulatoryException $exception) {
            $this->assertSame('REG.SECURITY.AUTHORITATIVE_DISABLED', $exception->reasonCode);
        }
    }

    public function test_master_lifecycle_requires_review_and_separate_human_activation(): void
    {
        $author = User::factory()->create();
        $approver = User::factory()->create();
        $service = app(RegulatoryMasterService::class);
        $draft = $service->createDraft(
            RegulatoryLegalSource::class,
            [
                'code' => 'TEST_GOVERNED_SOURCE',
                'version' => '1.0',
                'title' => 'Governed Regulatory Test Source',
                'authority' => 'Enterprise Governance',
                'reference_number' => 'TEST-GOV-001',
                'effective_from' => '2027-01-01',
                'source_url' => 'https://example.test/regulatory-source',
                'notes' => 'Regression-only governed source.',
                'metadata' => ['test' => true],
            ],
            $this->humanContext($author->id, 'master-author')
        );

        $this->assertSame(RegulatoryMasterStatus::Draft, $draft->status);
        $reviewed = $service->submitForReview(
            $draft,
            $this->humanContext($author->id, 'master-review')
        );
        $this->assertSame(RegulatoryMasterStatus::UnderReview, $reviewed->status);

        $active = $service->activate(
            $reviewed,
            $this->humanContext($approver->id, 'master-activate')
        );

        $this->assertSame(RegulatoryMasterStatus::Active, $active->status);
        $this->assertSame($approver->id, $active->approved_by);
        $this->assertNotNull($active->approved_at);
    }

    public function test_rule_lifecycle_validates_json_columns_after_database_reload(): void
    {
        $this->seed(RegulatoryMasterSeeder::class);
        $author = User::factory()->create();
        $approver = User::factory()->create();
        $category = RegulatoryCategory::query()->where('code', 'regular_drug')->firstOrFail();
        $documentType = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $source = RegulatoryLegalSource::query()->where('code', 'PERBPOM_5_2026')->firstOrFail();
        $service = app(RegulatoryMasterService::class);
        $draft = $service->createDraft(RegulatoryRule::class, [
            'rule_code' => 'REG.TEST.JSON.RELOAD',
            'version' => '1.0',
            'regulatory_category_id' => $category->id,
            'document_type_id' => $documentType->id,
            'document_type_code' => $documentType->code,
            'legal_source_id' => $source->id,
            'source_intent' => PurchaseOrderSnapshotProvider::INTENT,
            'effective_from' => '2027-01-01',
            'predicate' => [
                'all' => [[
                    'field' => 'regulatory.category_code',
                    'operator' => 'equals',
                    'value' => 'regular_drug',
                ]],
            ],
            'grouping_fields' => ['source.id'],
            'required_facts' => [],
            'required_authority' => [],
            'supplier_qualification_required' => false,
            'priority' => 100,
            'severity' => 'error',
            'reason_code' => 'REG.TEST.JSON.RELOAD',
            'message_key' => 'regulatory.test.json_reload',
        ], $this->humanContext($author->id, 'rule-json-author'));
        $reviewed = $service->submitForReview(
            $draft,
            $this->humanContext($author->id, 'rule-json-review')
        );

        $active = $service->activate(
            $reviewed,
            $this->humanContext($approver->id, 'rule-json-activate')
        );

        $this->assertSame(RegulatoryMasterStatus::Active, $active->status);
        $this->assertSame('regulatory.category_code', $active->predicate['all'][0]['field']);
        $this->assertSame(['source.id'], $active->grouping_fields);
    }

    public function test_verified_purchase_order_resolves_to_canonical_snapshot_without_source_mutation(): void
    {
        $this->seed(RegulatoryMasterSeeder::class);
        $fixture = $this->verifiedPurchaseOrder();
        $purchaseOrder = $fixture['purchase_order'];
        $before = $this->businessFingerprint($purchaseOrder);
        $actorContext = app(EnterpriseActorContext::class);

        $result = $actorContext->run(
            EnterpriseActor::simulation(
                'REGULATORY-INTEGRATION',
                'ERP v2.2 deterministic integration regression'
            ),
            function () use ($purchaseOrder) {
                $context = app(RegulatoryOperationContextFactory::class)->make(
                    mode: 'preview',
                    intent: PurchaseOrderSnapshotProvider::INTENT,
                    idempotencyKey: 'regulatory-integration-'.$purchaseOrder->id,
                    effectiveAt: CarbonImmutable::parse('2026-07-25 09:00:00'),
                    options: [
                        'trusted_system_operation' => true,
                        'persist' => false,
                    ]
                );

                return app(EnterpriseRegulatoryGateway::class)->planPurchaseOrder(
                    (int) $purchaseOrder->id,
                    $context
                );
            }
        );

        $this->assertSame('resolved', $result->resolution->status);
        $this->assertTrue($result->resolution->coverage['coverage_complete']);
        $this->assertSame('REGULAR_DRUG_ORDER', $result->resolution->documentPlans[0]->documentTypeCode);
        $this->assertNotNull($result->package);
        $this->assertTrue($result->canonicalSnapshot?->verifyIntegrity());
        $this->assertSame($before, $this->businessFingerprint($purchaseOrder));
        $this->assertSame(0, RegulatoryDocumentPackage::query()->count());
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'regulatory.package.planned',
            'module' => 'regulatory',
        ]);
        $this->assertDatabaseHas('regulatory_operation_metrics', [
            'operation' => 'resolve_package_snapshot',
            'result' => 'success',
        ]);
        $this->assertSame('simulation', RegulatoryOperationMetric::query()->firstOrFail()->actor_type);
    }

    public function test_purchase_snapshot_embeds_effective_transparent_png_signature_for_apj(): void
    {
        Storage::fake('public');
        $this->seed(RegulatoryMasterSeeder::class);
        $fixture = $this->verifiedPurchaseOrder();
        $path = 'document-signatures/apj-regulatory.png';
        $contents = $this->transparentSignaturePng();
        Storage::disk('public')->put($path, $contents);
        DocumentSignature::query()->create([
            'user_id' => $fixture['authority_user']->id,
            'name' => $fixture['authority_user']->name,
            'role_label' => 'Apoteker Penanggung Jawab',
            'signature_path' => $path,
            'is_active' => true,
            'valid_from' => '2026-07-24',
        ]);

        $result = app(EnterpriseActorContext::class)->run(
            EnterpriseActor::simulation('REGULATORY-SIGNATURE', 'APJ signature snapshot regression'),
            function () use ($fixture) {
                $context = app(RegulatoryOperationContextFactory::class)->make(
                    mode: 'preview',
                    intent: PurchaseOrderSnapshotProvider::INTENT,
                    idempotencyKey: 'regulatory-signature-'.$fixture['purchase_order']->id,
                    effectiveAt: CarbonImmutable::parse('2026-07-25 09:00:00'),
                    options: ['trusted_system_operation' => true, 'persist' => false]
                );

                return app(EnterpriseRegulatoryGateway::class)->planPurchaseOrder(
                    (int) $fixture['purchase_order']->id,
                    $context
                );
            }
        );

        $signature = data_get($result->canonicalSnapshot?->authority, 'digital_signature');
        $this->assertIsArray($signature);
        $this->assertSame('image/png', $signature['mime_type']);
        $this->assertSame(hash('sha256', $contents), $signature['content_hash']);
        $this->assertStringStartsWith('data:image/png;base64,', $signature['content_data_uri']);
        $this->assertSame(
            $signature['content_hash'],
            data_get($result->canonicalSnapshot?->documents, '0.authority.digital_signature.content_hash')
        );
        $this->assertTrue($result->canonicalSnapshot?->verifyIntegrity());
    }

    public function test_complete_sandbox_marker_propagates_to_snapshot_and_document_projection(): void
    {
        $this->seed(RegulatoryMasterSeeder::class);
        $fixture = $this->verifiedPurchaseOrder();
        $this->markFixtureAsSandbox($fixture['purchase_order']);
        $planning = app(EnterpriseRegulatoryGateway::class)->planPurchaseOrder(
            (int) $fixture['purchase_order']->id,
            $this->platformContext(
                (int) User::factory()->create()->id,
                'sandbox-marker',
                'preview',
                ['persist' => false],
                PurchaseOrderSnapshotProvider::INTENT
            )
        );
        $snapshot = $planning->canonicalSnapshot;

        $this->assertNotNull($snapshot);
        $this->assertSame(
            RegulatorySandboxMarker::expected(),
            RegulatorySandboxMarker::fromEvidence($snapshot->evidence)
        );
        $projection = app(CanonicalDocumentProjectionBuilder::class)->build(
            $snapshot,
            (string) $snapshot->documents[0]['document_uid']
        );

        $this->assertStringStartsWith('[SANDBOX - DUMMY]', $projection->title);
        $this->assertSame(
            'DUMMY - NON-PRODUCTION - TIDAK SAH SECARA HUKUM',
            $projection->footer[0]['value']
        );
        $this->assertSame(RegulatorySandboxMarker::expected(), $projection->snapshotMeta['sandbox']);
    }

    public function test_partial_sandbox_marker_fails_closed(): void
    {
        $this->seed(RegulatoryMasterSeeder::class);
        $fixture = $this->verifiedPurchaseOrder();
        $medicineId = (int) $fixture['purchase_order']->items()->value('medicine_id');
        DB::table('regulatory_product_profiles')
            ->where('medicine_id', $medicineId)
            ->update(['metadata' => json_encode(
                RegulatorySandboxMarker::metadata(),
                JSON_THROW_ON_ERROR
            )]);

        try {
            app(EnterpriseRegulatoryGateway::class)->planPurchaseOrder(
                (int) $fixture['purchase_order']->id,
                $this->platformContext(
                    (int) User::factory()->create()->id,
                    'sandbox-marker-incomplete',
                    'preview',
                    ['persist' => false],
                    PurchaseOrderSnapshotProvider::INTENT
                )
            );
            $this->fail('Partially marked sandbox master data must fail closed.');
        } catch (RegulatoryException $exception) {
            $this->assertSame('REG.SANDBOX.MARKER_INCOMPLETE', $exception->reasonCode);
        }
    }

    public function test_sandbox_runtime_is_disabled_by_default(): void
    {
        config(['regulatory.sandbox.enabled' => false]);

        try {
            RegulatorySandboxMarker::assertRuntime();
            $this->fail('Regulatory sandbox must be opt-in.');
        } catch (RegulatoryException $exception) {
            $this->assertSame('REG.SANDBOX.RUNTIME_DENIED', $exception->reasonCode);
        }
    }

    public function test_verified_purchase_order_completes_the_document_lifecycle_without_business_mutation(): void
    {
        Storage::fake('local');
        config(['document_platform.authoritative_enabled' => true]);
        $this->seed(RegulatoryMasterSeeder::class);
        $this->seed(DocumentPlatformSeeder::class);
        $fixture = $this->verifiedPurchaseOrder();
        $purchaseOrder = $fixture['purchase_order'];
        $issuer = $fixture['authority_user'];
        $before = $this->businessFingerprint($purchaseOrder);
        [$creator, $reviewer, $approver] = [
            User::factory()->create(),
            User::factory()->create(),
            User::factory()->create(),
        ];
        $planning = app(EnterpriseRegulatoryGateway::class)->planPurchaseOrder(
            (int) $purchaseOrder->id,
            $this->platformContext((int) $creator->id, 'plan', 'generate', [
                'persist' => true,
            ], PurchaseOrderSnapshotProvider::INTENT)
        );

        $this->assertFalse($planning->isBlocked());
        $this->assertNotNull($planning->canonicalSnapshot);
        $this->assertTrue($planning->canonicalSnapshot?->verifyIntegrity());
        $documentUid = (string) $planning->canonicalSnapshot->documents[0]['document_uid'];
        $platform = app(DocumentPlatformService::class);
        $document = $platform->prepare(
            $planning->canonicalSnapshot,
            $documentUid,
            $this->platformContext((int) $creator->id, 'prepare')
        );
        $preview = $platform->preview(
            $document,
            $this->platformContext((int) $creator->id, 'preview', 'preview')
        );
        $generated = $platform->generate(
            $preview['document'],
            $this->platformContext((int) $creator->id, 'generate')
        );
        $reviewed = $platform->submitForReview(
            $generated['document'],
            $this->platformContext((int) $reviewer->id, 'review'),
            'Canonical content verified.'
        );
        $approved = $platform->approve(
            $reviewed,
            $this->platformContext((int) $approver->id, 'approve', 'issue'),
            'Approved for regulatory validation.'
        );
        $issued = $platform->issue(
            $approved,
            $this->platformContext((int) $issuer->id, 'issue', 'issue')
        );
        $archived = $platform->archive(
            $issued['document'],
            $this->platformContext((int) $issuer->id, 'archive', 'issue'),
            'Part 5 lifecycle validation.'
        );
        $pdf = $platform->download(
            $archived,
            'pdf',
            $this->platformContext((int) $issuer->id, 'download-pdf')
        );
        $xlsx = $platform->download(
            $archived,
            'xlsx',
            $this->platformContext((int) $issuer->id, 'download-xlsx')
        );
        $print = $platform->download(
            $archived,
            'print_html',
            $this->platformContext((int) $issuer->id, 'download-print')
        );
        $platform->recordPrintRequest(
            $archived,
            $this->platformContext((int) $issuer->id, 'print')
        );
        $after = $this->businessFingerprint($purchaseOrder);

        $this->assertStringStartsWith('%PDF-', $pdf['contents']);
        $this->assertStringStartsWith('PK', $xlsx['contents']);
        $this->assertStringContainsString('MED-REG-001', $print['contents']);
        $this->assertNotNull($archived->official_document_number);
        $this->assertNotNull($archived->document_registry_id);
        $this->assertSame(
            1,
            DocumentPlatformDocument::query()->where('document_uid', $documentUid)->count()
        );
        $this->assertSame(
            1,
            DocumentPlatformArtifact::query()
                ->where('document_platform_document_id', $archived->id)
                ->where('is_preview', false)
                ->where('format', 'pdf')
                ->count()
        );
        $this->assertSame(1, DocumentRegistry::query()->whereKey($archived->document_registry_id)->count());
        $this->assertSame(
            3,
            DocumentRegistryArtifact::query()
                ->where('document_registry_id', $archived->document_registry_id)
                ->count()
        );
        $this->assertSame(
            1,
            DocumentRegistryEvidence::query()
                ->where('document_registry_id', $archived->document_registry_id)
                ->where('evidence_type', 'signature')
                ->count()
        );
        $this->assertSame(
            (int) $issuer->id,
            (int) DocumentRegistryEvidence::query()
                ->where('document_registry_id', $archived->document_registry_id)
                ->where('evidence_type', 'signature')
                ->firstOrFail()
                ->payload['authority']['user_id']
        );
        $this->assertSame(
            1,
            DocumentRegistryActivity::query()
                ->where('document_registry_id', $archived->document_registry_id)
                ->where('action', 'print_requested')
                ->count()
        );
        $this->assertSame(1, DB::table('regulatory_document_packages')->count());
        $this->assertSame(1, DB::table('regulatory_document_instances')->count());
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'document_platform.issued',
            'module' => 'regulatory',
        ]);
        $this->assertDatabaseHas('regulatory_operation_metrics', [
            'operation' => 'document_platform.issue',
            'result' => 'success',
        ]);
        foreach ([
            'purchase_order',
            'purchase_items',
            'stock_rows',
            'stock_movements',
            'financial_records',
        ] as $businessKey) {
            $this->assertSame($before[$businessKey], $after[$businessKey]);
        }
    }

    public function test_purchase_order_ui_routes_complete_official_document_printing_workflow(): void
    {
        $this->travelTo('2026-08-01 10:00:00');
        Storage::fake('local');
        config(['document_platform.authoritative_enabled' => true]);
        $this->seed([
            RegulatoryMasterSeeder::class,
            DocumentPlatformSeeder::class,
            PermissionSeeder::class,
            RoleSeeder::class,
        ]);
        $fixture = $this->verifiedPurchaseOrder();
        $purchaseOrder = $fixture['purchase_order'];
        $issuer = $fixture['authority_user'];
        $operator = User::factory()->create();
        $superAdmin = Role::query()->where('name', 'super-admin')->firstOrFail();
        $operator->roles()->attach($superAdmin);
        $issuer->roles()->attach($superAdmin);
        $operator->load('roles.permissions');
        $issuer->load('roles.permissions');
        $before = $this->businessFingerprint($purchaseOrder);
        $session = ['auth_last_activity' => now()->timestamp];

        $this->actingAs($operator)
            ->withSession($session)
            ->get(route('purchases.index'))
            ->assertOk()
            ->assertSee('Cetak Surat Pesanan')
            ->assertSee('data-purchase-document-modal', false);

        $prepare = $this->actingAs($operator)
            ->withSession($session)
            ->postJson(route('document-platform.purchase-orders.prepare', $purchaseOrder), [
                'formats' => ['pdf', 'xlsx', 'print_html'],
            ])
            ->assertOk()
            ->assertJsonPath('data.purchase_order_id', $purchaseOrder->id)
            ->assertJsonPath('data.resolution.status', 'resolved')
            ->assertJsonCount(1, 'data.documents')
            ->assertJsonPath('data.documents.0.document.document_type_code', 'REGULAR_DRUG_ORDER')
            ->assertJsonCount(3, 'data.documents.0.artifacts');

        $document = DocumentPlatformDocument::query()
            ->where('source_type', PurchaseOrder::class)
            ->where('source_id', $purchaseOrder->id)
            ->firstOrFail();
        $formats = collect($prepare->json('data.documents.0.artifacts'))
            ->pluck('format')
            ->sort()
            ->values()
            ->all();
        $this->assertSame(['pdf', 'print_html', 'xlsx'], $formats);
        $this->assertNotNull($document->official_document_number);
        $this->assertMatchesRegularExpression('/^SP-OBT-202608-\d{6}$/', $document->official_document_number);
        $this->assertSame('2.3.1', data_get($document->template_pins, 'pdf.template_version'));
        $this->assertSame('2.3.1', data_get($document->template_pins, 'xlsx.template_version'));
        $this->assertSame('2.3.1', data_get($document->template_pins, 'print_html.template_version'));

        $previewHtml = $this->actingAs($operator)
            ->withSession($session)
            ->get(route('document-platform.preview', $document).'?format=print_html', [
                'Accept' => 'text/html',
            ])
            ->assertOk()
            ->assertHeader('content-type', 'text/html; charset=UTF-8')
            ->assertHeader('content-disposition', 'inline');
        $this->assertStringContainsString('SURAT PESANAN OBAT REGULER', $previewHtml->getContent());
        $this->assertStringContainsString($document->official_document_number, $previewHtml->getContent());
        $this->assertStringNotContainsString('BELUM BERNOMOR', $previewHtml->getContent());
        $this->assertStringContainsString($purchaseOrder->supplier->name, $previewHtml->getContent());
        $this->assertStringContainsString($purchaseOrder->items->firstOrFail()->medicine->name, $previewHtml->getContent());

        $this->actingAs($operator)
            ->withSession($session)
            ->postJson(route('document-platform.purchase-orders.prepare', $purchaseOrder), [
                'formats' => ['pdf', 'xlsx', 'print_html'],
            ])
            ->assertOk();
        $this->assertSame(1, DocumentPlatformDocument::query()
            ->where('source_type', PurchaseOrder::class)
            ->where('source_id', $purchaseOrder->id)
            ->count());

        $this->actingAs($operator)
            ->withSession($session)
            ->postJson(route('document-platform.purchase-orders.generate', $purchaseOrder), [
                'formats' => ['pdf', 'xlsx', 'print_html'],
            ])
            ->assertOk()
            ->assertJsonPath('data.documents.0.document.status', 'generated');
        $this->actingAs($operator)
            ->withSession($session)
            ->postJson(route('document-platform.review', $document), ['reason' => 'Isi Purchase Order diverifikasi.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_review');
        $this->actingAs($issuer)
            ->withSession($session)
            ->postJson(route('document-platform.approve', $document), ['reason' => 'Format dan data disetujui.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $issue = $this->actingAs($issuer)
            ->withSession($session)
            ->postJson(route('document-platform.issue', $document), [
                'formats' => ['pdf', 'xlsx', 'print_html'],
                'reason' => 'Diterbitkan oleh APJ untuk pengiriman ke distributor.',
            ])
            ->assertOk()
            ->assertJsonPath('data.document.status', 'issued');

        $document->refresh();
        $officialNumber = (string) $issue->json('data.document.official_document_number');
        $this->assertNotSame('', $officialNumber);
        $this->assertSame($officialNumber, $document->official_document_number);

        $pdf = $this->actingAs($issuer)
            ->withSession($session)
            ->get(route('document-platform.download', [$document, 'pdf']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $xlsx = $this->actingAs($issuer)
            ->withSession($session)
            ->get(route('document-platform.download', [$document, 'xlsx']))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $xlsx->getContent());

        $print = $this->actingAs($issuer)
            ->withSession($session)
            ->get(route('document-platform.print', $document))
            ->assertOk()
            ->assertHeader('content-type', 'text/html; charset=UTF-8');
        $authority = RegulatoryAuthorityAssignment::query()
            ->with('pharmacist')
            ->where('branch_id', $purchaseOrder->branch_id)
            ->firstOrFail();
        $this->assertStringContainsString($officialNumber, $print->getContent());
        $this->assertStringContainsString($authority->pharmacist->name, $print->getContent());
        $this->assertStringContainsString($authority->license_number, $print->getContent());

        $after = $this->businessFingerprint($purchaseOrder);
        foreach ([
            'purchase_order',
            'purchase_items',
            'stock_rows',
            'stock_movements',
            'financial_records',
        ] as $businessKey) {
            $this->assertSame($before[$businessKey], $after[$businessKey]);
        }
    }

    public function test_regulatory_assignment_ui_explains_missing_active_set_and_is_permission_guarded(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $medicine = Medicine::factory()->create(['name' => 'Produk Tanpa Assignment']);
        $session = ['auth_last_activity' => now()->timestamp];

        $this->actingAs(User::factory()->create())
            ->withSession($session)
            ->get(route('regulatory-assignments.index'))
            ->assertForbidden();

        $administrator = User::factory()->create();
        $administrator->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());

        $this->actingAs($administrator)
            ->withSession($session)
            ->get(route('regulatory-assignments.index', ['product' => $medicine->id]))
            ->assertOk()
            ->assertSee('Belum terdapat Active Regulatory Rule.')
            ->assertSee('Produk belum memiliki Regulatory Assignment.')
            ->assertSee('Regulatory Assignment', false);
    }

    public function test_regulatory_assignment_ui_runs_governed_lifecycle_and_unblocks_regulatory_resolver(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-08-04 18:30:00', 'UTC'));
        Storage::fake('local');
        $this->seed([
            RegulatoryMasterSeeder::class,
            DocumentPlatformSeeder::class,
            PermissionSeeder::class,
            RoleSeeder::class,
        ]);
        $fixture = $this->verifiedPurchaseOrder(includeAssignment: false);
        $purchaseOrder = $fixture['purchase_order'];
        $medicine = $purchaseOrder->items()->firstOrFail()->medicine;
        $rule = RegulatoryRule::query()
            ->where('rule_code', 'REG.PURCHASE.REGULAR_DRUG.REGULAR_DRUG_ORDER')
            ->firstOrFail();
        $source = RegulatoryLegalSource::query()->where('code', 'PERBPOM_5_2026')->firstOrFail();
        $administrator = User::factory()->create();
        $administrator->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $session = ['auth_last_activity' => now()->timestamp];

        $this->actingAs($administrator)
            ->withSession($session)
            ->get(route('regulatory-assignments.index', ['product' => $medicine->id]))
            ->assertOk()
            ->assertSee($rule->rule_code)
            ->assertSee($medicine->name)
            ->assertSee('value="2026-08-05"', false);

        $this->actingAs($administrator)
            ->withSession($session)
            ->post(route('regulatory-assignments.store'), [
                'medicine_id' => $medicine->id,
                'regulatory_rule_id' => $rule->id,
                'legal_source_id' => $source->id,
                'version' => 'UI-1.0',
                'effective_from' => '2026-07-24',
                'effective_until' => null,
                'evidence_reference' => 'EVIDENCE-UI-REG-001',
                'regulatory_identity' => 'NIE-REG-001',
                'priority' => 500,
                'notes' => 'Assignment created through governed UI regression.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $assignment = RegulatoryAssignment::query()->where('medicine_id', $medicine->id)->firstOrFail();
        $this->assertSame(RegulatoryMasterStatus::Draft, $assignment->status);
        $this->assertNull($assignment->verified_at);

        $this->actingAs($administrator)
            ->withSession($session)
            ->post(route('regulatory-assignments.activate', $assignment))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame(RegulatoryMasterStatus::Draft, $assignment->refresh()->status);

        $this->actingAs($administrator)
            ->withSession($session)
            ->post(route('regulatory-assignments.review', $assignment))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(RegulatoryMasterStatus::UnderReview, $assignment->refresh()->status);

        $this->actingAs($administrator)
            ->withSession($session)
            ->post(route('regulatory-assignments.activate', $assignment))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(RegulatoryMasterStatus::Active, $assignment->refresh()->status);
        $this->assertSame($administrator->id, $assignment->verified_by);
        $this->assertNotNull($assignment->verified_at);

        $this->actingAs($administrator)->withSession($session);
        $context = app(RegulatoryOperationContextFactory::class)->make(
            mode: 'preview',
            intent: PurchaseOrderSnapshotProvider::INTENT,
            idempotencyKey: 'regulatory-assignment-ui-'.$purchaseOrder->id,
            effectiveAt: now(),
            scope: ['branch_ids' => [$purchaseOrder->branch_id]],
            options: ['persist' => false]
        );
        $planning = app(EnterpriseRegulatoryGateway::class)->planPurchaseOrder(
            (int) $purchaseOrder->id,
            $context
        );

        $this->assertFalse($planning->isBlocked());
        $this->assertSame('resolved', $planning->resolution->status);
        $this->assertNotNull($planning->canonicalSnapshot);
    }

    /**
     * @return array<string, int>
     */
    private function masterCounts(): array
    {
        return [
            'legal_sources' => RegulatoryLegalSource::query()->count(),
            'categories' => RegulatoryCategory::query()->count(),
            'rules' => RegulatoryRule::query()->count(),
            'document_types' => DocumentType::query()->where('source_module', 'regulatory')->count(),
        ];
    }

    /**
     * @return array{purchase_order: PurchaseOrder, authority_user: User}
     */
    private function verifiedPurchaseOrder(bool $includeAssignment = true): array
    {
        $verifiedAt = CarbonImmutable::parse('2026-07-24 10:00:00');
        $effectiveFrom = '2026-07-24';
        $verifier = User::factory()->create();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $medicine = Medicine::factory()->create(['code' => 'MED-REG-001']);
        $authorityUser = User::factory()->create();
        $pharmacist = Pharmacist::factory()->create(['user_id' => $authorityUser->id]);
        $authorityUser->branches()->attach($branch->id, [
            'is_primary' => true,
            'status' => 'active',
        ]);
        $source = RegulatoryLegalSource::query()->where('code', 'PERBPOM_5_2026')->firstOrFail();
        $category = RegulatoryCategory::query()->where('code', 'regular_drug')->firstOrFail();
        $documentType = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();

        RegulatoryFacilityProfile::query()->create([
            'branch_id' => $branch->id,
            'legal_source_id' => $source->id,
            'version' => '1.0',
            'legal_name' => $branch->name,
            'license_number' => 'SIA-REG-001',
            'legal_address' => $branch->address,
            'city' => $branch->city,
            'phone' => $branch->phone,
            'effective_from' => $effectiveFrom,
            'status' => RegulatoryMasterStatus::Active,
            'evidence_reference' => 'FACILITY-EVIDENCE-001',
            'verified_by' => $verifier->id,
            'verified_at' => $verifiedAt,
            'profile_hash' => hash('sha256', 'FACILITY-REG-001'),
        ]);
        RegulatoryProductProfile::query()->create([
            'medicine_id' => $medicine->id,
            'legal_source_id' => $source->id,
            'version' => '1.0',
            'legal_product_family' => 'obat',
            'registration_number' => 'NIE-REG-001',
            'dosage_form' => 'Tablet',
            'strength' => '500',
            'strength_unit' => 'mg',
            'package_content' => '10 tablet',
            'effective_from' => $effectiveFrom,
            'status' => RegulatoryMasterStatus::Active,
            'evidence_reference' => 'PRODUCT-EVIDENCE-001',
            'verified_by' => $verifier->id,
            'verified_at' => $verifiedAt,
            'profile_hash' => hash('sha256', 'PRODUCT-REG-001'),
        ]);
        if ($includeAssignment) {
            RegulatoryAssignment::query()->create([
                'medicine_id' => $medicine->id,
                'regulatory_category_id' => $category->id,
                'expected_document_type_id' => $documentType->id,
                'legal_source_id' => $source->id,
                'version' => '1.0',
                'effective_from' => $effectiveFrom,
                'status' => RegulatoryMasterStatus::Active,
                'evidence_reference' => 'ASSIGNMENT-EVIDENCE-001',
                'regulatory_identity' => 'NIE-REG-001',
                'priority' => 500,
                'exclusivity_group' => 'purchase-regulatory-route',
                'facts' => ['classification_basis' => 'verified_master'],
                'verified_by' => $verifier->id,
                'verified_at' => $verifiedAt,
                'assignment_hash' => hash('sha256', 'ASSIGNMENT-REG-001'),
            ]);
        }
        RegulatorySupplierQualification::query()->create([
            'supplier_id' => $supplier->id,
            'regulatory_category_id' => $category->id,
            'legal_source_id' => $source->id,
            'version' => '1.0',
            'effective_from' => $effectiveFrom,
            'status' => RegulatoryMasterStatus::Active,
            'license_number' => 'PBF-REG-001',
            'evidence_reference' => 'SUPPLIER-EVIDENCE-001',
            'qualification_scope' => ['regular_drug'],
            'document_profile' => [],
            'mixed_po_policy' => 'allow',
            'verified_by' => $verifier->id,
            'verified_at' => $verifiedAt,
            'qualification_hash' => hash('sha256', 'SUPPLIER-REG-001'),
        ]);
        RegulatoryAuthorityAssignment::query()->create([
            'pharmacist_id' => $pharmacist->id,
            'branch_id' => $branch->id,
            'legal_source_id' => $source->id,
            'version' => '1.0',
            'authority_role' => 'APJ',
            'license_number' => $pharmacist->sip_number,
            'effective_from' => $effectiveFrom,
            'status' => RegulatoryMasterStatus::Active,
            'evidence_reference' => 'AUTHORITY-EVIDENCE-001',
            'verified_by' => $verifier->id,
            'verified_at' => $verifiedAt,
            'authority_hash' => hash('sha256', 'AUTHORITY-REG-001'),
        ]);

        $purchaseOrder = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'status' => PurchaseStatus::Approved,
            'purchase_number' => 'PO-REG-001',
        ]);
        PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchaseOrder->id,
            'medicine_id' => $medicine->id,
            'unit_id' => $medicine->medicine_unit_id,
            'quantity' => 10,
            'conversion_factor' => 1,
        ]);

        return [
            'purchase_order' => $purchaseOrder,
            'authority_user' => $authorityUser,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function businessFingerprint(PurchaseOrder $purchaseOrder): array
    {
        $purchaseOrder->refresh();

        return [
            'purchase_order' => $purchaseOrder->only([
                'status',
                'subtotal',
                'discount_total',
                'tax_total',
                'grand_total',
                'payment_status',
                'paid_amount',
            ]),
            'purchase_items' => PurchaseOrderItem::query()
                ->where('purchase_order_id', $purchaseOrder->id)
                ->orderBy('id')
                ->get(['id', 'quantity', 'received_quantity', 'line_total'])
                ->toArray(),
            'stock_rows' => DB::table('medicine_stocks')->count(),
            'stock_movements' => DB::table('stock_movements')->count(),
            'financial_records' => DB::table('financial_records')->count(),
            'document_registries' => DB::table('document_registries')->count(),
            'document_sequences' => DB::table('document_number_sequences')->count(),
        ];
    }

    private function markFixtureAsSandbox(PurchaseOrder $purchaseOrder): void
    {
        $medicineId = (int) $purchaseOrder->items()->value('medicine_id');
        $supplierId = (int) $purchaseOrder->supplier_id;
        $branchId = (int) $purchaseOrder->branch_id;
        $marker = RegulatorySandboxMarker::metadata();
        $encodedMarker = json_encode($marker, JSON_THROW_ON_ERROR);
        $sourceId = (int) RegulatoryProductProfile::query()
            ->where('medicine_id', $medicineId)
            ->value('legal_source_id');
        $categoryId = (int) RegulatoryAssignment::query()
            ->where('medicine_id', $medicineId)
            ->value('regulatory_category_id');

        DB::table('regulatory_legal_sources')->where('id', $sourceId)->update([
            'metadata' => $encodedMarker,
        ]);
        DB::table('regulatory_categories')->where('id', $categoryId)->update([
            'metadata' => $encodedMarker,
        ]);
        DB::table('regulatory_product_profiles')->where('medicine_id', $medicineId)->update([
            'metadata' => $encodedMarker,
        ]);
        DB::table('regulatory_assignments')->where('medicine_id', $medicineId)->update([
            'facts' => $encodedMarker,
        ]);
        DB::table('regulatory_supplier_qualifications')->where('supplier_id', $supplierId)->update([
            'qualification_scope' => $encodedMarker,
            'document_profile' => $encodedMarker,
        ]);
        DB::table('regulatory_facility_profiles')->where('branch_id', $branchId)->update([
            'metadata' => $encodedMarker,
        ]);
        DB::table('regulatory_authority_assignments')->where('branch_id', $branchId)->update([
            'metadata' => $encodedMarker,
        ]);
    }

    private function transparentSignaturePng(): string
    {
        $image = imagecreatetruecolor(180, 60);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $transparent = imagecolorallocatealpha($image, 255, 255, 255, 127);
        imagefill($image, 0, 0, $transparent);
        imagealphablending($image, true);
        $ink = imagecolorallocate($image, 20, 20, 20);
        imagesetthickness($image, 3);
        imageline($image, 10, 42, 48, 16, $ink);
        imageline($image, 48, 16, 78, 44, $ink);
        imageline($image, 78, 44, 120, 18, $ink);
        imageline($image, 120, 18, 170, 39, $ink);
        ob_start();
        imagepng($image);
        $contents = ob_get_clean();
        imagedestroy($image);

        return is_string($contents) ? $contents : '';
    }

    private function humanContext(int $userId, string $key): RegulatoryOperationContext
    {
        return new RegulatoryOperationContext(
            mode: 'generate',
            intent: PurchaseOrderSnapshotProvider::INTENT,
            requestId: 'REQ-'.$key,
            correlationId: 'CORR-'.$key,
            idempotencyKey: 'IDEMP-'.$key,
            requestedAt: CarbonImmutable::parse('2026-07-25 09:00:00'),
            effectiveAt: CarbonImmutable::parse('2026-07-25 09:00:00'),
            actor: ['type' => 'human', 'identifier' => 'USER:'.$userId, 'user_id' => $userId],
            permissions: ['regulatory.rules.manage'],
            scope: ['all_branches' => true]
        );
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function platformContext(
        int $userId,
        string $key,
        string $mode = 'generate',
        array $options = [],
        ?string $intent = null
    ): RegulatoryOperationContext {
        return new RegulatoryOperationContext(
            mode: $mode,
            intent: $intent ?? 'regulatory-validation-'.$key,
            requestId: 'REQ-'.strtoupper($key),
            correlationId: 'CORR-REGULATORY-VALIDATION',
            idempotencyKey: 'IDEMP-'.$key.'-'.$userId,
            requestedAt: CarbonImmutable::parse('2026-07-25 10:00:00'),
            effectiveAt: CarbonImmutable::parse('2026-07-25 10:00:00'),
            actor: [
                'type' => 'human',
                'identifier' => 'USER:'.$userId,
                'user_id' => $userId,
            ],
            permissions: ['*'],
            scope: ['all_branches' => true],
            options: $options
        );
    }
}
