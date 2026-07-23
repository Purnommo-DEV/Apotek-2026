<?php

namespace Tests\Feature;

use App\Enums\PrescriptionStatus;
use App\Enums\ProductType;
use App\Enums\SalePaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Enums\TaxClass;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\CustomerType;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\MedicineUnitConversion;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\ProductPrice;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Foundation\PricingEngine;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_sale_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('sales.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_sale_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('sales.index'))
            ->assertOk()
            ->assertSee('data-pos-products', false)
            ->assertSee('data-sale-form', false)
            ->assertSee('pos-workspace-grid', false)
            ->assertSee('pos-next-workspace', false)
            ->assertSee('pos-mode-workspace', false)
            ->assertSee('pos-final-workspace', false)
            ->assertSee('app-sidebar-pos-mode', false)
            ->assertSee('data-pos-layout="enterprise-pos-mode-60-40"', false)
            ->assertSee('data-pos-region="toolbar"', false)
            ->assertSee('data-pos-region="summary"', false)
            ->assertSee('data-pos-region="operations"', false)
            ->assertSee('pos-checkout-content', false)
            ->assertSee('Ringkasan operasional kasir')
            ->assertSee('Keranjang masih kosong')
            ->assertSee('BAYAR SEKARANG')
            ->assertSee('Simpan Draf')
            ->assertSee('data-sale-print', false)
            ->assertSee('Riwayat Transaksi Hari Ini')
            ->assertSee('Retur Pelanggan')
            ->assertSee('Informasi Operasional')
            ->assertSee('Produk Hampir Habis')
            ->assertSee('Pantauan Kedaluwarsa')
            ->assertSee('data-pricing-approval-warning', false)
            ->assertSee('Ambang persetujuan diskon belum dikonfigurasi')
            ->assertSee('Jumlah / Total Qty')
            ->assertDontSee('id="pos-transaction-history" open', false)
            ->assertDontSee('data-page-intro', false)
            ->assertDontSee('data-sale-modal', false);
    }

    public function test_preloaded_customer_price_context_does_not_repeat_database_queries(): void
    {
        $customerType = CustomerType::query()->create([
            'code' => 'UAT-PRELOADED',
            'name' => 'UAT Preloaded',
            'default_discount_percent' => 5,
            'is_default' => false,
            'is_active' => true,
        ]);
        $medicine = Medicine::factory()->create(['selling_price' => 10000]);
        ProductPrice::query()->create([
            'medicine_id' => $medicine->id,
            'customer_type_id' => $customerType->id,
            'price' => 8000,
            'discount_percent' => 0,
            'is_active' => true,
        ]);
        $medicine->load('prices');
        $pricingEngine = app(PricingEngine::class);

        $this->assertSame(8000.0, $pricingEngine->sellingPriceFor($medicine, $customerType));

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->assertSame(8000.0, $pricingEngine->sellingPriceFor($medicine, $customerType));
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }

        $this->assertCount(0, $queries);
    }

    public function test_sale_can_be_created_and_reduces_stock_with_stock_movement(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $cashSession = CashSession::factory()->create([
            'branch_id' => $references['branch']->id,
            'expected_cash' => 0,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references, [
                'cash_session_id' => $cashSession->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.sale_number', 'SL-000001')
            ->assertJsonPath('data.status', SaleStatus::Paid->value)
            ->assertJsonPath('data.grand_total', '20000.00')
            ->assertJsonPath('data.change_amount', '0.00');

        $sale = Sale::query()->where('sale_number', 'SL-000001')->firstOrFail();
        $references['stock']->refresh();
        $cashSession->refresh();

        $this->assertSame('3.00', $references['stock']->quantity);
        $this->assertSame('20000.00', $cashSession->expected_cash);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $references['stock']->id,
            'movement_type' => StockMovementType::Sale->value,
            'reference_number' => 'SL-000001',
            'quantity_before' => 5,
            'quantity_change' => -2,
            'quantity_after' => 3,
        ]);
        $this->assertSame(1, $sale->items()->count());
    }

    public function test_sale_with_insufficient_stock_waits_for_approval_then_can_be_approved(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references, [
                'items' => [
                    $this->itemPayload($references, [
                        'quantity' => 99,
                    ]),
                ],
                'paid_amount' => 2000000,
            ]))
            ->assertAccepted()
            ->assertJsonPath('data.module', 'inventory')
            ->assertJsonPath('data.action', 'stock-minus')
            ->assertJsonPath('data.status', 'pending');

        $references['stock']->refresh();
        $this->assertSame('5.00', $references['stock']->quantity);
        $this->assertDatabaseMissing('sales', ['sale_number' => 'SL-000001']);

        $approval = ApprovalRequest::query()
            ->where('module', 'inventory')
            ->where('action', 'stock-minus')
            ->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.approvals.approve', ['approvalRequest' => $approval]), [
                'approval_notes' => 'Stock minus disetujui.',
            ])
            ->assertOk()
            ->assertJsonPath('data.sale_number', 'SL-000001')
            ->assertJsonPath('data.status', SaleStatus::Paid->value);

        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'approved',
            'approved_by' => $actor->id,
        ]);
        $this->assertDatabaseHas('medicine_stocks', [
            'branch_id' => $references['branch']->id,
            'medicine_id' => $references['medicine']->id,
            'batch_number' => 'STOCK-MINUS',
            'quantity' => -94,
        ]);
    }

    public function test_sale_auto_generates_number_when_empty(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references, [
                'sale_number' => null,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.sale_number', 'INV-20260629-000001');
    }

    public function test_sale_uses_unit_conversion_and_stores_stock_in_base_unit(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $baseUnit = MedicineUnit::factory()->create(['code' => 'TAB', 'symbol' => 'TAB']);
        $sellingUnit = MedicineUnit::factory()->create(['code' => 'STR', 'symbol' => 'STRIP']);
        $medicine = Medicine::factory()->create([
            'medicine_unit_id' => $baseUnit->id,
            'base_unit_id' => $baseUnit->id,
            'selling_unit_id' => $sellingUnit->id,
            'selling_price' => 15000,
            'tax_percent' => 0,
            'tax_class' => TaxClass::NonTaxable->value,
            'allow_fraction_sale' => false,
        ]);
        MedicineUnitConversion::query()->create([
            'medicine_id' => $medicine->id,
            'unit_id' => $sellingUnit->id,
            'base_unit_id' => $baseUnit->id,
            'conversion_factor' => 10,
            'is_selling_unit' => true,
            'status' => 'active',
        ]);
        $stock = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 20,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('sales.index'))
            ->assertOk()
            ->assertSee('Stok 2,00')
            ->assertSee('"stock_total":2', false)
            ->assertSee('"stock_total_base":20', false)
            ->assertSee('"stock_conversion_factor":10', false);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload([
                'branch' => $branch,
                'patient' => Patient::factory()->create(),
                'medicine' => $medicine,
                'stock' => $stock,
            ], [
                'sale_number' => 'SL-UNIT-001',
                'paid_amount' => 15000,
                'items' => [
                    $this->itemPayload(['medicine' => $medicine], [
                        'unit_id' => $sellingUnit->id,
                        'quantity' => 1,
                        'unit_price' => 15000,
                        'discount_percent' => 0,
                        'tax_percent' => 0,
                    ]),
                ],
            ]))
            ->assertCreated()
            ->assertJsonPath('data.grand_total', '15000.00');

        $stock->refresh();
        $this->assertSame('10.00', $stock->quantity);
        $this->assertDatabaseHas('sale_items', [
            'medicine_id' => $medicine->id,
            'unit_id' => $sellingUnit->id,
            'quantity' => 1,
            'base_quantity' => 10,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'quantity_change' => -10,
            'unit_quantity' => -1,
            'conversion_factor' => 10,
        ]);
    }

    public function test_sale_rejects_fraction_quantity_when_product_disallows_fraction_sale(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $references['medicine']->forceFill(['allow_fraction_sale' => false])->save();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references, [
                'items' => [
                    $this->itemPayload($references, [
                        'quantity' => 1.5,
                    ]),
                ],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.quantity');
    }

    public function test_sale_rejects_manual_discount_when_disabled_from_system_setting(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        SystemSetting::query()->updateOrCreate([
            'key' => 'enable_sales_discount',
        ], [
            'group' => 'sales_policy',
            'label' => 'Diskon Penjualan',
            'type' => 'boolean',
            'value' => '0',
            'sort_order' => 50,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.discount_percent');
    }

    public function test_sale_can_use_mixed_split_payments(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $cashSession = CashSession::factory()->create([
            'branch_id' => $references['branch']->id,
            'expected_cash' => 0,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references, [
                'cash_session_id' => $cashSession->id,
                'payment_method' => SalePaymentMethod::Mixed->value,
                'paid_amount' => 0,
                'payments' => [
                    [
                        'payment_method' => SalePaymentMethod::Cash->value,
                        'amount' => 10000,
                    ],
                    [
                        'payment_method' => SalePaymentMethod::Qris->value,
                        'amount' => 10000,
                        'reference_number' => 'QR-001',
                    ],
                ],
            ]))
            ->assertCreated()
            ->assertJsonPath('data.payment_method', SalePaymentMethod::Mixed->value)
            ->assertJsonPath('data.paid_amount', '20000.00')
            ->assertJsonPath('data.change_amount', '0.00')
            ->assertJsonCount(2, 'data.payments');

        $sale = Sale::query()->where('sale_number', 'SL-000001')->firstOrFail();
        $cashSession->refresh();

        $this->assertSame(2, $sale->payments()->count());
        $this->assertSame('10000.00', $cashSession->expected_cash);
        $this->assertDatabaseHas('sale_payments', [
            'sale_id' => $sale->id,
            'payment_method' => SalePaymentMethod::Cash->value,
            'amount' => 10000,
        ]);
        $this->assertDatabaseHas('sale_payments', [
            'sale_id' => $sale->id,
            'payment_method' => SalePaymentMethod::Qris->value,
            'reference_number' => 'QR-001',
        ]);
    }

    public function test_sale_with_prescription_requires_verified_prescription(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $prescription = Prescription::factory()->create([
            'branch_id' => $references['branch']->id,
            'patient_id' => $references['patient']->id,
            'status' => PrescriptionStatus::PendingVerification,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references, [
                'prescription_id' => $prescription->id,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('prescription_id');
    }

    public function test_non_medicine_product_is_not_blocked_by_prescription_policy(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $references['medicine']->forceFill([
            'product_type' => ProductType::MedicalDevice,
            'classification' => 'narkotika',
            'requires_prescription' => true,
            'tax_class' => TaxClass::NonTaxable,
        ])->save();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references, [
                'prescription_id' => null,
                'items' => [
                    $this->itemPayload($references, [
                        'discount_percent' => 0,
                        'tax_percent' => 0,
                    ]),
                ],
            ]))
            ->assertCreated()
            ->assertJsonPath('data.sale_number', 'SL-000001');

        $this->assertDatabaseMissing('approval_requests', [
            'module' => 'sales',
            'action' => 'prescription-product',
        ]);
    }

    public function test_non_prescription_sale_cannot_use_prescription_reference(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $prescription = Prescription::factory()->create([
            'branch_id' => $references['branch']->id,
            'patient_id' => $references['patient']->id,
            'status' => PrescriptionStatus::Verified,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references, [
                'transaction_type' => 'non_prescription',
                'prescription_id' => $prescription->id,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('transaction_type');
    }

    public function test_sale_can_be_voided_and_restores_stock(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $cashSession = CashSession::factory()->create([
            'branch_id' => $references['branch']->id,
            'expected_cash' => 0,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references, [
                'cash_session_id' => $cashSession->id,
            ]))
            ->assertCreated();

        $sale = Sale::query()->where('sale_number', 'SL-000001')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('sales.destroy', $sale), [
                'void_notes' => 'Input dobel.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', SaleStatus::Voided->value);

        $sale->refresh();
        $references['stock']->refresh();
        $cashSession->refresh();

        $this->assertSame(SaleStatus::Voided, $sale->status);
        $this->assertSame($actor->id, $sale->voided_by);
        $this->assertSame('5.00', $references['stock']->quantity);
        $this->assertSame('0.00', $cashSession->expected_cash);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $references['stock']->id,
            'movement_type' => StockMovementType::SaleVoid->value,
            'reference_number' => 'SL-000001',
            'quantity_change' => 2,
        ]);
    }

    public function test_sale_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        Sale::factory()->count(3)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('sales.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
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
     * @return array<string, mixed>
     */
    private function references(): array
    {
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create([
            'selling_price' => 10000,
            'tax_percent' => 11,
        ]);
        $stock = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 5,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        return [
            'branch' => $branch,
            'patient' => Patient::factory()->create(),
            'medicine' => $medicine,
            'stock' => $stock,
        ];
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function salePayload(array $references, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $references['branch']->id,
            'patient_id' => $references['patient']->id,
            'prescription_id' => null,
            'cash_session_id' => null,
            'sale_number' => 'SL-000001',
            'sale_date' => '2026-06-29 10:00:00',
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 20000,
            'notes' => 'Penjualan kasir.',
            'items' => [
                $this->itemPayload($references),
            ],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function itemPayload(array $references, array $overrides = []): array
    {
        return array_replace([
            'medicine_id' => $references['medicine']->id,
            'quantity' => 2,
            'unit_price' => 10000,
            'discount_percent' => 10,
            'tax_percent' => 11,
            'notes' => 'Item sale.',
        ], $overrides);
    }
}
