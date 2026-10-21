<?php

namespace Tests\Feature;

use App\Enums\CreditNoteLedgerType;
use App\Enums\FinancialAccountType;
use App\Enums\FinancialRecordType;
use App\Enums\ProcurementLetterType;
use App\Enums\PurchaseRequestStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\StockMovementType;
use App\Enums\SupplierInvoiceStatus;
use App\Enums\SupplierPaymentStatus;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\FinancialRecord;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\ReturnOrder;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\BusinessAdjustmentSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnterpriseProcurementFinancialConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_business_scenario_preserves_procurement_inventory_financial_and_reporting_consistency(): void
    {
        $this->travelTo(now()->setDate(2026, 7, 16)->setTime(10, 0));

        $operator = $this->superAdmin();
        $approver = $this->superAdmin(false);
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
        $unit = MedicineUnit::factory()->create();
        $supplier = Supplier::factory()->create(['payment_term_days' => 30]);
        $medicine = Medicine::factory()->create([
            'medicine_unit_id' => $unit->id,
            'base_unit_id' => $unit->id,
            'purchase_unit_id' => $unit->id,
            'purchase_price' => 10000,
            'tax_percent' => 11,
            'minimum_stock' => 5,
        ]);

        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchase-requests.store'), [
                'request_number' => 'PR-BIZ-002-001',
                'request_date' => now()->toDateString(),
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'priority' => 'normal',
                'estimated_needed_date' => now()->addWeek()->toDateString(),
                'notes' => 'Restock operasional ERP-BIZ-002.',
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'unit_id' => $unit->id,
                    'requested_quantity' => 10,
                    'notes' => 'Kebutuhan stok minimum.',
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', PurchaseRequestStatus::Draft->value);

        $purchaseRequest = PurchaseRequest::query()->where('request_number', 'PR-BIZ-002-001')->firstOrFail();
        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchase-requests.submit', $purchaseRequest), ['notes' => 'Mohon persetujuan restock.'])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseRequestStatus::WaitingApproval->value);

        $approval = ApprovalRequest::query()
            ->where('approvable_type', PurchaseRequest::class)
            ->where('approvable_id', $purchaseRequest->id)
            ->firstOrFail();
        $this->actingAs($approver)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('approvals.approve', $approval), ['approval_notes' => 'Restock disetujui.'])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseRequestStatus::Approved->value);

        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), [
                'source_mode' => 'purchase_request',
                'purchase_request_id' => $purchaseRequest->id,
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'purchase_number' => 'PO-BIZ-002-001',
                'purchase_date' => now()->toDateString(),
                'due_date' => now()->addDays(30)->toDateString(),
                'procurement_letter_type' => ProcurementLetterType::Regular->value,
                'order_method' => 'email',
                'payment_method' => 'credit',
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'unit_id' => $unit->id,
                    'quantity' => 99,
                    'unit_price' => 10000,
                    'discount_percent' => 10,
                    'batch_number' => 'BIZ-PLANNED-BATCH',
                    'expired_at' => now()->addYear()->toDateString(),
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', PurchaseStatus::Draft->value)
            ->assertJsonPath('data.purchase_request.request_number', 'PR-BIZ-002-001');

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-BIZ-002-001')->firstOrFail();
        $purchaseItem = $purchase->items()->firstOrFail();
        $this->assertSame('10.00', $purchaseItem->quantity);
        $this->assertSame(PurchaseRequestStatus::ConvertedToPurchaseOrder, $purchaseRequest->fresh()->status);
        $this->assertDatabaseCount('financial_records', 0);
        $this->assertDatabaseCount('stock_movements', 0);

        foreach (['submit', 'approve', 'order'] as $action) {
            $this->actingAs($operator)
                ->withSession(['auth_last_activity' => now()->timestamp])
                ->postJson(route('purchases.'.$action, $purchase->refresh()), ['notes' => 'Lifecycle '.$action.' ERP-BIZ-002.'])
                ->assertOk();
        }
        $this->assertSame(PurchaseStatus::Ordered, $purchase->fresh()->status);

        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchases.index', [
                'workspace' => 'receiving',
                'purchase_id' => $purchase->id,
                'open' => 'receive',
            ]))
            ->assertOk()
            ->assertSee('focusedPurchaseId: '.$purchase->id, false)
            ->assertSee('autoOpenReceiving: true', false)
            ->assertSee('Penerimaan penuh mengakui persediaan dan utang supplier (payable)');

        $receivingRows = $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchases.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'receiving_ready' => 1,
                'purchase_id' => $purchase->id,
            ]))
            ->assertOk();
        $this->assertSame([$purchase->id], collect($receivingRows->json('data'))->pluck('id')->all());

        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), [
                'receipt_date' => now()->toDateString(),
                'delivery_note_number' => 'SJ-BIZ-002-001',
                'check_product_match' => true,
                'check_qty_match' => true,
                'check_batch_match' => true,
                'check_expired_match' => true,
                'check_packaging_good' => true,
                'check_not_damaged' => true,
                'items' => [[
                    'purchase_order_item_id' => $purchaseItem->id,
                    'received_quantity' => 10,
                    'batch_number' => 'BIZ-BATCH-001',
                    'expired_at' => now()->addYear()->toDateString(),
                    'item_condition' => 'good',
                    'notes' => 'Barang sesuai Purchase Order.',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::FullyReceived->value);

        $receipt = GoodsReceipt::query()->where('purchase_order_id', $purchase->id)->firstOrFail();
        $receiptItem = GoodsReceiptItem::query()->where('goods_receipt_id', $receipt->id)->firstOrFail();
        $stock = MedicineStock::query()
            ->where('branch_id', $branch->id)
            ->where('medicine_id', $medicine->id)
            ->where('batch_number', 'BIZ-BATCH-001')
            ->firstOrFail();

        $this->assertSame('10.00', $stock->quantity);
        $this->assertSame($stock->id, $purchaseItem->fresh()->medicine_stock_id);
        $this->assertSame($stock->id, $receiptItem->medicine_stock_id);
        $this->assertSame(1, FinancialRecord::query()
            ->where('reference_type', PurchaseOrder::class)
            ->where('reference_id', $purchase->id)
            ->where('transaction_type', FinancialRecordType::PurchaseReceived->value)
            ->where('account_type', FinancialAccountType::Payable->value)
            ->where('cash_amount', 0)
            ->where('bank_amount', 0)
            ->count());

        $financialAfterReceiving = FinancialRecord::query()->count();
        $movementAfterReceiving = StockMovement::query()->count();
        $this->travelTo(now()->addDays(3)->setTime(9, 0));
        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.store'), [
                'invoice_number' => 'INV-BIZ-002-001',
                'goods_receipt_id' => $receipt->id,
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(30)->toDateString(),
                'other_cost' => 0,
                'notes' => 'Invoice resmi untuk Goods Receiving ERP-BIZ-002.',
                'items' => [[
                    'goods_receipt_item_id' => $receiptItem->id,
                    'invoice_quantity' => 10,
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', SupplierInvoiceStatus::Draft->value)
            ->assertJsonPath('data.matching_status', 'matched');

        $invoice = SupplierInvoice::query()->where('invoice_number', 'INV-BIZ-002-001')->firstOrFail();
        $this->assertSame('2026-07-16', $receipt->receipt_date?->toDateString());
        $this->assertSame('2026-07-19', $invoice->invoice_date?->toDateString());
        foreach (['register', 'verify', 'awaiting-payment'] as $action) {
            $this->actingAs($operator)
                ->withSession(['auth_last_activity' => now()->timestamp])
                ->postJson(route('supplier-invoices.'.$action, $invoice->refresh()), ['notes' => 'Lifecycle invoice '.$action.'.'])
                ->assertOk();
        }
        $this->assertSame(SupplierInvoiceStatus::AwaitingPayment, $invoice->fresh()->status);
        $this->assertSame($financialAfterReceiving, FinancialRecord::query()->count());
        $this->assertSame($movementAfterReceiving, StockMovement::query()->count());

        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.store'), [
                'supplier_invoice_id' => $invoice->id,
                'payment_date' => now()->toDateString(),
                'amount' => (float) $invoice->grand_total,
                'payment_method' => 'transfer',
                'reference_number' => 'TRX-BIZ-002-001',
                'notes' => 'Pelunasan invoice supplier.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', SupplierPaymentStatus::Draft->value);

        $payment = SupplierPayment::query()->where('supplier_invoice_id', $invoice->id)->firstOrFail();
        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.verify', $payment), ['notes' => 'Bukti transfer valid.'])
            ->assertOk()
            ->assertJsonPath('data.status', SupplierPaymentStatus::Verified->value);
        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.settle', $payment->refresh()), ['notes' => 'Settlement selesai.'])
            ->assertOk()
            ->assertJsonPath('data.status', SupplierPaymentStatus::Paid->value)
            ->assertJsonPath('data.outstanding_after', 0);

        $this->assertSame(SupplierInvoiceStatus::Paid, $invoice->fresh()->status);
        $this->assertSame('0.00', $invoice->fresh()->outstanding_amount);
        $this->assertSame(1, SupplierDebt::query()->where('purchase_order_id', $purchase->id)->count());
        $this->assertSame(1, FinancialRecord::query()
            ->where('transaction_type', FinancialRecordType::SupplierDebtPayment->value)
            ->where('account_type', FinancialAccountType::Bank->value)
            ->count());

        $returnResponse = $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), [
                'return_number' => 'RT-BIZ-002-001',
                'type' => ReturnOrderType::Purchase->value,
                'purchase_order_id' => $purchase->id,
                'goods_receipt_id' => $receipt->id,
                'return_date' => now()->toDateString(),
                'notes' => 'Dua unit rusak ditemukan setelah pemeriksaan lanjutan.',
                'items' => [[
                    'goods_receipt_item_id' => $receiptItem->id,
                    'quantity' => 2,
                    'reason_code' => 'damaged',
                    'reason' => 'Kemasan rusak dari supplier.',
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', ReturnOrderStatus::Draft->value);
        $returnOrder = ReturnOrder::query()->findOrFail($returnResponse->json('data.id'));

        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.submit', $returnOrder))
            ->assertOk();
        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.approve', $returnOrder->refresh()))
            ->assertOk();
        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.send', $returnOrder->refresh()), [
                'pickup_method' => 'courier',
                'courier_name' => 'Kurir Supplier',
                'tracking_number' => 'TRACK-BIZ-002-001',
                'pickup_date' => now()->toDateString(),
                'shipping_date' => now()->toDateString(),
            ])
            ->assertOk();
        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.receive', $returnOrder->refresh()), [
                'delivered_date' => now()->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::WaitingCreditNote->value);

        $this->assertSame('10.00', $stock->fresh()->quantity);
        $this->assertSame(0, FinancialRecord::query()
            ->where('reference_type', ReturnOrder::class)
            ->where('reference_id', $returnOrder->id)
            ->where('transaction_type', FinancialRecordType::PurchaseReturn->value)
            ->count());

        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('credit-notes.index', [
                'return_order_id' => $returnOrder->id,
                'open' => 'register',
            ]))
            ->assertOk()
            ->assertSee('focusedReturnOrderId: '.$returnOrder->id, false)
            ->assertSee('autoOpenRegistration: true', false)
            ->assertSee('INV-BIZ-002-001');

        $creditPayload = [
            'return_order_id' => $returnOrder->id,
            'credit_note_number' => 'CN-BIZ-002-001',
            'issued_date' => now()->toDateString(),
            'effective_date' => now()->toDateString(),
        ];
        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('credit-notes.store'), $creditPayload)
            ->assertOk()
            ->assertJsonPath('data.credit_note_number', 'CN-BIZ-002-001');

        $returnOrder->refresh();
        $creditNote = CreditNote::query()->where('return_order_id', $returnOrder->id)->firstOrFail();
        $this->assertSame(ReturnOrderStatus::CreditNoteRegistered, $returnOrder->status);
        $this->assertSame((float) $returnOrder->subtotal, (float) $creditNote->initial_amount);
        $this->assertSame('INV-BIZ-002-001', $creditNote->invoice_reference);
        $this->assertSame(1, CreditNoteLedger::query()
            ->where('credit_note_id', $creditNote->id)
            ->where('entry_type', CreditNoteLedgerType::Registration->value)
            ->count());

        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('credit-notes.store'), $creditPayload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('return_order_id');
        $this->assertSame(1, CreditNote::query()->where('return_order_id', $returnOrder->id)->count());

        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.complete', $returnOrder->refresh()), ['approval_notes' => 'Retur dan dokumen kredit lengkap.'])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::Completed->value);

        $this->assertSame('8.00', $stock->fresh()->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::PurchaseReturn->value,
            'reference_number' => 'RT-BIZ-002-001',
            'quantity_change' => -2,
            'quantity_after' => 8,
        ]);

        foreach ([
            FinancialRecordType::PurchaseReceived,
            FinancialRecordType::SupplierDebtPayment,
            FinancialRecordType::CreditNoteRegistered,
            FinancialRecordType::PurchaseReturn,
        ] as $type) {
            $this->assertSame(1, FinancialRecord::query()->where('transaction_type', $type->value)->count(), $type->value);
        }
        $this->assertSame(4, FinancialRecord::query()->count());

        $dashboard = $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('procurement-dashboard.summary', [
                'branch_id' => $branch->id,
                'from' => now()->startOfMonth()->toDateString(),
                'to' => now()->toDateString(),
                'period' => 'daily',
            ]))
            ->assertOk()
            ->assertJsonPath('data.meta.is_read_only', true)
            ->json('data');

        $this->assertSame(1, $this->metric($dashboard['executive'], 'purchase_requests'));
        $this->assertSame(1, $this->metric($dashboard['executive'], 'purchase_orders'));
        $this->assertSame(1, $this->metric($dashboard['executive'], 'goods_receiving'));
        $this->assertSame(1, $this->metric($dashboard['executive'], 'supplier_invoices'));
        $this->assertSame(1, $this->metric($dashboard['executive'], 'supplier_payments'));
        $this->assertSame(1, $this->metric($dashboard['executive'], 'supplier_returns'));
        $this->assertSame(1, $this->metric($dashboard['executive'], 'credit_notes'));

        $this->assertSame(PurchaseStatus::FullyReceived, $purchase->fresh()->status);
        $this->assertSame('2026-07-16', $purchase->fresh()->purchase_date?->toDateString());
        $this->assertSame(1, PurchaseOrder::query()
            ->whereIn('status', PurchaseStatus::receivedValues())
            ->whereDate('purchase_date', '>=', now()->startOfMonth()->toDateString())
            ->whereDate('purchase_date', '<=', now()->toDateString())
            ->where('branch_id', $branch->id)
            ->count());

        $this->actingAs($operator)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.summary', [
                'date_from' => now()->startOfMonth()->toDateString(),
                'date_to' => now()->toDateString(),
                'branch_id' => $branch->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.purchase_count', 1)
            ->assertJsonPath('data.goods_receive_ordered_qty', 10)
            ->assertJsonPath('data.goods_receive_received_qty', 10)
            ->assertJsonPath('data.goods_receive_returned_qty', 2)
            ->assertJsonPath('data.goods_receive_net_qty', 8);

        foreach ([
            'purchase_request.created',
            'purchase_request.converted',
            'purchase.goods_received',
            'supplier_invoice.awaiting_payment',
            'supplier_payment.settled',
            'return.received_by_supplier',
            'return.credit_note_created',
            'return.completed',
            'report.generated',
        ] as $event) {
            $this->assertDatabaseHas('audit_logs', ['event' => $event]);
        }

        $this->assertSame('0.00', $invoice->fresh()->outstanding_amount);
        $this->assertSame(SupplierInvoiceStatus::Paid, $invoice->fresh()->status);
        $this->assertSame(ReturnOrderStatus::Completed, $returnOrder->fresh()->status);
        $this->assertSame($stock->id, $returnOrder->items()->firstOrFail()->medicine_stock_id);
    }

    private function superAdmin(bool $seed = true): User
    {
        if ($seed) {
            $this->seed([PermissionSeeder::class, RoleSeeder::class, BusinessAdjustmentSeeder::class]);
        }

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    /** @param array<int, array<string, mixed>> $metrics */
    private function metric(array $metrics, string $key): int|float
    {
        return collect($metrics)->firstWhere('key', $key)['value'] ?? 0;
    }
}
