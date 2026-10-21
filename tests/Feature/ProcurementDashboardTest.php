<?php

namespace Tests\Feature;

use App\Enums\CreditNoteStatus;
use App\Enums\PurchaseRequestStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SupplierInvoiceStatus;
use App\Enums\SupplierPaymentStatus;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\DocumentRegistry;
use App\Models\FinancialRecord;
use App\Models\GoodsReceipt;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequest;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Master\ImportExportService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProcurementDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_dashboard_permission_cannot_access_command_center(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('procurement-dashboard.index'))
            ->assertForbidden();
    }

    public function test_dashboard_exposes_readonly_executive_summary_for_complete_procurement_flow(): void
    {
        $this->travelTo('2026-07-19 12:00:00');

        $actor = $this->superAdmin();
        $fixture = $this->procurementFixture($actor);
        $financialBefore = FinancialRecord::query()->count();
        $movementBefore = StockMovement::query()->count();
        $invoiceUpdatedAt = $fixture['invoice']->updated_at?->toDateTimeString();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('procurement-dashboard.index'))
            ->assertOk()
            ->assertSee('Pusat Kendali Pengadaan Enterprise')
            ->assertSee('Alur Pengadaan')
            ->assertSee('Kinerja Supplier')
            ->assertSee('Rekomendasi Sistem');

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('procurement-dashboard.summary', $this->filters($fixture['branch'])));

        $response->assertOk()
            ->assertJsonPath('data.meta.is_read_only', true)
            ->assertJsonCount(12, 'data.executive')
            ->assertJsonCount(7, 'data.today')
            ->assertJsonCount(5, 'data.month')
            ->assertJsonCount(7, 'data.pipeline')
            ->assertJsonCount(7, 'data.modules')
            ->assertJsonCount(7, 'data.trend.series');

        $data = $response->json('data');
        $this->assertSame(1, $this->metric($data['executive'], 'purchase_requests'));
        $this->assertSame(1, $this->metric($data['executive'], 'purchase_orders'));
        $this->assertSame(2, $this->metric($data['executive'], 'goods_receiving'));
        $this->assertSame(2, $this->metric($data['executive'], 'supplier_invoices'));
        $this->assertSame(1, $this->metric($data['executive'], 'supplier_payments'));
        $this->assertSame(1, $this->metric($data['executive'], 'supplier_returns'));
        $this->assertSame(1, $this->metric($data['executive'], 'credit_notes'));
        $this->assertSame(10000, $this->metric($data['month'], 'month_returns'));
        $this->assertSame(1, $this->moduleMetric($data['modules'], 'pr_unprocessed'));
        $this->assertSame(1, $this->moduleMetric($data['modules'], 'return_waiting_cn'));
        $this->assertSame(1, $this->metric($data['outstanding'], 'invoice_due_7'));
        $this->assertSame(1, $this->metric($data['outstanding'], 'invoice_overdue'));
        $this->assertSame(1, $data['stock']['out_count']);
        $this->assertNotEmpty($data['supplier_performance']);
        $this->assertNotEmpty($data['top_products']['purchased']);
        $this->assertNotEmpty($data['top_products']['returned']);
        $this->assertNotEmpty($data['top_products']['stockouts']);
        $this->assertNotEmpty($data['insights']);
        $this->assertNotEmpty($data['recommendations']);

        $this->assertSame($financialBefore, FinancialRecord::query()->count());
        $this->assertSame($movementBefore, StockMovement::query()->count());
        $this->assertSame($invoiceUpdatedAt, $fixture['invoice']->fresh()->updated_at?->toDateTimeString());
    }

    public function test_branch_filter_isolates_procurement_metrics_and_invalid_branch_access_is_blocked(): void
    {
        $actor = $this->superAdmin();
        $fixture = $this->procurementFixture($actor);
        $otherBranch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $otherBranch->id]);
        PurchaseRequest::query()->create([
            'branch_id' => $otherBranch->id,
            'warehouse_id' => $warehouse->id,
            'requested_by' => $actor->id,
            'request_number' => 'PR-PROC-OTHER',
            'request_date' => now()->toDateString(),
            'status' => PurchaseRequestStatus::Draft,
            'product_count' => 1,
            'total_quantity' => 1,
            'estimated_value' => 1000,
        ]);

        $first = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('procurement-dashboard.summary', $this->filters($fixture['branch'])))
            ->assertOk()
            ->json('data');
        $second = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('procurement-dashboard.summary', $this->filters($otherBranch)))
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $this->metric($first['executive'], 'purchase_requests'));
        $this->assertSame(1, $this->metric($second['executive'], 'purchase_requests'));
        $this->assertSame(0, $this->metric($second['executive'], 'purchase_orders'));
        $this->assertSame((string) $fixture['branch']->id, (string) $first['meta']['branch_id']);
        $this->assertSame((string) $otherBranch->id, (string) $second['meta']['branch_id']);

        $restricted = User::factory()->create();
        $restricted->roles()->attach(Role::query()->where('name', 'admin-cabang')->firstOrFail());
        $restricted->branches()->attach($fixture['branch']->id, ['is_primary' => true]);
        $restricted->load('roles.permissions');

        $this->actingAs($restricted)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('procurement-dashboard.summary', $this->filters($otherBranch)))
            ->assertForbidden();
    }

    public function test_excel_pdf_preview_print_document_registry_and_audit_are_operational(): void
    {
        Storage::fake('local');
        $actor = $this->superAdmin();
        $fixture = $this->procurementFixture($actor);
        $filters = $this->filters($fixture['branch']);

        $excel = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('procurement-dashboard.export', ['format' => 'excel'] + $filters));
        $excel->assertOk()->assertHeader('content-type', ImportExportService::EXCEL_MIME_TYPE);
        $this->assertStringStartsWith('PK', $excel->getContent());

        $pdf = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('procurement-dashboard.export', ['format' => 'pdf'] + $filters));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertGreaterThan(5000, strlen((string) $pdf->getContent()));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('procurement-dashboard.preview', $filters))
            ->assertOk()
            ->assertSee('Pusat Kendali Pengadaan Enterprise')
            ->assertSee('Ringkasan Eksekutif');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('procurement-dashboard.print', $filters))
            ->assertOk()
            ->assertSee('window.print()');

        $registry = DocumentRegistry::query()->where('document_type', 'reports.procurement-dashboard')->firstOrFail();
        $this->assertTrue($registry->storageExists());
        $this->assertGreaterThanOrEqual(1, $registry->print_count);
        $this->assertTrue(AuditLog::query()->where('event', 'report.exported')->exists());
        $this->assertTrue(AuditLog::query()->where('event', 'procurement_dashboard.printed')->exists());
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    /** @return array<string, mixed> */
    private function procurementFixture(User $actor): array
    {
        $branch = Branch::factory()->create(['name' => 'Cabang Procurement QA']);
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
        $supplier = Supplier::factory()->create(['name' => 'Supplier Procurement QA', 'lead_time_days' => 7, 'payment_term_days' => 30]);
        $medicine = Medicine::factory()->create(['name' => 'Produk Procurement QA', 'minimum_stock' => 10, 'maximum_stock' => 100]);

        $request = PurchaseRequest::query()->create([
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'requested_by' => $actor->id,
            'approved_by' => $actor->id,
            'request_number' => 'PR-PROC-001',
            'request_date' => now()->toDateString(),
            'status' => PurchaseRequestStatus::Approved,
            'product_count' => 1,
            'total_quantity' => 10,
            'estimated_value' => 100000,
            'approved_at' => now(),
        ]);
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'created_by' => $actor->id,
            'purchase_number' => 'PO-PROC-001',
            'purchase_date' => now()->subDays(4)->toDateString(),
            'subtotal' => 100000,
            'tax_total' => 0,
            'grand_total' => 100000,
            'status' => PurchaseStatus::FullyReceived,
        ]);
        $item = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'medicine_id' => $medicine->id,
            'quantity' => 10,
            'received_quantity' => 10,
            'base_quantity' => 10,
            'base_received_quantity' => 10,
            'line_total' => 100000,
        ]);
        $receipt = GoodsReceipt::query()->create([
            'purchase_order_id' => $purchase->id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'received_by' => $actor->id,
            'receipt_number' => 'GR-PROC-001',
            'receipt_date' => now()->subDays(2)->toDateString(),
            'total_ordered_qty' => 10,
            'total_previous_received_qty' => 0,
            'total_received_qty' => 10,
            'total_remaining_qty' => 0,
        ]);
        $secondReceipt = GoodsReceipt::query()->create([
            'purchase_order_id' => $purchase->id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'received_by' => $actor->id,
            'receipt_number' => 'GR-PROC-002',
            'receipt_date' => now()->subDay()->toDateString(),
            'total_ordered_qty' => 10,
            'total_previous_received_qty' => 10,
            'total_received_qty' => 0,
            'total_remaining_qty' => 0,
        ]);
        $invoice = SupplierInvoice::query()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'purchase_order_id' => $purchase->id,
            'goods_receipt_id' => $receipt->id,
            'invoice_number' => 'INV-PROC-001',
            'invoice_date' => now()->subDay()->toDateString(),
            'due_date' => now()->addDays(5)->toDateString(),
            'status' => SupplierInvoiceStatus::PartiallyPaid,
            'payment_status' => 'partial',
            'matching_status' => 'matched',
            'grand_total' => 100000,
            'paid_amount' => 40000,
            'outstanding_amount' => 60000,
            'partially_paid_at' => now(),
        ]);
        SupplierInvoice::query()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'purchase_order_id' => $purchase->id,
            'goods_receipt_id' => $secondReceipt->id,
            'invoice_number' => 'INV-PROC-OVERDUE',
            'invoice_date' => now()->subDays(12)->toDateString(),
            'due_date' => now()->subDays(2)->toDateString(),
            'status' => SupplierInvoiceStatus::AwaitingPayment,
            'payment_status' => 'unpaid',
            'matching_status' => 'matched',
            'grand_total' => 50000,
            'paid_amount' => 0,
            'outstanding_amount' => 50000,
            'awaiting_payment_at' => now()->subDays(10),
        ]);
        SupplierPayment::query()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'supplier_invoice_id' => $invoice->id,
            'created_by' => $actor->id,
            'settled_by' => $actor->id,
            'payment_number' => 'PAY-PROC-001',
            'payment_date' => now()->toDateString(),
            'invoice_total' => 100000,
            'amount' => 40000,
            'outstanding_before' => 100000,
            'outstanding_after' => 60000,
            'payment_method' => 'transfer',
            'status' => SupplierPaymentStatus::PartiallyPaid,
            'settled_at' => now(),
        ]);
        $return = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'purchase_order_id' => $purchase->id,
            'supplier_id' => $supplier->id,
            'created_by' => $actor->id,
            'return_number' => 'RT-PROC-001',
            'type' => ReturnOrderType::Purchase,
            'return_date' => now()->toDateString(),
            'subtotal' => 10000,
            'return_amount' => 0,
            'status' => ReturnOrderStatus::WaitingCreditNote,
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $return->id,
            'purchase_order_item_id' => $item->id,
            'medicine_id' => $medicine->id,
            'quantity' => 1,
            'base_quantity' => 1,
            'line_total' => 10000,
        ]);
        $creditNote = CreditNote::query()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'return_order_id' => $return->id,
            'purchase_order_id' => $purchase->id,
            'registered_by' => $actor->id,
            'credit_note_number' => 'CN-PROC-001',
            'issued_date' => now()->toDateString(),
            'effective_date' => now()->toDateString(),
            'expired_at' => now()->addMonth()->toDateString(),
            'initial_amount' => 10000,
            'status' => CreditNoteStatus::Active,
            'registered_at' => now(),
        ]);
        CreditNoteLedger::query()->create([
            'credit_note_id' => $creditNote->id,
            'supplier_id' => $supplier->id,
            'return_order_id' => $return->id,
            'purchase_order_id' => $purchase->id,
            'created_by' => $actor->id,
            'entry_type' => 'registration',
            'entry_date' => now(),
            'credit_amount' => 10000,
            'debit_amount' => 0,
            'balance_after' => 10000,
            'reference_number' => $creditNote->credit_note_number,
        ]);
        $stock = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 0,
        ]);
        StockMovement::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'medicine_stock_id' => $stock->id,
            'created_by' => $actor->id,
            'quantity_before' => 1,
            'quantity_change' => -1,
            'quantity_after' => 0,
            'movement_at' => now(),
        ]);

        return compact('branch', 'supplier', 'medicine', 'request', 'purchase', 'receipt', 'invoice', 'return', 'creditNote');
    }

    /** @return array<string, mixed> */
    private function filters(Branch $branch): array
    {
        return [
            'branch_id' => $branch->id,
            'from' => now()->startOfMonth()->toDateString(),
            'to' => now()->toDateString(),
            'period' => 'daily',
        ];
    }

    private function metric(array $metrics, string $key): int|float
    {
        return collect($metrics)->firstWhere('key', $key)['value'] ?? 0;
    }

    private function moduleMetric(array $modules, string $key): int|float
    {
        foreach ($modules as $module) {
            $metric = collect($module['items'] ?? [])->firstWhere('key', $key);
            if ($metric !== null) {
                return $metric['value'];
            }
        }

        return 0;
    }
}
