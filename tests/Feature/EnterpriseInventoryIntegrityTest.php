<?php

namespace Tests\Feature;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Foundation\InventoryEngine;
use App\Services\Master\AnalyticsService;
use App\Services\Master\ProcurementDashboardService;
use App\Services\Master\ReportService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnterpriseInventoryIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_operational_stock_scope_is_consistent_across_inventory_reporting_dashboard_and_ui(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create(['name' => 'Cabang Integritas Inventory']);
        $operationalWarehouse = Warehouse::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Gudang Operasional',
        ]);
        $quarantineWarehouse = Warehouse::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Gudang Karantina',
        ]);
        $medicine = Medicine::factory()->create([
            'name' => 'Produk Integritas Inventory',
            'minimum_stock' => 10,
            'maximum_stock' => 100,
            'uses_expiry' => true,
        ]);
        $operationalStock = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'warehouse_id' => $operationalWarehouse->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'BATCH-OPERASIONAL',
            'expired_at' => now()->addYear()->toDateString(),
            'quantity' => 5,
        ]);
        $quarantineStock = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'warehouse_id' => $quarantineWarehouse->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'BATCH-KARANTINA',
            'expired_at' => now()->addDays(10)->toDateString(),
            'quantity' => 50,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'status' => SaleStatus::Paid,
        ]);
        $returnOrder = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'created_by' => $actor->id,
            'sale_id' => $sale->id,
            'type' => ReturnOrderType::Sale,
            'status' => ReturnOrderStatus::Completed,
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $returnOrder->id,
            'medicine_id' => $medicine->id,
            'disposition' => 'quarantined',
            'inspection_result' => 'KARANTINA',
            'disposition_warehouse_id' => $quarantineWarehouse->id,
            'inventory_posted_at' => now(),
            'inventory_posted_by' => $actor->id,
        ]);

        $this->actingAs($actor)->withSession(['auth_last_activity' => now()->timestamp]);
        $movementCount = StockMovement::query()->count();
        $availability = app(InventoryEngine::class)->availability($branch->id, $medicine);

        $this->assertSame(5.0, $availability['on_hand']);
        $this->assertSame(0.0, $availability['reserved']);
        $this->assertSame(5.0, $availability['available']);

        $lowStockIds = app(ReportService::class)
            ->lowStocksQuery((string) $branch->id)
            ->pluck('medicine_stocks.id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
        $this->assertSame([$operationalStock->id], $lowStockIds);

        $nearExpiryIds = app(ReportService::class)
            ->nearExpiryQuery((string) $branch->id)
            ->pluck('medicine_stocks.id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
        $this->assertContains($quarantineStock->id, $nearExpiryIds);

        $analytics = app(AnalyticsService::class)->summary(
            now()->subDay()->toDateString(),
            now()->toDateString(),
            (string) $branch->id
        );
        $analyticsLowStockIds = collect($analytics['tables']['low_stocks'])
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
        $this->assertSame([$operationalStock->id], $analyticsLowStockIds);

        $dashboard = app(ProcurementDashboardService::class)->summary([
            'branch_id' => $branch->id,
            'from' => now()->startOfMonth()->toDateString(),
            'to' => now()->toDateString(),
            'period' => 'daily',
        ]);
        $this->assertSame(1, $dashboard['stock']['minimum_count']);
        $this->assertSame(0, $dashboard['stock']['out_count']);
        $this->assertSame(5.0, $dashboard['stock']['items'][0]['quantity']);
        $this->assertSame('minimum', $dashboard['stock']['items'][0]['status']);

        $response = $this->getJson(route('stocks.datatable', [
            'draw' => 1,
            'start' => 0,
            'length' => 100,
            'branch_id' => $branch->id,
        ]))->assertOk();
        $rows = collect($response->json('data'))->keyBy('id');

        $this->assertSame('Gudang Operasional', $rows[$operationalStock->id]['warehouse_name']);
        $this->assertSame('sellable', $rows[$operationalStock->id]['availability_status']);
        $this->assertSame('Gudang Karantina', $rows[$quarantineStock->id]['warehouse_name']);
        $this->assertSame('quarantine', $rows[$quarantineStock->id]['availability_status']);
        $this->assertSame('Karantina / Ditahan', $rows[$quarantineStock->id]['availability_status_label']);

        $this->assertSame($movementCount, StockMovement::query()->count());
        $this->assertSame('5.00', $operationalStock->refresh()->quantity);
        $this->assertSame('50.00', $quarantineStock->refresh()->quantity);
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
