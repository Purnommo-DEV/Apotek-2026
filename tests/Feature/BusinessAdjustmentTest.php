<?php

namespace Tests\Feature;

use App\Enums\SalePaymentMethod;
use App\Enums\TaxClass;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\CustomerType;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Foundation\TaxEngine;
use App\Services\Master\PurchaseService;
use App\Services\Master\SaleService;
use App\Services\System\SystemSettingService;
use Database\Seeders\BusinessAdjustmentSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_adjustment_seeder_registers_policy_foundation(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, BusinessAdjustmentSeeder::class]);

        $this->assertDatabaseHas('customer_types', [
            'code' => 'UMUM',
            'is_default' => true,
        ]);
        $this->assertDatabaseHas('customer_types', [
            'code' => 'MEMBER',
            'default_discount_percent' => 3,
        ]);
        $this->assertDatabaseHas('approval_matrices', [
            'action' => 'stock-minus',
            'is_active' => true,
        ]);

        $values = app(SystemSettingService::class)->values();

        $this->assertSame('approval', $values['stock_minus_policy']);
        $this->assertSame('recommendation', $values['selling_price_policy']);
        $this->assertSame('1', $values['enable_multi_supplier']);
        $this->assertSame('1', $values['enable_customer_type']);
        $this->assertSame('1', $values['enable_tax_override']);
        $this->assertSame('2', $values['tax_decimal_precision']);
    }

    public function test_receiving_purchase_records_supplier_price_history_and_updates_automatic_price(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'selling_price_policy')->update(['value' => 'automatic']);

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create([
            'lead_time_days' => 3,
            'is_favorite' => true,
            'priority_score' => 10,
        ]);
        $medicine = Medicine::factory()->create([
            'purchase_price' => 10000,
            'selling_price' => 12500,
            'tax_percent' => 0,
            'tax_class' => TaxClass::NonTaxable->value,
        ]);

        $purchase = app(PurchaseService::class)->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'purchase_number' => 'PO-BA-001',
            'purchase_date' => '2026-07-01',
            'notes' => 'Business adjustment price test.',
            'items' => [[
                'medicine_id' => $medicine->id,
                'batch_number' => 'BA-001',
                'expired_at' => '2027-07-01',
                'quantity' => 10,
                'unit_price' => 12000,
                'discount_percent' => 0,
                'tax_percent' => 0,
                'notes' => 'Harga beli baru.',
            ]],
        ], $actor);

        app(PurchaseService::class)->receive($purchase, [
            'notes' => 'Barang diterima dan harga dicatat.',
        ], $actor);

        $this->assertDatabaseHas('product_price_histories', [
            'medicine_id' => $medicine->id,
            'supplier_id' => $supplier->id,
            'purchase_order_id' => $purchase->id,
            'new_purchase_price' => 12000,
            'recommended_selling_price' => 15000,
            'changed_by' => $actor->id,
        ]);
        $this->assertDatabaseHas('product_suppliers', [
            'medicine_id' => $medicine->id,
            'supplier_id' => $supplier->id,
            'last_purchase_price' => 12000,
            'average_purchase_price' => 12000,
            'lowest_purchase_price' => 12000,
            'lead_time_days' => 3,
            'is_favorite' => true,
            'priority_score' => 10,
            'status' => 'active',
        ]);

        $medicine->refresh();

        $this->assertSame('12000.00', $medicine->purchase_price);
        $this->assertSame('15000.00', $medicine->selling_price);
        $this->assertSame('25.00', $medicine->margin_percent);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchases.products.supplier-comparison', ['medicine' => $medicine]))
            ->assertOk()
            ->assertJsonPath('data.0.supplier_id', $supplier->id)
            ->assertJsonPath('data.0.last_purchase_price', '12000.00')
            ->assertJsonPath('data.0.lead_time_days', 3)
            ->assertJsonPath('data.0.is_favorite', true);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchases.products.price-history', ['medicine' => $medicine]))
            ->assertOk()
            ->assertJsonPath('data.0.supplier_id', $supplier->id)
            ->assertJsonPath('data.0.purchase_number', 'PO-BA-001')
            ->assertJsonPath('data.0.new_purchase_price', '12000.00')
            ->assertJsonPath('data.0.recommended_selling_price', '15000.00');
    }

    public function test_purchase_tax_policy_respects_supplier_pkp_and_include_tax(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'default_purchase_tax_policy')->update(['value' => 'include']);
        SystemSetting::query()->where('key', 'default_tax_rate')->update(['value' => '11']);
        SystemSetting::query()->where('key', 'default_purchase_tax_percent')->update(['value' => '99']);

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create();
        $pkpSupplier = Supplier::factory()->create(['is_pkp' => true]);
        $nonPkpSupplier = Supplier::factory()->create(['is_pkp' => false]);

        $pkpPurchase = app(PurchaseService::class)->create([
            'branch_id' => $branch->id,
            'supplier_id' => $pkpSupplier->id,
            'purchase_number' => 'PO-TAX-001',
            'purchase_date' => '2026-07-01',
            'items' => [[
                'medicine_id' => $medicine->id,
                'batch_number' => 'TAX-001',
                'expired_at' => '2027-07-01',
                'quantity' => 1,
                'unit_price' => 11100,
                'discount_percent' => 0,
                'notes' => null,
            ]],
        ], $actor);

        $nonPkpPurchase = app(PurchaseService::class)->create([
            'branch_id' => $branch->id,
            'supplier_id' => $nonPkpSupplier->id,
            'purchase_number' => 'PO-TAX-002',
            'purchase_date' => '2026-07-01',
            'items' => [[
                'medicine_id' => $medicine->id,
                'batch_number' => 'TAX-002',
                'expired_at' => '2027-07-01',
                'quantity' => 1,
                'unit_price' => 11100,
                'discount_percent' => 0,
                'notes' => null,
            ]],
        ], $actor);

        $pkpItem = $pkpPurchase->items()->firstOrFail();
        $nonPkpItem = $nonPkpPurchase->items()->firstOrFail();

        $this->assertSame('11.00', $pkpItem->tax_percent);
        $this->assertSame('1100.00', $pkpItem->tax_amount);
        $this->assertSame('11100.00', $pkpItem->line_total);
        $this->assertSame('0.00', $nonPkpItem->tax_percent);
        $this->assertSame('0.00', $nonPkpItem->tax_amount);
        $this->assertSame('11100.00', $nonPkpItem->line_total);
    }

    public function test_tax_engine_uses_system_setting_and_tax_class_not_legacy_product_percent(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'default_tax_rate')->update(['value' => '12']);
        SystemSetting::query()->where('key', 'default_purchase_tax_policy')->update(['value' => 'exclude']);
        SystemSetting::query()->where('key', 'default_purchase_tax_percent')->update(['value' => '5']);
        SystemSetting::query()->where('key', 'default_sales_tax_policy')->update(['value' => 'exclude']);
        SystemSetting::query()->where('key', 'default_sales_tax_percent')->update(['value' => '6']);
        SystemSetting::query()->where('key', 'enable_purchase_tax')->update(['value' => '1']);
        SystemSetting::query()->where('key', 'enable_sales_tax')->update(['value' => '1']);

        $engine = app(TaxEngine::class);
        $supplier = Supplier::factory()->create(['is_pkp' => true, 'default_tax_mode' => 'exclude']);
        $taxable = Medicine::factory()->create([
            'tax_class' => TaxClass::Taxable->value,
            'tax_percent' => 0,
        ]);
        $nonTax = Medicine::factory()->create([
            'tax_class' => TaxClass::NonTaxable->value,
            'tax_percent' => 99,
        ]);

        $purchaseTax = $engine->purchaseLine($taxable, $supplier, 100000);
        $saleTax = $engine->saleLine($taxable, 100000);
        $legacyProductTax = $engine->purchaseLine($nonTax, $supplier, 100000);

        $this->assertSame(12.0, $purchaseTax['tax_percent']);
        $this->assertSame(12000.0, $purchaseTax['tax_amount']);
        $this->assertSame(12.0, $saleTax['tax_percent']);
        $this->assertSame(12000.0, $saleTax['tax_amount']);
        $this->assertSame(0.0, $legacyProductTax['tax_percent']);
        $this->assertSame(0.0, $legacyProductTax['tax_amount']);

        SystemSetting::query()->where('key', 'enable_purchase_tax')->update(['value' => '0']);
        SystemSetting::query()->where('key', 'enable_sales_tax')->update(['value' => '0']);

        $disabledEngine = app(TaxEngine::class);

        $this->assertSame(0.0, $disabledEngine->purchaseLine($taxable, $supplier, 100000)['tax_percent']);
        $this->assertSame(0.0, $disabledEngine->saleLine($taxable, 100000)['tax_percent']);
    }

    public function test_tax_engine_honors_override_flag_and_decimal_precision(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'default_tax_rate')->update(['value' => '12.34']);
        SystemSetting::query()->where('key', 'default_purchase_tax_policy')->update(['value' => 'exclude']);
        SystemSetting::query()->where('key', 'enable_purchase_tax')->update(['value' => '1']);
        SystemSetting::query()->where('key', 'enable_tax_override')->update(['value' => '0']);
        SystemSetting::query()->where('key', 'tax_decimal_precision')->update(['value' => '4']);

        $supplier = Supplier::factory()->create([
            'is_pkp' => true,
            'default_tax_mode' => 'include',
        ]);
        $medicine = Medicine::factory()->create([
            'tax_class' => TaxClass::Taxable->value,
            'tax_percent' => 99,
        ]);

        $tax = app(TaxEngine::class)->purchaseLine($medicine, $supplier, 100.01);

        $this->assertSame('exclude', $tax['tax_mode']);
        $this->assertSame(12.34, $tax['tax_percent']);
        $this->assertSame(100.01, $tax['tax_base']);
        $this->assertSame(12.3412, $tax['tax_amount']);
        $this->assertSame(112.35, $tax['line_total']);
    }

    public function test_purchase_tax_preview_uses_tax_engine_snapshot(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'default_tax_rate')->update(['value' => '12']);
        SystemSetting::query()->where('key', 'default_purchase_tax_policy')->update(['value' => 'exclude']);

        $actor = $this->superAdmin();
        $supplier = Supplier::factory()->create(['is_pkp' => true, 'default_tax_mode' => 'exclude']);
        $medicine = Medicine::factory()->create([
            'tax_class' => TaxClass::Taxable->value,
            'tax_percent' => 0,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.tax-preview'), [
                'supplier_id' => $supplier->id,
                'items' => [[
                    'row_index' => 0,
                    'medicine_id' => $medicine->id,
                    'quantity' => 1,
                    'unit_price' => 100000,
                    'discount_percent' => 0,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.tax_base_total', 100000)
            ->assertJsonPath('data.tax_total', 12000)
            ->assertJsonPath('data.grand_total', 112000)
            ->assertJsonPath('data.items.0.tax_percent', 12)
            ->assertJsonPath('data.items.0.tax_mode', 'exclude');
    }

    public function test_sales_tax_preview_uses_tax_engine_snapshot(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'default_tax_rate')->update(['value' => '12']);
        SystemSetting::query()->where('key', 'default_sales_tax_policy')->update(['value' => 'exclude']);

        $actor = $this->superAdmin();
        $medicine = Medicine::factory()->create([
            'tax_class' => TaxClass::Taxable->value,
            'tax_percent' => 0,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.tax-preview'), [
                'items' => [[
                    'row_index' => 0,
                    'medicine_id' => $medicine->id,
                    'quantity' => 2,
                    'unit_price' => 50000,
                    'discount_percent' => 0,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.tax_base_total', 100000)
            ->assertJsonPath('data.tax_total', 12000)
            ->assertJsonPath('data.grand_total', 112000)
            ->assertJsonPath('data.items.0.tax_percent', 12)
            ->assertJsonPath('data.items.0.tax_mode', 'exclude');
    }

    public function test_sale_uses_customer_type_price_when_unit_price_is_omitted(): void
    {
        app(SystemSettingService::class)->seedDefaults();

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $patient = Patient::factory()->create();
        $customerType = CustomerType::query()->create([
            'code' => 'MEMBER',
            'name' => 'Member',
            'default_discount_percent' => 10,
            'is_default' => false,
            'is_active' => true,
        ]);
        $medicine = Medicine::factory()->create([
            'selling_price' => 10000,
            'tax_percent' => 0,
            'tax_class' => TaxClass::NonTaxable->value,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 5,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $sale = app(SaleService::class)->create([
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'customer_type_id' => $customerType->id,
            'prescription_id' => null,
            'cash_session_id' => null,
            'sale_number' => 'SL-BA-001',
            'sale_date' => '2026-07-01 10:00:00',
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 9000,
            'notes' => 'Customer type pricing.',
            'items' => [[
                'medicine_id' => $medicine->id,
                'quantity' => 1,
                'discount_percent' => 0,
                'tax_percent' => 0,
                'notes' => 'Harga otomatis dari tipe pelanggan.',
            ]],
        ], $actor);

        $item = $sale->items()->firstOrFail();

        $this->assertSame($customerType->id, $sale->customer_type_id);
        $this->assertSame('9000.00', $item->unit_price);
        $this->assertSame('9000.00', $sale->grand_total);
    }

    public function test_sale_can_follow_allow_stock_minus_policy(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'stock_minus_policy')->update(['value' => 'allow']);

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $patient = Patient::factory()->create();
        $medicine = Medicine::factory()->create([
            'selling_price' => 10000,
            'tax_percent' => 0,
            'tax_class' => TaxClass::NonTaxable->value,
        ]);
        $stock = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 1,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $sale = app(SaleService::class)->create([
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'customer_type_id' => null,
            'prescription_id' => null,
            'cash_session_id' => null,
            'sale_number' => 'SL-MINUS-001',
            'sale_date' => '2026-07-01 11:00:00',
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 30000,
            'notes' => 'Stock minus policy allow.',
            'items' => [[
                'medicine_id' => $medicine->id,
                'quantity' => 3,
                'unit_price' => 10000,
                'discount_percent' => 0,
                'tax_percent' => 0,
                'notes' => 'Kebutuhan lebih besar dari stok.',
            ]],
        ], $actor);

        $stock->refresh();
        $minusStock = MedicineStock::query()
            ->where('branch_id', $branch->id)
            ->where('medicine_id', $medicine->id)
            ->where('batch_number', 'STOCK-MINUS')
            ->firstOrFail();

        $this->assertSame('30000.00', $sale->grand_total);
        $this->assertSame('0.00', $stock->quantity);
        $this->assertSame('-2.00', $minusStock->quantity);
        $this->assertSame(2, $sale->items()->count());
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $minusStock->id,
            'movement_type' => 'sale',
            'reference_number' => 'SL-MINUS-001',
            'quantity_before' => 0,
            'quantity_change' => -2,
            'quantity_after' => -2,
        ]);
    }

    public function test_prescription_policy_rejects_restricted_product_without_prescription(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'prescription_policy')->update(['value' => 'reject']);

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $patient = Patient::factory()->create();
        $medicine = Medicine::factory()->create([
            'classification' => 'antibiotik',
            'requires_prescription' => true,
            'selling_price' => 10000,
            'tax_percent' => 0,
            'tax_class' => TaxClass::NonTaxable->value,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 5,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), [
                'branch_id' => $branch->id,
                'patient_id' => $patient->id,
                'prescription_id' => null,
                'cash_session_id' => null,
                'sale_number' => 'SL-RX-001',
                'sale_date' => '2026-07-01 12:00:00',
                'payment_method' => SalePaymentMethod::Cash->value,
                'paid_amount' => 10000,
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'quantity' => 1,
                    'unit_price' => 10000,
                    'discount_percent' => 0,
                    'tax_percent' => 0,
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.medicine_id');
    }

    public function test_prescription_policy_approval_creates_pending_sale_request_then_approves(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'prescription_policy')->update(['value' => 'approval']);

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $patient = Patient::factory()->create();
        $medicine = Medicine::factory()->create([
            'classification' => 'psikotropika',
            'requires_prescription' => true,
            'selling_price' => 10000,
            'tax_percent' => 0,
            'tax_class' => TaxClass::NonTaxable->value,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 5,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), [
                'branch_id' => $branch->id,
                'patient_id' => $patient->id,
                'transaction_type' => 'non_prescription',
                'prescription_id' => null,
                'cash_session_id' => null,
                'sale_number' => 'SL-RX-APP-001',
                'sale_date' => '2026-07-01 13:00:00',
                'payment_method' => SalePaymentMethod::Cash->value,
                'paid_amount' => 10000,
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'quantity' => 1,
                    'unit_price' => 10000,
                    'discount_percent' => 0,
                    'tax_percent' => 0,
                ]],
            ])
            ->assertAccepted()
            ->assertJsonPath('data.module', 'sales')
            ->assertJsonPath('data.action', 'prescription-product')
            ->assertJsonPath('data.status', 'pending');

        $approval = ApprovalRequest::query()
            ->where('module', 'sales')
            ->where('action', 'prescription-product')
            ->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.approvals.approve', ['approvalRequest' => $approval]), [
                'approval_notes' => 'Produk wajib resep disetujui.',
            ])
            ->assertOk()
            ->assertJsonPath('data.sale_number', 'SL-RX-APP-001');

        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'approved',
            'approved_by' => $actor->id,
        ]);
        $this->assertDatabaseHas('sales', [
            'sale_number' => 'SL-RX-APP-001',
        ]);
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
