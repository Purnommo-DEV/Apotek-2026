<?php

namespace Tests\Feature;

use App\Enums\FinancialRecordType;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\CreditNote;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Foundation\InventoryEngine;
use App\Services\System\SystemSettingService;
use Database\Seeders\BusinessAdjustmentSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReturnOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_returns(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('returns.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('returns.source-items', [
                'type' => ReturnOrderType::Sale->value,
                'reference_id' => 1,
            ]))
            ->assertForbidden();
    }

    public function test_return_source_items_are_loaded_on_demand_for_the_selected_sale(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'batch_number' => 'RET-LAZY-001',
            'quantity' => 8,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_number' => 'SALE-RETURN-LAZY-001',
            'status' => SaleStatus::Paid,
        ]);
        $item = SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'batch_number' => 'RET-LAZY-001',
            'quantity' => 3,
            'unit_price' => 12500,
            'line_total' => 37500,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('returns.index'))
            ->assertOk()
            ->assertViewHas('saleItems', fn ($items): bool => $items->isEmpty())
            ->assertViewHas('purchaseItems', fn ($items): bool => $items->isEmpty())
            ->assertSee('sourceItemsUrl', false)
            ->assertDontSee('RET-LAZY-001');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('returns.source-items', [
                'type' => ReturnOrderType::Sale->value,
                'reference_id' => $sale->id,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $item->id)
            ->assertJsonPath('data.items.0.reference_id', $sale->id)
            ->assertJsonPath('data.items.0.batch_number', 'RET-LAZY-001')
            ->assertJsonPath('data.items.0.max_return_quantity', 3);
    }

    public function test_recently_recorded_historical_sales_remain_available_for_customer_return(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();

        Sale::factory()->count(200)->create([
            'branch_id' => $branch->id,
            'sale_date' => '2026-07-16 10:00:00',
        ]);
        $historicalSale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'sale_number' => 'SALE-HISTORICAL-RECENTLY-RECORDED',
            'sale_date' => '2025-08-15 10:00:00',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('returns.index'))
            ->assertOk()
            ->assertViewHas('sales', fn ($sales): bool => $sales->contains('id', $historicalSale->id))
            ->assertViewHas('exchangeSales', fn ($sales): bool => $sales->contains('id', $historicalSale->id));
    }

    public function test_sale_return_inspection_posts_sellable_item_to_stock(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 3,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-06-30 10:00:00',
            'status' => SaleStatus::Paid,
        ]);
        $exchangeSale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-06-30 10:30:00',
            'status' => SaleStatus::Paid,
        ]);
        $saleItem = SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 2,
            'unit_price' => 10000,
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), [
                'return_number' => 'RT-SL-001',
                'type' => ReturnOrderType::Sale->value,
                'sale_id' => $sale->id,
                'exchange_sale_id' => $exchangeSale->id,
                'return_date' => '2026-06-30',
                'customer_checklist' => $this->completeCustomerChecklist(),
                'items' => [
                    [
                        'sale_item_id' => $saleItem->id,
                        'quantity' => 1,
                        'reason_code' => 'damaged',
                        'reason' => 'Barang dikembalikan pasien.',
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', ReturnOrderStatus::Draft->value)
            ->assertJsonPath('data.exchange_sale_number', $exchangeSale->sale_number)
            ->assertJsonPath('data.customer_return_checklist.completed', true)
            ->assertJsonPath('data.customer_return_eligibility.same_day_status', true);

        $returnOrder = ReturnOrder::query()->findOrFail($response->json('data.id'));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.submit', $returnOrder))
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::WaitingPharmacistApproval->value)
            ->assertJsonPath('data.current_approver', 'Apoteker');

        $pharmacist = $this->userWithRole('apoteker', $refs['branch']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.approve', $returnOrder->refresh()), [
                'approval_notes' => 'Creator tidak boleh approve.',
            ])
            ->assertForbidden();

        $this->actingAs($pharmacist)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.approve', $returnOrder), [
                'approval_notes' => 'Setuju.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::Approved->value)
            ->assertJsonPath('data.inspection_status', 'waiting_inspection')
            ->assertJsonPath('data.approval_locked', true);

        $stock->refresh();
        $this->assertSame('3.00', $stock->quantity);
        $this->assertDatabaseMissing('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::SaleReturn->value,
            'reference_number' => 'RT-SL-001',
        ]);

        $returnOrder->refresh();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.inspection.start', $returnOrder), [
                'inspection_notes' => 'Kemasan dicek oleh apoteker.',
            ])
            ->assertOk()
            ->assertJsonPath('data.inspection_status', 'inspection_in_progress');

        $item = $returnOrder->items()->firstOrFail();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.inspection.complete', $returnOrder->refresh()), [
                'inspection_notes' => 'Kemasan masih baik dan segel utuh.',
                'items' => [
                    [
                        'id' => $item->id,
                        'inspection_result' => 'LAYAK_JUAL',
                        'inspection_note' => 'Kemasan masih baik.',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::Completed->value)
            ->assertJsonPath('data.inspection_status', 'inspection_completed')
            ->assertJsonPath('data.disposition_summary.layak_jual', 1);

        $stock->refresh();
        $this->assertSame('4.00', $stock->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::SaleReturn->value,
            'reference_number' => 'RT-SL-001',
            'quantity_change' => 1,
        ]);
        $this->assertDatabaseHas('approval_requests', [
            'approvable_type' => ReturnOrder::class,
            'approvable_id' => $returnOrder->id,
            'module' => 'returns',
            'action' => 'customer-return-pharmacist',
            'status' => 'approved',
            'approved_by' => $pharmacist->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.customer_waiting_pharmacist_approval',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.customer_pharmacist_approved',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.customer_inspection_started',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.customer_item_returned_to_stock',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.customer_inspection_completed',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
        $this->assertDatabaseHas('document_registries', [
            'document_type' => 'returns.customer-return-inspection',
            'source_type' => ReturnOrder::class,
            'source_id' => $returnOrder->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('sales.destroy', $sale->refresh()), [
                'void_notes' => 'Coba void setelah retur selesai.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('void_notes');

        $this->assertSame(SaleStatus::Paid, $sale->refresh()->status);
        $this->assertSame('4.00', $stock->refresh()->quantity);
        $this->assertDatabaseMissing('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::SaleVoid->value,
        ]);
    }

    public function test_customer_return_calculates_more_expensive_exchange_settlement(): void
    {
        $actor = $this->superAdmin();
        $fixture = $this->customerReturnSettlementFixture(12500);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), $this->customerReturnPayload($fixture['sale'], $fixture['exchangeSale'], $fixture['saleItem'], [
                'return_number' => 'RT-SL-SETTLE-MORE',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.difference_type', 'MORE_EXPENSIVE')
            ->assertJsonPath('data.settlement_status', 'additional_payment_required')
            ->assertJsonPath('data.settlement_status_label', 'Pembayaran Tambahan Tercatat');

        $returnOrder = ReturnOrder::query()->findOrFail($response->json('data.id'));

        $this->assertSame('10000.00', $returnOrder->return_amount);
        $this->assertSame('12500.00', $returnOrder->exchange_amount);
        $this->assertSame('2500.00', $returnOrder->difference_amount);
        $this->assertSame('MORE_EXPENSIVE', $returnOrder->difference_type);
        $this->assertSame('additional_payment_required', $returnOrder->settlement_status);
        $this->assertSame($fixture['exchangeSale']->sale_number, $returnOrder->settlement_snapshot['exchange_sale']['sale_number']);
        $this->assertCount(1, $returnOrder->settlement_snapshot['exchange_items']);

        $this->assertDatabaseHas('financial_records', [
            'reference_type' => ReturnOrder::class,
            'reference_id' => $returnOrder->id,
            'transaction_type' => FinancialRecordType::CustomerExchangeSettlement->value,
            'grand_total' => 2500,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.exchange_created',
            'module' => 'returns',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.settlement_calculated',
            'module' => 'returns',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.difference_payment',
            'module' => 'returns',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
    }

    public function test_customer_return_records_cheaper_exchange_difference_without_auto_refund(): void
    {
        $actor = $this->superAdmin();
        $fixture = $this->customerReturnSettlementFixture(8000);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), $this->customerReturnPayload($fixture['sale'], $fixture['exchangeSale'], $fixture['saleItem'], [
                'return_number' => 'RT-SL-SETTLE-CHEAPER',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.difference_type', 'CHEAPER')
            ->assertJsonPath('data.settlement_status', 'refund_difference');

        $returnOrder = ReturnOrder::query()->findOrFail($response->json('data.id'));

        $this->assertSame('10000.00', $returnOrder->return_amount);
        $this->assertSame('8000.00', $returnOrder->exchange_amount);
        $this->assertSame('-2000.00', $returnOrder->difference_amount);
        $this->assertSame('CHEAPER', $returnOrder->difference_type);
        $this->assertSame('refund_difference', $returnOrder->settlement_status);
        $this->assertNull($returnOrder->settled_at);

        $this->assertDatabaseHas('financial_records', [
            'reference_type' => ReturnOrder::class,
            'reference_id' => $returnOrder->id,
            'transaction_type' => FinancialRecordType::CustomerExchangeSettlement->value,
            'grand_total' => 2000,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.difference_refund_recorded',
            'module' => 'returns',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
    }

    public function test_customer_return_balanced_exchange_settlement_does_not_create_difference_record(): void
    {
        $actor = $this->superAdmin();
        $fixture = $this->customerReturnSettlementFixture(10000);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), $this->customerReturnPayload($fixture['sale'], $fixture['exchangeSale'], $fixture['saleItem'], [
                'return_number' => 'RT-SL-SETTLE-EQUAL',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.difference_type', 'EQUAL')
            ->assertJsonPath('data.settlement_status', 'balanced');

        $returnOrder = ReturnOrder::query()->findOrFail($response->json('data.id'));

        $this->assertSame('0.00', $returnOrder->difference_amount);
        $this->assertSame('balanced', $returnOrder->settlement_status);
        $this->assertNotNull($returnOrder->settled_at);
        $this->assertDatabaseMissing('financial_records', [
            'reference_type' => ReturnOrder::class,
            'reference_id' => $returnOrder->id,
            'transaction_type' => FinancialRecordType::CustomerExchangeSettlement->value,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.settlement_completed',
            'module' => 'returns',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
    }

    public function test_customer_return_requires_owner_approval_above_threshold(): void
    {
        $actor = $this->superAdmin();
        $fixture = $this->customerReturnSettlementFixture(1500000);
        $pharmacist = $this->userWithRole('apoteker', $fixture['sale']->branch);
        $owner = $this->userWithRole('owner');

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), $this->customerReturnPayload($fixture['sale'], $fixture['exchangeSale'], $fixture['saleItem'], [
                'return_number' => 'RT-SL-OWNER-APPROVAL',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.status', ReturnOrderStatus::Draft->value);

        $returnOrder = ReturnOrder::query()->findOrFail($response->json('data.id'));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.submit', $returnOrder))
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::WaitingPharmacistApproval->value);

        $this->actingAs($pharmacist)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.approve', $returnOrder->refresh()), [
                'approval_notes' => 'Apoteker setuju.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::WaitingOwnerApproval->value)
            ->assertJsonPath('data.current_approver', 'Pemilik');

        $this->assertDatabaseHas('approval_requests', [
            'approvable_type' => ReturnOrder::class,
            'approvable_id' => $returnOrder->id,
            'module' => 'returns',
            'action' => 'customer-return-owner',
            'status' => 'pending',
        ]);

        $this->actingAs($owner)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.approve', $returnOrder->refresh()), [
                'approval_notes' => 'Owner setuju.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::Approved->value)
            ->assertJsonPath('data.owner_approved_by_name', $owner->name);

        $returnOrder->refresh();
        $this->assertSame((string) $pharmacist->id, (string) $returnOrder->pharmacist_approved_by);
        $this->assertSame((string) $owner->id, (string) $returnOrder->owner_approved_by);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.customer_waiting_owner_approval',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.customer_owner_approved',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
    }

    public function test_customer_return_inspection_can_quarantine_and_destroy_items(): void
    {
        $actor = $this->superAdmin();
        $fixture = $this->customerReturnSettlementFixture(10000);
        $pharmacist = $this->userWithRole('apoteker', $fixture['sale']->branch);
        $quarantineWarehouse = Warehouse::factory()->create([
            'branch_id' => $fixture['sale']->branch_id,
            'name' => 'Karantina Cabang',
            'status' => 'active',
        ]);
        $secondMedicine = Medicine::factory()->create();
        $secondStock = MedicineStock::factory()->create([
            'branch_id' => $fixture['sale']->branch_id,
            'medicine_id' => $secondMedicine->id,
            'quantity' => 2,
        ]);
        $secondSaleItem = SaleItem::factory()->create([
            'sale_id' => $fixture['sale']->id,
            'medicine_id' => $secondMedicine->id,
            'medicine_stock_id' => $secondStock->id,
            'quantity' => 1,
            'unit_price' => 5000,
            'line_total' => 5000,
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), $this->customerReturnPayload($fixture['sale'], $fixture['exchangeSale'], $fixture['saleItem'], [
                'return_number' => 'RT-SL-INSPECT-MIXED',
                'items' => [
                    [
                        'sale_item_id' => $fixture['saleItem']->id,
                        'quantity' => 1,
                        'reason_code' => 'damaged',
                        'reason' => 'Kemasan rusak.',
                    ],
                    [
                        'sale_item_id' => $secondSaleItem->id,
                        'quantity' => 1,
                        'reason_code' => 'damaged',
                        'reason' => 'Produk bocor.',
                    ],
                ],
            ]))
            ->assertCreated();

        $returnOrder = ReturnOrder::query()->findOrFail($response->json('data.id'));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.submit', $returnOrder))
            ->assertOk();

        $this->actingAs($pharmacist)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.approve', $returnOrder->refresh()), [
                'approval_notes' => 'Apoteker setuju.',
            ])
            ->assertOk()
            ->assertJsonPath('data.inspection_status', 'waiting_inspection');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.inspection.start', $returnOrder->refresh()), [
                'inspection_notes' => 'Mulai pemeriksaan barang retur.',
            ])
            ->assertOk();

        $items = $returnOrder->refresh()->items()->orderBy('id')->get();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.inspection.complete', $returnOrder->refresh()), [
                'inspection_notes' => 'Hasil pemeriksaan selesai.',
                'items' => [
                    [
                        'id' => $items[0]->id,
                        'inspection_result' => 'KARANTINA',
                        'inspection_note' => 'Segel rusak, perlu dipisahkan.',
                        'disposition_warehouse_id' => $quarantineWarehouse->id,
                    ],
                    [
                        'id' => $items[1]->id,
                        'inspection_result' => 'MUSNAH',
                        'inspection_note' => 'Botol bocor dan tidak layak simpan.',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::Completed->value)
            ->assertJsonPath('data.disposition_summary.karantina', 1)
            ->assertJsonPath('data.disposition_summary.musnah', 1);

        $this->assertDatabaseHas('medicine_stocks', [
            'warehouse_id' => $quarantineWarehouse->id,
            'medicine_id' => $fixture['saleItem']->medicine_id,
            'quantity' => 1,
        ]);
        $this->assertEqualsWithDelta(
            3,
            app(InventoryEngine::class)->availableForSale($fixture['sale']->branch_id, $fixture['saleItem']->medicine),
            0.000001
        );
        $secondStock->refresh();
        $this->assertSame('2.00', $secondStock->quantity);
        $this->assertDatabaseHas('return_order_items', [
            'id' => $items[0]->id,
            'inspection_result' => 'KARANTINA',
            'disposition' => 'quarantined',
            'disposition_warehouse_id' => $quarantineWarehouse->id,
        ]);
        $this->assertDatabaseHas('return_order_items', [
            'id' => $items[1]->id,
            'inspection_result' => 'MUSNAH',
            'disposition' => 'destroyed',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.customer_item_quarantined',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.customer_item_destroyed',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
    }

    public function test_customer_return_can_be_rejected_by_pharmacist(): void
    {
        $actor = $this->superAdmin();
        $fixture = $this->customerReturnSettlementFixture(12500);
        $pharmacist = $this->userWithRole('apoteker', $fixture['sale']->branch);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), $this->customerReturnPayload($fixture['sale'], $fixture['exchangeSale'], $fixture['saleItem'], [
                'return_number' => 'RT-SL-REJECTED',
            ]))
            ->assertCreated();

        $returnOrder = ReturnOrder::query()->findOrFail($response->json('data.id'));
        $this->assertDatabaseHas('financial_records', [
            'reference_type' => ReturnOrder::class,
            'reference_id' => $returnOrder->id,
            'transaction_type' => FinancialRecordType::CustomerExchangeSettlement->value,
            'status' => 'posted',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.submit', $returnOrder))
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::WaitingPharmacistApproval->value);

        $this->actingAs($pharmacist)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.reject', $returnOrder->refresh()), [
                'approval_notes' => 'Dokumen fisik perlu diperiksa ulang.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::Rejected->value)
            ->assertJsonPath('data.settlement_status', 'cancelled');

        $this->assertDatabaseHas('financial_records', [
            'reference_type' => ReturnOrder::class,
            'reference_id' => $returnOrder->id,
            'transaction_type' => FinancialRecordType::CustomerExchangeSettlement->value,
            'status' => 'voided',
            'payment_status' => 'cancelled',
        ]);

        $this->assertDatabaseHas('approval_requests', [
            'approvable_type' => ReturnOrder::class,
            'approvable_id' => $returnOrder->id,
            'module' => 'returns',
            'action' => 'customer-return-pharmacist',
            'status' => 'rejected',
            'approved_by' => $pharmacist->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.customer_rejected',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);
    }

    public function test_customer_return_cancel_voids_exchange_settlement(): void
    {
        $actor = $this->superAdmin();
        $fixture = $this->customerReturnSettlementFixture(12500);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), $this->customerReturnPayload($fixture['sale'], $fixture['exchangeSale'], $fixture['saleItem'], [
                'return_number' => 'RT-SL-CANCEL-SETTLEMENT',
            ]))
            ->assertCreated();

        $returnOrder = ReturnOrder::query()->findOrFail($response->json('data.id'));
        $this->assertDatabaseHas('financial_records', [
            'reference_type' => ReturnOrder::class,
            'reference_id' => $returnOrder->id,
            'transaction_type' => FinancialRecordType::CustomerExchangeSettlement->value,
            'status' => 'posted',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('returns.destroy', $returnOrder))
            ->assertOk();

        $this->assertSoftDeleted('return_orders', ['id' => $returnOrder->id]);
        $this->assertDatabaseHas('financial_records', [
            'reference_type' => ReturnOrder::class,
            'reference_id' => $returnOrder->id,
            'transaction_type' => FinancialRecordType::CustomerExchangeSettlement->value,
            'status' => 'voided',
            'payment_status' => 'cancelled',
        ]);
    }

    public function test_supplier_return_decreases_stock_only_after_completed(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 5,
        ]);
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $refs['branch']->id,
            'supplier_id' => $refs['supplier']->id,
            'status' => PurchaseStatus::Received,
        ]);
        $purchaseItem = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'received_quantity' => 5,
            'unit_price' => 10000,
        ]);
        $receipt = GoodsReceipt::query()->create([
            'purchase_order_id' => $purchase->id,
            'branch_id' => $refs['branch']->id,
            'supplier_id' => $refs['supplier']->id,
            'received_by' => $actor->id,
            'receipt_number' => 'GR-RET-001',
            'receipt_date' => '2026-06-30',
            'total_ordered_qty' => 5,
            'total_received_qty' => 5,
            'total_remaining_qty' => 0,
        ]);
        $receiptItem = GoodsReceiptItem::query()->create([
            'goods_receipt_id' => $receipt->id,
            'purchase_order_id' => $purchase->id,
            'purchase_order_item_id' => $purchaseItem->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'unit_id' => $purchaseItem->unit_id,
            'ordered_quantity' => 5,
            'received_quantity' => 5,
            'remaining_quantity' => 0,
            'base_received_quantity' => 5,
            'conversion_factor' => 1,
            'batch_number' => $stock->batch_number ?: 'RET-BATCH-001',
            'expired_at' => $stock->expired_at?->toDateString() ?: '2027-06-30',
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), [
                'return_number' => 'RT-PO-001',
                'type' => ReturnOrderType::Purchase->value,
                'purchase_order_id' => $purchase->id,
                'goods_receipt_id' => $receipt->id,
                'return_date' => '2026-06-30',
                'items' => [
                    [
                        'goods_receipt_item_id' => $receiptItem->id,
                        'quantity' => 5,
                        'reason_code' => 'damaged',
                        'reason' => 'Barang rusak dari supplier.',
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', ReturnOrderStatus::Draft->value)
            ->assertJsonPath('data.goods_receipt_number', 'GR-RET-001')
            ->assertJsonPath('data.items.0.reason_code_label', 'Barang Rusak');

        $returnOrder = ReturnOrder::query()->findOrFail($response->json('data.id'));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.submit', $returnOrder))
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::WaitingApproval->value);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.approve', $returnOrder->refresh()))
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::WaitingPickup->value);

        $this->assertDatabaseHas('approval_requests', [
            'approvable_type' => ReturnOrder::class,
            'approvable_id' => $returnOrder->id,
            'module' => 'supplier-return',
            'action' => 'approve',
            'status' => 'approved',
            'approved_by' => $actor->id,
        ]);

        $stock->refresh();
        $this->assertSame('5.00', $stock->quantity);
        $this->assertDatabaseMissing('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::PurchaseReturn->value,
            'reference_number' => 'RT-PO-001',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.send', $returnOrder->refresh()), [
                'pickup_method' => 'courier',
                'courier_name' => 'JNE',
                'tracking_number' => 'TRACK-001',
                'pickup_date' => '2026-06-30',
                'shipping_date' => '2026-06-30',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::Shipping->value)
            ->assertJsonPath('data.pickup_method', 'courier')
            ->assertJsonPath('data.tracking_number', 'TRACK-001');

        $stock->refresh();
        $this->assertSame('5.00', $stock->quantity);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.receive', $returnOrder->refresh()), [
                'delivered_date' => '2026-07-01',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::WaitingCreditNote->value)
            ->assertJsonPath('data.delivered_date', '2026-07-01');

        $creditNoteAmount = (float) $returnOrder->fresh()->subtotal;

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.credit-note', $returnOrder->refresh()), [
                'credit_note_number' => 'CN-RET-001',
                'credit_note_date' => '2026-07-02',
                'credit_note_reference' => 'HOOK-CN-001',
                'credit_note_amount' => $creditNoteAmount,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::CreditNoteRegistered->value)
            ->assertJsonPath('data.credit_note_number', 'CN-RET-001')
            ->assertJsonPath('data.credit_settlement_status', 'credit_note_created');

        $this->assertDatabaseHas('return_orders', [
            'id' => $returnOrder->id,
            'credit_note_amount' => $creditNoteAmount,
            'outstanding_credit_amount' => $creditNoteAmount,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.credit-note', $returnOrder->refresh()), [
                'credit_note_number' => 'CN-RET-REPLAY',
                'credit_note_date' => '2026-07-02',
                'credit_note_amount' => $creditNoteAmount,
            ])
            ->assertForbidden();

        $this->assertSame(1, CreditNote::query()
            ->where('return_order_id', $returnOrder->id)
            ->count());

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.complete', $returnOrder->refresh()), ['approval_notes' => 'Selesai retur supplier.'])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::Completed->value);

        $stock->refresh();
        $this->assertSame('0.00', $stock->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::PurchaseReturn->value,
            'reference_number' => 'RT-PO-001',
            'quantity_change' => -5,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchases.show', $purchase))
            ->assertOk()
            ->assertJsonPath('data.supplier_returns.0.return_number', 'RT-PO-001')
            ->assertJsonPath('data.goods_receipts.0.total_returned_qty', 5)
            ->assertJsonPath('data.goods_receipts.0.total_returnable_qty', 0)
            ->assertJsonPath('data.items.0.returned_quantity', 5)
            ->assertJsonPath('data.items.0.returnable_quantity', 0);
    }

    public function test_supplier_return_rejection_resolves_pending_approval_request(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $returnOrder = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'type' => ReturnOrderType::Purchase,
            'status' => ReturnOrderStatus::WaitingApproval,
        ]);
        $approval = ApprovalRequest::query()->create([
            'requested_by' => $actor->id,
            'module' => 'supplier-return',
            'action' => 'approve',
            'approvable_type' => ReturnOrder::class,
            'approvable_id' => $returnOrder->id,
            'status' => 'pending',
            'payload' => ['branch_id' => $branch->id],
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.reject', $returnOrder), [
                'approval_notes' => 'Dokumen retur belum lengkap.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::Rejected->value);

        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'rejected',
            'approved_by' => $actor->id,
            'approval_notes' => 'Dokumen retur belum lengkap.',
        ]);
    }

    public function test_sale_return_cannot_exceed_remaining_returnable_quantity(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 3,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-06-30 10:00:00',
            'status' => SaleStatus::Paid,
        ]);
        $exchangeSale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-06-30 10:30:00',
            'status' => SaleStatus::Paid,
        ]);
        $saleItem = SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 2,
            'unit_price' => 10000,
        ]);
        $existingReturn = ReturnOrder::factory()->create([
            'branch_id' => $refs['branch']->id,
            'sale_id' => $sale->id,
            'exchange_sale_id' => $exchangeSale->id,
            'patient_id' => $refs['patient']->id,
            'type' => ReturnOrderType::Sale,
            'status' => ReturnOrderStatus::Pending,
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $existingReturn->id,
            'sale_item_id' => $saleItem->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'line_total' => 10000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), [
                'return_number' => 'RT-SL-002',
                'type' => ReturnOrderType::Sale->value,
                'sale_id' => $sale->id,
                'exchange_sale_id' => $exchangeSale->id,
                'return_date' => '2026-06-30',
                'customer_checklist' => $this->completeCustomerChecklist(),
                'items' => [
                    [
                        'sale_item_id' => $saleItem->id,
                        'quantity' => 2,
                        'reason_code' => 'damaged',
                        'reason' => 'Retur melebihi sisa.',
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');
    }

    public function test_customer_return_rejects_void_invoice_and_records_audit(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 3,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-06-30 10:00:00',
            'status' => SaleStatus::Voided,
            'voided_at' => '2026-06-30 10:10:00',
        ]);
        $exchangeSale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-06-30 10:30:00',
            'status' => SaleStatus::Paid,
        ]);
        $saleItem = SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 1,
            'unit_price' => 10000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), $this->customerReturnPayload($sale, $exchangeSale, $saleItem))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sale_id')
            ->assertJsonPath('errors.sale_id.0', 'Invoice telah dibatalkan.');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.customer_invoice_validation_failed',
            'module' => 'returns',
            'auditable_type' => Sale::class,
            'auditable_id' => $sale->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.customer_eligibility_failed',
            'module' => 'returns',
            'auditable_type' => Sale::class,
            'auditable_id' => $sale->id,
        ]);
    }

    public function test_customer_return_rejects_invoice_outside_same_day_policy(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 3,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-06-29 10:00:00',
            'status' => SaleStatus::Paid,
        ]);
        $exchangeSale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-06-30 10:30:00',
            'status' => SaleStatus::Paid,
        ]);
        $saleItem = SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 1,
            'unit_price' => 10000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), $this->customerReturnPayload($sale, $exchangeSale, $saleItem, [
                'return_date' => '2026-06-30',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('return_date')
            ->assertJsonPath('errors.return_date.0', 'Return hanya dapat dilakukan pada hari yang sama.');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.customer_same_day_validation_failed',
            'module' => 'returns',
            'auditable_type' => Sale::class,
            'auditable_id' => $sale->id,
        ]);
    }

    public function test_customer_return_respects_configurable_return_window(): void
    {
        app(SystemSettingService::class)->seedDefaults();
        SystemSetting::query()->where('key', 'customer_return_same_day_only')->update(['value' => '0']);
        SystemSetting::query()->where('key', 'customer_return_window_days')->update(['value' => '3']);

        $actor = $this->superAdmin();
        $refs = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 3,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-06-30 10:00:00',
            'status' => SaleStatus::Paid,
        ]);
        $exchangeSale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-07-02 10:30:00',
            'status' => SaleStatus::Paid,
        ]);
        $saleItem = SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 1,
            'unit_price' => 10000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), $this->customerReturnPayload($sale, $exchangeSale, $saleItem, [
                'return_number' => 'RT-SL-WINDOW',
                'return_date' => '2026-07-02',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.customer_return_eligibility.window_days', 3)
            ->assertJsonPath('data.customer_return_eligibility.elapsed_days', 2)
            ->assertJsonPath('data.customer_return_eligibility.within_return_window', true);
    }

    public function test_customer_return_requires_complete_document_checklist(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 3,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-06-30 10:00:00',
            'status' => SaleStatus::Paid,
        ]);
        $exchangeSale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-06-30 10:30:00',
            'status' => SaleStatus::Paid,
        ]);
        $saleItem = SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 1,
            'unit_price' => 10000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), $this->customerReturnPayload($sale, $exchangeSale, $saleItem, [
                'customer_checklist' => [
                    'invoice' => true,
                    'receipt' => true,
                    'packaging' => false,
                    'seal' => true,
                    'box' => true,
                    'accessories' => true,
                ],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('customer_checklist')
            ->assertJsonPath('errors.customer_checklist.0', 'Dokumen belum lengkap: Kemasan.');
    }

    public function test_return_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        ReturnOrder::factory()->count(2)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('returns.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }

    public function test_supplier_return_dashboard_returns_monitoring_summary(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();

        ReturnOrder::factory()->create([
            'branch_id' => $refs['branch']->id,
            'supplier_id' => $refs['supplier']->id,
            'type' => ReturnOrderType::Purchase,
            'status' => ReturnOrderStatus::WaitingPickup,
            'return_date' => now()->toDateString(),
            'subtotal' => 15000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('returns.dashboard', ['branch_id' => $refs['branch']->id]))
            ->assertOk()
            ->assertJsonPath('data.cards.waiting_pickup', 1)
            ->assertJsonPath('data.cards.monthly_return_value', 15000);
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, BusinessAdjustmentSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    private function userWithRole(string $role, ?Branch $branch = null): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());

        if ($branch instanceof Branch) {
            $user->branches()->attach($branch->id, [
                'is_primary' => true,
                'status' => 'active',
            ]);
        }

        $user->load('roles.permissions');

        return $user;
    }

    /**
     * @return array<string, bool>
     */
    private function completeCustomerChecklist(): array
    {
        return [
            'invoice' => true,
            'receipt' => true,
            'packaging' => true,
            'seal' => true,
            'box' => true,
            'accessories' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function customerReturnPayload(Sale $sale, Sale $exchangeSale, SaleItem $saleItem, array $overrides = []): array
    {
        return array_replace_recursive([
            'return_number' => 'RT-SL-ELIGIBILITY',
            'type' => ReturnOrderType::Sale->value,
            'sale_id' => $sale->id,
            'exchange_sale_id' => $exchangeSale->id,
            'return_date' => $sale->sale_date?->toDateString() ?? '2026-06-30',
            'customer_checklist' => $this->completeCustomerChecklist(),
            'items' => [
                [
                    'sale_item_id' => $saleItem->id,
                    'quantity' => 1,
                    'reason_code' => 'damaged',
                    'reason' => 'Retur customer.',
                ],
            ],
        ], $overrides);
    }

    /**
     * @return array{sale: Sale, exchangeSale: Sale, saleItem: SaleItem}
     */
    private function customerReturnSettlementFixture(float $exchangeTotal): array
    {
        $refs = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 3,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-06-30 10:00:00',
            'subtotal' => 20000,
            'grand_total' => 20000,
            'paid_amount' => 20000,
            'status' => SaleStatus::Paid,
        ]);
        $exchangeSale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_date' => '2026-06-30 10:30:00',
            'subtotal' => $exchangeTotal,
            'grand_total' => $exchangeTotal,
            'paid_amount' => $exchangeTotal,
            'status' => SaleStatus::Paid,
        ]);
        $saleItem = SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 2,
            'unit_price' => 10000,
            'discount_amount' => 0,
            'tax_base' => 20000,
            'tax_amount' => 0,
            'line_total' => 20000,
        ]);
        SaleItem::factory()->create([
            'sale_id' => $exchangeSale->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 1,
            'unit_price' => $exchangeTotal,
            'discount_amount' => 0,
            'tax_base' => $exchangeTotal,
            'tax_amount' => 0,
            'line_total' => $exchangeTotal,
        ]);

        return [
            'sale' => $sale,
            'exchangeSale' => $exchangeSale,
            'saleItem' => $saleItem,
        ];
    }

    private function references(): array
    {
        return [
            'branch' => Branch::factory()->create(),
            'patient' => Patient::factory()->create(),
            'supplier' => Supplier::factory()->create(),
            'medicine' => Medicine::factory()->create(),
        ];
    }
}
