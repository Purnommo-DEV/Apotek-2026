<?php

namespace Tests\Feature;

use App\Enums\BatchHealth;
use App\Enums\BatchLifecycleState;
use App\Enums\CreditNoteStatus;
use App\Enums\ProductType;
use App\Enums\ReturnOrderType;
use App\Enums\SalePaymentMethod;
use App\Enums\StockMovementType;
use App\Enums\SupplierInvoiceStatus;
use App\Enums\SupplierPaymentStatus;
use App\Enums\TaxClass;
use App\Enums\WarehouseStatus;
use App\Models\BatchLifecycleSnapshot;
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
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierInvoiceItem;
use App\Models\SupplierPayment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use App\Services\Foundation\InventoryEngine;
use App\Services\Master\StockService;
use App\Services\Policy\Batch\BatchTraceabilityService;
use App\Services\Policy\Batch\EnterpriseBatchLifecycleService;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class EnterpriseBatchLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-07-18 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_inventory_movement_creates_canonical_timeline_and_retry_is_idempotent(): void
    {
        $fixture = $this->fixture();
        $stock = $this->addStock($fixture, 'BATCH-LIFECYCLE-001', now()->addYear(), 10);
        $snapshots = $this->snapshots($stock);

        $this->assertSame([
            BatchLifecycleState::Created,
            BatchLifecycleState::Available,
        ], $snapshots->pluck('state')->all());
        $this->assertSame($stock->stock_identity, $snapshots->last()->stock_identity);
        $this->assertSame($stock->stock_identity, $snapshots->last()->payload['identity']['batch_identity']);
        $this->assertSame('medicine_stocks.stock_identity', $snapshots->last()->payload['lifecycle']['identity_source']);
        $this->assertSame('InventoryEngine', $snapshots->last()->payload['lifecycle']['quantity_owner']);
        $this->assertSame($fixture['actor']->id, $snapshots->last()->payload['event']['actor_id']);
        $this->assertSame('inventory', $snapshots->last()->payload['event']['module']);
        $this->assertTrue($snapshots->last()->payload['traceability']['complete']);
        $this->assertSame('event_checkpoint', $snapshots->last()->payload['traceability']['projection']);
        $this->assertLessThanOrEqual(2, $snapshots->last()->payload['traceability']['node_count']);

        $profile = app(EnterpriseBatchLifecycleService::class)->profile($stock->refresh(), $fixture['actor']);
        $this->assertArrayHasKey('nodes', $profile['traceability']);
        $this->assertGreaterThanOrEqual(1, $profile['traceability']['node_count']);

        $movement = StockMovement::query()->where('medicine_stock_id', $stock->id)->firstOrFail();
        app(EnterpriseBatchLifecycleService::class)->recordMovement($movement);

        $this->assertCount(2, $this->snapshots($stock));
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_traceability_projection_does_not_hydrate_historical_snapshot_payloads(): void
    {
        $fixture = $this->fixture();
        $stock = $this->addStock($fixture, 'BATCH-TRACE-PROJECTION-001', now()->addYear(), 10);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            app(BatchTraceabilityService::class)->trace($stock->refresh());
            $snapshotQueries = collect(DB::getQueryLog())
                ->pluck('query')
                ->filter(fn (string $query): bool => str_contains(strtolower($query), 'batch_lifecycle_snapshots'))
                ->values();
        } finally {
            DB::disableQueryLog();
        }

        $this->assertNotEmpty($snapshotQueries);
        $projection = strtolower($snapshotQueries->last());
        $this->assertStringContainsString('snapshot_uid', $projection);
        $this->assertStringNotContainsString('payload', $projection);
    }

    public function test_long_history_uses_bounded_snapshot_checkpoint_and_bulk_reference_resolution(): void
    {
        $fixture = $this->fixture();
        $stock = $this->addStock($fixture, 'BATCH-LONG-HISTORY-001', now()->addYear(), 100);
        StockMovement::withoutEvents(fn () => StockMovement::factory()->count(30)->create([
            'branch_id' => $fixture['branch']->id,
            'warehouse_id' => $fixture['warehouse']->id,
            'medicine_id' => $fixture['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'created_by' => $fixture['actor']->id,
            'movement_type' => StockMovementType::Sale,
            'batch_number' => $stock->batch_number,
            'expired_at' => $stock->expired_at,
            'quantity_before' => 100,
            'quantity_change' => -1,
            'quantity_after' => 99,
            'movement_at' => now(),
            'notes' => 'Declared external test reference.',
        ]));
        $movement = StockMovement::withoutEvents(fn () => StockMovement::factory()->create([
            'branch_id' => $fixture['branch']->id,
            'warehouse_id' => $fixture['warehouse']->id,
            'medicine_id' => $fixture['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'created_by' => $fixture['actor']->id,
            'movement_type' => StockMovementType::Sale,
            'reference_number' => 'LONG-HISTORY-FINAL',
            'batch_number' => $stock->batch_number,
            'expired_at' => $stock->expired_at,
            'quantity_before' => 100,
            'quantity_change' => -1,
            'quantity_after' => 99,
            'movement_at' => now(),
            'notes' => 'Declared external final reference.',
        ]));

        app(EnterpriseBatchLifecycleService::class)->recordMovement($movement);
        $checkpoint = $this->snapshots($stock)->last()->payload['traceability'];
        $this->assertSame('event_checkpoint', $checkpoint['projection']);
        $this->assertLessThanOrEqual(2, $checkpoint['node_count']);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $trace = app(BatchTraceabilityService::class)->trace($stock->refresh());
            $queries = collect(DB::getQueryLog())->pluck('query')->map('strtolower');
        } finally {
            DB::disableQueryLog();
        }

        $this->assertTrue($trace->complete());
        $normalizedQueries = $queries->map(
            static fn (string $query): string => str_replace(['`', '"', '[', ']'], '', $query)
        );
        $bulkLookups = $normalizedQueries->filter(fn (string $query): bool => collect([
            'receipt_number',
            'opening_number',
            'sale_number',
            'transfer_number',
            'return_number',
            'opname_number',
        ])->contains(fn (string $column): bool => str_contains($query, "{$column} in (")));
        $this->assertCount(6, $bulkLookups);
    }

    public function test_receiving_records_order_quality_health_policy_and_pricing_evidence(): void
    {
        $fixture = $this->fixture();
        $stock = $this->addStock(
            $fixture,
            'BATCH-RECEIVING-001',
            now()->addDays(30),
            25,
            StockMovementType::Purchase,
            'GR-LIFECYCLE-001'
        );
        $snapshots = $this->snapshots($stock);

        $this->assertSame([
            BatchLifecycleState::Created,
            BatchLifecycleState::Ordered,
            BatchLifecycleState::Received,
            BatchLifecycleState::QualityCheck,
            BatchLifecycleState::NearExpired,
        ], $snapshots->pluck('state')->all());
        $last = $snapshots->last();
        $this->assertSame(BatchHealth::NearExpired, $last->health);
        $this->assertSame('BATCH.NEAR_EXPIRED', $last->payload['policy']['health_decision']['batch-'.$stock->id][0]['reason_code']);
        $this->assertSame('4.0.0', $last->payload['identity']['lifecycle_version']);
        $this->assertArrayHasKey('pricing_version', $last->payload['pricing']);
        $this->assertFalse($last->payload['pricing']['mutation_performed']);
        $this->assertNull($last->payload['identity']['manufactured_at']);
        $this->assertNull($last->payload['identity']['rack_reference']);
    }

    public function test_reservation_and_duplicate_submit_preserve_quantity_and_state(): void
    {
        $fixture = $this->fixture();
        $stock = $this->addStock($fixture, 'BATCH-RESERVE-001', now()->addYear(), 10);
        $engine = app(InventoryEngine::class);

        $reservation = $engine->reserve($stock, 3, $fixture['actor'], 'session-reserve-001', now()->addHour());
        $duplicate = $engine->reserve($stock, 3, $fixture['actor'], 'session-reserve-001', now()->addHour());

        $this->assertTrue($reservation->is($duplicate));
        $this->assertDatabaseCount('stock_reservations', 1);
        $this->assertSame(10.0, (float) $stock->refresh()->quantity);
        $this->assertSame(BatchLifecycleState::Reserved, $this->snapshots($stock)->last()->state);
        $this->assertSame(3.0, (float) $this->snapshots($stock)->last()->payload['quantities']['reserved']);

        $engine->releaseReservation($reservation, $fixture['actor']);

        $this->assertSame('released', $reservation->refresh()->status);
        $this->assertSame(BatchLifecycleState::Available, $this->snapshots($stock)->last()->state);
        $this->assertSame(0.0, (float) $this->snapshots($stock)->last()->payload['quantities']['reserved']);
    }

    public function test_replay_uses_immutable_historical_snapshot_instead_of_current_policy(): void
    {
        $fixture = $this->fixture();
        $stock = $this->addStock($fixture, 'BATCH-REPLAY-001', now()->addYear(), 10);
        $service = app(EnterpriseBatchLifecycleService::class);
        $historical = $service->replay($stock, '2026-07-18 09:00:01');

        Carbon::setTestNow('2026-07-18 10:00:00');
        app(InventoryEngine::class)->applyToStock(
            $stock,
            StockMovementType::AdjustmentOut,
            -3,
            $fixture['actor'],
            [
                'reference_number' => 'ADJ-REPLAY-002',
                'notes' => 'Lifecycle replay second mutation.',
            ]
        );
        $fixture['medicine']->update(['selling_price' => 999999]);
        $this->setting('expired_warning_days', '1', 'number');
        $replayed = $service->replay($stock->refresh(), '2026-07-18 09:00:01');

        $this->assertNotNull($historical);
        $this->assertSame($historical['integrity_hash'], $replayed['integrity_hash']);
        $this->assertSame(10.0, (float) $replayed['quantities']['current']);
        $this->assertSame(12500.0, (float) $replayed['price']['unit_price']);
        $this->assertFalse($replayed['replay']['reevaluated']);
        $this->assertSame(7.0, (float) $stock->refresh()->quantity);
    }

    public function test_snapshots_are_immutable_and_outer_transaction_rollback_removes_all_evidence(): void
    {
        $fixture = $this->fixture();
        $stock = $this->addStock($fixture, 'BATCH-IMMUTABLE-001', now()->addYear(), 4);
        $snapshot = $this->snapshots($stock)->first();

        try {
            $snapshot->fill(['reason' => 'tampered'])->save();
            $this->fail('Snapshot update should have been rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Batch lifecycle snapshots are immutable.', $exception->getMessage());
        }

        try {
            $snapshot->fresh()->delete();
            $this->fail('Snapshot delete should have been rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Batch lifecycle snapshots are immutable.', $exception->getMessage());
        }

        $movementCount = StockMovement::query()->count();
        $snapshotCount = BatchLifecycleSnapshot::query()->withoutGlobalScopes()->count();
        try {
            DB::transaction(function () use ($fixture): void {
                $this->addStock($fixture, 'BATCH-ROLLBACK-001', now()->addYear(), 5);
                throw new RuntimeException('Forced rollback.');
            });
            $this->fail('Outer transaction should have rolled back.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Forced rollback.', $exception->getMessage());
        }

        $this->assertSame($movementCount, StockMovement::query()->count());
        $this->assertSame($snapshotCount, BatchLifecycleSnapshot::query()->withoutGlobalScopes()->count());
        $this->assertDatabaseMissing('medicine_stocks', ['batch_number' => 'BATCH-ROLLBACK-001']);
    }

    public function test_pos_sale_keeps_fefo_and_captures_price_policy_and_traceability(): void
    {
        $fixture = $this->fixture();
        $near = $this->addStock($fixture, 'BATCH-FEFO-NEAR', now()->addDays(20), 2);
        $far = $this->addStock($fixture, 'BATCH-FEFO-FAR', now()->addDays(180), 4);

        $this->actingAs($fixture['actor'])
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), [
                'branch_id' => $fixture['branch']->id,
                'patient_id' => $fixture['patient']->id,
                'sale_number' => 'SL-LIFECYCLE-FEFO-001',
                'sale_date' => now()->toDateTimeString(),
                'payment_method' => SalePaymentMethod::Cash->value,
                'paid_amount' => 37500,
                'notes' => 'Lifecycle FEFO sale.',
                'items' => [[
                    'medicine_id' => $fixture['medicine']->id,
                    'quantity' => 3,
                    'unit_price' => 12500,
                    'discount_percent' => 0,
                    'notes' => 'Lifecycle FEFO line.',
                ]],
            ])
            ->assertCreated();

        $sale = Sale::query()->where('sale_number', 'SL-LIFECYCLE-FEFO-001')->firstOrFail();
        $this->assertSame(
            ['BATCH-FEFO-NEAR', 'BATCH-FEFO-FAR'],
            $sale->items()->orderBy('id')->pluck('batch_number')->all()
        );
        $this->assertSame(0.0, (float) $near->refresh()->quantity);
        $this->assertSame(3.0, (float) $far->refresh()->quantity);
        $this->assertSame(BatchLifecycleState::Sold, $this->snapshots($near)->last()->state);
        $this->assertSame(BatchLifecycleState::Available, $this->snapshots($far)->last()->state);

        $saleSnapshot = $this->snapshots($far)
            ->first(fn (BatchLifecycleSnapshot $snapshot): bool => $snapshot->event_type === 'stock_movement.sale');
        $this->assertNotNull($saleSnapshot);
        $this->assertSame('sale_item_snapshot', $saleSnapshot->payload['price']['source']);
        $this->assertArrayHasKey('decision_id', $saleSnapshot->payload['policy']);
        $this->assertArrayHasKey('decision_id', $saleSnapshot->payload['pricing']);
        $trace = app(BatchTraceabilityService::class)->trace($far->refresh());
        $this->assertTrue($trace->complete());
        $this->assertContains('pos', array_column($trace->nodes, 'type'));
    }

    public function test_transfer_preserves_distinct_stock_identities_and_bidirectional_lineage(): void
    {
        $fixture = $this->fixture();
        $destinationWarehouse = Warehouse::factory()->create([
            'branch_id' => $fixture['branch']->id,
            'status' => WarehouseStatus::Active,
        ]);
        $source = $this->addStock($fixture, 'BATCH-TRANSFER-001', now()->addYear(), 8);
        $destination = app(InventoryEngine::class)->findOrCreateStock([
            'branch_id' => $fixture['branch']->id,
            'warehouse_id' => $destinationWarehouse->id,
            'medicine_id' => $fixture['medicine']->id,
            'batch_number' => $source->batch_number,
            'expired_at' => $source->expired_at->toDateString(),
            'received_at' => $source->received_at->toDateString(),
        ], $fixture['actor']);
        $transfer = WarehouseTransfer::factory()->create([
            'source_warehouse_id' => $fixture['warehouse']->id,
            'destination_warehouse_id' => $destinationWarehouse->id,
            'requested_by' => $fixture['actor']->id,
            'transfer_number' => 'TRF-LIFECYCLE-001',
        ]);
        WarehouseTransferItem::factory()->create([
            'warehouse_transfer_id' => $transfer->id,
            'medicine_id' => $fixture['medicine']->id,
            'source_stock_id' => $source->id,
            'destination_stock_id' => $destination->id,
            'batch_number' => $source->batch_number,
            'expired_at' => $source->expired_at,
            'requested_quantity' => 3,
            'shipped_quantity' => 3,
            'received_quantity' => 3,
        ]);

        app(InventoryEngine::class)->applyToStock(
            $source,
            StockMovementType::TransferOut,
            -3,
            $fixture['actor'],
            ['reference_number' => $transfer->transfer_number, 'notes' => 'Transfer source lifecycle.']
        );
        app(InventoryEngine::class)->applyToStock(
            $destination,
            StockMovementType::TransferIn,
            3,
            $fixture['actor'],
            ['reference_number' => $transfer->transfer_number, 'notes' => 'Transfer destination lifecycle.']
        );

        $this->assertNotSame($source->stock_identity, $destination->stock_identity);
        $this->assertSame(5.0, (float) $source->refresh()->quantity);
        $this->assertSame(3.0, (float) $destination->refresh()->quantity);
        $sourceTrace = app(BatchTraceabilityService::class)->trace($source);
        $destinationTrace = app(BatchTraceabilityService::class)->trace($destination);
        $this->assertTrue($sourceTrace->complete());
        $this->assertTrue($destinationTrace->complete());
        $this->assertContains('transfer_lineage', array_column($sourceTrace->links, 'relation'));
        $this->assertContains('transfer_lineage', array_column($destinationTrace->links, 'relation'));
        $this->assertSame([
            BatchLifecycleState::Created,
            BatchLifecycleState::Received,
            BatchLifecycleState::QualityCheck,
            BatchLifecycleState::Available,
        ], $this->snapshots($destination)->pluck('state')->all());
    }

    public function test_destroyed_return_is_terminal_only_while_stock_is_exhausted(): void
    {
        $fixture = $this->fixture();
        $stock = $this->addStock($fixture, 'BATCH-RETURN-DESTROY-001', now()->addYear(), 1);
        app(InventoryEngine::class)->applyToStock(
            $stock,
            StockMovementType::Sale,
            -1,
            $fixture['actor'],
            ['reference_number' => 'SL-EXTERNAL-DESTROY-001', 'notes' => 'External sale fixture.']
        );
        $return = ReturnOrder::factory()->create([
            'branch_id' => $fixture['branch']->id,
            'created_by' => $fixture['actor']->id,
            'return_number' => 'RT-LIFECYCLE-DESTROY-001',
        ]);
        $item = ReturnOrderItem::factory()->create([
            'return_order_id' => $return->id,
            'medicine_id' => $fixture['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 1,
            'base_quantity' => 1,
            'reason_code' => 'damaged',
            'reason' => 'Barang rusak setelah penjualan.',
        ]);
        $item->fill([
            'inspection_result' => 'DESTROY',
            'disposition' => 'destroyed',
            'inspection_note' => 'Unit dimusnahkan dan stok sumber sudah habis.',
            'inventory_posted_at' => now(),
            'inventory_posted_by' => $fixture['actor']->id,
        ])->save();

        $this->assertSame(BatchLifecycleState::Destroyed, $this->snapshots($stock)->last()->state);
        $this->assertSame(BatchHealth::Destroyed, $this->snapshots($stock)->last()->health);
        $this->assertSame(1.0, (float) $this->snapshots($stock)->last()->payload['quantities']['destroyed']);

        app(InventoryEngine::class)->applyToStock(
            $stock,
            StockMovementType::SaleReturn,
            1,
            $fixture['actor'],
            ['reference_number' => $return->return_number, 'notes' => 'Later sellable customer return.']
        );

        $this->assertSame(BatchLifecycleState::Available, $this->snapshots($stock)->last()->state);
        $this->assertSame(BatchHealth::Returned, $this->snapshots($stock)->last()->health);
        $this->assertTrue(app(BatchTraceabilityService::class)->trace($stock)->complete());
    }

    public function test_quarantine_disposition_is_recorded_on_destination_stock_identity(): void
    {
        $fixture = $this->fixture();
        $quarantine = Warehouse::factory()->create([
            'branch_id' => $fixture['branch']->id,
            'status' => WarehouseStatus::Active,
        ]);
        $source = $this->addStock($fixture, 'BATCH-QUARANTINE-001', now()->addYear(), 1);
        $return = ReturnOrder::factory()->create([
            'branch_id' => $fixture['branch']->id,
            'created_by' => $fixture['actor']->id,
            'return_number' => 'RT-LIFECYCLE-QUARANTINE-001',
        ]);
        $item = ReturnOrderItem::factory()->create([
            'return_order_id' => $return->id,
            'medicine_id' => $fixture['medicine']->id,
            'medicine_stock_id' => $source->id,
            'quantity' => 1,
            'base_quantity' => 1,
            'reason' => 'Perlu pemeriksaan lanjutan.',
        ]);
        $destination = app(InventoryEngine::class)->increase([
            'branch_id' => $fixture['branch']->id,
            'warehouse_id' => $quarantine->id,
            'medicine_id' => $fixture['medicine']->id,
            'batch_number' => $source->batch_number,
            'expired_at' => $source->expired_at->toDateString(),
            'received_at' => $source->received_at->toDateString(),
            'quantity' => 1,
            'reference_number' => $return->return_number,
            'notes' => 'Customer return entered into quarantine.',
        ], StockMovementType::SaleReturn, $fixture['actor']);
        $item->fill([
            'inspection_result' => 'QUARANTINE',
            'disposition' => 'quarantined',
            'inspection_note' => 'Karantina untuk pemeriksaan lanjutan.',
            'disposition_warehouse_id' => $quarantine->id,
            'inventory_posted_at' => now(),
            'inventory_posted_by' => $fixture['actor']->id,
        ])->save();

        $this->assertSame(BatchLifecycleState::Quarantine, $this->snapshots($destination)->last()->state);
        $this->assertSame(BatchHealth::Quarantine, $this->snapshots($destination)->last()->health);
        $trace = app(BatchTraceabilityService::class)->trace($destination);
        $this->assertTrue($trace->complete());
        $this->assertContains('return', array_column($trace->nodes, 'type'));
    }

    public function test_invoice_payment_and_credit_note_extend_timeline_without_stock_mutation(): void
    {
        $fixture = $this->fixture();
        $stock = $this->addStock($fixture, 'BATCH-DOCUMENT-001', now()->addYear(), 12);
        $supplier = Supplier::factory()->create();
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $fixture['branch']->id,
            'supplier_id' => $supplier->id,
            'created_by' => $fixture['actor']->id,
            'purchase_number' => 'PO-LIFECYCLE-DOCUMENT-001',
        ]);
        $purchaseItem = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'medicine_id' => $fixture['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'batch_number' => $stock->batch_number,
            'expired_at' => $stock->expired_at,
            'quantity' => 12,
            'received_quantity' => 12,
            'unit_price' => 10000,
            'line_total' => 120000,
        ]);
        $receipt = GoodsReceipt::query()->create([
            'purchase_order_id' => $purchase->id,
            'branch_id' => $fixture['branch']->id,
            'supplier_id' => $supplier->id,
            'received_by' => $fixture['actor']->id,
            'receipt_number' => 'GR-LIFECYCLE-DOCUMENT-001',
            'receipt_date' => now()->toDateString(),
            'supplier_invoice_number' => 'INV-LIFECYCLE-DOCUMENT-001',
            'total_ordered_qty' => 12,
            'total_previous_received_qty' => 0,
            'total_received_qty' => 12,
            'total_remaining_qty' => 0,
            'notes' => 'Document timeline fixture.',
        ]);
        $receiptItem = GoodsReceiptItem::query()->create([
            'goods_receipt_id' => $receipt->id,
            'purchase_order_id' => $purchase->id,
            'purchase_order_item_id' => $purchaseItem->id,
            'medicine_id' => $fixture['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'unit_id' => $fixture['medicine']->medicine_unit_id,
            'ordered_quantity' => 12,
            'previous_received_quantity' => 0,
            'received_quantity' => 12,
            'remaining_quantity' => 0,
            'base_received_quantity' => 12,
            'conversion_factor' => 1,
            'batch_number' => $stock->batch_number,
            'expired_at' => $stock->expired_at,
            'item_condition' => 'good',
        ]);
        $invoice = SupplierInvoice::query()->create([
            'branch_id' => $fixture['branch']->id,
            'supplier_id' => $supplier->id,
            'purchase_order_id' => $purchase->id,
            'goods_receipt_id' => $receipt->id,
            'created_by' => $fixture['actor']->id,
            'invoice_number' => 'INV-LIFECYCLE-DOCUMENT-001',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => SupplierInvoiceStatus::Draft,
            'payment_status' => 'unpaid',
            'matching_status' => 'matched',
        ]);
        SupplierInvoiceItem::query()->create([
            'supplier_invoice_id' => $invoice->id,
            'goods_receipt_item_id' => $receiptItem->id,
            'purchase_order_item_id' => $purchaseItem->id,
            'medicine_id' => $fixture['medicine']->id,
            'unit_id' => $fixture['medicine']->medicine_unit_id,
            'product_name_snapshot' => $fixture['medicine']->name,
            'ordered_quantity' => 12,
            'received_quantity' => 12,
            'invoice_quantity' => 12,
            'unit_price' => 10000,
            'subtotal' => 120000,
            'line_total' => 120000,
            'matching_status' => 'matched',
        ]);
        $invoice->forceFill([
            'subtotal' => 120000,
            'grand_total' => 120000,
            'outstanding_amount' => 120000,
        ])->save();
        $invoice->forceFill([
            'status' => SupplierInvoiceStatus::Registered,
            'registered_by' => $fixture['actor']->id,
            'registered_at' => now(),
        ])->save();
        $payment = SupplierPayment::query()->create([
            'branch_id' => $fixture['branch']->id,
            'supplier_id' => $supplier->id,
            'supplier_invoice_id' => $invoice->id,
            'created_by' => $fixture['actor']->id,
            'payment_number' => 'PAY-LIFECYCLE-DOCUMENT-001',
            'payment_date' => now()->toDateString(),
            'invoice_total' => 120000,
            'credit_note_amount' => 0,
            'amount' => 120000,
            'outstanding_before' => 120000,
            'outstanding_after' => 0,
            'payment_method' => 'transfer',
            'reference_number' => 'BANK-LIFECYCLE-001',
            'status' => SupplierPaymentStatus::Draft,
        ]);
        $payment->forceFill([
            'status' => SupplierPaymentStatus::Verified,
            'verified_by' => $fixture['actor']->id,
            'verified_at' => now(),
        ])->save();
        $return = ReturnOrder::factory()->create([
            'branch_id' => $fixture['branch']->id,
            'supplier_id' => $supplier->id,
            'purchase_order_id' => $purchase->id,
            'created_by' => $fixture['actor']->id,
            'return_number' => 'RT-LIFECYCLE-DOCUMENT-001',
            'type' => ReturnOrderType::Purchase,
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $return->id,
            'purchase_order_item_id' => $purchaseItem->id,
            'goods_receipt_item_id' => $receiptItem->id,
            'medicine_id' => $fixture['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 1,
            'base_quantity' => 1,
            'reason' => 'Supplier return document fixture.',
        ]);
        CreditNote::query()->create([
            'branch_id' => $fixture['branch']->id,
            'supplier_id' => $supplier->id,
            'return_order_id' => $return->id,
            'purchase_order_id' => $purchase->id,
            'registered_by' => $fixture['actor']->id,
            'credit_note_number' => 'CN-LIFECYCLE-DOCUMENT-001',
            'supplier_invoice_number' => $invoice->invoice_number,
            'invoice_reference' => $invoice->invoice_number,
            'issued_date' => now()->toDateString(),
            'effective_date' => now()->toDateString(),
            'expired_at' => now()->addYear()->toDateString(),
            'initial_amount' => 10000,
            'status' => CreditNoteStatus::Active,
            'registered_at' => now(),
            'notes' => 'Credit Note lifecycle fixture.',
        ]);
        app(StockService::class)->opname([
            'idempotency_key' => 'opname-lifecycle-document-001',
            'medicine_stock_id' => $stock->id,
            'opname_date' => now()->toDateString(),
            'counted_quantity' => 12,
            'unit_id' => $fixture['medicine']->medicine_unit_id,
            'notes' => 'Zero-difference lifecycle count.',
        ], $fixture['actor']);

        $eventTypes = $this->snapshots($stock)->pluck('event_type')->all();
        $this->assertContains('supplier_invoice.draft', $eventTypes);
        $this->assertContains('supplier_invoice.registered', $eventTypes);
        $this->assertContains('supplier_payment.draft', $eventTypes);
        $this->assertContains('supplier_payment.verified', $eventTypes);
        $this->assertContains('credit_note.active', $eventTypes);
        $this->assertContains('stock_opname.counted', $eventTypes);
        $this->assertLessThanOrEqual(
            160,
            $this->snapshots($stock)->max(fn (BatchLifecycleSnapshot $snapshot): int => strlen($snapshot->event_key))
        );
        $this->assertSame(12.0, (float) $stock->refresh()->quantity);
        $trace = app(BatchTraceabilityService::class)->trace($stock);
        $this->assertTrue($trace->complete());
        $this->assertContains('supplier_invoice', array_column($trace->nodes, 'type'));
        $this->assertContains('supplier_payment', array_column($trace->nodes, 'type'));
        $this->assertContains('credit_note', array_column($trace->nodes, 'type'));
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(): array
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $actor = User::factory()->create();
        $actor->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $actor->load('roles.permissions');
        $this->actingAs($actor);
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create([
            'branch_id' => $branch->id,
            'status' => WarehouseStatus::Active,
            'is_default' => true,
        ]);
        $medicine = Medicine::factory()->create([
            'product_type' => ProductType::Medicine,
            'selling_price' => 12500,
            'tax_class' => TaxClass::NonTaxable,
            'minimum_stock' => 2,
            'uses_batch' => true,
            'uses_expiry' => true,
            'requires_prescription' => false,
        ]);
        $this->setting('batch_lifecycle_enabled', '1', 'boolean');
        $this->setting('batch_lifecycle_version', '4.0.0', 'text');
        $this->setting('batch_lifecycle_effective_from', '2026-07-17 00:00:00', 'datetime-local');
        $this->setting('expired_warning_days', '90', 'number');
        $this->setting('dynamic_pricing_enabled', '0', 'boolean');
        $this->setting('transaction_rounding', 'none', 'select');
        $this->setting('stock_minus_policy', 'deny', 'select');
        $this->setting('prescription_policy', 'approval', 'select');
        $this->setting('enable_sales_discount', '1', 'boolean');
        $this->setting('enable_sales_tax', '1', 'boolean');
        $this->setting('enable_reserved_stock', '1', 'boolean');

        return [
            'actor' => $actor,
            'branch' => $branch,
            'warehouse' => $warehouse,
            'medicine' => $medicine,
            'patient' => Patient::factory()->create(),
        ];
    }

    private function addStock(
        array $fixture,
        string $batchNumber,
        mixed $expiredAt,
        float $quantity,
        StockMovementType $type = StockMovementType::AdjustmentIn,
        ?string $reference = null
    ): MedicineStock {
        return app(InventoryEngine::class)->increase([
            'branch_id' => $fixture['branch']->id,
            'warehouse_id' => $fixture['warehouse']->id,
            'medicine_id' => $fixture['medicine']->id,
            'batch_number' => $batchNumber,
            'expired_at' => Carbon::parse($expiredAt)->toDateString(),
            'received_at' => now()->subDays(10)->toDateString(),
            'quantity' => $quantity,
            'unit_id' => $fixture['medicine']->medicine_unit_id,
            'reference_number' => $reference ?? 'ADJ-'.$batchNumber,
            'notes' => 'Enterprise Batch Lifecycle test evidence.',
        ], $type, $fixture['actor']);
    }

    /**
     * @return Collection<int, BatchLifecycleSnapshot>
     */
    private function snapshots(MedicineStock $stock)
    {
        return BatchLifecycleSnapshot::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->orderBy('sequence')
            ->get();
    }

    private function setting(string $key, string $value, string $type): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => $key],
            [
                'group' => 'batch_lifecycle_test',
                'label' => $key,
                'type' => $type,
                'value' => $value,
                'options' => null,
                'sort_order' => 1,
            ]
        );
    }
}
