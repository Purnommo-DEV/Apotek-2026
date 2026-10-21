<?php

namespace Tests\Feature;

use App\Enums\FinancialRecordType;
use App\Enums\ProcurementLetterType;
use App\Enums\ProductType;
use App\Enums\PurchaseRequestPriority;
use App\Enums\PurchaseRequestStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\StockMovementType;
use App\Enums\TaxClass;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\FinancialRecord;
use App\Models\GoodsReceipt;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\MedicineUnitConversion;
use App\Models\ProcurementLetter;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatusHistory;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Master\ProcurementLetterService;
use App\Services\Master\PurchaseService;
use App\Support\ProductGenericSupport;
use Database\Seeders\BusinessAdjustmentSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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
            ->assertOk()
            ->assertSee('Cetak Surat Pesanan')
            ->assertSee('data-purchase-document-modal', false)
            ->assertSee('documentPlatformPrepareUrl', false)
            ->assertSee('canPrepareOperationalDocument', false)
            ->assertSee('Jenis Surat Pesanan')
            ->assertSee('Menentukan template Surat Pesanan yang akan digunakan saat proses cetak.')
            ->assertSee('Surat Pesanan Operasional')
            ->assertSee('Jenis surat mengikuti pilihan pada Purchase Order dan langsung menentukan template dokumen operasional.')
            ->assertSee('overflow-x-hidden overflow-y-auto', false)
            ->assertSee('lg:overflow-hidden', false);

        $purchaseScript = file_get_contents(public_path('js/modules/purchase.js'));
        $this->assertIsString($purchaseScript);
        $this->assertStringContainsString('Download PDF', $purchaseScript);
        $this->assertStringContainsString('Download Excel', $purchaseScript);
        $this->assertStringContainsString('Cetak Browser', $purchaseScript);
        $this->assertStringContainsString('documentPlatformPrepareUrl', $purchaseScript);
        $this->assertStringContainsString('data-purchase-source-number=', $purchaseScript);
        $this->assertStringContainsString(".data('purchase-source-number')", $purchaseScript);
        $this->assertStringNotContainsString("data-purchase-document-number=\"' + escapeHtml(row.purchase_number", $purchaseScript);
        $this->assertStringContainsString("function resetForm() {\n        setLoading(\$form, false);", $purchaseScript);
        $this->assertStringContainsString("\$button.attr('data-original-text', originalText);", $purchaseScript);
        $this->assertStringContainsString('$button.text(originalText);', $purchaseScript);
    }

    public function test_approved_purchase_request_can_be_converted_to_purchase_order_additively(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $warehouse = Warehouse::factory()->create(['branch_id' => $references['branch']->id]);
        $purchaseRequest = PurchaseRequest::query()->create([
            'branch_id' => $references['branch']->id,
            'warehouse_id' => $warehouse->id,
            'requested_by' => $actor->id,
            'approved_by' => $actor->id,
            'request_number' => 'PR-PO-002-001',
            'request_date' => '2026-07-13',
            'priority' => PurchaseRequestPriority::High,
            'estimated_needed_date' => '2026-07-20',
            'status' => PurchaseRequestStatus::Approved,
            'product_count' => 1,
            'total_quantity' => 7,
            'estimated_value' => 70000,
            'notes' => 'Kebutuhan operasional dari Purchase Request.',
            'approved_at' => now(),
        ]);
        PurchaseRequestItem::query()->create([
            'purchase_request_id' => $purchaseRequest->id,
            'medicine_id' => $references['medicine']->id,
            'requested_quantity' => 7,
            'last_purchase_price_snapshot' => 10000,
            'estimated_value' => 70000,
            'notes' => 'Catatan item harus berasal dari PR.',
        ]);

        $payload = $this->purchasePayload($references, [
            'source_mode' => 'purchase_request',
            'purchase_request_id' => $purchaseRequest->id,
            'purchase_number' => 'PO-PR-001',
            'supplier_invoice_number' => 'INV-PO-002-001',
            'notes' => '',
            'items' => [
                $this->itemPayload($references, [
                    'quantity' => 99,
                    'unit_price' => 12500,
                    'discount_percent' => 5,
                    'notes' => 'Catatan manipulasi dari form.',
                ]),
            ],
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('data.purchase_number', 'PO-PR-001')
            ->assertJsonPath('data.purchase_request.request_number', 'PR-PO-002-001')
            ->assertJsonPath('data.purchase_request.warehouse_name', $warehouse->name)
            ->assertJsonPath('data.procurement_summary.purchase_request_label', 'PR-PO-002-001')
            ->assertJsonPath('data.supplier_snapshot.active_purchase_orders', 1)
            ->assertJsonPath('data.procurement_timeline.0.is_active', true)
            ->assertJsonPath('data.procurement_timeline.4.is_pending', true)
            ->assertJsonPath('data.procurement_timeline.4.notes', 'Invoice INV-PO-002-001 telah direferensikan dan menunggu Goods Receiving.')
            ->assertJsonCount(6, 'data.procurement_timeline');

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-PR-001')->firstOrFail();
        $item = $purchase->items()->firstOrFail();
        $purchaseRequest->refresh();

        $this->assertSame('7.00', $item->quantity);
        $this->assertSame('12500.00', $item->unit_price);
        $this->assertSame('5.00', $item->discount_percent);
        $this->assertSame('Catatan item harus berasal dari PR.', $item->notes);
        $this->assertSame('Kebutuhan operasional dari Purchase Request.', $purchase->notes);
        $this->assertSame(PurchaseRequestStatus::ConvertedToPurchaseOrder, $purchaseRequest->status);
        $this->assertSame($purchase->id, $purchaseRequest->converted_purchase_order_id);
        $this->assertSame($purchaseRequest->id, $purchase->purchaseRequest()->firstOrFail()->id);
        $this->assertDatabaseHas('purchase_request_status_histories', [
            'purchase_request_id' => $purchaseRequest->id,
            'from_status' => PurchaseRequestStatus::Approved->value,
            'to_status' => PurchaseRequestStatus::ConvertedToPurchaseOrder->value,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'purchase_request.converted',
            'auditable_type' => PurchaseRequest::class,
            'auditable_id' => $purchaseRequest->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'purchase.created_from_purchase_request',
            'auditable_type' => PurchaseOrder::class,
            'auditable_id' => $purchase->id,
        ]);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('financial_records', 0);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), array_replace($payload, [
                'purchase_number' => 'PO-PR-002',
                'supplier_invoice_number' => 'INV-PO-002-002',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('purchase_request_id');

        $this->assertDatabaseCount('purchase_orders', 1);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchases.index'))
            ->assertOk()
            ->assertSee('Dari Purchase Request')
            ->assertSee('Bandingkan Supplier')
            ->assertSee('Supplier dipilih pada tahap Purchase Order');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchase-requests.show', $purchaseRequest))
            ->assertOk()
            ->assertJsonPath('data.converted_purchase_order_id', $purchase->id)
            ->assertJsonPath('data.converted_purchase_order_number', 'PO-PR-001');
    }

    public function test_purchase_validation_uses_simple_indonesian_messages(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.branch_id.0', 'Cabang wajib diisi.')
            ->assertJsonPath('errors.supplier_id.0', 'Supplier wajib diisi.')
            ->assertJsonPath('errors.purchase_date.0', 'Tanggal Purchase Order wajib diisi.')
            ->assertJsonPath('errors.items.0', 'Daftar produk wajib diisi.');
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
            ->assertJsonPath('data.status', PurchaseStatus::FullyReceived->value);

        $purchase->refresh();

        $this->assertSame(PurchaseStatus::FullyReceived, $purchase->status);
        $this->assertNotNull($purchase->received_at);
        $this->assertSame($actor->id, $purchase->received_by);

        $stock = MedicineStock::query()
            ->where('branch_id', $references['branch']->id)
            ->where('medicine_id', $references['medicine']->id)
            ->where('batch_number', 'BATCH-001')
            ->firstOrFail();
        $receipt = GoodsReceipt::query()->where('purchase_order_id', $purchase->id)->firstOrFail();

        $this->assertSame('10.00', $stock->quantity);

        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::Purchase->value,
            'reference_number' => $receipt->receipt_number,
            'quantity_before' => 0,
            'quantity_change' => 10,
            'quantity_after' => 10,
        ]);

        $item = $purchase->items()->firstOrFail();
        $this->assertSame('10.00', $item->received_quantity);
        $this->assertSame($stock->id, $item->medicine_stock_id);
        $this->assertSame('10.00', $receipt->total_received_qty);
        $this->assertSame('0.00', $receipt->total_remaining_qty);
        $this->assertSame(1, $receipt->items()->count());
    }

    public function test_purchase_supports_partial_multi_receive_with_batch_history_and_attachment(): void
    {
        Storage::fake('local');

        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references))
            ->assertCreated();

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-000001')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.submit', $purchase), ['notes' => 'Submit PO.'])
            ->assertOk();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.approve', $purchase), ['notes' => 'Approve PO.'])
            ->assertOk();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.order', $purchase), ['notes' => 'Ordered ke supplier.'])
            ->assertOk();

        $item = $purchase->items()->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->post(route('purchases.receive', $purchase), $this->receivePayload($item, [
                'receipt_date' => '2026-07-08',
                'supplier_invoice_number' => 'INV-PARTIAL-001',
                'delivery_note_number' => 'SJ-PARTIAL-001',
                'attachments' => [
                    UploadedFile::fake()->create('surat-jalan.pdf', 128, 'application/pdf'),
                ],
                'items' => [
                    $this->receiveItemPayload($item, [
                        'received_quantity' => 4,
                        'batch_number' => 'BATCH-PART-001',
                        'expired_at' => '2027-08-31',
                    ]),
                ],
            ]), ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::PartiallyReceived->value)
            ->assertJsonPath('data.receive_summary.total_qty_received', 4)
            ->assertJsonPath('data.receive_summary.total_qty_remaining', 6)
            ->assertJsonPath('data.receive_summary.delivery_status', 'partial_receive')
            ->assertJsonCount(1, 'data.goods_receipts');

        $purchase->refresh();
        $firstReceipt = GoodsReceipt::query()->where('purchase_order_id', $purchase->id)->firstOrFail();

        $this->assertSame(PurchaseStatus::PartiallyReceived, $purchase->status);
        $this->assertSame('4.00', $purchase->items()->firstOrFail()->received_quantity);
        $this->assertSame('4.00', $firstReceipt->total_received_qty);
        $this->assertSame('6.00', $firstReceipt->total_remaining_qty);
        $this->assertCount(1, $firstReceipt->attachments);
        Storage::disk('local')->assertExists($firstReceipt->attachments[0]['path']);
        $this->assertDatabaseMissing('financial_records', [
            'reference_id' => $purchase->id,
            'transaction_type' => FinancialRecordType::PurchaseReceived->value,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), $this->receivePayload($item->refresh(), [
                'receipt_date' => '2026-07-09',
                'supplier_invoice_number' => 'INV-PARTIAL-002',
                'delivery_note_number' => 'SJ-PARTIAL-002',
                'items' => [
                    $this->receiveItemPayload($item, [
                        'received_quantity' => 6,
                        'batch_number' => 'BATCH-PART-002',
                        'expired_at' => '2027-09-30',
                    ]),
                ],
            ]))
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::FullyReceived->value)
            ->assertJsonPath('data.receive_summary.total_qty_received', 10)
            ->assertJsonPath('data.receive_summary.total_qty_remaining', 0);

        $purchase->refresh();

        $this->assertSame(PurchaseStatus::FullyReceived, $purchase->status);
        $this->assertSame('10.00', $purchase->items()->firstOrFail()->received_quantity);
        $this->assertSame(2, GoodsReceipt::query()->where('purchase_order_id', $purchase->id)->count());
        $this->assertSame('4.00', MedicineStock::query()
            ->where('branch_id', $references['branch']->id)
            ->where('medicine_id', $references['medicine']->id)
            ->where('batch_number', 'BATCH-PART-001')
            ->value('quantity'));
        $this->assertSame('6.00', MedicineStock::query()
            ->where('branch_id', $references['branch']->id)
            ->where('medicine_id', $references['medicine']->id)
            ->where('batch_number', 'BATCH-PART-002')
            ->value('quantity'));
        $this->assertSame(1, FinancialRecord::query()
            ->where('reference_id', $purchase->id)
            ->where('transaction_type', FinancialRecordType::PurchaseReceived->value)
            ->count());
    }

    public function test_purchase_receive_supports_over_delivery_confirmation_audit_and_supplier_return_shortcut(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references))
            ->assertCreated();

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-000001')->firstOrFail();
        $item = $purchase->items()->firstOrFail();
        $payload = $this->receivePayload($item, [
            'check_qty_match' => false,
            'items' => [
                $this->receiveItemPayload($item, [
                    'received_quantity' => 20,
                    'batch_number' => 'BATCH-OVER-001',
                    'expired_at' => '2027-10-31',
                ]),
            ],
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('delivery_exception_action');

        $payload['delivery_exception_action'] = 'accept_full';

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), $payload)
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::FullyReceived->value)
            ->assertJsonPath('data.receive_summary.total_qty_received', 20)
            ->assertJsonPath('data.receive_summary.total_qty_net_receive', 20)
            ->assertJsonPath('data.receive_summary.total_qty_over_receive', 10)
            ->assertJsonPath('data.receive_summary.delivery_status', 'over_received')
            ->assertJsonPath('data.goods_receipts.0.verification_checklist.delivery_exception_status', 'over_received')
            ->assertJsonPath('data.goods_receipts.0.verification_checklist.receive_confirmation', 'accept_full');

        $purchase->refresh();
        $receipt = GoodsReceipt::query()->where('purchase_order_id', $purchase->id)->firstOrFail();
        $this->assertSame('20.00', $purchase->items()->firstOrFail()->received_quantity);
        $this->assertSame('20.00', $receipt->total_received_qty);
        $this->assertSame('0.00', $receipt->total_remaining_qty);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'purchase.delivery_exception.over_delivery',
            'auditable_type' => PurchaseOrder::class,
            'auditable_id' => $purchase->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'purchase.receive_confirmation',
            'auditable_type' => PurchaseOrder::class,
            'auditable_id' => $purchase->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.supplier-return-shortcut', $purchase))
            ->assertOk()
            ->assertJsonPath('data.prefill.purchase_order_id', $purchase->id)
            ->assertJsonPath('data.prefill.goods_receipt_id', $receipt->id)
            ->assertJsonPath('data.prefill.reason_code', 'wrong_quantity')
            ->assertJsonPath('data.prefill.items.0.quantity', 10);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'purchase.supplier_return_shortcut',
            'auditable_type' => PurchaseOrder::class,
            'auditable_id' => $purchase->id,
        ]);
    }

    public function test_purchase_service_rejects_required_receiving_checklist_mismatch_without_form_request(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references))
            ->assertCreated();

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-000001')->firstOrFail();
        $item = $purchase->items()->firstOrFail();
        $payload = $this->receivePayload($item, [
            'receipt_number' => 'GR-SERVICE-GUARD-001',
            'check_product_match' => false,
        ]);

        try {
            app(PurchaseService::class)->receive($purchase, $payload, $actor);
            $this->fail('PurchaseService menerima checklist produk yang tidak sesuai.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('check_product_match', $exception->errors());
        }

        $this->assertDatabaseMissing('goods_receipts', ['receipt_number' => 'GR-SERVICE-GUARD-001']);
        $this->assertDatabaseMissing('stock_movements', ['reference_number' => 'GR-SERVICE-GUARD-001']);
        $this->assertSame('0.00', $item->refresh()->received_quantity);
    }

    public function test_purchase_reconciliation_is_pending_until_supplier_invoice_exists_and_verification_is_audited(): void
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
            ->getJson(route('purchases.show', $purchase))
            ->assertOk()
            ->assertJsonPath('data.reconciliation.summary.status', 'pending')
            ->assertJsonPath('data.reconciliation.summary.invoice_available', false)
            ->assertJsonPath('data.reconciliation.details.0.status', 'pending');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.reconciliation.verify', $purchase), [
                'notes' => 'Invoice belum diterima dari supplier.',
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.status', 'pending')
            ->assertJsonPath('data.history.0.status', 'pending')
            ->assertJsonPath('data.history.0.notes', 'Invoice belum diterima dari supplier.');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'purchase.reconciliation_verified',
            'auditable_type' => PurchaseOrder::class,
            'auditable_id' => $purchase->id,
            'user_id' => $actor->id,
        ]);
    }

    public function test_purchase_reconciliation_detects_partial_mismatch_then_matched_after_full_receive(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'supplier_invoice_number' => 'INV-REC-001',
                'invoice_date' => '2026-07-08',
            ]))
            ->assertCreated();

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-000001')->firstOrFail();
        $item = $purchase->items()->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), $this->receivePayload($item, [
                'supplier_invoice_number' => 'INV-REC-001',
                'items' => [
                    $this->receiveItemPayload($item, [
                        'received_quantity' => 4,
                    ]),
                ],
            ]))
            ->assertOk()
            ->assertJsonPath('data.reconciliation.summary.status', 'mismatch')
            ->assertJsonPath('data.reconciliation.summary.total_qty_purchase', 10)
            ->assertJsonPath('data.reconciliation.summary.total_qty_receive', 4)
            ->assertJsonPath('data.reconciliation.summary.total_qty_invoice', 10)
            ->assertJsonPath('data.reconciliation.summary.total_qty_difference', 6)
            ->assertJsonPath('data.reconciliation.details.0.status', 'mismatch');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), $this->receivePayload($item->refresh(), [
                'supplier_invoice_number' => 'INV-REC-001',
                'items' => [
                    $this->receiveItemPayload($item, [
                        'received_quantity' => 6,
                    ]),
                ],
            ]))
            ->assertOk()
            ->assertJsonPath('data.reconciliation.summary.status', 'matched')
            ->assertJsonPath('data.reconciliation.summary.total_qty_receive', 10)
            ->assertJsonPath('data.reconciliation.summary.total_qty_difference', 0)
            ->assertJsonPath('data.reconciliation.summary.total_value_difference', 0)
            ->assertJsonPath('data.reconciliation.details.0.status', 'matched');
    }

    public function test_purchase_reconciliation_net_quantity_accounts_for_supplier_return(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'supplier_invoice_number' => 'INV-RETURN-001',
                'invoice_date' => '2026-07-08',
                'items' => [
                    $this->itemPayload($references, ['quantity' => 20]),
                ],
            ]))
            ->assertCreated();

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-000001')->firstOrFail();
        $item = $purchase->items()->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), $this->receivePayload($item, [
                'supplier_invoice_number' => 'INV-RETURN-001',
                'items' => [$this->receiveItemPayload($item, ['received_quantity' => 20])],
            ]))
            ->assertOk();

        $receipt = $purchase->goodsReceipts()->with('items')->latest('id')->firstOrFail();
        $receiptItem = $receipt->items->firstOrFail();
        $returnOrder = ReturnOrder::factory()->create([
            'branch_id' => $purchase->branch_id,
            'purchase_order_id' => $purchase->id,
            'goods_receipt_id' => $receipt->id,
            'supplier_id' => $purchase->supplier_id,
            'type' => ReturnOrderType::Purchase,
            'status' => ReturnOrderStatus::Completed,
            'subtotal' => 100000,
        ]);
        ReturnOrderItem::query()->create([
            'return_order_id' => $returnOrder->id,
            'purchase_order_item_id' => $item->id,
            'goods_receipt_item_id' => $receiptItem->id,
            'medicine_id' => $item->medicine_id,
            'medicine_stock_id' => $receiptItem->medicine_stock_id,
            'quantity' => 10,
            'sent_quantity' => 10,
            'completed_quantity' => 10,
            'unit_price' => $item->unit_price,
            'line_total' => 100000,
            'reason' => 'Barang rusak saat pemeriksaan supplier return.',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchases.show', $purchase))
            ->assertOk()
            ->assertJsonPath('data.reconciliation.summary.total_qty_purchase', 20)
            ->assertJsonPath('data.reconciliation.summary.total_qty_receive', 20)
            ->assertJsonPath('data.reconciliation.summary.total_qty_returned', 10)
            ->assertJsonPath('data.reconciliation.summary.total_qty_net_receive', 10)
            ->assertJsonPath('data.reconciliation.summary.total_qty_remaining', 10)
            ->assertJsonPath('data.reconciliation.summary.total_qty_invoice', 20)
            ->assertJsonPath('data.reconciliation.summary.total_qty_reconciled', 10)
            ->assertJsonPath('data.reconciliation.summary.total_qty_difference', 10)
            ->assertJsonPath('data.reconciliation.details.0.qty_returned', 10)
            ->assertJsonPath('data.reconciliation.details.0.qty_net_receive', 10)
            ->assertJsonPath('data.reconciliation.details.0.status', 'mismatch');
    }

    public function test_purchase_workflow_transitions_are_linear_and_audited(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references))
            ->assertCreated()
            ->assertJsonPath('data.status', PurchaseStatus::Draft->value)
            ->assertJsonPath('data.workflow_timeline.0.is_active', true)
            ->assertJsonCount(1, 'data.status_histories');

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-000001')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.order', $purchase), [
                'notes' => 'Coba lompat status.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.submit', $purchase), [
                'notes' => 'Dokumen lengkap.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::Submitted->value);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.approve', $purchase), [
                'notes' => 'Disetujui.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::Approved->value);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.order', $purchase), [
                'notes' => 'Dikirim ke supplier.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::Ordered->value);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), [
                'notes' => 'Barang diterima lengkap.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::FullyReceived->value);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.close', $purchase), [
                'notes' => 'Procurement selesai.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::Closed->value);

        $this->assertSame([
            PurchaseStatus::Draft->value,
            PurchaseStatus::Submitted->value,
            PurchaseStatus::Approved->value,
            PurchaseStatus::Ordered->value,
            PurchaseStatus::FullyReceived->value,
            PurchaseStatus::Closed->value,
        ], PurchaseOrderStatusHistory::query()
            ->where('purchase_order_id', $purchase->id)
            ->orderBy('id')
            ->pluck('to_status')
            ->all());

        $this->assertGreaterThanOrEqual(5, AuditLog::query()
            ->where('event', 'purchase.status_changed')
            ->where('auditable_type', PurchaseOrder::class)
            ->where('auditable_id', $purchase->id)
            ->count());
    }

    public function test_procurement_letter_type_is_required_for_workflow_and_mismatch_is_warning_only(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $draftWithoutType = PurchaseOrder::factory()->create([
            'branch_id' => $references['branch']->id,
            'supplier_id' => $references['supplier']->id,
            'procurement_letter_type' => null,
            'status' => PurchaseStatus::Draft,
        ]);
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.submit', $draftWithoutType))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('procurement_letter_type')
            ->assertJsonPath('errors.procurement_letter_type.0', 'Silakan pilih Jenis Surat Pesanan terlebih dahulu.');

        $submittedWithoutType = PurchaseOrder::factory()->create([
            'branch_id' => $references['branch']->id,
            'supplier_id' => $references['supplier']->id,
            'procurement_letter_type' => null,
            'status' => PurchaseStatus::Submitted,
        ]);
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.approve', $submittedWithoutType))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('procurement_letter_type');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'purchase_number' => 'PO-LETTER-WARNING',
                'procurement_letter_type' => ProcurementLetterType::MedicalDevice->value,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.procurement_letter_type', ProcurementLetterType::MedicalDevice->value)
            ->assertJsonPath(
                'data.procurement_letter_type_warning',
                'Produk pada Purchase Order didominasi kategori Obat. Pastikan Jenis Surat Pesanan yang dipilih sudah benar.'
            );

        $warningPurchase = PurchaseOrder::query()->where('purchase_number', 'PO-LETTER-WARNING')->firstOrFail();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.submit', $warningPurchase))
            ->assertOk();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.approve', $warningPurchase))
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::Approved->value);
    }

    public function test_supervisor_can_approve_submitted_purchase_without_edit_permission(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, BusinessAdjustmentSeeder::class]);
        $branch = Branch::factory()->create();
        $supervisor = User::factory()->create();
        $supervisor->roles()->attach(Role::query()->where('name', 'supervisor')->firstOrFail());
        $supervisor->branches()->attach($branch->id, ['is_primary' => true, 'status' => 'active']);
        $supervisor->load('roles.permissions');
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'status' => PurchaseStatus::Submitted,
        ]);

        $this->assertTrue($supervisor->hasPermission('purchases.approve'));
        $this->assertFalse($supervisor->hasPermission('purchases.edit'));

        $this->actingAs($supervisor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.approve', $purchase), ['notes' => 'Disetujui supervisor.'])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::Approved->value);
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

    public function test_purchase_can_use_selected_procurement_letter_numbering(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $letter = app(ProcurementLetterService::class)->create([
            'code' => 'PO-ALK',
            'name' => 'Surat Pemesanan Alat Kesehatan',
            'letter_category' => 'alkes',
            'is_active' => true,
            'number_prefix' => 'PO-ALK',
            'number_format' => '{prefix}-{date}-{number}',
            'number_reset_period' => 'daily',
            'number_length' => 6,
            'product_types' => [ProductType::Medicine->value],
            'default_product_types' => [],
        ], $actor);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'purchase_number' => null,
                'procurement_letter_id' => $letter->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.purchase_number', 'PO-ALK-20260629-000001')
            ->assertJsonPath('data.procurement_letter_id', $letter->id);

        $this->assertDatabaseHas('purchase_orders', [
            'purchase_number' => 'PO-ALK-20260629-000001',
            'procurement_letter_id' => $letter->id,
        ]);
    }

    public function test_purchase_uses_default_procurement_letter_for_product_type_when_not_selected(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $references['medicine']->forceFill([
            'product_type' => ProductType::Bmhp,
        ])->save();
        $letter = app(ProcurementLetterService::class)->create([
            'code' => 'PO-BMHP',
            'name' => 'Surat Pemesanan BMHP',
            'letter_category' => 'bmhp',
            'is_active' => true,
            'number_prefix' => 'PO-BMHP',
            'number_format' => '{prefix}-{date}-{number}',
            'number_reset_period' => 'daily',
            'number_length' => 6,
            'product_types' => [ProductType::Bmhp->value],
            'default_product_types' => [ProductType::Bmhp->value],
        ], $actor);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'purchase_number' => null,
                'procurement_letter_id' => null,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.purchase_number', 'PO-BMHP-20260629-000001')
            ->assertJsonPath('data.procurement_letter_id', $letter->id);

        $this->assertDatabaseHas('purchase_orders', [
            'purchase_number' => 'PO-BMHP-20260629-000001',
            'procurement_letter_id' => $letter->id,
        ]);
    }

    public function test_purchase_rejects_inactive_procurement_letter(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $letter = ProcurementLetter::factory()->create([
            'code' => 'PO-NONAKTIF',
            'name' => 'Surat Nonaktif',
            'letter_category' => 'regular',
            'is_active' => false,
            'document_number_type' => 'purchase-letter-po-nonaktif',
            'number_prefix' => 'PO-NONAKTIF',
        ]);
        $letter->productTypes()->create([
            'product_type' => ProductType::Medicine->value,
            'is_default' => false,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'procurement_letter_id' => $letter->id,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('procurement_letter_id');
    }

    public function test_old_purchase_without_procurement_letter_uses_default_letter_when_opened(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $references['branch']->id,
            'supplier_id' => $references['supplier']->id,
            'procurement_letter_id' => null,
            'purchase_number' => 'PO-OLD-001',
            'created_by' => $actor->id,
        ]);
        PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'medicine_id' => $references['medicine']->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchases.show', $purchase))
            ->assertOk()
            ->assertJsonPath('data.procurement_letter_id', null)
            ->assertJsonPath('data.procurement_letter_label', 'PO-REG - Surat Pemesanan Reguler');
    }

    public function test_purchase_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        PurchaseOrder::factory()->count(3)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchases.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data'])
            ->assertJsonPath('data.0.procurement_letter_type', ProcurementLetterType::Regular->value)
            ->assertJsonPath('data.0.procurement_letter_type_label', 'REGULER')
            ->assertJsonPath('data.0.procurement_letter_type_tone', 'blue');
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, BusinessAdjustmentSeeder::class]);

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
            'procurement_letter_type' => ProcurementLetterType::Regular->value,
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

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function receivePayload(PurchaseOrderItem $item, array $overrides = []): array
    {
        return array_replace([
            'receipt_date' => '2026-07-08',
            'supplier_invoice_number' => 'INV-RECEIVE-001',
            'delivery_note_number' => 'SJ-RECEIVE-001',
            'check_product_match' => true,
            'check_qty_match' => true,
            'check_batch_match' => true,
            'check_expired_match' => true,
            'check_packaging_good' => true,
            'check_not_damaged' => true,
            'items' => [
                $this->receiveItemPayload($item),
            ],
            'notes' => 'Barang diterima.',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function receiveItemPayload(PurchaseOrderItem $item, array $overrides = []): array
    {
        return array_replace([
            'purchase_order_item_id' => $item->id,
            'received_quantity' => (float) $item->quantity - (float) $item->received_quantity,
            'batch_number' => $item->batch_number,
            'expired_at' => $item->expired_at?->toDateString(),
            'item_condition' => 'good',
            'notes' => 'Item diterima.',
        ], $overrides);
    }
}
