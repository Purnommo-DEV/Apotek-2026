<?php

namespace Tests\Feature;

use App\Enums\BranchStatus;
use App\Enums\DocumentPlatformStatus;
use App\Models\Branch;
use App\Models\DocumentPlatformArtifact;
use App\Models\DocumentPlatformActivity;
use App\Models\DocumentPlatformBatch;
use App\Models\DocumentPlatformDocument;
use App\Models\DocumentPlatformTemplate;
use App\Models\DocumentRegistry;
use App\Models\DocumentRegistryActivity;
use App\Models\DocumentRegistryArtifact;
use App\Models\DocumentRegistryEvidence;
use App\Models\DocumentType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\DocumentPlatform\Application\DocumentPlatformBatchService;
use App\Services\DocumentPlatform\Application\DocumentPlatformService;
use App\Services\DocumentPlatform\Core\CanonicalDocumentProjectionBuilder;
use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use App\Services\DocumentPlatform\Ports\DocumentTemplateResolverPort;
use Carbon\CarbonImmutable;
use Database\Seeders\DocumentPlatformSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RegulatoryMasterSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use LogicException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\DocumentPlatformFixture;
use Tests\TestCase;

class DocumentPlatformTest extends TestCase
{
    use DocumentPlatformFixture;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RegulatoryMasterSeeder::class);
        $this->seed(DocumentPlatformSeeder::class);
    }

    public function test_template_registry_is_complete_idempotent_and_immutable(): void
    {
        $this->assertSame(40, DocumentPlatformTemplate::query()->count());
        $this->seed(DocumentPlatformSeeder::class);
        $this->assertSame(40, DocumentPlatformTemplate::query()->count());
        $this->assertSame(
            ['pdf', 'xlsx', 'print_html'],
            DocumentPlatformTemplate::query()
                ->where('template_code', 'ERP.REGULAR_DRUG_ORDER.DEFAULT')
                ->firstOrFail()
                ->supported_formats
        );

        $template = DocumentPlatformTemplate::query()->firstOrFail();
        $this->expectException(LogicException::class);
        $template->forceFill(['template_name' => 'Mutasi yang tidak diizinkan'])->save();
    }

    public function test_template_resolver_fails_closed_on_equal_priority_conflict(): void
    {
        $documentType = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $snapshot = $this->canonicalDocumentSnapshot(
            documentTypeId: (int) $documentType->id
        );
        $document = $snapshot->documents[0];
        $template = DocumentPlatformTemplate::query()
            ->where('document_type_id', $documentType->id)
            ->where('template_version', '1.1')
            ->firstOrFail();
        $copy = $template->replicate([
            'template_code',
            'template_version',
            'template_hash',
            'created_at',
            'updated_at',
        ]);
        $copy->forceFill([
            'template_code' => 'ERP.REGULAR_DRUG_ORDER.CONFLICT',
            'template_version' => '1.0',
            'template_hash' => hash('sha256', 'equal-priority-conflict'),
        ])->save();

        try {
            app(DocumentTemplateResolverPort::class)->resolve($snapshot, $document, 'pdf');
            $this->fail('Equal priority templates must block deterministic resolution.');
        } catch (DocumentPlatformException $exception) {
            $this->assertSame('DOC.TEMPLATE.RESOLUTION_CONFLICT', $exception->reasonCode);
        }
    }

    public function test_template_resolver_fails_closed_when_no_template_matches(): void
    {
        $snapshot = $this->canonicalDocumentSnapshot(
            documentTypeCode: 'UNREGISTERED_ORDER',
            documentTypeId: 999999,
            documentUid: 'RDOC-UNREGISTERED-001'
        );

        try {
            app(DocumentTemplateResolverPort::class)->resolve(
                $snapshot,
                $snapshot->documents[0],
                'pdf'
            );
            $this->fail('Missing template must block document generation.');
        } catch (DocumentPlatformException $exception) {
            $this->assertSame('DOC.TEMPLATE.NOT_FOUND', $exception->reasonCode);
        }
    }

    public function test_official_atlas_farma_template_is_effective_dated_and_resolved_automatically(): void
    {
        $documentType = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $historical = $this->canonicalDocumentSnapshot(
            documentTypeId: (int) $documentType->id
        );
        $current = $this->canonicalDocumentSnapshot(
            documentTypeId: (int) $documentType->id,
            documentUid: 'RDOC-OFFICIAL-EFFECTIVE',
            capturedAt: CarbonImmutable::parse('2026-08-01 09:15:00')
        );
        $resolver = app(DocumentTemplateResolverPort::class);

        $historicalProfile = $resolver->resolve($historical, $historical->documents[0], 'pdf');
        $currentProfile = $resolver->resolve($current, $current->documents[0], 'pdf');

        $this->assertSame('1.1', $historicalProfile->templateVersion);
        $this->assertSame('2.3.1', $currentProfile->templateVersion);
        $this->assertSame('atlas-farma-official-v1.1', $currentProfile->layoutVersion);
        $this->assertSame('regular', $currentProfile->layoutProfile['variant']);
        $this->assertSame('Folio', $currentProfile->paperSize);
    }

    public function test_document_lifecycle_preserves_preview_parity_and_publishes_registry(): void
    {
        config(['document_platform.authoritative_enabled' => true]);
        $type = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        [$creator, $reviewer, $approver, $issuer] = [
            User::factory()->create(),
            User::factory()->create(),
            User::factory()->create(),
            User::factory()->create(),
        ];
        $snapshot = $this->canonicalDocumentSnapshot(
            documentTypeId: (int) $type->id,
            authorityUserId: (int) $issuer->id
        );
        $platform = app(DocumentPlatformService::class);
        $prepared = $platform->prepare(
            $snapshot,
            'RDOC-TEST-001',
            $this->documentOperationContext($creator->id, 'prepare')
        );
        $replayedPrepare = $platform->prepare(
            $snapshot,
            'RDOC-TEST-001',
            $this->documentOperationContext($creator->id, 'prepare-retry')
        );

        $this->assertSame(DocumentPlatformStatus::Draft, $prepared->status);
        $this->assertNull($prepared->official_document_number);
        $this->assertSame($prepared->id, $replayedPrepare->id);
        $this->assertSame(1, DocumentPlatformDocument::query()->count());

        $preview = $platform->preview(
            $prepared,
            $this->documentOperationContext($creator->id, 'preview', 'preview')
        );
        $this->assertSame(DocumentPlatformStatus::Previewed, $preview['document']->status);
        $this->assertCount(3, $preview['artifacts']);
        $this->assertNull($preview['document']->official_document_number);

        $generated = $platform->generate(
            $preview['document'],
            $this->documentOperationContext($creator->id, 'generate')
        );
        $this->assertSame(DocumentPlatformStatus::Generated, $generated['document']->status);
        $this->assertCount(3, $generated['artifacts']);
        $this->assertCount(
            1,
            array_unique(array_map(
                static fn ($artifact): string => $artifact->content_hash,
                $generated['artifacts']
            ))
        );

        $inReview = $platform->submitForReview(
            $generated['document'],
            $this->documentOperationContext($reviewer->id, 'review'),
            'Konten sesuai canonical snapshot.'
        );
        $approved = $platform->approve(
            $inReview,
            $this->documentOperationContext($approver->id, 'approve', 'issue'),
            'Dokumen layak diterbitkan.'
        );
        $issued = $platform->issue(
            $approved,
            $this->documentOperationContext($issuer->id, 'issue', 'issue')
        );

        $this->assertSame(DocumentPlatformStatus::Issued, $issued['document']->status);
        $this->assertNotNull($issued['document']->official_document_number);
        $this->assertNotNull($issued['document']->document_registry_id);
        $this->assertCount(3, $issued['artifacts']);
        $this->assertCount(
            1,
            array_unique(array_map(
                static fn ($artifact): string => $artifact->content_hash,
                $issued['artifacts']
            ))
        );
        $this->assertSame(6, DocumentPlatformArtifact::query()->where('is_preview', true)->count());
        $this->assertSame(3, DocumentPlatformArtifact::query()->where('is_preview', false)->count());
        $this->assertSame(3, DocumentRegistryArtifact::query()->count());
        $this->assertSame(1, DocumentRegistry::query()->count());
        $this->assertSame(1, DocumentRegistryEvidence::query()->where('evidence_type', 'signature')->count());
        $this->assertDatabaseHas('document_platform_activities', ['action' => 'issued']);
        $this->assertDatabaseHas('document_registry_activities', ['action' => 'issued']);
        $this->assertSame($snapshot->snapshotHash, $issued['signature']['snapshot_hash']);
        $this->assertSame((int) $issuer->id, $issued['signature']['authority']['user_id']);
        $this->assertStringStartsWith('data:image/png;base64,', $issued['signature']['qr_code_data_uri']);
        $replayedIssue = $platform->issue(
            $issued['document'],
            $this->documentOperationContext($issuer->id, 'issue-retry', 'issue')
        );
        $this->assertSame(
            $issued['document']->official_document_number,
            $replayedIssue['document']->official_document_number
        );
        $this->assertSame(1, DocumentRegistry::query()->count());
        $this->assertSame(3, DocumentRegistryArtifact::query()->count());

        foreach ($issued['artifacts'] as $artifact) {
            Storage::disk('local')->assertExists($artifact->storage_path);
        }
        $xlsx = $issued['artifacts']['xlsx'];
        $temporaryXlsx = tempnam(sys_get_temp_dir(), 'document-platform-test-').'.xlsx';
        File::put($temporaryXlsx, Storage::disk('local')->get($xlsx->storage_path));
        try {
            $workbook = IOFactory::load($temporaryXlsx);
            $this->assertCount(1, $workbook->getActiveSheet()->getDrawingCollection());
            $this->assertSame(20.0, $workbook->getActiveSheet()->getCell('G9')->getValue());
            $this->assertSame('n', $workbook->getActiveSheet()->getCell('G9')->getDataType());
            $workbook->disconnectWorksheets();
        } finally {
            File::delete($temporaryXlsx);
        }

        $archived = $platform->archive(
            $issued['document'],
            $this->documentOperationContext($issuer->id, 'archive', 'issue'),
            'Retensi operasional selesai.'
        );
        $download = $platform->download(
            $archived,
            'pdf',
            $this->documentOperationContext($issuer->id, 'download')
        );
        $platform->recordPrintRequest(
            $archived,
            $this->documentOperationContext($issuer->id, 'print')
        );
        $platform->recordPrintRequest(
            $archived,
            $this->documentOperationContext($issuer->id, 'reprint'),
            1,
            true
        );

        $this->assertSame(DocumentPlatformStatus::Archived, $archived->status);
        $this->assertStringStartsWith('%PDF-', $download['contents']);
        $this->assertDatabaseHas('document_registry_activities', ['action' => 'print_requested']);
        $this->assertDatabaseHas('document_registry_activities', ['action' => 'reprint_requested']);
        $this->assertDatabaseMissing('document_registry_activities', ['action' => 'printed']);
        $this->assertDatabaseMissing('document_registry_activities', ['action' => 'reprinted']);
        $this->assertSame(0, $archived->registry()->firstOrFail()->print_count);
    }

    public function test_self_approval_is_rejected(): void
    {
        $type = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $snapshot = $this->canonicalDocumentSnapshot(documentTypeId: (int) $type->id);
        $creator = User::factory()->create();
        $reviewer = User::factory()->create();
        $platform = app(DocumentPlatformService::class);
        $document = $platform->prepare(
            $snapshot,
            'RDOC-TEST-001',
            $this->documentOperationContext($creator->id, 'prepare')
        );
        $generated = $platform->generate(
            $document,
            $this->documentOperationContext($creator->id, 'generate')
        );
        $inReview = $platform->submitForReview(
            $generated['document'],
            $this->documentOperationContext($reviewer->id, 'review')
        );

        try {
            $platform->approve(
                $inReview,
                $this->documentOperationContext($creator->id, 'approve', 'issue')
            );
            $this->fail('Document creator must not self-approve.');
        } catch (DocumentPlatformException $exception) {
            $this->assertSame('DOC.SECURITY.SELF_APPROVAL_DENIED', $exception->reasonCode);
        }
    }

    public function test_non_authority_actor_cannot_issue_an_apj_document(): void
    {
        config(['document_platform.authoritative_enabled' => true]);
        $type = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        [$creator, $reviewer, $approver, $authority, $outsider] = [
            User::factory()->create(),
            User::factory()->create(),
            User::factory()->create(),
            User::factory()->create(),
            User::factory()->create(),
        ];
        $snapshot = $this->canonicalDocumentSnapshot(
            documentTypeId: (int) $type->id,
            authorityUserId: (int) $authority->id
        );
        $platform = app(DocumentPlatformService::class);
        $document = $platform->prepare(
            $snapshot,
            'RDOC-TEST-001',
            $this->documentOperationContext($creator->id, 'authority-prepare')
        );
        $generated = $platform->generate(
            $document,
            $this->documentOperationContext($creator->id, 'authority-generate'),
            ['print_html']
        );
        $reviewed = $platform->submitForReview(
            $generated['document'],
            $this->documentOperationContext($reviewer->id, 'authority-review')
        );
        $approved = $platform->approve(
            $reviewed,
            $this->documentOperationContext($approver->id, 'authority-approve', 'issue')
        );

        try {
            $platform->issue(
                $approved,
                $this->documentOperationContext($outsider->id, 'authority-issue-denied', 'issue'),
                ['print_html']
            );
            $this->fail('An actor outside the APJ authority must not issue the document.');
        } catch (DocumentPlatformException $exception) {
            $this->assertSame('DOC.SECURITY.SIGNER_AUTHORITY_MISMATCH', $exception->reasonCode);
        }

        $this->assertSame(DocumentPlatformStatus::Approved, $approved->refresh()->status);
        $this->assertNull($approved->official_document_number);
        $this->assertSame(0, DocumentRegistry::query()->count());
        $this->assertSame(0, DocumentPlatformArtifact::query()->where('is_preview', false)->count());
    }

    public function test_generate_without_preview_remains_pre_issue_and_can_be_downloaded(): void
    {
        $type = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $snapshot = $this->canonicalDocumentSnapshot(documentTypeId: (int) $type->id);
        $actor = User::factory()->create();
        $platform = app(DocumentPlatformService::class);
        $document = $platform->prepare(
            $snapshot,
            'RDOC-TEST-001',
            $this->documentOperationContext($actor->id, 'prepare')
        );
        $generated = $platform->generate(
            $document,
            $this->documentOperationContext($actor->id, 'generate'),
            ['pdf']
        );
        $download = $platform->download(
            $generated['document'],
            'pdf',
            $this->documentOperationContext($actor->id, 'download', 'preview')
        );

        $this->assertSame(DocumentPlatformStatus::Generated, $generated['document']->status);
        $this->assertTrue($generated['artifacts']['pdf']->is_preview);
        $this->assertNull($generated['document']->official_document_number);
        $this->assertStringStartsWith('%PDF-', $download['contents']);
    }

    public function test_template_resolver_accepts_part_three_locale_separator(): void
    {
        $documentType = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $snapshot = $this->canonicalDocumentSnapshot(
            documentTypeId: (int) $documentType->id,
            locale: 'id_ID'
        );

        $profile = app(DocumentTemplateResolverPort::class)->resolve(
            $snapshot,
            $snapshot->documents[0],
            'pdf'
        );

        $this->assertSame('ERP.REGULAR_DRUG_ORDER.DEFAULT', $profile->templateCode);
        $this->assertSame('1.1', $profile->templateVersion);
    }

    public function test_english_locale_resolves_versioned_template_and_localized_projection(): void
    {
        $documentType = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $snapshot = $this->canonicalDocumentSnapshot(
            documentTypeId: (int) $documentType->id,
            locale: 'en_US'
        );
        $profile = app(DocumentTemplateResolverPort::class)->resolve(
            $snapshot,
            $snapshot->documents[0],
            'print_html'
        );
        $projection = app(CanonicalDocumentProjectionBuilder::class)
            ->build($snapshot, 'RDOC-TEST-001');

        $this->assertSame('ERP.REGULAR_DRUG_ORDER.EN', $profile->templateCode);
        $this->assertSame('1.1', $profile->templateVersion);
        $this->assertSame('Regular Medicine Order Letter', $projection->title);
        $this->assertContains('Quantity', $projection->headers);
        $this->assertSame('thirty two point five', $projection->summary[2]['value']);
    }

    public function test_branch_and_distributor_specific_template_wins_without_manual_selection(): void
    {
        $documentType = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $baseline = DocumentPlatformTemplate::query()
            ->where('template_code', 'ERP.REGULAR_DRUG_ORDER.DEFAULT')
            ->where('template_version', '1.1')
            ->firstOrFail();
        $specific = $baseline->replicate([
            'template_code',
            'template_version',
            'template_hash',
            'created_at',
            'updated_at',
        ]);
        $specific->forceFill([
            'template_code' => 'ERP.REGULAR_DRUG_ORDER.BRANCH_DISTRIBUTOR',
            'template_version' => '1.0',
            'template_name' => 'Template Cabang dan Distributor',
            'branch_scope' => ['branch_ids' => [77]],
            'distributor_scope' => ['supplier_codes' => ['SUP-001']],
            'template_hash' => hash('sha256', 'branch-distributor-template'),
        ])->save();

        $resolver = app(DocumentTemplateResolverPort::class);
        $matchingSnapshot = $this->canonicalDocumentSnapshot(
            documentTypeId: (int) $documentType->id,
            branchId: 77
        );
        $fallbackSnapshot = $this->canonicalDocumentSnapshot(
            documentTypeId: (int) $documentType->id,
            branchId: 78
        );

        $this->assertSame(
            'ERP.REGULAR_DRUG_ORDER.BRANCH_DISTRIBUTOR',
            $resolver->resolve(
                $matchingSnapshot,
                $matchingSnapshot->documents[0],
                'pdf'
            )->templateCode
        );
        $this->assertSame(
            'ERP.REGULAR_DRUG_ORDER.DEFAULT',
            $resolver->resolve(
                $fallbackSnapshot,
                $fallbackSnapshot->documents[0],
                'pdf'
            )->templateCode
        );
    }

    public function test_bulk_generation_creates_auditable_zip(): void
    {
        $type = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $actor = User::factory()->create();
        $platform = app(DocumentPlatformService::class);
        $documents = [];
        foreach (['RDOC-BULK-001', 'RDOC-BULK-002'] as $uid) {
            $snapshot = $this->canonicalDocumentSnapshot(
                documentTypeId: (int) $type->id,
                documentUid: $uid
            );
            $documents[] = $platform->prepare(
                $snapshot,
                $uid,
                $this->documentOperationContext($actor->id, 'prepare-'.$uid)
            );
        }

        $result = app(DocumentPlatformBatchService::class)->generate(
            $documents,
            $this->documentOperationContext($actor->id, 'bulk'),
            ['pdf', 'xlsx', 'print_html'],
            true
        );

        $this->assertSame('completed', $result->status);
        $this->assertSame(2, $result->success);
        $this->assertSame(0, $result->failure);
        $this->assertNotNull($result->zipPath);
        $this->assertNotNull($result->zipChecksum);
        Storage::disk('local')->assertExists($result->zipPath);
        $this->assertSame(
            $result->zipChecksum,
            $this->storageChecksum($result->zipPath)
        );
        $this->assertSame(2, DocumentPlatformBatch::query()->firstOrFail()->items()->count());
        $this->assertSame(6, DocumentPlatformArtifact::query()->where('is_preview', true)->count());
    }

    public function test_bulk_generation_streams_one_hundred_documents_into_one_zip(): void
    {
        $type = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $actor = User::factory()->create();
        $platform = app(DocumentPlatformService::class);
        $documents = [];
        foreach (range(1, 100) as $sequence) {
            $uid = 'RDOC-SCALE-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
            $snapshot = $this->canonicalDocumentSnapshot(
                documentTypeId: (int) $type->id,
                documentUid: $uid
            );
            $documents[] = $platform->prepare(
                $snapshot,
                $uid,
                $this->documentOperationContext($actor->id, 'prepare-'.$uid)
            );
        }

        $result = app(DocumentPlatformBatchService::class)->generate(
            $documents,
            $this->documentOperationContext($actor->id, 'bulk-scale'),
            ['pdf', 'xlsx', 'print_html'],
            true
        );

        $this->assertSame('completed', $result->status);
        $this->assertSame(100, $result->total);
        $this->assertSame(100, $result->success);
        $this->assertSame(0, $result->failure);
        $this->assertNotNull($result->zipPath);
        Storage::disk('local')->assertExists($result->zipPath);
        $this->assertSame(
            $result->zipChecksum,
            $this->storageChecksum($result->zipPath)
        );
        $this->assertSame(100, DocumentPlatformBatch::query()->latest('id')->firstOrFail()->items()->count());
        $this->assertSame(300, DocumentPlatformArtifact::query()->where('is_preview', true)->count());
    }

    public function test_batch_coordinator_remains_stable_for_one_thousand_documents(): void
    {
        $type = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $actor = User::factory()->create();
        $platform = app(DocumentPlatformService::class);
        $documents = [];
        foreach (range(1, 1000) as $sequence) {
            $uid = 'RDOC-SCALE-1000-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
            $snapshot = $this->canonicalDocumentSnapshot(
                documentTypeId: (int) $type->id,
                documentUid: $uid
            );
            $documents[] = $platform->prepare(
                $snapshot,
                $uid,
                $this->documentOperationContext($actor->id, 'prepare-'.$uid)
            );
        }

        $result = app(DocumentPlatformBatchService::class)->generate(
            $documents,
            $this->documentOperationContext($actor->id, 'bulk-scale-1000'),
            ['print_html'],
            true
        );

        $this->assertSame('completed', $result->status);
        $this->assertSame(1000, $result->total);
        $this->assertSame(1000, $result->success);
        $this->assertSame(0, $result->failure);
        $this->assertNotNull($result->zipPath);
        Storage::disk('local')->assertExists($result->zipPath);
        $this->assertSame(
            $result->zipChecksum,
            $this->storageChecksum($result->zipPath)
        );
        $this->assertSame(1000, DocumentPlatformBatch::query()->latest('id')->firstOrFail()->items()->count());
        $this->assertSame(1000, DocumentPlatformArtifact::query()->where('is_preview', true)->count());
    }

    public function test_batch_coordinator_remains_stable_for_five_hundred_documents(): void
    {
        $type = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $actor = User::factory()->create();
        $platform = app(DocumentPlatformService::class);
        $documents = [];
        foreach (range(1, 500) as $sequence) {
            $uid = 'RDOC-SCALE-500-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
            $snapshot = $this->canonicalDocumentSnapshot(
                documentTypeId: (int) $type->id,
                documentUid: $uid
            );
            $documents[] = $platform->prepare(
                $snapshot,
                $uid,
                $this->documentOperationContext($actor->id, 'prepare-'.$uid)
            );
        }

        $result = app(DocumentPlatformBatchService::class)->generate(
            $documents,
            $this->documentOperationContext($actor->id, 'bulk-scale-500'),
            ['print_html'],
            true
        );

        $this->assertSame('completed', $result->status);
        $this->assertSame(500, $result->total);
        $this->assertSame(500, $result->success);
        $this->assertSame(0, $result->failure);
        $this->assertNotNull($result->zipPath);
        Storage::disk('local')->assertExists($result->zipPath);
        $this->assertSame(
            $result->zipChecksum,
            $this->storageChecksum($result->zipPath)
        );
        $this->assertSame(500, DocumentPlatformBatch::query()->latest('id')->firstOrFail()->items()->count());
        $this->assertSame(500, DocumentPlatformArtifact::query()->where('is_preview', true)->count());
    }

    public function test_branch_scope_protects_document_routes_and_bulk_archive(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $branchA = Branch::factory()->create(['name' => 'Cabang Dokumen A']);
        $branchB = Branch::factory()->create(['name' => 'Cabang Dokumen B']);
        $branchUser = User::factory()->create();
        $branchUser->roles()->attach(Role::query()->where('name', 'admin-cabang')->firstOrFail());
        $branchUser->branches()->attach($branchA->id, [
            'is_primary' => true,
            'status' => BranchStatus::Active->value,
        ]);
        $branchUser->load('roles.permissions');

        $type = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $actor = User::factory()->create();
        $platform = app(DocumentPlatformService::class);
        $documents = [];
        foreach ([
            ['uid' => 'RDOC-BRANCH-A', 'branch_id' => $branchA->id],
            ['uid' => 'RDOC-BRANCH-B', 'branch_id' => $branchB->id],
        ] as $fixture) {
            $snapshot = $this->canonicalDocumentSnapshot(
                documentTypeId: (int) $type->id,
                documentUid: $fixture['uid'],
                branchId: (int) $fixture['branch_id']
            );
            $documents[] = $platform->prepare(
                $snapshot,
                $fixture['uid'],
                $this->documentOperationContext($actor->id, 'prepare-'.$fixture['uid'])
            );
        }
        $batchResult = app(DocumentPlatformBatchService::class)->generate(
            $documents,
            $this->documentOperationContext($actor->id, 'branch-bulk'),
            ['print_html'],
            true
        );
        $batch = DocumentPlatformBatch::query()
            ->where('batch_uid', $batchResult->batchUid)
            ->firstOrFail();

        $this->actingAs($branchUser)->withSession(['auth_last_activity' => now()->timestamp]);

        $this->getJson(route('document-platform.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.document_uid', 'RDOC-BRANCH-A');
        $this->getJson(route('document-platform.preview', $documents[1]))
            ->assertNotFound();
        $this->get(route('document-platform.bulk.download', $batch))
            ->assertForbidden();
        $this->postJson(route('document-platform.review', $documents[0]))
            ->assertConflict()
            ->assertJsonPath('reason_code', 'DOC.LIFECYCLE.REVIEW_INVALID');
    }

    public function test_preview_permission_is_independent_from_download_permission(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $branch = Branch::factory()->create(['name' => 'Cabang Preview Contract']);
        $actor = User::factory()->create();
        $type = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $platform = app(DocumentPlatformService::class);
        $document = $platform->prepare(
            $this->canonicalDocumentSnapshot(
                documentTypeId: (int) $type->id,
                documentUid: 'RDOC-PREVIEW-PERMISSION',
                branchId: (int) $branch->id
            ),
            'RDOC-PREVIEW-PERMISSION',
            $this->documentOperationContext($actor->id, 'preview-permission-prepare')
        );
        $platform->preview(
            $document,
            $this->documentOperationContext($actor->id, 'preview-permission-render', 'preview'),
            ['print_html']
        );

        $resolveOnly = $this->userWithDocumentPermissions($branch, ['regulatory.resolve']);
        $this->actingAs($resolveOnly)->withSession(['auth_last_activity' => now()->timestamp]);
        $this->get(route('document-platform.preview', $document).'?format=print_html', [
            'Accept' => 'text/html',
        ])->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertHeader('Content-Disposition', 'inline')
            ->assertSee('Paracetamol 500 mg Tablet', false);
        $this->get(route('document-platform.download', [$document, 'print_html']))
            ->assertForbidden();

        $downloadOnly = $this->userWithDocumentPermissions($branch, ['regulatory.download']);
        $this->actingAs($downloadOnly)->withSession(['auth_last_activity' => now()->timestamp]);
        $this->get(route('document-platform.preview', $document).'?format=print_html', [
            'Accept' => 'text/html',
        ])->assertForbidden();

        $resolveAndDownload = $this->userWithDocumentPermissions($branch, [
            'regulatory.resolve',
            'regulatory.download',
        ]);
        $this->actingAs($resolveAndDownload)->withSession(['auth_last_activity' => now()->timestamp]);
        $this->get(route('document-platform.preview', $document).'?format=print_html', [
            'Accept' => 'text/html',
        ])->assertOk()
            ->assertHeader('Content-Disposition', 'inline');
        $this->get(route('document-platform.download', [$document, 'print_html']))
            ->assertOk()
            ->assertHeader('Content-Disposition');
    }

    public function test_print_endpoint_records_requests_without_claiming_physical_print_success(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $branch = Branch::factory()->create(['name' => 'Cabang Print Request']);
        $actor = User::factory()->create();
        $type = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $platform = app(DocumentPlatformService::class);
        $document = $platform->prepare(
            $this->canonicalDocumentSnapshot(
                documentTypeId: (int) $type->id,
                documentUid: 'RDOC-PRINT-REQUEST',
                branchId: (int) $branch->id
            ),
            'RDOC-PRINT-REQUEST',
            $this->documentOperationContext($actor->id, 'print-request-prepare')
        );
        $platform->preview(
            $document,
            $this->documentOperationContext($actor->id, 'print-request-render', 'preview'),
            ['print_html']
        );
        $printer = $this->userWithDocumentPermissions($branch, [
            'regulatory.resolve',
            'regulatory.print',
            'regulatory.reprint',
        ]);
        $this->actingAs($printer)->withSession(['auth_last_activity' => now()->timestamp]);

        $this->get(route('document-platform.print', $document))->assertOk();
        $this->get(route('document-platform.print', $document).'?reprint=1')->assertOk();

        $activities = DocumentPlatformActivity::query()
            ->where('document_platform_document_id', $document->id)
            ->whereIn('action', [
                'print_requested',
                'reprint_requested',
                'printed',
                'reprinted',
            ])
            ->pluck('action')
            ->all();
        $this->assertSame(['print_requested', 'reprint_requested'], $activities);
        $this->assertDatabaseMissing('document_platform_activities', ['action' => 'printed']);
        $this->assertDatabaseMissing('document_platform_activities', ['action' => 'reprinted']);
    }

    public function test_document_platform_pagination_preserves_filters_and_applies_them_on_next_page(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $branch = Branch::factory()->create(['name' => 'Cabang Pagination']);
        $otherBranch = Branch::factory()->create(['name' => 'Cabang Pagination Lain']);
        $type = DocumentType::query()->where('code', 'REGULAR_DRUG_ORDER')->firstOrFail();
        $actor = User::factory()->create();
        $platform = app(DocumentPlatformService::class);

        foreach ([1, 2, 3] as $index) {
            $uid = 'RDOC-PAGINATION-'.$index;
            $document = $platform->prepare(
                $this->canonicalDocumentSnapshot(
                    documentTypeId: (int) $type->id,
                    documentUid: $uid,
                    branchId: (int) $branch->id
                ),
                $uid,
                $this->documentOperationContext($actor->id, 'pagination-prepare-'.$index)
            );
            $platform->preview(
                $document,
                $this->documentOperationContext($actor->id, 'pagination-preview-'.$index, 'preview'),
                ['print_html']
            );
        }
        $otherUid = 'RDOC-PAGINATION-OTHER';
        $platform->prepare(
            $this->canonicalDocumentSnapshot(
                documentTypeId: (int) $type->id,
                documentUid: $otherUid,
                branchId: (int) $otherBranch->id
            ),
            $otherUid,
            $this->documentOperationContext($actor->id, 'pagination-other')
        );

        $viewer = User::factory()->create();
        $viewer->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $this->actingAs($viewer)->withSession(['auth_last_activity' => now()->timestamp]);
        $query = [
            'status' => 'previewed',
            'document_type_code' => 'REGULAR_DRUG_ORDER',
            'branch_id' => $branch->id,
            'per_page' => 2,
        ];
        $firstPage = $this->getJson(route('document-platform.index', $query))
            ->assertOk()
            ->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.per_page', 2);
        $nextPageUrl = $firstPage->json('data.next_page_url');
        $this->assertIsString($nextPageUrl);
        parse_str((string) parse_url($nextPageUrl, PHP_URL_QUERY), $nextQuery);
        $this->assertSame('previewed', $nextQuery['status'] ?? null);
        $this->assertSame('REGULAR_DRUG_ORDER', $nextQuery['document_type_code'] ?? null);
        $this->assertSame((string) $branch->id, $nextQuery['branch_id'] ?? null);
        $this->assertSame('2', $nextQuery['per_page'] ?? null);
        $this->assertSame('2', $nextQuery['page'] ?? null);

        $secondPage = $this->getJson($nextPageUrl)
            ->assertOk()
            ->assertJsonCount(1, 'data.data');
        $secondPage->assertJsonPath('data.data.0.status', 'previewed')
            ->assertJsonPath('data.data.0.document_type_code', 'REGULAR_DRUG_ORDER')
            ->assertJsonPath('data.data.0.branch_id', $branch->id);
    }

    private function userWithDocumentPermissions(Branch $branch, array $permissions): User
    {
        $role = Role::factory()->create([
            'name' => 'document-contract-'.str()->lower(str()->random(10)),
            'is_system' => false,
        ]);
        $role->permissions()->attach(
            Permission::query()->whereIn('name', $permissions)->pluck('id')->all()
        );
        $user = User::factory()->create();
        $user->roles()->attach($role);
        $user->branches()->attach($branch->id, [
            'is_primary' => true,
            'status' => BranchStatus::Active->value,
        ]);

        return $user;
    }

    private function storageChecksum(string $path): string
    {
        $stream = Storage::disk('local')->readStream($path);
        $this->assertIsResource($stream);
        $hash = hash_init('sha256');

        try {
            hash_update_stream($hash, $stream);

            return hash_final($hash);
        } finally {
            fclose($stream);
        }
    }
}
