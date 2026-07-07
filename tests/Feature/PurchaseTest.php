<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Enums\ProductType;
use App\Enums\StockMovementType;
use App\Enums\TaxClass;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\MedicineUnitConversion;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Support\ProductGenericSupport;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_purchase_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchases.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_purchase_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchases.index'))
            ->assertOk();
    }

    public function test_purchase_draft_can_be_created_updated_and_cancelled(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references))
            ->assertCreated()
            ->assertJsonPath('data.purchase_number', 'PO-000001')
            ->assertJsonPath('data.status', PurchaseStatus::Draft->value)
            ->assertJsonPath('data.grand_total', '90000.00');

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-000001')->firstOrFail();

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $purchase->id,
            'subtotal' => 100000,
            'discount_total' => 10000,
            'tax_total' => 0,
            'grand_total' => 90000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('purchases.update', $purchase), $this->purchasePayload($references, [
                'purchase_number' => 'PO-000002',
                'items' => [
                    $this->itemPayload($references, [
                        'quantity' => 5,
                        'discount_percent' => 0,
                        'tax_percent' => 11,
                    ]),
                ],
            ]))
            ->assertOk()
            ->assertJsonPath('data.purchase_number', 'PO-000002')
            ->assertJsonPath('data.grand_total', '50000.00');

        $purchase->refresh();

        $this->assertSame('PO-000002', $purchase->purchase_number);
        $this->assertSame('50000.00', $purchase->grand_total);
        $this->assertSame(1, $purchase->items()->count());

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('purchases.destroy', $purchase))
            ->assertOk();

        $this->assertSoftDeleted('purchase_orders', ['id' => $purchase->id]);
    }

    public function test_purchase_receive_adds_stock_and_stock_movement(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references))
            ->assertCreated();

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-000001')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), [
                'notes' => 'Barang diterima lengkap.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::Received->value);

        $purchase->refresh();

        $this->assertSame(PurchaseStatus::Received, $purchase->status);
        $this->assertNotNull($purchase->received_at);
        $this->assertSame($actor->id, $purchase->received_by);

        $stock = MedicineStock::query()
            ->where('branch_id', $references['branch']->id)
            ->where('medicine_id', $references['medicine']->id)
            ->where('batch_number', 'BATCH-001')
            ->firstOrFail();

        $this->assertSame('10.00', $stock->quantity);

        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::Purchase->value,
            'reference_number' => 'PO-000001',
            'quantity_before' => 0,
            'quantity_change' => 10,
            'quantity_after' => 10,
        ]);

        $item = $purchase->items()->firstOrFail();
        $this->assertSame('10.00', $item->received_quantity);
        $this->assertSame($stock->id, $item->medicine_stock_id);
    }

    public function test_purchase_non_batch_non_expiry_product_without_batch_and_expired_uses_internal_defaults(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $references['medicine']->forceFill([
            'product_type' => ProductType::MedicalDevice,
            'classification' => 'alkes',
            'uses_batch' => false,
            'uses_expiry' => false,
            'tax_class' => TaxClass::NonTaxable,
        ])->save();
        $item = $this->itemPayload($references, [
            'discount_percent' => 0,
        ]);

        unset($item['batch_number'], $item['expired_at']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'items' => [$item],
            ]))
            ->assertCreated();

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-000001')->firstOrFail();
        $purchaseItem = $purchase->items()->firstOrFail();

        $this->assertSame(ProductGenericSupport::DEFAULT_BATCH_NUMBER, $purchaseItem->batch_number);
        $this->assertSame(ProductGenericSupport::DEFAULT_EXPIRY_DATE, $purchaseItem->expired_at?->toDateString());

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), [
                'notes' => 'Produk non-expiry diterima.',
            ])
            ->assertOk();

        $stock = MedicineStock::query()
            ->where('branch_id', $references['branch']->id)
            ->where('medicine_id', $references['medicine']->id)
            ->where('batch_number', ProductGenericSupport::DEFAULT_BATCH_NUMBER)
            ->firstOrFail();

        $this->assertSame(ProductGenericSupport::DEFAULT_EXPIRY_DATE, $stock->expired_at?->toDateString());
        $this->assertSame('10.00', $stock->quantity);
    }

    public function test_product_purchase_history_exposes_traceable_last_purchase(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'supplier_invoice_number' => 'FAKTUR-TRACE-001',
                'invoice_date' => '2026-06-28',
                'received_date' => '2026-06-30',
                'items' => [
                    $this->itemPayload($references, [
                        'batch_number' => 'TRACE-001',
                        'expired_at' => '2027-12-31',
                        'quantity' => 7,
                        'unit_price' => 13500,
                        'discount_percent' => 5,
                    ]),
                ],
            ]))
            ->assertCreated();

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-000001')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), [
                'notes' => 'Diterima untuk trace history.',
            ])
            ->assertOk();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('products.purchase-history', ['medicine' => $references['medicine']]))
            ->assertOk()
            ->assertJsonPath('data.latest.invoice_number', 'FAKTUR-TRACE-001')
            ->assertJsonPath('data.latest.supplier_id', $references['supplier']->id)
            ->assertJsonPath('data.latest.purchase_date', '2026-06-28')
            ->assertJsonPath('data.latest.received_date', '2026-06-30')
            ->assertJsonPath('data.latest.quantity', '7.00')
            ->assertJsonPath('data.latest.unit_price', '13500.00')
            ->assertJsonPath('data.latest.discount_percent', '5.00')
            ->assertJsonPath('data.latest.batch_number', 'TRACE-001')
            ->assertJsonPath('data.latest.expired_at', '2027-12-31')
            ->assertJsonCount(1, 'data.history');
    }

    public function test_purchase_cannot_be_received_twice(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $references['branch']->id,
            'supplier_id' => $references['supplier']->id,
            'status' => PurchaseStatus::Received,
        ]);
        PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'medicine_id' => $references['medicine']->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), [
                'notes' => 'Receive ulang.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('notes');
    }

    public function test_purchase_requires_at_least_one_item(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'items' => [],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');
    }

    public function test_supplier_invoice_number_must_be_unique(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'supplier_invoice_number' => 'INV-SUP-001',
            ]))
            ->assertCreated();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'purchase_number' => 'PO-000002',
                'supplier_invoice_number' => 'INV-SUP-001',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('supplier_invoice_number');
    }

    public function test_purchase_invoice_metadata_charges_and_payment_allocation_are_persisted(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'supplier_invoice_number' => 'INV-SUP-010',
                'delivery_note_number' => 'SJ-010',
                'invoice_date' => '2026-06-28',
                'received_date' => '2026-06-30',
                'due_date' => '2026-07-30',
                'salesman_name' => 'Budi Supplier',
                'payment_method' => 'transfer',
                'cash_amount' => 50000,
                'bank_amount' => 25000,
                'admin_fee' => 2500,
                'shipping_cost' => 7500,
                'payment_reference_number' => 'TRX-010',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.supplier_invoice_number', 'INV-SUP-010')
            ->assertJsonPath('data.delivery_note_number', 'SJ-010')
            ->assertJsonPath('data.invoice_date', '2026-06-28')
            ->assertJsonPath('data.received_date', '2026-06-30')
            ->assertJsonPath('data.due_date', '2026-07-30')
            ->assertJsonPath('data.admin_fee', '2500.00')
            ->assertJsonPath('data.shipping_cost', '7500.00')
            ->assertJsonPath('data.grand_total', '100000.00')
            ->assertJsonPath('data.paid_amount', '75000.00')
            ->assertJsonPath('data.cash_amount', '50000.00')
            ->assertJsonPath('data.bank_amount', '25000.00')
            ->assertJsonPath('data.payment_status', 'partial');

        $this->assertDatabaseHas('purchase_orders', [
            'purchase_number' => 'PO-000001',
            'supplier_invoice_number' => 'INV-SUP-010',
            'delivery_note_number' => 'SJ-010',
            'admin_fee' => 2500,
            'shipping_cost' => 7500,
            'grand_total' => 100000,
            'paid_amount' => 75000,
            'cash_amount' => 50000,
            'bank_amount' => 25000,
        ]);
    }

    public function test_purchase_edit_preserves_existing_payment_when_payment_fields_are_blank(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'payment_method' => 'transfer',
                'cash_amount' => 25000,
                'bank_amount' => 50000,
                'payment_reference_number' => 'TRX-KEEP-001',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.payment_status', 'partial')
            ->assertJsonPath('data.paid_amount', '75000.00');

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-000001')->firstOrFail();
        $payload = $this->purchasePayload($references, [
            'notes' => 'Edit metadata tanpa mengubah pembayaran.',
        ]);

        unset(
            $payload['payment_method'],
            $payload['paid_amount'],
            $payload['cash_amount'],
            $payload['bank_amount'],
            $payload['payment_reference_number']
        );

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('purchases.update', $purchase), $payload)
            ->assertOk()
            ->assertJsonPath('data.payment_method', 'transfer')
            ->assertJsonPath('data.payment_status', 'partial')
            ->assertJsonPath('data.paid_amount', '75000.00')
            ->assertJsonPath('data.cash_amount', '25000.00')
            ->assertJsonPath('data.bank_amount', '50000.00')
            ->assertJsonPath('data.payment_reference_number', 'TRX-KEEP-001');

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $purchase->id,
            'payment_method' => 'transfer',
            'payment_status' => 'partial',
            'paid_amount' => 75000,
            'cash_amount' => 25000,
            'bank_amount' => 50000,
            'payment_reference_number' => 'TRX-KEEP-001',
        ]);
    }

    public function test_purchase_uses_unit_conversion_when_receiving_stock(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $baseUnit = MedicineUnit::factory()->create(['code' => 'PCS', 'symbol' => 'PCS']);
        $boxUnit = MedicineUnit::factory()->create(['code' => 'BOX', 'symbol' => 'BOX']);
        $medicine = Medicine::factory()->create([
            'medicine_unit_id' => $baseUnit->id,
            'base_unit_id' => $baseUnit->id,
            'purchase_unit_id' => $boxUnit->id,
            'purchase_price' => 100000,
            'tax_percent' => 0,
            'tax_class' => TaxClass::NonTaxable->value,
        ]);
        MedicineUnitConversion::query()->create([
            'medicine_id' => $medicine->id,
            'unit_id' => $boxUnit->id,
            'base_unit_id' => $baseUnit->id,
            'conversion_factor' => 100,
            'is_purchase_unit' => true,
            'status' => 'active',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload([
                'branch' => $branch,
                'supplier' => $supplier,
                'medicine' => $medicine,
            ], [
                'purchase_number' => null,
                'items' => [
                    $this->itemPayload(['medicine' => $medicine], [
                        'unit_id' => $boxUnit->id,
                        'quantity' => 2,
                        'unit_price' => 100000,
                        'discount_percent' => 0,
                        'tax_percent' => 0,
                    ]),
                ],
            ]))
            ->assertCreated()
            ->assertJsonPath('data.purchase_number', 'PO-20260629-000001');

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-20260629-000001')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), [
                'notes' => 'Barang diterima.',
            ])
            ->assertOk();

        $stock = MedicineStock::query()
            ->where('branch_id', $branch->id)
            ->where('medicine_id', $medicine->id)
            ->where('batch_number', 'BATCH-001')
            ->firstOrFail();

        $this->assertSame('200.00', $stock->quantity);
        $this->assertDatabaseHas('purchase_order_items', [
            'purchase_order_id' => $purchase->id,
            'unit_id' => $boxUnit->id,
            'quantity' => 2,
            'base_quantity' => 200,
            'base_received_quantity' => 200,
        ]);
    }

    public function test_purchase_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        PurchaseOrder::factory()->count(3)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchases.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
        return [
            'branch' => Branch::factory()->create(),
            'supplier' => Supplier::factory()->create(),
            'medicine' => Medicine::factory()->create([
                'purchase_price' => 10000,
                'tax_percent' => 11,
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function purchasePayload(array $references, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $references['branch']->id,
            'supplier_id' => $references['supplier']->id,
            'purchase_number' => 'PO-000001',
            'purchase_date' => '2026-06-29',
            'notes' => 'Draft pembelian.',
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
            'batch_number' => 'BATCH-001',
            'expired_at' => '2027-06-29',
            'quantity' => 10,
            'unit_price' => 10000,
            'discount_percent' => 10,
            'tax_percent' => 11,
            'notes' => 'Item pembelian.',
        ], $overrides);
    }
}
