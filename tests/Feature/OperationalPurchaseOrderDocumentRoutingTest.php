<?php

namespace Tests\Feature;

use App\Enums\PharmacistStatus;
use App\Enums\ProcurementLetterType;
use App\Enums\ProductType;
use App\Enums\PurchaseStatus;
use App\Models\Branch;
use App\Models\DocumentPlatformDocument;
use App\Models\DocumentSignature;
use App\Models\Medicine;
use App\Models\Pharmacist;
use App\Models\ProcurementLetter;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\System\SystemSettingService;
use Carbon\CarbonImmutable;
use Database\Seeders\DocumentPlatformSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RegulatoryMasterSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OperationalPurchaseOrderDocumentRoutingTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-08-05 10:00:00'));
        Storage::fake('local');
        $this->seed([
            RegulatoryMasterSeeder::class,
            DocumentPlatformSeeder::class,
            PermissionSeeder::class,
            RoleSeeder::class,
        ]);
        DB::table('regulatory_assignments')->delete();
        DB::table('regulatory_rules')->delete();

        $this->operator = User::factory()->create();
        $this->operator->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $this->operator->load('roles.permissions');
    }

    public function test_four_operational_templates_render_without_regulatory_rules_or_assignments(): void
    {
        $cases = [
            [
                'letter_type' => ProcurementLetterType::Regular,
                'product_type' => ProductType::Medicine,
                'document_type' => 'REGULAR_DRUG_ORDER',
                'title' => 'SURAT PESANAN OBAT REGULER',
            ],
            [
                'letter_type' => ProcurementLetterType::Precursor,
                'product_type' => ProductType::Medicine,
                'document_type' => 'PRECURSOR_ORDER',
                'title' => 'SURAT PESANAN OBAT MENGANDUNG PREKURSOR',
            ],
            [
                'letter_type' => ProcurementLetterType::MedicalDevice,
                'product_type' => ProductType::Medicine,
                'document_type' => 'MEDICAL_DEVICE_ORDER',
                'title' => 'SURAT PESANAN ALAT KESEHATAN',
            ],
            [
                'letter_type' => ProcurementLetterType::Bmhp,
                'product_type' => ProductType::MedicalDevice,
                'document_type' => 'BMHP_ORDER',
                'title' => 'SURAT PESANAN BMHP',
            ],
        ];

        $this->assertSame(0, DB::table('regulatory_rules')->count());
        $this->assertSame(0, DB::table('regulatory_assignments')->count());
        DB::enableQueryLog();

        foreach ($cases as $index => $case) {
            $purchaseOrder = $this->purchaseOrder(
                letterType: $case['letter_type'],
                productType: $case['product_type'],
                sequence: $index + 1
            );
            $response = $this->actingAs($this->operator)
                ->withSession(['auth_last_activity' => now()->timestamp])
                ->postJson(route('document-platform.purchase-orders.prepare', $purchaseOrder), [
                    'formats' => ['pdf', 'xlsx', 'print_html'],
                ])
                ->assertOk()
                ->assertJsonPath('data.resolution.status', 'resolved')
                ->assertJsonPath('data.resolution.mode', 'operational')
                ->assertJsonPath('data.resolution.blockers', [])
                ->assertJsonPath('data.documents.0.document.document_type_code', $case['document_type'])
                ->assertJsonCount(3, 'data.documents.0.artifacts');

            $document = DocumentPlatformDocument::query()
                ->where('source_type', PurchaseOrder::class)
                ->where('source_id', $purchaseOrder->id)
                ->where('document_type_code', $case['document_type'])
                ->firstOrFail();
            $this->assertNull($document->regulatory_document_instance_id);
            $this->assertNull($document->regulatory_document_package_id);
            $this->assertNotNull($document->official_document_number);
            $this->assertSame('operational', data_get($document->snapshot_payload, 'source_lineage.document_classification'));
            $this->assertSame('operational', data_get($document->document_payload, 'document_classification'));
            $this->assertSame([], data_get($document->document_payload, 'rule_references'));
            $this->assertSame([], data_get($document->document_payload, 'regulatory_routes'));
            $this->assertSame(
                $case['letter_type']->value,
                data_get($document->document_payload, 'operational_route.procurement_letter_type')
            );

            $artifacts = collect($response->json('data.documents.0.artifacts'))->keyBy('format');
            $print = $this->actingAs($this->operator)
                ->withSession(['auth_last_activity' => now()->timestamp])
                ->get($artifacts->get('print_html')['download_url'])
                ->assertOk()
                ->assertHeader('content-type', 'text/html; charset=UTF-8');
            $this->assertStringContainsString($case['title'], $print->getContent());
            $this->assertStringContainsString($purchaseOrder->supplier->name, $print->getContent());
            $this->assertStringContainsString($purchaseOrder->items->firstOrFail()->medicine->name, $print->getContent());
            $this->assertStringContainsString($document->official_document_number, $print->getContent());
            $this->assertStringNotContainsString('BELUM BERNOMOR', $print->getContent());

            $pdf = $this->actingAs($this->operator)
                ->withSession(['auth_last_activity' => now()->timestamp])
                ->get($artifacts->get('pdf')['download_url'])
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());
            $this->assertGreaterThan(1000, strlen($pdf->getContent()));

            $xlsx = $this->actingAs($this->operator)
                ->withSession(['auth_last_activity' => now()->timestamp])
                ->get($artifacts->get('xlsx')['download_url'])
                ->assertOk()
                ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->assertStringStartsWith('PK', $xlsx->getContent());
            $this->assertGreaterThan(1000, strlen($xlsx->getContent()));
        }

        $queries = strtolower(collect(DB::getQueryLog())->pluck('query')->implode("\n"));
        DB::disableQueryLog();
        foreach ([
            'regulatory_rules',
            'regulatory_assignments',
            'regulatory_product_profiles',
            'regulatory_document_packages',
            'regulatory_document_instances',
        ] as $forbiddenTable) {
            $this->assertStringNotContainsString($forbiddenTable, $queries);
        }
        $this->assertSame(0, DB::table('regulatory_document_packages')->count());
        $this->assertSame(0, DB::table('regulatory_document_instances')->count());
    }

    public function test_operational_document_number_is_stable_across_repeated_previews(): void
    {
        $purchaseOrder = $this->purchaseOrder(
            letterType: ProcurementLetterType::Regular,
            productType: ProductType::Medicine,
            sequence: 50
        );

        foreach (range(1, 2) as $attempt) {
            $this->actingAs($this->operator)
                ->withSession(['auth_last_activity' => now()->timestamp])
                ->postJson(route('document-platform.purchase-orders.prepare', $purchaseOrder), [
                    'formats' => ['print_html'],
                ])
                ->assertOk();
        }

        $document = DocumentPlatformDocument::query()
            ->where('source_type', PurchaseOrder::class)
            ->where('source_id', $purchaseOrder->id)
            ->sole();
        $this->assertNotNull($document->official_document_number);
        $this->assertSame(1, DB::table('document_number_sequences')
            ->where('type', 'regulatory.regular-drug-order')
            ->value('last_number'));
        $this->assertSame(1, $document->activities()
            ->where('action', 'operational_number_allocated')
            ->count());
    }

    public function test_operational_snapshot_rotates_when_presented_master_data_changes(): void
    {
        $purchaseOrder = $this->purchaseOrder(
            letterType: ProcurementLetterType::Regular,
            productType: ProductType::Medicine,
            sequence: 51
        );

        $this->actingAs($this->operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('document-platform.purchase-orders.prepare', $purchaseOrder), [
                'formats' => ['print_html'],
            ])
            ->assertOk();
        $first = DocumentPlatformDocument::query()
            ->where('source_type', PurchaseOrder::class)
            ->where('source_id', $purchaseOrder->id)
            ->sole();

        $purchaseOrder->supplier->forceFill(['address' => 'Alamat supplier versi final'])->save();

        $this->actingAs($this->operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('document-platform.purchase-orders.prepare', $purchaseOrder), [
                'formats' => ['print_html'],
            ])
            ->assertOk();
        $documents = DocumentPlatformDocument::query()
            ->where('source_type', PurchaseOrder::class)
            ->where('source_id', $purchaseOrder->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $documents);
        $this->assertNotSame($documents[0]->document_uid, $documents[1]->document_uid);
        $this->assertNotSame($documents[0]->official_document_number, $documents[1]->official_document_number);
        $this->assertSame('Alamat supplier versi final', data_get($documents[1]->document_payload, 'supplier.address'));
        $this->assertSame($first->official_document_number, $documents[0]->official_document_number);
    }

    public function test_company_document_profile_is_captured_in_the_operational_snapshot(): void
    {
        Storage::fake('public');
        app(SystemSettingService::class)->seedDefaults();
        Storage::disk('public')->put(
            'settings/atlas-logo.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9J4f0AAAAASUVORK5CYII=')
        );
        foreach ([
            'operational_letter_header' => 'APOTEK ATLAS FARMA',
            'operational_apj_degree' => 'S.Farm., Apt.',
            'operational_apj_position' => 'Apoteker Penanggung Jawab',
            'logo' => 'settings/atlas-logo.png',
        ] as $key => $value) {
            SystemSetting::query()->where('key', $key)->firstOrFail()->forceFill(['value' => $value])->save();
        }
        $purchaseOrder = $this->purchaseOrder(
            letterType: ProcurementLetterType::Regular,
            productType: ProductType::Medicine,
            sequence: 61
        );

        $response = $this->actingAs($this->operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('document-platform.purchase-orders.prepare', $purchaseOrder), [
                'formats' => ['print_html'],
            ])
            ->assertOk();
        $first = DocumentPlatformDocument::query()
            ->where('source_type', PurchaseOrder::class)
            ->where('source_id', $purchaseOrder->id)
            ->sole();
        $this->assertSame('APOTEK ATLAS FARMA', data_get($first->document_payload, 'company_profile.letter_header'));
        $this->assertSame('image/png', data_get($first->document_payload, 'company_profile.logo.mime_type'));
        $this->assertNotNull(data_get($first->document_payload, 'company_profile.logo.content_hash'));

        $print = $this->actingAs($this->operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get($response->json('data.documents.0.artifacts.0.download_url'))
            ->assertOk();
        $this->assertStringContainsString('APOTEK ATLAS FARMA', $print->getContent());
        $this->assertStringContainsString('data:image/png;base64,', $print->getContent());

        SystemSetting::query()
            ->where('key', 'operational_letter_header')
            ->firstOrFail()
            ->forceFill(['value' => 'APOTEK ATLAS FARMA BARU'])
            ->save();
        $this->actingAs($this->operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('document-platform.purchase-orders.prepare', $purchaseOrder), [
                'formats' => ['print_html'],
            ])
            ->assertOk();

        $documents = DocumentPlatformDocument::query()
            ->where('source_type', PurchaseOrder::class)
            ->where('source_id', $purchaseOrder->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $documents);
        $this->assertSame('APOTEK ATLAS FARMA', data_get($documents[0]->document_payload, 'company_profile.letter_header'));
        $this->assertSame('APOTEK ATLAS FARMA BARU', data_get($documents[1]->document_payload, 'company_profile.letter_header'));
    }

    public function test_old_snapshot_keeps_company_apj_and_signature_after_master_data_changes(): void
    {
        Storage::fake('public');
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'company_address')->firstOrFail()->forceFill([
            'value' => 'Jl. Snapshot Lama No. 1',
        ])->save();

        $purchaseOrder = $this->purchaseOrder(
            letterType: ProcurementLetterType::Regular,
            productType: ProductType::Medicine,
            sequence: 62
        );
        $authorityUser = User::factory()->create(['name' => 'APJ Snapshot Lama']);
        $authorityUser->branches()->attach($purchaseOrder->branch_id, [
            'is_primary' => true,
            'status' => 'active',
        ]);
        $pharmacist = Pharmacist::factory()->create([
            'user_id' => $authorityUser->id,
            'name' => 'apt. APJ Snapshot Lama, S.Farm.',
            'sip_number' => 'SIPA-SNAPSHOT-LAMA',
            'status' => PharmacistStatus::Active,
        ]);
        $oldSignatureContents = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAYAAAD0In+KAAAAC0lEQVR4nGNggAIAAAkAAftSuKkAAAAASUVORK5CYII=',
            true
        );
        $newSignatureContents = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAYAAAD0In+KAAAAEUlEQVR4nGNkYGD4z8DAwAAABQ0BAeuprCUAAAAASUVORK5CYII=',
            true
        );
        $this->assertIsString($oldSignatureContents);
        $this->assertIsString($newSignatureContents);
        Storage::disk('public')->put('document-signatures/snapshot-old.png', $oldSignatureContents);
        $oldSignature = DocumentSignature::query()->create([
            'user_id' => $authorityUser->id,
            'name' => $pharmacist->name,
            'role_label' => 'Apoteker Penanggung Jawab',
            'signature_path' => 'document-signatures/snapshot-old.png',
            'is_active' => true,
            'valid_from' => '2026-01-01',
        ]);

        $this->actingAs($this->operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('document-platform.purchase-orders.prepare', $purchaseOrder), [
                'formats' => ['print_html'],
            ])
            ->assertOk();

        SystemSetting::query()->where('key', 'company_address')->firstOrFail()->forceFill([
            'value' => 'Jl. Snapshot Baru No. 2',
        ])->save();
        $pharmacist->forceFill([
            'name' => 'apt. APJ Snapshot Baru, S.Farm.',
            'sip_number' => 'SIPA-SNAPSHOT-BARU',
        ])->save();
        $oldSignature->forceFill(['is_active' => false])->save();
        Storage::disk('public')->put('document-signatures/snapshot-new.png', $newSignatureContents);
        DocumentSignature::query()->create([
            'user_id' => $authorityUser->id,
            'name' => $pharmacist->name,
            'role_label' => 'Apoteker Penanggung Jawab',
            'signature_path' => 'document-signatures/snapshot-new.png',
            'is_active' => true,
            'valid_from' => '2026-08-05',
        ]);

        $this->actingAs($this->operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('document-platform.purchase-orders.prepare', $purchaseOrder), [
                'formats' => ['print_html'],
            ])
            ->assertOk();

        $documents = DocumentPlatformDocument::query()
            ->where('source_type', PurchaseOrder::class)
            ->where('source_id', $purchaseOrder->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $documents);
        $this->assertSame('Jl. Snapshot Lama No. 1', data_get($documents[0]->document_payload, 'company_profile.address'));
        $this->assertSame('Jl. Snapshot Baru No. 2', data_get($documents[1]->document_payload, 'company_profile.address'));
        $this->assertSame('apt. APJ Snapshot Lama, S.Farm.', data_get($documents[0]->document_payload, 'authority.name'));
        $this->assertSame('apt. APJ Snapshot Baru, S.Farm.', data_get($documents[1]->document_payload, 'authority.name'));
        $this->assertSame('SIPA-SNAPSHOT-LAMA', data_get($documents[0]->document_payload, 'authority.license_number'));
        $this->assertSame('SIPA-SNAPSHOT-BARU', data_get($documents[1]->document_payload, 'authority.license_number'));
        $this->assertSame(hash('sha256', $oldSignatureContents), data_get($documents[0]->document_payload, 'authority.digital_signature.content_hash'));
        $this->assertSame(hash('sha256', $newSignatureContents), data_get($documents[1]->document_payload, 'authority.digital_signature.content_hash'));
    }

    public function test_purchase_order_letter_type_wins_over_letter_category_and_mixed_product_categories(): void
    {
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $letter = ProcurementLetter::factory()->create([
            'code' => 'PO-ALKES-BMHP',
            'letter_category' => 'alkes-bmhp',
            'document_number_type' => 'purchase-letter-alkes-bmhp',
        ]);
        $purchaseOrder = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'procurement_letter_id' => $letter->id,
            'procurement_letter_type' => ProcurementLetterType::Bmhp,
            'status' => PurchaseStatus::Draft,
            'purchase_number' => 'PO-OP-ALKES-BMHP',
        ]);
        foreach ([ProductType::MedicalDevice, ProductType::Bmhp] as $index => $productType) {
            $medicine = Medicine::factory()->create([
                'code' => 'OP-MIX-'.($index + 1),
                'product_type' => $productType->value,
            ]);
            PurchaseOrderItem::factory()->create([
                'purchase_order_id' => $purchaseOrder->id,
                'medicine_id' => $medicine->id,
                'unit_id' => $medicine->medicine_unit_id,
                'quantity' => 5 + $index,
                'conversion_factor' => 1,
            ]);
        }

        $this->actingAs($this->operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('document-platform.purchase-orders.prepare', $purchaseOrder), [
                'formats' => ['print_html'],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.documents')
            ->assertJsonPath('data.documents.0.document.document_type_code', 'BMHP_ORDER');

        $document = DocumentPlatformDocument::query()
            ->where('source_type', PurchaseOrder::class)
            ->where('source_id', $purchaseOrder->id)
            ->sole();
        $this->assertSame('BMHP_ORDER', $document->document_type_code);
        $this->assertCount(2, data_get($document->document_payload, 'items', []));
        $this->assertSame(0, DB::table('regulatory_document_packages')->count());
        $this->assertSame(0, DB::table('regulatory_document_instances')->count());
    }

    public function test_print_fails_with_clear_message_when_purchase_order_letter_type_is_missing(): void
    {
        $purchaseOrder = $this->purchaseOrder(
            letterType: ProcurementLetterType::Regular,
            productType: ProductType::Medicine,
            sequence: 99
        );
        $purchaseOrder->forceFill(['procurement_letter_type' => null])->save();

        $this->actingAs($this->operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('document-platform.purchase-orders.prepare', $purchaseOrder), [
                'formats' => ['print_html'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('procurement_letter_type')
            ->assertJsonPath('errors.procurement_letter_type.0', 'Silakan pilih Jenis Surat Pesanan terlebih dahulu.');

        $this->assertDatabaseCount('document_platform_documents', 0);
    }

    private function purchaseOrder(
        ProcurementLetterType $letterType,
        ProductType $productType,
        int $sequence
    ): PurchaseOrder {
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $letter = ProcurementLetter::factory()->create([
            'code' => 'PO-OP-'.strtoupper($letterType->value),
            'letter_category' => 'regular',
            'document_number_type' => 'purchase-letter-operational-'.$letterType->value,
        ]);
        $medicine = Medicine::factory()->create([
            'code' => 'OP-PRODUCT-'.$sequence,
            'name' => 'Produk Operasional '.$sequence,
            'product_type' => $productType->value,
        ]);
        $purchaseOrder = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'procurement_letter_id' => $letter->id,
            'procurement_letter_type' => $letterType,
            'status' => PurchaseStatus::Draft,
            'purchase_number' => 'PO-OP-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT),
        ]);
        PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchaseOrder->id,
            'medicine_id' => $medicine->id,
            'unit_id' => $medicine->medicine_unit_id,
            'quantity' => 10 + $sequence,
            'conversion_factor' => 1,
        ]);

        return $purchaseOrder->load(['supplier', 'items.medicine']);
    }
}
