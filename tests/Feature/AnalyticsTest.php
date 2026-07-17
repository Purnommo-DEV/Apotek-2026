<?php

namespace Tests\Feature;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\GoodsReceipt;
use App\Models\MedicalExamination;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\PurchaseOrder;
use App\Models\ReportRegistry;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\ReturnReason;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_analytics(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('analytics.index'))
            ->assertForbidden();
    }

    public function test_analytics_summary_returns_cards_charts_and_tables(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $doctor = Doctor::factory()->create();
        $patient = Patient::factory()->create(['created_at' => '2026-06-30 08:00:00']);
        $medicine = Medicine::factory()->create([
            'name' => 'Paracetamol Analytics',
            'minimum_stock' => 10,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'sale_date' => '2026-06-30 10:00:00',
            'grand_total' => 50000,
        ]);
        SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $medicine->id,
            'quantity' => 4,
            'line_total' => 50000,
        ]);
        MedicalExamination::factory()->create([
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'examination_date' => '2026-06-30 09:00:00',
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 3,
            'expired_at' => '2027-01-01',
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 2,
            'expired_at' => '2026-06-01',
        ]);
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'purchase_date' => '2026-06-30',
        ]);
        GoodsReceipt::query()->create([
            'purchase_order_id' => $purchase->id,
            'branch_id' => $branch->id,
            'supplier_id' => $purchase->supplier_id,
            'received_by' => $actor->id,
            'receipt_number' => 'GRN-AN-001',
            'receipt_date' => '2026-06-30',
            'total_ordered_qty' => 50,
            'total_previous_received_qty' => 0,
            'total_received_qty' => 30,
            'total_remaining_qty' => 20,
        ]);
        GoodsReceipt::query()->create([
            'purchase_order_id' => $purchase->id,
            'branch_id' => $branch->id,
            'supplier_id' => $purchase->supplier_id,
            'received_by' => $actor->id,
            'receipt_number' => 'GRN-AN-002',
            'receipt_date' => '2026-06-30',
            'total_ordered_qty' => 50,
            'total_previous_received_qty' => 30,
            'total_received_qty' => 20,
            'total_remaining_qty' => 0,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('analytics.summary', [
                'branch_id' => $branch->id,
                'from' => '2026-06-30',
                'to' => '2026-06-30',
            ]))
            ->assertOk()
            ->assertJsonPath('data.cards.sales_count', 1)
            ->assertJsonPath('data.cards.revenue_total', 50000)
            ->assertJsonPath('data.cards.examinations_count', 1)
            ->assertJsonPath('data.cards.patients_count', 1)
            ->assertJsonPath('data.cards.partial_receive_count', 1)
            ->assertJsonPath('data.cards.outstanding_receive_qty', 0)
            ->assertJsonPath('data.tables.top_medicines.0.name', 'Paracetamol Analytics')
            ->assertJsonStructure([
                'data' => [
                    'cards',
                    'charts' => ['sales', 'revenue', 'examinations', 'patients'],
                    'tables' => ['top_medicines', 'top_doctors', 'low_stocks', 'expired_stocks'],
                    'customer_returns',
                ],
            ]);
    }

    public function test_customer_return_executive_dashboard_business_intelligence_export_registry_and_audit(): void
    {
        $this->travelTo('2026-07-11 12:00:00');

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create(['name' => 'Cabang BI']);
        $cashier = User::factory()->create(['name' => 'Kasir BI']);
        $pharmacist = User::factory()->create(['name' => 'Apt BI']);
        $medicine = Medicine::factory()->create(['name' => 'Paracetamol BI']);
        ReturnReason::query()->create([
            'code' => 'WRONG_ITEM',
            'name' => 'Salah beli obat',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'cashier_id' => $cashier->id,
            'sale_number' => 'SL-BI-001',
            'sale_date' => '2026-07-11 08:00:00',
            'status' => SaleStatus::Paid,
            'grand_total' => 100000,
            'paid_amount' => 100000,
        ]);
        SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $medicine->id,
            'quantity' => 2,
            'line_total' => 100000,
        ]);
        $otherMedicine = Medicine::factory()->create(['name' => 'Produk Pembanding BI']);
        $otherSale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'cashier_id' => $cashier->id,
            'sale_number' => 'SL-BI-OTHER-001',
            'sale_date' => '2026-07-11 08:15:00',
            'status' => SaleStatus::Paid,
            'grand_total' => 75000,
            'paid_amount' => 75000,
        ]);
        SaleItem::factory()->create([
            'sale_id' => $otherSale->id,
            'medicine_id' => $otherMedicine->id,
            'quantity' => 3,
            'line_total' => 75000,
        ]);
        $completedReturn = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'sale_id' => $sale->id,
            'exchange_sale_id' => $sale->id,
            'pharmacist_approved_by' => $pharmacist->id,
            'return_number' => 'RT-BI-001',
            'type' => ReturnOrderType::Sale,
            'return_date' => '2026-07-11',
            'status' => ReturnOrderStatus::Completed,
            'return_amount' => 25000,
            'exchange_amount' => 30000,
            'submitted_at' => '2026-07-11 08:00:00',
            'approved_at' => '2026-07-11 09:00:00',
            'inspection_started_at' => '2026-07-11 09:30:00',
            'inspection_completed_at' => '2026-07-11 10:30:00',
            'inventory_posted_at' => '2026-07-11 11:00:00',
            'completed_at' => '2026-07-11 12:00:00',
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $completedReturn->id,
            'medicine_id' => $medicine->id,
            'quantity' => 1,
            'unit_price' => 25000,
            'line_total' => 25000,
            'reason_code' => 'WRONG_ITEM',
            'reason' => 'Salah beli obat',
        ]);
        ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'sale_id' => $sale->id,
            'exchange_sale_id' => $sale->id,
            'return_number' => 'RT-BI-002',
            'type' => ReturnOrderType::Sale,
            'return_date' => '2026-07-11',
            'status' => ReturnOrderStatus::WaitingPharmacistApproval,
            'return_amount' => 10000,
            'exchange_amount' => 12000,
            'submitted_at' => '2026-07-11 10:00:00',
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('analytics.summary', [
                'branch_id' => $branch->id,
                'cashier_id' => $cashier->id,
                'pharmacist_id' => $pharmacist->id,
                'medicine_id' => $medicine->id,
                'reason' => 'WRONG_ITEM',
                'from' => '2026-07-01',
                'to' => '2026-07-31',
            ]))
            ->assertOk();

        $customerReturns = $response->json('data.customer_returns');
        $this->assertSame(1, $response->json('data.cards.sales_count'));
        $this->assertEquals(100000, $response->json('data.cards.revenue_total'));
        $this->assertSame('Paracetamol BI', $response->json('data.tables.top_medicines.0.name'));
        $this->assertSame(1, $customerReturns['summary']['total_customer_return']);
        $this->assertSame(1, $customerReturns['summary']['total_exchange']);
        $this->assertEquals(25000, $customerReturns['summary']['total_return_value']);
        $this->assertEquals(25.0, $customerReturns['summary']['return_rate']);
        $this->assertSame('Paracetamol BI', $customerReturns['top_products'][0]['product_name']);
        $this->assertSame('Salah beli obat', $customerReturns['top_reasons'][0]['reason']);
        $this->assertSame('Kasir BI', $customerReturns['top_cashiers'][0]['cashier_name']);
        $this->assertSame('Cabang BI', $customerReturns['top_branches'][0]['branch_name']);
        $this->assertSame(0, $customerReturns['operational_kpi']['summary']['waiting_approval']);
        $this->assertNotEmpty($customerReturns['insights']);
        $this->assertNotEmpty($customerReturns['recommendations']);
        $this->assertArrayHasKey('confidence', $customerReturns['recommendations'][0]);
        $this->assertNotEmpty($customerReturns['heatmap']['by_day']);
        $this->assertArrayHasKey('return_count', $customerReturns['comparison']);

        $biExport = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export', ['business-intelligence', 'excel', 'branch_id' => $branch->id, 'from' => '2026-07-01', 'to' => '2026-07-31']))
            ->assertOk();
        $this->assertTrue(collect($this->spreadsheetCells((string) $biExport->getContent()))
            ->contains(fn (mixed $cell): bool => str_contains((string) $cell, 'Review alasan retur')));

        $dashboardExport = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export', ['dashboard', 'pdf', 'branch_id' => $branch->id, 'from' => '2026-07-01', 'to' => '2026-07-31']))
            ->assertOk();
        $dashboardExport->assertHeader('content-type', 'application/pdf');

        $this->assertDatabaseHas('report_registries', [
            'report_key' => 'analytics.customer-returns.dashboard',
            'report_name' => 'Dashboard Eksekutif Retur Pelanggan',
        ]);
        $this->assertDatabaseHas('report_registries', [
            'report_key' => 'analytics.customer-returns.insights',
            'report_name' => 'Customer Return Business Insight',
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

    public function test_analytics_page_loads(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('analytics.index'))
            ->assertOk();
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
        $path = tempnam(sys_get_temp_dir(), 'analytics-export-');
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
}
