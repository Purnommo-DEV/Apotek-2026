<?php

namespace Tests\Feature;

use App\Enums\OpeningStockSource;
use App\Enums\PurchaseStatus;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\OpeningStock;
use App\Models\ProductPriceHistory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Foundation\PricingEngine;
use App\Services\Master\OpeningStockService;
use App\Services\Master\PurchaseService;
use App\Services\System\SystemSettingService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CostReferenceEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_stock_becomes_cost_reference_without_creating_purchase_history(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
        $medicine = Medicine::factory()->create(['purchase_price' => 18000]);

        $this->createOpeningStock($actor, $branch, $warehouse, $medicine, 18000);

        $this->assertDatabaseCount('product_price_histories', 0);
        $this->assertDatabaseCount('product_suppliers', 0);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $medicine))
            ->assertOk();

        $this->assertSame('opening_stock', $response->json('data.cost_reference.source'));
        $this->assertEquals(18000, $response->json('data.cost_reference.value'));
        $this->assertSame(0, $response->json('data.last_purchase_price'));
    }

    public function test_cost_reference_priority_is_purchase_then_opening_stock_then_manual_then_none(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
        $supplier = Supplier::factory()->create();
        $medicine = Medicine::factory()->create([
            'purchase_price' => 0,
            'manual_cost_reference' => 15000,
            'manual_cost_reference_notes' => 'Referensi awal manual.',
        ]);
        $emptyMedicine = Medicine::factory()->create([
            'purchase_price' => 0,
            'manual_cost_reference' => null,
        ]);

        $manualResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $medicine))
            ->assertOk();

        $this->assertSame('manual', $manualResponse->json('data.cost_reference.source'));
        $this->assertEquals(15000, $manualResponse->json('data.cost_reference.value'));
        $this->assertSame('Lihat Riwayat Manual', $manualResponse->json('data.cost_reference.action_label'));

        $noneResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $emptyMedicine))
            ->assertOk();

        $this->assertSame('none', $noneResponse->json('data.cost_reference.source'));
        $this->assertNull($noneResponse->json('data.cost_reference.value'));
        $this->assertSame('Lihat Detail', $noneResponse->json('data.cost_reference.action_label'));

        $this->createOpeningStock($actor, $branch, $warehouse, $medicine, 18000);

        $openingResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $medicine))
            ->assertOk();

        $this->assertSame('opening_stock', $openingResponse->json('data.cost_reference.source'));
        $this->assertEquals(18000, $openingResponse->json('data.cost_reference.value'));
        $this->assertSame('Buka Saldo Awal Stok', $openingResponse->json('data.cost_reference.action_label'));

        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'status' => PurchaseStatus::Received,
            'purchase_number' => 'PO-COST-001',
            'purchase_date' => '2026-07-03',
            'received_date' => '2026-07-03',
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
            'new_purchase_price' => 25000,
            'recommended_selling_price' => 31250,
            'effective_date' => '2026-07-03',
        ]);

        $purchaseResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $medicine))
            ->assertOk();

        $this->assertSame('purchase_history', $purchaseResponse->json('data.cost_reference.source'));
        $this->assertEquals(25000, $purchaseResponse->json('data.cost_reference.value'));
        $this->assertEquals(25000, $purchaseResponse->json('data.last_purchase_price'));
        $this->assertSame('Lihat Faktur', $purchaseResponse->json('data.cost_reference.action_label'));
    }

    public function test_automatic_pricing_follows_active_cost_reference_and_manual_policy_does_not(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'selling_price_policy')->update(['value' => 'automatic']);

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
        $supplier = Supplier::factory()->create();
        $medicine = Medicine::factory()->create([
            'purchase_price' => 0,
            'selling_price' => 0,
            'margin_percent' => 0,
        ]);

        $this->createOpeningStock($actor, $branch, $warehouse, $medicine, 18000);

        $medicine->refresh();
        $this->assertSame('0.00', $medicine->purchase_price);
        $this->assertSame('25000.00', $medicine->selling_price);
        $this->assertSame('25.00', $medicine->margin_percent);

        $purchase = app(PurchaseService::class)->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'purchase_number' => 'PO-COST-AUTO-001',
            'purchase_date' => '2026-07-03',
            'items' => [[
                'medicine_id' => $medicine->id,
                'batch_number' => 'AUTO-001',
                'expired_at' => '2027-07-03',
                'quantity' => 5,
                'unit_price' => 20000,
                'discount_percent' => 0,
            ]],
        ], $actor);

        app(PurchaseService::class)->receive($purchase, ['notes' => 'Penerimaan pertama.'], $actor);

        $medicine->refresh();
        $this->assertSame('20000.00', $medicine->purchase_price);
        $this->assertSame('27800.00', $medicine->selling_price);
        $this->assertSame('25.00', $medicine->margin_percent);

        SystemSetting::query()->where('key', 'selling_price_policy')->update(['value' => 'manual']);
        $manualMedicine = Medicine::factory()->create([
            'purchase_price' => 0,
            'selling_price' => 19999,
            'margin_percent' => 11,
        ]);

        $this->createOpeningStock($actor, $branch, $warehouse, $manualMedicine, 30000);

        $manualMedicine->refresh();
        $this->assertSame('19999.00', $manualMedicine->selling_price);
        $this->assertSame('11.00', $manualMedicine->margin_percent);
    }

    public function test_pricing_simulation_uses_cost_reference_tax_margin_and_rounding(): void
    {
        app(SystemSettingService::class)->seedDefaults();

        $actor = $this->superAdmin();
        $medicine = Medicine::factory()->create([
            'purchase_price' => 0,
            'manual_cost_reference' => 17500,
            'selling_price' => 0,
            'margin_percent' => 25,
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $medicine))
            ->assertOk();

        $this->assertSame('manual', $response->json('data.cost_reference.source'));
        $this->assertEquals(17500, $response->json('data.pricing_simulation.cost_reference'));
        $this->assertEquals(1925, $response->json('data.pricing_simulation.tax_amount'));
        $this->assertEquals(4856.25, $response->json('data.pricing_simulation.margin_amount'));
        $this->assertEquals(24281.25, $response->json('data.pricing_simulation.raw_price'));
        $this->assertEquals(24300, $response->json('data.pricing_simulation.rounded_price'));
        $this->assertCount(1, $response->json('data.pricing_timeline'));
        $this->assertTrue($response->json('data.pricing_timeline.0.is_current'));
    }

    public function test_pricing_engine_uses_system_setting_default_margin_by_classification(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'default_margin_vitamin')->update(['value' => '45']);

        $medicine = Medicine::factory()->create([
            'classification' => 'vitamin',
            'manual_cost_reference' => 10000,
        ]);

        $simulation = app(PricingEngine::class)->simulate($medicine, 10000, null);

        $this->assertEquals(45, $simulation['margin_percent']);
        $this->assertEquals(4995, $simulation['margin_amount']);
        $this->assertEquals(16095, $simulation['raw_price']);
        $this->assertEquals(16100, $simulation['rounded_price']);
    }

    public function test_pricing_simulation_endpoint_uses_latest_system_setting_through_pricing_engine(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'default_tax_rate')->update(['value' => '12']);
        SystemSetting::query()->where('key', 'default_margin_vitamin')->update(['value' => '45']);

        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('products.pricing-simulation'), [
                'classification' => 'vitamin',
                'tax_class' => 'taxable',
                'cost_reference_value' => 10000,
                'margin_mode' => 'auto',
                'margin_percent' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('data.margin_mode', 'auto')
            ->assertJsonPath('data.margin_percent', 45)
            ->assertJsonPath('data.tax_percent', 12)
            ->assertJsonPath('data.tax_amount', 1200)
            ->assertJsonPath('data.margin_amount', 5040)
            ->assertJsonPath('data.raw_price', 16240)
            ->assertJsonPath('data.rounded_price', 16200);
    }

    public function test_pricing_simulation_endpoint_preserves_margin_override_when_classification_changes(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'default_margin_kosmetik')->update(['value' => '40']);

        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('products.pricing-simulation'), [
                'classification' => 'kosmetik',
                'tax_class' => 'taxable',
                'cost_reference_value' => 10000,
                'margin_mode' => 'override',
                'margin_percent' => 33.33,
            ])
            ->assertOk()
            ->assertJsonPath('data.margin_mode', 'override')
            ->assertJsonPath('data.margin_percent', 33.33)
            ->assertJsonPath('data.margin_mode_label', 'Override');
    }

    public function test_master_product_frontend_does_not_contain_pricing_business_formula(): void
    {
        $script = file_get_contents(public_path('js/modules/medicine.js'));

        foreach ([
            'function calculatePricingSimulation',
            'function taxSnapshot',
            'function roundPrice',
            'function roundTax',
            'function recalculateMargin',
            'defaultMarginForClassification',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $script);
        }
    }

    public function test_cost_reference_rolls_back_to_previous_purchase_when_latest_purchase_is_deleted(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $medicine = Medicine::factory()->create([
            'purchase_price' => 0,
            'selling_price' => 0,
        ]);

        $this->receivePurchaseForPrice($actor, $branch, $supplier, $medicine, 12000, '2026-07-01');
        $latestPurchase = $this->receivePurchaseForPrice($actor, $branch, $supplier, $medicine, 18200, '2026-07-02');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $medicine))
            ->assertOk()
            ->assertJsonPath('data.cost_reference.source', 'purchase_history')
            ->assertJsonPath('data.cost_reference.value', 18200);

        $latestPurchase->delete();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $medicine))
            ->assertOk()
            ->assertJsonPath('data.cost_reference.source', 'purchase_history')
            ->assertJsonPath('data.cost_reference.value', 12000);
    }

    public function test_cancelled_purchase_history_is_ignored_by_cost_reference(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $medicine = Medicine::factory()->create([
            'purchase_price' => 0,
            'manual_cost_reference' => 11000,
        ]);

        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'status' => PurchaseStatus::Cancelled,
            'purchase_number' => 'PO-CANCELLED-HISTORY',
            'purchase_date' => '2026-07-02',
        ]);
        $purchaseItem = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'medicine_id' => $medicine->id,
            'unit_price' => 30000,
        ]);
        ProductPriceHistory::query()->create([
            'medicine_id' => $medicine->id,
            'supplier_id' => $supplier->id,
            'purchase_order_id' => $purchase->id,
            'purchase_order_item_id' => $purchaseItem->id,
            'changed_by' => $actor->id,
            'new_purchase_price' => 30000,
            'recommended_selling_price' => 37500,
            'effective_date' => '2026-07-02',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $medicine))
            ->assertOk()
            ->assertJsonPath('data.cost_reference.source', 'manual')
            ->assertJsonPath('data.cost_reference.value', 11000);
    }

    public function test_opening_stock_delete_falls_back_to_manual_cost_reference(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
        $medicine = Medicine::factory()->create([
            'purchase_price' => 0,
            'manual_cost_reference' => 9000,
        ]);
        $openingStock = $this->createOpeningStock($actor, $branch, $warehouse, $medicine, 15000);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $medicine))
            ->assertOk()
            ->assertJsonPath('data.cost_reference.source', 'opening_stock')
            ->assertJsonPath('data.cost_reference.value', 15000);

        $openingStock->delete();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $medicine))
            ->assertOk()
            ->assertJsonPath('data.cost_reference.source', 'manual')
            ->assertJsonPath('data.cost_reference.value', 9000);
    }

    public function test_saved_margin_override_is_used_after_classification_changes(): void
    {
        $actor = $this->superAdmin();
        $medicine = Medicine::factory()->create([
            'classification' => 'obat_bebas',
            'manual_cost_reference' => 10000,
            'margin_percent' => 33.33,
            'margin_mode' => 'override',
        ]);

        $medicine->forceFill(['classification' => 'kosmetik'])->save();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.show', $medicine))
            ->assertOk()
            ->assertJsonPath('data.margin_mode', 'override')
            ->assertJsonPath('data.margin_percent', 33.33)
            ->assertJsonPath('data.pricing_simulation.margin_percent', 33.33);
    }

    public function test_tax_setting_change_updates_pricing_simulation(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'default_tax_rate')->update(['value' => '12']);

        $medicine = Medicine::factory()->create([
            'classification' => 'produk_lainnya',
            'manual_cost_reference' => 10000,
        ]);

        $simulation = app(PricingEngine::class)->simulate($medicine, 10000, null);

        $this->assertEquals(12, $simulation['tax_percent']);
        $this->assertEquals(1200, $simulation['tax_amount']);
        $this->assertEquals(2800, $simulation['margin_amount']);
        $this->assertEquals(14000, $simulation['rounded_price']);
    }

    public function test_manual_pricing_policy_keeps_selling_price_when_purchase_changes(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'selling_price_policy')->update(['value' => 'manual']);

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $medicine = Medicine::factory()->create([
            'purchase_price' => 0,
            'selling_price' => 12345,
            'margin_percent' => 10,
        ]);

        $this->receivePurchaseForPrice($actor, $branch, $supplier, $medicine, 20000, '2026-07-03');

        $medicine->refresh();
        $this->assertSame('20000.00', $medicine->purchase_price);
        $this->assertSame('12345.00', $medicine->selling_price);
        $this->assertSame('10.00', $medicine->margin_percent);
    }

    public function test_recommendation_pricing_policy_updates_recommendation_without_overwriting_selling_price(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'selling_price_policy')->update(['value' => 'recommendation']);

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $medicine = Medicine::factory()->create([
            'purchase_price' => 0,
            'selling_price' => 12345,
            'margin_percent' => 10,
        ]);

        $this->receivePurchaseForPrice($actor, $branch, $supplier, $medicine, 20000, '2026-07-03');

        $medicine->refresh();
        $history = ProductPriceHistory::query()->where('medicine_id', $medicine->id)->latest('id')->firstOrFail();

        $this->assertSame('20000.00', $medicine->purchase_price);
        $this->assertSame('12345.00', $medicine->selling_price);
        $this->assertSame('27800.00', $history->recommended_selling_price);
    }

    public function test_automatic_pricing_policy_overwrites_selling_price_when_purchase_changes(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'selling_price_policy')->update(['value' => 'automatic']);

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $medicine = Medicine::factory()->create([
            'purchase_price' => 0,
            'selling_price' => 12345,
            'margin_percent' => 10,
        ]);

        $this->receivePurchaseForPrice($actor, $branch, $supplier, $medicine, 20000, '2026-07-03');

        $medicine->refresh();
        $this->assertSame('20000.00', $medicine->purchase_price);
        $this->assertSame('27800.00', $medicine->selling_price);
        $this->assertSame('25.00', $medicine->margin_percent);
    }

    private function createOpeningStock(User $actor, Branch $branch, Warehouse $warehouse, Medicine $medicine, float $acquisitionCost): OpeningStock
    {
        return app(OpeningStockService::class)->create([
            'opening_date' => '2026-07-03',
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'medicine_id' => $medicine->id,
            'unit_id' => $medicine->medicine_unit_id,
            'source' => OpeningStockSource::OpeningBalance->value,
            'batch_number' => 'OPEN-'.$medicine->id.'-'.(int) $acquisitionCost,
            'expired_at' => '2027-12-31',
            'quantity' => 10,
            'acquisition_cost' => $acquisitionCost,
            'notes' => 'Saldo awal.',
        ], $actor);
    }

    private function receivePurchaseForPrice(
        User $actor,
        Branch $branch,
        Supplier $supplier,
        Medicine $medicine,
        float $unitPrice,
        string $purchaseDate
    ): PurchaseOrder {
        $purchase = app(PurchaseService::class)->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'purchase_number' => 'PO-EDD-'.$medicine->id.'-'.str_replace('-', '', $purchaseDate).'-'.(int) $unitPrice,
            'purchase_date' => $purchaseDate,
            'items' => [[
                'medicine_id' => $medicine->id,
                'batch_number' => 'EDD-'.$medicine->id.'-'.(int) $unitPrice,
                'expired_at' => '2027-12-31',
                'quantity' => 5,
                'unit_price' => $unitPrice,
                'discount_percent' => 0,
            ]],
        ], $actor);

        return app(PurchaseService::class)->receive($purchase, ['notes' => 'Regression EDD-001 purchase.'], $actor);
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
