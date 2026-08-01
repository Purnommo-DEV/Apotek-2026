<?php

namespace Tests\Feature;

use App\Enums\FinancialAccountType;
use App\Enums\FinancialPaymentStatus;
use App\Enums\FinancialRecordDirection;
use App\Enums\FinancialRecordStatus;
use App\Enums\FinancialRecordType;
use App\Enums\PrescriptionStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\CustomerType;
use App\Models\FinancialRecord;
use App\Models\GoodsReceipt;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PurchaseOrder;
use App\Models\ReportRegistry;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\ReturnReason;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Master\ImportExportService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_reports(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('reports.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_report_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Status Retur')
            ->assertSee('Semua status')
            ->assertDontSee('>Impact<', false);
    }

    public function test_report_summary_returns_operational_totals(): void
    {
        $this->travelTo('2026-07-01 12:00:00');

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create([
            'minimum_stock' => 10,
        ]);

        Sale::factory()->create([
            'branch_id' => $branch->id,
            'sale_date' => '2026-06-29 09:00:00',
            'status' => SaleStatus::Paid,
            'grand_total' => 100000,
        ]);
        Sale::factory()->create([
            'branch_id' => $branch->id,
            'sale_date' => '2026-06-29 10:00:00',
            'status' => SaleStatus::Voided,
            'grand_total' => 999999,
        ]);
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'purchase_date' => '2026-06-29',
            'status' => PurchaseStatus::Received,
            'grand_total' => 50000,
        ]);
        GoodsReceipt::query()->create([
            'purchase_order_id' => $purchase->id,
            'branch_id' => $branch->id,
            'supplier_id' => $purchase->supplier_id,
            'received_by' => $actor->id,
            'receipt_number' => 'GRN-RPT-001',
            'receipt_date' => '2026-06-29',
            'total_ordered_qty' => 100,
            'total_previous_received_qty' => 0,
            'total_received_qty' => 120,
            'total_remaining_qty' => 0,
        ]);
        Prescription::factory()->create([
            'branch_id' => $branch->id,
            'prescription_date' => '2026-06-29',
            'status' => PrescriptionStatus::PendingVerification,
        ]);
        Prescription::factory()->create([
            'branch_id' => $branch->id,
            'prescription_date' => '2026-06-29',
            'status' => PrescriptionStatus::Verified,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 5,
            'expired_at' => '2026-07-15',
        ]);
        $returnOrder = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'sale_id' => Sale::query()->where('branch_id', $branch->id)->where('status', SaleStatus::Paid)->firstOrFail()->id,
            'return_number' => 'RT-RPT-001',
            'type' => ReturnOrderType::Sale,
            'return_date' => '2026-06-29',
            'status' => ReturnOrderStatus::Approved,
            'return_amount' => 25000,
            'exchange_amount' => 30000,
            'difference_amount' => 5000,
            'settlement_status' => 'completed',
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $returnOrder->id,
            'medicine_id' => $medicine->id,
            'quantity' => 1,
            'unit_price' => 25000,
            'line_total' => 25000,
            'reason' => 'Kemasan rusak',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.summary', [
                'date_from' => '2026-06-01',
                'date_to' => '2026-06-30',
                'branch_id' => $branch->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.sales_count', 1)
            ->assertJsonPath('data.sales_total', 100000)
            ->assertJsonPath('data.customer_return_count', 1)
            ->assertJsonPath('data.customer_return_item_count', 1)
            ->assertJsonPath('data.customer_return_total', 25000)
            ->assertJsonPath('data.net_sales_total', 75000)
            ->assertJsonPath('data.purchase_count', 1)
            ->assertJsonPath('data.purchase_total', 50000)
            ->assertJsonPath('data.goods_receive_ordered_qty', 100)
            ->assertJsonPath('data.goods_receive_received_qty', 120)
            ->assertJsonPath('data.goods_receive_net_qty', 120)
            ->assertJsonPath('data.goods_receive_over_delivery_count', 1)
            ->assertJsonPath('data.prescription_count', 2)
            ->assertJsonPath('data.prescription_pending', 1)
            ->assertJsonPath('data.prescription_verified', 1)
            ->assertJsonPath('data.low_stock_count', 1)
            ->assertJsonPath('data.near_expiry_count', 1);
    }

    public function test_report_datatables_return_json(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create([
            'minimum_stock' => 10,
        ]);

        Sale::factory()->create([
            'branch_id' => $branch->id,
            'sale_number' => 'SL-RPT-DT-001',
            'sale_date' => '2026-06-29 09:00:00',
            'status' => SaleStatus::Paid,
        ]);
        $returnOrder = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'sale_id' => Sale::query()->where('sale_number', 'SL-RPT-DT-001')->firstOrFail()->id,
            'return_number' => 'RT-RPT-DT-001',
            'type' => ReturnOrderType::Sale,
            'return_date' => '2026-06-29',
            'status' => ReturnOrderStatus::Approved,
            'return_amount' => 10000,
            'exchange_amount' => 12500,
            'difference_amount' => 2500,
            'settlement_status' => 'completed',
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $returnOrder->id,
            'medicine_id' => $medicine->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'line_total' => 10000,
            'reason' => 'Kemasan rusak',
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 5,
            'expired_at' => '2026-07-15',
        ]);

        $params = [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'date_from' => '2026-06-01',
            'date_to' => '2026-06-30',
            'branch_id' => $branch->id,
        ];

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.sales.datatable', $params))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data'])
            ->assertJsonPath('data.0.customer_return_total', 10000);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.customer-returns.datatable', [
                ...$params,
                'reason' => 'Kemasan',
            ]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data'])
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.return_number', 'RT-RPT-DT-001')
            ->assertJsonPath('data.0.cashier_name', Sale::query()->where('sale_number', 'SL-RPT-DT-001')->firstOrFail()->cashier?->name);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.stocks.low.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'branch_id' => $branch->id,
            ]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.stocks.near-expiry.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'branch_id' => $branch->id,
            ]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }

    public function test_customer_return_reporting_layer_exposes_tabs_exports_registry_and_audit(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $cashier = User::factory()->create(['name' => 'Kasir Report']);
        $pharmacist = User::factory()->create(['name' => 'Apt Report']);
        $patient = Patient::factory()->create(['name' => 'Customer Report']);
        $medicine = Medicine::factory()->create(['name' => 'Produk Lama Report']);
        $replacement = Medicine::factory()->create(['name' => 'Produk Baru Report']);
        ReturnReason::query()->create([
            'code' => 'DAMAGED_PACKAGING',
            'name' => 'Kemasan rusak',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'cashier_id' => $cashier->id,
            'sale_number' => 'SL-CRR-001',
            'sale_date' => '2026-06-29 09:00:00',
            'status' => SaleStatus::Paid,
            'grand_total' => 100000,
            'paid_amount' => 100000,
        ]);
        SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $medicine->id,
            'quantity' => 4,
            'unit_price' => 25000,
            'line_total' => 100000,
        ]);
        $exchangeSale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'cashier_id' => $cashier->id,
            'sale_number' => 'SL-CRR-EX-001',
            'sale_date' => '2026-06-29 09:30:00',
            'status' => SaleStatus::Paid,
            'grand_total' => 30000,
            'paid_amount' => 30000,
        ]);
        SaleItem::factory()->create([
            'sale_id' => $exchangeSale->id,
            'medicine_id' => $replacement->id,
            'quantity' => 1,
            'unit_price' => 30000,
            'line_total' => 30000,
        ]);
        $returnOrder = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'sale_id' => $sale->id,
            'exchange_sale_id' => $exchangeSale->id,
            'patient_id' => $patient->id,
            'pharmacist_approved_by' => $pharmacist->id,
            'return_number' => 'RT-CRR-001',
            'type' => ReturnOrderType::Sale,
            'return_date' => '2026-06-29',
            'status' => ReturnOrderStatus::Completed,
            'return_amount' => 25000,
            'exchange_amount' => 30000,
            'difference_amount' => 5000,
            'settlement_status' => 'completed',
            'inspection_status' => 'inspection_completed',
            'customer_return_note_number' => 'CRN/2026/06/000001',
            'exchange_settlement_note_number' => 'ESN/2026/06/000001',
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $returnOrder->id,
            'medicine_id' => $medicine->id,
            'quantity' => 1,
            'unit_price' => 25000,
            'line_total' => 25000,
            'reason_code' => 'DAMAGED_PACKAGING',
            'reason' => 'Kemasan rusak',
        ]);
        $this->financialRecord('FR-SALE-CRR-001', Sale::class, $sale->id, $sale->sale_number, FinancialRecordType::SalePaid, FinancialRecordDirection::Income, 100000, $branch->id, $actor->id);
        $this->financialRecord('FR-RET-CRR-001', ReturnOrder::class, $returnOrder->id, $returnOrder->return_number, FinancialRecordType::SaleReturn, FinancialRecordDirection::Reversal, 25000, $branch->id, $actor->id);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.customer-returns.summary', [
                'date_from' => '2026-06-01',
                'date_to' => '2026-06-30',
                'branch_id' => $branch->id,
                'cashier_id' => $cashier->id,
                'patient_id' => $patient->id,
                'medicine_id' => $medicine->id,
                'reason' => 'DAMAGED_PACKAGING',
            ]))
            ->assertOk()
            ->assertJsonPath('data.summary.total_customer_return', 1)
            ->assertJsonPath('data.summary.total_exchange', 30000)
            ->assertJsonPath('data.net_sales.sales_total', 100000)
            ->assertJsonPath('data.net_sales.return_total', 25000)
            ->assertJsonPath('data.net_sales.net_sales_total', 75000)
            ->assertJsonPath('data.net_sales.source', 'financial_records')
            ->assertJsonPath('data.cashiers.0.cashier_name', 'Kasir Report')
            ->assertJsonPath('data.products.0.product_name', 'Produk Lama Report')
            ->assertJsonPath('data.reasons.0.reason', 'Kemasan rusak')
            ->assertJsonPath('data.statuses.4.code', 'completed')
            ->assertJsonPath('data.statuses.4.label', 'Selesai')
            ->assertJsonPath('data.exchange.0.return_number', 'RT-CRR-001')
            ->assertJsonPath('data.exchange.0.settlement_status', 'Selesai');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.customer-returns.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'date_from' => '2026-06-01',
                'date_to' => '2026-06-30',
                'branch_id' => $branch->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.pharmacist_name', 'Apt Report')
            ->assertJsonPath('data.0.inspection_status_label', 'Pemeriksaan Selesai')
            ->assertJsonPath('data.0.document_status_label', 'Dokumen Final Tersedia');

        $excelResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('reports.customer-returns.export.format', ['format' => 'excel', 'date_from' => '2026-06-01', 'date_to' => '2026-06-30', 'branch_id' => $branch->id]))
            ->assertOk();
        $this->assertStringStartsWith(ImportExportService::EXCEL_MIME_TYPE, (string) $excelResponse->headers->get('Content-Type'));
        $this->assertContains('Total Customer Return', $this->spreadsheetCells((string) $excelResponse->getContent()));

        $pdfResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('reports.customer-returns.export.format', ['format' => 'pdf', 'date_from' => '2026-06-01', 'date_to' => '2026-06-30', 'branch_id' => $branch->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());
        $this->assertGreaterThan(5000, strlen((string) $pdfResponse->getContent()));

        $this->assertDatabaseHas('report_registries', [
            'report_key' => 'reports.customer-returns.cashier',
            'report_name' => 'Customer Return per Kasir',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'report.previewed',
            'module' => 'reports',
            'auditable_type' => ReportRegistry::class,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'report.exported',
            'module' => 'reports',
            'auditable_type' => ReportRegistry::class,
        ]);
    }

    public function test_customer_return_operational_kpi_aging_is_reported_exported_and_audited(): void
    {
        $this->travelTo('2026-07-11 16:00:00');

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create(['name' => 'Cabang Aging']);
        $cashier = User::factory()->create(['name' => 'Kasir Aging']);
        $pharmacist = User::factory()->create(['name' => 'Apt Aging']);
        $sale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'cashier_id' => $cashier->id,
            'sale_number' => 'SL-AGING-001',
            'sale_date' => '2026-07-11 08:00:00',
            'status' => SaleStatus::Paid,
            'grand_total' => 150000,
            'paid_amount' => 150000,
        ]);

        $base = [
            'branch_id' => $branch->id,
            'sale_id' => $sale->id,
            'type' => ReturnOrderType::Sale,
            'return_date' => '2026-07-11',
            'return_amount' => 10000,
            'exchange_amount' => 10000,
            'settlement_status' => 'completed',
            'pharmacist_approved_by' => $pharmacist->id,
        ];

        ReturnOrder::factory()->create($base + [
            'return_number' => 'RT-AGING-COMPLETE',
            'status' => ReturnOrderStatus::Completed,
            'created_at' => '2026-07-11 08:00:00',
            'submitted_at' => '2026-07-11 08:00:00',
            'approved_at' => '2026-07-11 09:00:00',
            'pharmacist_approved_at' => '2026-07-11 09:00:00',
            'inspection_status' => 'inspection_completed',
            'inspection_started_at' => '2026-07-11 10:00:00',
            'inspection_completed_at' => '2026-07-11 11:00:00',
            'inventory_posted_at' => '2026-07-11 12:00:00',
            'completed_at' => '2026-07-11 14:00:00',
        ]);
        ReturnOrder::factory()->create($base + [
            'return_number' => 'RT-AGING-APPROVAL',
            'status' => ReturnOrderStatus::WaitingPharmacistApproval,
            'created_at' => '2026-07-11 09:00:00',
            'submitted_at' => '2026-07-11 09:05:00',
            'pharmacist_approved_by' => null,
        ]);
        ReturnOrder::factory()->create($base + [
            'return_number' => 'RT-AGING-INSPECTION',
            'status' => ReturnOrderStatus::Approved,
            'inspection_status' => 'waiting_inspection',
            'created_at' => '2026-07-11 07:00:00',
        ]);
        ReturnOrder::factory()->create($base + [
            'return_number' => 'RT-AGING-INVENTORY',
            'status' => ReturnOrderStatus::Approved,
            'inspection_status' => 'inspection_completed',
            'inspection_started_at' => '2026-07-11 08:00:00',
            'inspection_completed_at' => '2026-07-11 09:00:00',
            'created_at' => '2026-07-11 07:30:00',
        ]);
        ReturnOrder::factory()->create($base + [
            'return_number' => 'RT-AGING-COMPLETION',
            'status' => ReturnOrderStatus::Approved,
            'inspection_status' => 'inspection_completed',
            'inspection_started_at' => '2026-07-11 08:00:00',
            'inspection_completed_at' => '2026-07-11 09:00:00',
            'inventory_posted_at' => '2026-07-11 10:00:00',
            'created_at' => '2026-07-11 07:45:00',
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.customer-returns.summary', [
                'date_from' => '2026-07-01',
                'date_to' => '2026-07-11',
                'branch_id' => $branch->id,
                'cashier_id' => $cashier->id,
            ]))
            ->assertOk();

        $aging = $response->json('data.aging');
        $this->assertSame(1, $aging['summary']['waiting_approval']);
        $this->assertSame(1, $aging['summary']['waiting_inspection']);
        $this->assertSame(1, $aging['summary']['waiting_inventory_posting']);
        $this->assertSame(1, $aging['summary']['waiting_completion']);
        $this->assertSame(1, $aging['summary']['completed_today']);
        $this->assertSame(1, $aging['summary']['completed_this_week']);
        $this->assertEquals(60.0, $aging['kpi']['average_approval_minutes']);
        $this->assertEquals(60.0, $aging['kpi']['average_inspection_minutes']);
        $this->assertEquals(60.0, $aging['kpi']['average_inventory_posting_minutes']);
        $this->assertEquals(360.0, $aging['kpi']['average_completion_minutes']);
        $this->assertSame('< 1 Hari', $aging['sla'][0]['label']);
        $this->assertSame('Cabang Aging', $aging['breakdown']['branch'][0]['label']);
        $this->assertSame('Kasir Aging', $aging['breakdown']['cashier'][0]['label']);

        $excelResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('reports.customer-returns.export.format', ['format' => 'excel', 'date_from' => '2026-07-01', 'date_to' => '2026-07-11', 'branch_id' => $branch->id]))
            ->assertOk();
        $this->assertContains('Aging KPI', $this->spreadsheetCells((string) $excelResponse->getContent()));

        $this->assertDatabaseHas('report_registries', [
            'report_key' => 'reports.customer-returns.aging',
            'report_name' => 'Customer Return Operational KPI Aging',
        ]);
        $this->assertNotNull(ReportRegistry::query()->where('report_key', 'reports.customer-returns.aging')->value('last_exported_at'));
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'report.previewed',
            'module' => 'reports',
            'auditable_type' => ReportRegistry::class,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'report.exported',
            'module' => 'reports',
            'auditable_type' => ReportRegistry::class,
        ]);
    }

    public function test_sales_report_can_be_exported_to_csv(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();

        $sale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'sale_number' => 'SL-RPT-001',
            'sale_date' => '2026-06-29 09:00:00',
            'status' => SaleStatus::Paid,
            'grand_total' => 125000,
        ]);
        $returnOrder = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'sale_id' => $sale->id,
            'return_number' => 'RT-RPT-EXPORT-001',
            'type' => ReturnOrderType::Sale,
            'return_date' => '2026-06-29',
            'status' => ReturnOrderStatus::Approved,
            'return_amount' => 25000,
            'exchange_amount' => 30000,
            'difference_amount' => 5000,
            'settlement_status' => 'completed',
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $returnOrder->id,
            'medicine_id' => Medicine::factory()->create(['name' => 'Produk Return Export'])->id,
            'quantity' => 1,
            'unit_price' => 25000,
            'line_total' => 25000,
            'reason' => 'Kemasan rusak',
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('reports.sales.export', [
                'date_from' => '2026-06-01',
                'date_to' => '2026-06-30',
                'branch_id' => $branch->id,
            ]));

        $response->assertOk();
        $salesCsv = $response->streamedContent();
        $this->assertStringContainsString('SL-RPT-001', $salesCsv);
        $this->assertStringContainsString('Customer Return', $salesCsv);
        $this->assertStringContainsString('100000', $salesCsv);

        $returnResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('reports.customer-returns.export', [
                'date_from' => '2026-06-01',
                'date_to' => '2026-06-30',
                'branch_id' => $branch->id,
            ]));

        $returnResponse->assertOk();
        $returnCsv = $returnResponse->streamedContent();
        $this->assertStringContainsString('RT-RPT-EXPORT-001', $returnCsv);
        $this->assertStringContainsString('Produk Return Export', $returnCsv);
        $this->assertStringContainsString('Kemasan rusak', $returnCsv);
    }

    public function test_sales_report_can_be_filtered_by_customer_type(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $member = CustomerType::query()->create([
            'code' => 'MEMBER',
            'name' => 'Member',
            'default_discount_percent' => 3,
            'is_default' => false,
            'is_active' => true,
        ]);
        $reseller = CustomerType::query()->create([
            'code' => 'RESELLER',
            'name' => 'Reseller',
            'default_discount_percent' => 10,
            'is_default' => false,
            'is_active' => true,
        ]);

        Sale::factory()->create([
            'branch_id' => $branch->id,
            'customer_type_id' => $member->id,
            'sale_number' => 'SL-MEMBER-001',
            'sale_date' => '2026-06-29 09:00:00',
            'status' => SaleStatus::Paid,
        ]);
        Sale::factory()->create([
            'branch_id' => $branch->id,
            'customer_type_id' => $reseller->id,
            'sale_number' => 'SL-RESELLER-001',
            'sale_date' => '2026-06-29 10:00:00',
            'status' => SaleStatus::Paid,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.sales.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'date_from' => '2026-06-01',
                'date_to' => '2026-06-30',
                'branch_id' => $branch->id,
                'customer_type_id' => $member->id,
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.sale_number', 'SL-MEMBER-001')
            ->assertJsonPath('data.0.customer_type_name', 'Member');
    }

    public function test_financial_net_sales_respects_customer_type_source_documents(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $member = CustomerType::query()->create([
            'code' => 'MEMBER-FIN',
            'name' => 'Member Financial',
            'default_discount_percent' => 0,
            'is_default' => false,
            'is_active' => true,
        ]);
        $reseller = CustomerType::query()->create([
            'code' => 'RESELLER-FIN',
            'name' => 'Reseller Financial',
            'default_discount_percent' => 0,
            'is_default' => false,
            'is_active' => true,
        ]);
        $memberSale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'customer_type_id' => $member->id,
            'sale_number' => 'SL-MEMBER-FIN-001',
            'sale_date' => '2026-06-29 09:00:00',
            'grand_total' => 100000,
            'paid_amount' => 100000,
            'status' => SaleStatus::Paid,
        ]);
        $resellerSale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'customer_type_id' => $reseller->id,
            'sale_number' => 'SL-RESELLER-FIN-001',
            'sale_date' => '2026-06-29 10:00:00',
            'grand_total' => 200000,
            'paid_amount' => 200000,
            'status' => SaleStatus::Paid,
        ]);
        $memberReturn = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'sale_id' => $memberSale->id,
            'return_number' => 'RT-MEMBER-FIN-001',
            'type' => ReturnOrderType::Sale,
            'return_date' => '2026-06-29',
            'status' => ReturnOrderStatus::Completed,
            'return_amount' => 20000,
        ]);
        $resellerReturn = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'sale_id' => $resellerSale->id,
            'return_number' => 'RT-RESELLER-FIN-001',
            'type' => ReturnOrderType::Sale,
            'return_date' => '2026-06-29',
            'status' => ReturnOrderStatus::Completed,
            'return_amount' => 50000,
        ]);

        $this->financialRecord('FR-MEMBER-SALE', Sale::class, $memberSale->id, $memberSale->sale_number, FinancialRecordType::SalePaid, FinancialRecordDirection::Income, 100000, $branch->id, $actor->id);
        $this->financialRecord('FR-RESELLER-SALE', Sale::class, $resellerSale->id, $resellerSale->sale_number, FinancialRecordType::SalePaid, FinancialRecordDirection::Income, 200000, $branch->id, $actor->id);
        $this->financialRecord('FR-MEMBER-RETURN', ReturnOrder::class, $memberReturn->id, $memberReturn->return_number, FinancialRecordType::SaleReturn, FinancialRecordDirection::Reversal, 20000, $branch->id, $actor->id);
        $this->financialRecord('FR-RESELLER-RETURN', ReturnOrder::class, $resellerReturn->id, $resellerReturn->return_number, FinancialRecordType::SaleReturn, FinancialRecordDirection::Reversal, 50000, $branch->id, $actor->id);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.customer-returns.summary', [
                'date_from' => '2026-06-01',
                'date_to' => '2026-06-30',
                'branch_id' => $branch->id,
                'customer_type_id' => $member->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.net_sales.sales_total', 100000)
            ->assertJsonPath('data.net_sales.return_total', 20000)
            ->assertJsonPath('data.net_sales.net_sales_total', 80000)
            ->assertJsonPath('data.net_sales.source', 'financial_records');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.customer-returns.summary', [
                'date_from' => '2026-06-01',
                'date_to' => '2026-06-30',
                'branch_id' => $branch->id,
                'customer_type_id' => $reseller->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.net_sales.sales_total', 200000)
            ->assertJsonPath('data.net_sales.return_total', 50000)
            ->assertJsonPath('data.net_sales.net_sales_total', 150000);
    }

    public function test_product_filter_scopes_sales_returns_and_financial_net_sales(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $selectedMedicine = Medicine::factory()->create(['name' => 'Produk Terpilih']);
        $otherMedicine = Medicine::factory()->create(['name' => 'Produk Lain']);
        $selectedSale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'sale_number' => 'SL-PRODUCT-FILTER-001',
            'sale_date' => '2026-06-29 09:00:00',
            'grand_total' => 100000,
            'paid_amount' => 100000,
            'status' => SaleStatus::Paid,
        ]);
        $otherSale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'sale_number' => 'SL-PRODUCT-FILTER-002',
            'sale_date' => '2026-06-29 10:00:00',
            'grand_total' => 200000,
            'paid_amount' => 200000,
            'status' => SaleStatus::Paid,
        ]);
        SaleItem::factory()->create([
            'sale_id' => $selectedSale->id,
            'medicine_id' => $selectedMedicine->id,
            'line_total' => 100000,
        ]);
        SaleItem::factory()->create([
            'sale_id' => $otherSale->id,
            'medicine_id' => $otherMedicine->id,
            'line_total' => 200000,
        ]);
        $selectedReturn = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'sale_id' => $selectedSale->id,
            'return_number' => 'RT-PRODUCT-FILTER-001',
            'type' => ReturnOrderType::Sale,
            'return_date' => '2026-06-29',
            'status' => ReturnOrderStatus::Completed,
            'return_amount' => 20000,
        ]);
        $otherReturn = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'sale_id' => $otherSale->id,
            'return_number' => 'RT-PRODUCT-FILTER-002',
            'type' => ReturnOrderType::Sale,
            'return_date' => '2026-06-29',
            'status' => ReturnOrderStatus::Completed,
            'return_amount' => 50000,
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $selectedReturn->id,
            'medicine_id' => $selectedMedicine->id,
            'line_total' => 20000,
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $otherReturn->id,
            'medicine_id' => $otherMedicine->id,
            'line_total' => 50000,
        ]);
        $this->financialRecord('FR-PRODUCT-SALE-001', Sale::class, $selectedSale->id, $selectedSale->sale_number, FinancialRecordType::SalePaid, FinancialRecordDirection::Income, 100000, $branch->id, $actor->id);
        $this->financialRecord('FR-PRODUCT-SALE-002', Sale::class, $otherSale->id, $otherSale->sale_number, FinancialRecordType::SalePaid, FinancialRecordDirection::Income, 200000, $branch->id, $actor->id);
        $this->financialRecord('FR-PRODUCT-RETURN-001', ReturnOrder::class, $selectedReturn->id, $selectedReturn->return_number, FinancialRecordType::SaleReturn, FinancialRecordDirection::Reversal, 20000, $branch->id, $actor->id);
        $this->financialRecord('FR-PRODUCT-RETURN-002', ReturnOrder::class, $otherReturn->id, $otherReturn->return_number, FinancialRecordType::SaleReturn, FinancialRecordDirection::Reversal, 50000, $branch->id, $actor->id);

        $filters = [
            'date_from' => '2026-06-01',
            'date_to' => '2026-06-30',
            'branch_id' => $branch->id,
            'medicine_id' => $selectedMedicine->id,
        ];

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.summary', $filters))
            ->assertOk()
            ->assertJsonPath('data.sales_count', 1)
            ->assertJsonPath('data.sales_total', 100000)
            ->assertJsonPath('data.customer_return_count', 1)
            ->assertJsonPath('data.customer_return_total', 20000)
            ->assertJsonPath('data.net_sales_total', 80000);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.customer-returns.summary', $filters))
            ->assertOk()
            ->assertJsonPath('data.summary.total_customer_return', 1)
            ->assertJsonPath('data.net_sales.sales_total', 100000)
            ->assertJsonPath('data.net_sales.return_total', 20000)
            ->assertJsonPath('data.net_sales.net_sales_total', 80000);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.sales.datatable', [
                ...$filters,
                'draw' => 1,
                'start' => 0,
                'length' => 10,
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.sale_number', 'SL-PRODUCT-FILTER-001');
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    /**
     * @return array<int, mixed>
     */
    private function spreadsheetCells(string $contents): array
    {
        $path = tempnam(sys_get_temp_dir(), 'report-export-');
        $this->assertNotFalse($path);
        file_put_contents($path, $contents);

        try {
            $spreadsheet = IOFactory::load($path);
            $cells = collect($spreadsheet->getActiveSheet()->toArray())->flatten()->all();
            $spreadsheet->disconnectWorksheets();

            return $cells;
        } finally {
            @unlink($path);
        }
    }

    private function financialRecord(
        string $number,
        string $referenceType,
        int $referenceId,
        string $referenceNumber,
        FinancialRecordType $type,
        FinancialRecordDirection $direction,
        float $amount,
        int $branchId,
        int $actorId
    ): void {
        FinancialRecord::query()->create([
            'branch_id' => $branchId,
            'created_by' => $actorId,
            'record_number' => $number,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'reference_number' => $referenceNumber,
            'transaction_type' => $type,
            'direction' => $direction,
            'account_type' => FinancialAccountType::Cash,
            'payment_status' => FinancialPaymentStatus::Paid,
            'status' => FinancialRecordStatus::Posted,
            'transaction_date' => '2026-06-29 10:00:00',
            'subtotal' => $amount,
            'tax_base_total' => $amount,
            'grand_total' => $amount,
            'paid_amount' => $amount,
        ]);
    }
}
