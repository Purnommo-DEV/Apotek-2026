<?php

namespace Tests\Feature;

use App\Enums\PurchaseRequestStatus;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\DocumentRegistry;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Master\ImportExportService;
use Database\Seeders\BusinessAdjustmentSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PurchaseRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_purchase_request(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchase-requests.index'))
            ->assertForbidden();
    }

    public function test_purchase_request_ux_patch_exposes_readonly_kpis_recommendations_and_indonesian_statuses(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $this->createRequest($actor, $references);
        $purchaseRequest = PurchaseRequest::query()->firstOrFail();
        $purchaseRequest->forceFill(['status' => PurchaseRequestStatus::Approved])->save();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchase-requests.index'))
            ->assertOk()
            ->assertSee('Total Permintaan Pembelian Hari Ini')
            ->assertSee('Siap Dibuatkan Purchase Order')
            ->assertSee('Rekomendasi Sistem')
            ->assertSee('Menunggu Persetujuan')
            ->assertViewHas('purchaseRequestKpis', fn (array $kpis): bool => $kpis === [
                'today' => 1,
                'waiting_approval' => 0,
                'approved' => 1,
                'rejected' => 0,
                'ready_for_purchase_order' => 1,
            ]);

        $this->assertSame('Draf', PurchaseRequestStatus::Draft->label());
        $this->assertSame('Diajukan', PurchaseRequestStatus::Submitted->label());
        $this->assertSame('Menunggu Persetujuan', PurchaseRequestStatus::WaitingApproval->label());
        $this->assertSame('Disetujui', PurchaseRequestStatus::Approved->label());
        $this->assertSame('Ditolak', PurchaseRequestStatus::Rejected->label());
        $this->assertSame('Dibatalkan', PurchaseRequestStatus::Cancelled->label());
        $this->assertSame('Sudah Dibuatkan Purchase Order', PurchaseRequestStatus::ConvertedToPurchaseOrder->label());
        $this->assertSame('Selesai', PurchaseRequestStatus::Completed->label());

        $export = app(ImportExportService::class)->exportRows('purchase-requests');
        $this->assertSame('Disetujui', $export['rows'][0][8]);

        $javascript = file_get_contents(public_path('js/modules/purchase-request.js'));
        $this->assertStringContainsString('function recommendationRows(data)', $javascript);
        $this->assertStringContainsString('function renderModernTimeline(data)', $javascript);
    }

    public function test_purchase_request_draft_is_additive_and_does_not_create_purchase_transaction(): void
    {
        $this->travelTo('2026-07-19 12:00:00');

        Storage::fake('local');
        $actor = $this->superAdmin();
        $references = $this->references();
        $stockCount = MedicineStock::query()->count();

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->post(route('purchase-requests.store'), $this->payload($references, [
                'attachments' => [UploadedFile::fake()->create('forecast.xlsx', 128, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')],
            ]), ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.request_number', 'PR/2026/07/000001')
            ->assertJsonPath('data.status', PurchaseRequestStatus::Draft->value)
            ->assertJsonPath('data.product_count', 1)
            ->assertJsonPath('data.total_quantity', 5)
            ->assertJsonPath('data.estimated_value', 60000);

        $purchaseRequest = PurchaseRequest::query()->firstOrFail();
        $attachment = $purchaseRequest->attachments()->firstOrFail();
        Storage::disk('local')->assertExists($attachment->path);

        $this->assertSame(0, PurchaseOrder::query()->count());
        $this->assertSame($stockCount, MedicineStock::query()->count());
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('supplier_debts', 0);
        $this->assertDatabaseCount('financial_records', 0);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'purchase_request.created',
            'module' => 'purchase-requests',
            'auditable_id' => $purchaseRequest->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchase-requests.show', $purchaseRequest))
            ->assertOk()
            ->assertJsonFragment(['event' => 'purchase_request.created']);
    }

    public function test_purchase_request_can_be_updated_and_filtered(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $this->createRequest($actor, $references);
        $purchaseRequest = PurchaseRequest::query()->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('purchase-requests.update', $purchaseRequest), $this->payload($references, [
                'priority' => 'urgent',
                'items' => [[
                    'medicine_id' => $references['medicine']->id,
                    'unit_id' => $references['unit']->id,
                    'requested_quantity' => 8,
                    'notes' => 'Kebutuhan cepat.',
                ]],
            ]))
            ->assertOk()
            ->assertJsonPath('data.priority', 'urgent')
            ->assertJsonPath('data.total_quantity', 8)
            ->assertJsonPath('data.estimated_value', 96000);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchase-requests.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'priority' => 'urgent',
                'warehouse_id' => $references['warehouse']->id,
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.priority_label', 'Mendesak');
    }

    public function test_submit_uses_existing_approval_engine_and_approval_center(): void
    {
        $requester = $this->superAdmin();
        $approver = $this->superAdmin(false);
        $references = $this->references();
        $this->createRequest($requester, $references);
        $purchaseRequest = PurchaseRequest::query()->firstOrFail();

        $this->actingAs($requester)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchase-requests.submit', $purchaseRequest), ['notes' => 'Mohon approval.'])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseRequestStatus::WaitingApproval->value);

        $approval = ApprovalRequest::query()->firstOrFail();
        $this->assertSame('procurement', $approval->module);
        $this->assertSame('purchase-request', $approval->action);
        $this->assertSame(PurchaseRequest::class, $approval->approvable_type);

        $this->actingAs($approver)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('approvals.approve', $approval), ['approval_notes' => 'Kebutuhan disetujui.'])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseRequestStatus::Approved->value);

        $purchaseRequest->refresh();
        $this->assertSame(PurchaseRequestStatus::Approved, $purchaseRequest->status);
        $this->assertSame($approver->id, $purchaseRequest->approved_by);
        $this->assertTrue($purchaseRequest->canConvert());
        $this->assertNull($purchaseRequest->converted_purchase_order_id);
        $this->assertDatabaseHas('purchase_request_status_histories', ['purchase_request_id' => $purchaseRequest->id, 'to_status' => 'submitted']);
        $this->assertDatabaseHas('purchase_request_status_histories', ['purchase_request_id' => $purchaseRequest->id, 'to_status' => 'waiting_approval']);
        $this->assertDatabaseHas('purchase_request_status_histories', ['purchase_request_id' => $purchaseRequest->id, 'to_status' => 'approved']);
    }

    public function test_purchase_request_is_auto_approved_when_approval_setting_is_disabled(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        SystemSetting::query()->where('key', 'purchase_request_requires_approval')->update(['value' => '0']);
        $this->createRequest($actor, $references);
        $purchaseRequest = PurchaseRequest::query()->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchase-requests.submit', $purchaseRequest))
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseRequestStatus::Approved->value);

        $this->assertDatabaseCount('approval_requests', 0);
        $this->assertSame(0, PurchaseOrder::query()->count());
    }

    public function test_approver_can_reject_and_requester_can_cancel_a_draft(): void
    {
        $requester = $this->superAdmin();
        $approver = $this->superAdmin(false);
        $references = $this->references();
        $this->createRequest($requester, $references);
        $purchaseRequest = PurchaseRequest::query()->firstOrFail();

        $this->actingAs($requester)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchase-requests.submit', $purchaseRequest))
            ->assertOk();
        $approval = ApprovalRequest::query()->firstOrFail();

        $this->actingAs($approver)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('approvals.reject', $approval), ['approval_notes' => 'Stok masih cukup.'])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseRequestStatus::Rejected->value);

        $secondReferences = $this->references();
        $this->createRequest($requester, $secondReferences, ['request_number' => 'PR-CANCEL-001']);
        $second = PurchaseRequest::query()->where('request_number', 'PR-CANCEL-001')->firstOrFail();
        $this->actingAs($requester)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchase-requests.cancel', $second), ['reason' => 'Kebutuhan dibatalkan.'])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseRequestStatus::Cancelled->value);
    }

    public function test_product_insight_export_print_and_document_registry_are_available(): void
    {
        Storage::fake('local');
        $actor = $this->superAdmin();
        $references = $this->references();
        MedicineStock::factory()->create([
            'branch_id' => $references['branch']->id,
            'warehouse_id' => $references['warehouse']->id,
            'medicine_id' => $references['medicine']->id,
            'quantity' => 20,
        ]);
        $this->createRequest($actor, $references);
        $purchaseRequest = PurchaseRequest::query()->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchase-requests.products.insight', [$references['medicine'], 'branch_id' => $references['branch']->id, 'warehouse_id' => $references['warehouse']->id]))
            ->assertOk()
            ->assertJsonPath('data.stock.current', 20)
            ->assertJsonPath('data.purchase.last_purchase_price', 12000);

        $excel = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchase-requests.export.detail', [$purchaseRequest, 'excel']))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $excel->getContent());

        $pdf = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchase-requests.export.detail', [$purchaseRequest, 'pdf']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchase-requests.preview', $purchaseRequest))
            ->assertOk()
            ->assertSee($purchaseRequest->request_number);

        $registry = DocumentRegistry::query()->where('source_type', PurchaseRequest::class)->firstOrFail();
        $this->assertSame('purchase-requests.request', $registry->document_type);
        $this->assertSame('purchase-requests', $registry->source_module);
        $this->assertNotNull($registry->storage_path);
        Storage::disk('local')->assertExists($registry->storage_path);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('purchase-requests.update', $purchaseRequest), $this->payload($references, [
                'notes' => 'Kebutuhan diperbarui untuk versi dokumen kedua.',
                'items' => [[
                    'medicine_id' => $references['medicine']->id,
                    'unit_id' => $references['unit']->id,
                    'requested_quantity' => 6,
                    'notes' => 'Stok buffer versi kedua.',
                ]],
            ]))
            ->assertOk();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchase-requests.preview', $purchaseRequest))
            ->assertOk();

        $latestRegistry = DocumentRegistry::query()->where('source_type', PurchaseRequest::class)->latest('version')->firstOrFail();
        $this->assertSame(2, $latestRegistry->version);
        $this->assertSame('archived', $registry->refresh()->status->value);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchase-requests.print', $purchaseRequest))
            ->assertOk();
        $this->assertDatabaseHas('document_print_histories', ['document_registry_id' => $latestRegistry->id, 'status' => 'success']);
        $this->assertTrue(AuditLog::query()->where('event', 'purchase_request.printed')->exists());
        $this->assertTrue(AuditLog::query()->where('event', 'purchase_request.exported')->exists());
    }

    private function superAdmin(bool $seed = true): User
    {
        if ($seed) {
            $this->seed([PermissionSeeder::class, RoleSeeder::class, BusinessAdjustmentSeeder::class]);
        }

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    /** @return array<string, mixed> */
    private function references(): array
    {
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
        $unit = MedicineUnit::factory()->create();
        $medicine = Medicine::factory()->create([
            'medicine_unit_id' => $unit->id,
            'base_unit_id' => $unit->id,
            'purchase_unit_id' => $unit->id,
            'manual_cost_reference' => 12000,
            'manual_cost_reference_notes' => 'Referensi test PR.',
            'minimum_stock' => 10,
            'maximum_stock' => 50,
        ]);

        return compact('branch', 'warehouse', 'unit', 'medicine');
    }

    /** @param array<string, mixed> $overrides */
    private function payload(array $references, array $overrides = []): array
    {
        return array_replace_recursive([
            'request_number' => null,
            'request_date' => now()->toDateString(),
            'branch_id' => $references['branch']->id,
            'warehouse_id' => $references['warehouse']->id,
            'priority' => 'normal',
            'estimated_needed_date' => now()->addWeek()->toDateString(),
            'notes' => 'Kebutuhan restock terencana.',
            'items' => [[
                'medicine_id' => $references['medicine']->id,
                'unit_id' => $references['unit']->id,
                'requested_quantity' => 5,
                'notes' => 'Stok buffer.',
            ]],
        ], $overrides);
    }

    /** @param array<string, mixed> $overrides */
    private function createRequest(User $actor, array $references, array $overrides = []): void
    {
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchase-requests.store'), $this->payload($references, $overrides))
            ->assertCreated();
    }
}
