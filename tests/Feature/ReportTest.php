<?php

namespace Tests\Feature;

use App\Enums\PrescriptionStatus;
use App\Enums\PurchaseStatus;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\CustomerType;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Prescription;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertOk();
    }

    public function test_report_summary_returns_operational_totals(): void
    {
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
        PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'purchase_date' => '2026-06-29',
            'status' => PurchaseStatus::Received,
            'grand_total' => 50000,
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
            ->assertJsonPath('data.purchase_count', 1)
            ->assertJsonPath('data.purchase_total', 50000)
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
            'sale_date' => '2026-06-29 09:00:00',
            'status' => SaleStatus::Paid,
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
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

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

    public function test_sales_report_can_be_exported_to_csv(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();

        Sale::factory()->create([
            'branch_id' => $branch->id,
            'sale_number' => 'SL-RPT-001',
            'sale_date' => '2026-06-29 09:00:00',
            'status' => SaleStatus::Paid,
            'grand_total' => 125000,
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('reports.sales.export', [
                'date_from' => '2026-06-01',
                'date_to' => '2026-06-30',
                'branch_id' => $branch->id,
            ]));

        $response->assertOk();
        $this->assertStringContainsString('SL-RPT-001', $response->streamedContent());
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

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }
}
