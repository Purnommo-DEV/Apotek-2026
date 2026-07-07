<?php

namespace Tests\Feature;

use App\Enums\OpeningStockSource;
use App\Enums\ProductType;
use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\ProductPriceHistory;
use App\Models\ProductSupplier;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\ProductGenericSupport;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpeningStockTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_stock_creates_inventory_without_purchase_history_or_last_purchase_price_change(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
        $medicine = Medicine::factory()->create(['purchase_price' => 18000]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('opening-stocks.store'), [
                'opening_date' => '2026-07-03',
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'medicine_id' => $medicine->id,
                'unit_id' => $medicine->medicine_unit_id,
                'source' => OpeningStockSource::SystemMigration->value,
                'batch_number' => 'MIG-001',
                'expired_at' => '2027-12-31',
                'quantity' => 12.5,
                'acquisition_cost' => 18000,
                'notes' => 'Migrasi saldo awal.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.quantity', '12.50');

        $stock = MedicineStock::query()
            ->where('branch_id', $branch->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('medicine_id', $medicine->id)
            ->where('batch_number', 'MIG-001')
            ->firstOrFail();

        $this->assertSame('12.50', $stock->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::OpeningStock->value,
            'quantity_before' => 0,
            'quantity_change' => 12.5,
            'quantity_after' => 12.5,
        ]);
        $this->assertDatabaseCount('product_price_histories', 0);
        $this->assertDatabaseCount('product_suppliers', 0);

        $medicine->refresh();
        $this->assertSame('18000.00', $medicine->purchase_price);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $medicine))
            ->assertOk()
            ->assertJsonPath('data.purchase_price', 0)
            ->assertJsonPath('data.last_purchase_price', 0);
    }

    public function test_opening_stock_non_batch_non_expiry_product_uses_internal_defaults(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create([
            'product_type' => ProductType::Bmhp,
            'classification' => 'bmhp',
            'uses_batch' => false,
            'uses_expiry' => false,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('opening-stocks.store'), [
                'opening_date' => '2026-07-03',
                'branch_id' => $branch->id,
                'medicine_id' => $medicine->id,
                'unit_id' => $medicine->medicine_unit_id,
                'source' => OpeningStockSource::OpeningBalance->value,
                'quantity' => 8,
                'acquisition_cost' => 5000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.quantity', '8.00');

        $stock = MedicineStock::query()
            ->where('branch_id', $branch->id)
            ->where('medicine_id', $medicine->id)
            ->where('batch_number', ProductGenericSupport::DEFAULT_BATCH_NUMBER)
            ->firstOrFail();

        $this->assertSame(ProductGenericSupport::DEFAULT_EXPIRY_DATE, $stock->expired_at?->toDateString());
        $this->assertSame('8.00', $stock->quantity);
    }

    public function test_master_product_last_purchase_price_uses_latest_valid_purchase_history_only(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $medicine = Medicine::factory()->create(['purchase_price' => 18000]);
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'status' => PurchaseStatus::Received,
            'purchase_number' => 'PO-HIST-001',
            'purchase_date' => '2026-07-02',
            'received_date' => '2026-07-02',
            'received_at' => now(),
        ]);
        $purchaseItem = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'medicine_id' => $medicine->id,
            'unit_price' => 25000,
        ]);

        ProductPriceHistory::query()->create([
            'medicine_id' => $medicine->id,
            'supplier_id' => $supplier->id,
            'purchase_order_id' => $purchase->id,
            'purchase_order_item_id' => $purchaseItem->id,
            'changed_by' => $actor->id,
            'old_purchase_price' => 18000,
            'new_purchase_price' => 25000,
            'recommended_selling_price' => 31250,
            'effective_date' => '2026-07-02',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('opening-stocks.store'), [
                'opening_date' => '2026-07-03',
                'branch_id' => $branch->id,
                'medicine_id' => $medicine->id,
                'unit_id' => $medicine->medicine_unit_id,
                'source' => OpeningStockSource::OpeningBalance->value,
                'batch_number' => 'OPEN-DOES-NOT-PRICE',
                'expired_at' => '2028-01-31',
                'quantity' => 5,
                'acquisition_cost' => 17500,
            ])
            ->assertCreated();

        $this->assertDatabaseCount('product_price_histories', 1);
        $this->assertDatabaseCount('product_suppliers', 0);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $medicine))
            ->assertOk()
            ->assertJsonPath('data.purchase_price', 25000)
            ->assertJsonPath('data.last_purchase_price', 25000)
            ->assertJsonPath('data.last_purchase_price_source.product_price_history_id', ProductPriceHistory::query()->firstOrFail()->id);
    }

    public function test_product_datatable_renders_last_purchase_column_as_html_from_purchase_history(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create(['name' => 'Supplier Trace']);
        $medicine = Medicine::factory()->create(['name' => 'Trace Product', 'purchase_price' => 0]);
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'status' => PurchaseStatus::Received,
            'purchase_number' => 'PO-TRACE-001',
            'purchase_date' => '2026-07-01',
            'received_at' => now(),
        ]);
        $purchaseItem = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'medicine_id' => $medicine->id,
            'unit_price' => 22000,
        ]);

        ProductPriceHistory::query()->create([
            'medicine_id' => $medicine->id,
            'supplier_id' => $supplier->id,
            'purchase_order_id' => $purchase->id,
            'purchase_order_item_id' => $purchaseItem->id,
            'changed_by' => $actor->id,
            'new_purchase_price' => 22000,
            'recommended_selling_price' => 27500,
            'effective_date' => '2026-07-01',
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk();

        $label = $response->json('data.0.purchase_price_label');

        $this->assertIsString($label);
        $this->assertStringContainsString('<div', $label);
        $this->assertStringContainsString('Supplier Trace', $label);
        $this->assertStringNotContainsString('&lt;div', $label);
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
