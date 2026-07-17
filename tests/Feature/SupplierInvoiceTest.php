<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Enums\SupplierInvoiceStatus;
use App\Models\Branch;
use App\Models\DocumentRegistry;
use App\Models\FinancialRecord;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Medicine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\Master\ImportExportService;
use App\Services\Master\PurchaseService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupplierInvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_permission_and_page_expose_enterprise_supplier_invoice_workspace(): void
    {
        $unauthorized = User::factory()->create();
        $this->actingAs($unauthorized)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-invoices.index'))
            ->assertForbidden();

        $actor = $this->superAdmin();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-invoices.index'))
            ->assertOk()
            ->assertSee('Invoice Supplier')
            ->assertSee('Three-Way Matching')
            ->assertSee('Ringkasan Procurement')
            ->assertSee('Tagihan Supplier')
            ->assertSee('Menunggu Pembayaran')
            ->assertSee('Smart Validation')
            ->assertSee('Invoice Health')
            ->assertSee('Status Operasional')
            ->assertSee('Procurement Progress')
            ->assertSee('Dokumen Terkait')
            ->assertSee('Invoice Supplier adalah tagihan resmi');

        $this->assertTrue($actor->hasPermission('supplier-invoices.view'));
        $this->assertTrue($actor->hasPermission('supplier-invoices.approve'));

        $script = file_get_contents(public_path('js/modules/supplier-invoice.js'));
        $this->assertIsString($script);
        $this->assertStringContainsString('Nomor Invoice Supplier sudah pernah digunakan', $script);
        $this->assertStringContainsString('Nilai Invoice berbeda dengan nilai Purchase Order', $script);
        $this->assertStringContainsString('Qty Invoice berbeda dengan Qty Goods Receiving', $script);
        $this->assertStringContainsString('renderProcurementProgress', $script);
        $this->assertStringContainsString('renderRelatedDocuments', $script);
        $this->assertStringContainsString('window.App.numeric.number($input)', $script);
        $this->assertStringContainsString("numericValue($('#si-other-cost'))", $script);
    }

    public function test_draft_creation_is_additive_and_does_not_touch_financial_payment_or_stock(): void
    {
        Storage::fake('local');
        $actor = $this->superAdmin();
        $references = $this->procurement(receivedQuantity: 100);
        $financialCount = FinancialRecord::query()->count();
        $debtCount = SupplierDebt::query()->count();
        $stockMovementCount = StockMovement::query()->count();

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->post(route('supplier-invoices.store'), $this->payload($references, [
                'attachments' => [UploadedFile::fake()->create('invoice.pdf', 128, 'application/pdf')],
            ]), ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.invoice_number', 'INV-PI-001')
            ->assertJsonPath('data.status', SupplierInvoiceStatus::Draft->value)
            ->assertJsonPath('data.payment_status', 'unpaid')
            ->assertJsonPath('data.matching_status', 'matched')
            ->assertJsonPath('data.items.0.invoice_quantity', 100)
            ->assertJsonPath('data.grand_total', 99900)
            ->assertJsonPath('data.outstanding_amount', 99900)
            ->assertJsonCount(1, 'data.attachments');

        $invoice = SupplierInvoice::query()->firstOrFail();
        Storage::disk('local')->assertExists($invoice->attachments()->firstOrFail()->path);
        $this->assertSame($financialCount, FinancialRecord::query()->count());
        $this->assertSame($debtCount, SupplierDebt::query()->count());
        $this->assertSame($stockMovementCount, StockMovement::query()->count());
        $this->assertDatabaseCount('supplier_debt_payments', 0);
        $this->assertNull($references['receipt']->fresh()->supplier_invoice_number);
        $this->assertNull($references['purchase']->fresh()->supplier_invoice_number);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'supplier_invoice.created',
            'module' => 'supplier-invoices',
            'auditable_type' => SupplierInvoice::class,
            'auditable_id' => $invoice->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'supplier_invoice.attachments_uploaded',
            'auditable_id' => $invoice->id,
        ]);
    }

    public function test_three_way_quantity_mismatch_is_visible_but_nonblocking(): void
    {
        $actor = $this->superAdmin();
        $references = $this->procurement(receivedQuantity: 90);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.store'), $this->payload($references, ['invoice_quantity' => 100]))
            ->assertCreated()
            ->assertJsonPath('data.matching_status', 'mismatch')
            ->assertJsonPath('data.matching_status_label', 'Perlu Ditinjau')
            ->assertJsonPath('data.items.0.matching_status', 'mismatch')
            ->assertJsonFragment(['Qty Invoice berbeda dengan Qty Receive.'])
            ->assertJsonFragment(['Qty Receive berbeda dengan Qty PO.']);

        $invoice = SupplierInvoice::query()->firstOrFail();
        $this->assertSame('mismatch', $invoice->matching_status);
        $this->assertSame('100.00', $invoice->items()->firstOrFail()->invoice_quantity);
        $this->assertSame(SupplierInvoiceStatus::Draft, $invoice->status);
    }

    public function test_goods_receipt_and_invoice_identity_are_unique_and_item_source_is_guarded(): void
    {
        $actor = $this->superAdmin();
        $first = $this->procurement(receivedQuantity: 100);
        $second = $this->procurement(receivedQuantity: 50, supplier: $first['supplier']);
        $this->createInvoice($actor, $first);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.store'), $this->payload($first, ['invoice_number' => 'INV-PI-002']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('goods_receipt_id');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.store'), $this->payload($second, ['invoice_number' => 'INV-PI-001', 'invoice_quantity' => 50]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice_number');

        $foreignItemPayload = $this->payload($second, [
            'invoice_number' => 'INV-PI-003',
            'items' => [[
                'goods_receipt_item_id' => $first['receiptItem']->id,
                'invoice_quantity' => 50,
            ]],
        ]);
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.store'), $foreignItemPayload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $this->assertDatabaseCount('supplier_invoices', 1);
    }

    public function test_lifecycle_syncs_legacy_references_without_creating_payment_or_financial_record(): void
    {
        $actor = $this->superAdmin();
        $references = $this->procurement(receivedQuantity: 100);
        $invoice = $this->createInvoice($actor, $references);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.awaiting-payment', $invoice))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.register', $invoice), ['notes' => 'Dokumen fisik diterima.'])
            ->assertOk()
            ->assertJsonPath('data.status', SupplierInvoiceStatus::Registered->value);

        $this->assertSame('INV-PI-001', $references['receipt']->fresh()->supplier_invoice_number);
        $this->assertSame('INV-PI-001', $references['purchase']->fresh()->supplier_invoice_number);
        $this->assertSame(now()->toDateString(), $references['purchase']->fresh()->invoice_date?->toDateString());

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.verify', $invoice), ['notes' => 'Nominal dan dokumen diverifikasi.'])
            ->assertOk()
            ->assertJsonPath('data.status', SupplierInvoiceStatus::Verified->value);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.awaiting-payment', $invoice), ['notes' => 'Siap BA-PI-002.'])
            ->assertOk()
            ->assertJsonPath('data.status', SupplierInvoiceStatus::AwaitingPayment->value)
            ->assertJsonPath('data.payment_status', 'unpaid')
            ->assertJsonPath('data.outstanding_amount', 99900);

        $invoice->refresh();
        $this->assertSame(SupplierInvoiceStatus::AwaitingPayment, $invoice->status);
        $this->assertDatabaseHas('supplier_invoice_status_histories', ['supplier_invoice_id' => $invoice->id, 'to_status' => SupplierInvoiceStatus::Registered->value]);
        $this->assertDatabaseHas('supplier_invoice_status_histories', ['supplier_invoice_id' => $invoice->id, 'to_status' => SupplierInvoiceStatus::Verified->value]);
        $this->assertDatabaseHas('supplier_invoice_status_histories', ['supplier_invoice_id' => $invoice->id, 'to_status' => SupplierInvoiceStatus::AwaitingPayment->value]);
        $this->assertDatabaseCount('supplier_debts', 0);
        $this->assertDatabaseCount('supplier_debt_payments', 0);
        $this->assertDatabaseCount('financial_records', 0);
        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_invoice.registered', 'auditable_id' => $invoice->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_invoice.verified', 'auditable_id' => $invoice->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_invoice.awaiting_payment', 'auditable_id' => $invoice->id]);
    }

    public function test_purchase_settlement_is_allocated_to_invoice_without_duplicate_payment(): void
    {
        $actor = $this->superAdmin();
        $partialReferences = $this->procurement(receivedQuantity: 100);
        $partialReferences['purchase']->forceFill([
            'payment_method' => 'transfer',
            'payment_status' => 'partial',
            'paid_amount' => 40000,
            'cash_amount' => 0,
            'bank_amount' => 40000,
            'credit_note_amount' => 0,
        ])->save();

        $partialInvoice = $this->createInvoice($actor, $partialReferences, [
            'invoice_number' => 'INV-PI-PREPAID-PARTIAL',
        ]);
        $this->assertSame('partial', $partialInvoice->payment_status);
        $this->assertSame('40000.00', $partialInvoice->paid_amount);
        $this->assertSame('0.00', $partialInvoice->credit_note_amount);
        $this->assertSame('59900.00', $partialInvoice->outstanding_amount);

        $fullReferences = $this->procurement(receivedQuantity: 100);
        $fullReferences['purchase']->forceFill([
            'payment_method' => 'transfer',
            'payment_status' => 'paid',
            'paid_amount' => 99900,
            'cash_amount' => 0,
            'bank_amount' => 99900,
            'credit_note_amount' => 0,
        ])->save();
        $fullInvoice = $this->createInvoice($actor, $fullReferences, [
            'invoice_number' => 'INV-PI-PREPAID-FULL',
        ]);

        $this->assertSame('paid', $fullInvoice->payment_status);
        $this->assertSame('99900.00', $fullInvoice->paid_amount);
        $this->assertSame('0.00', $fullInvoice->outstanding_amount);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.register', $fullInvoice))
            ->assertOk();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.verify', $fullInvoice->refresh()))
            ->assertOk();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.awaiting-payment', $fullInvoice->refresh()))
            ->assertOk()
            ->assertJsonPath('data.status', SupplierInvoiceStatus::Paid->value)
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.outstanding_amount', 0);

        $this->assertDatabaseCount('supplier_payments', 0);
        $this->assertDatabaseCount('supplier_debts', 0);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'supplier_invoice.prepaid',
            'auditable_id' => $fullInvoice->id,
        ]);
    }

    public function test_draft_can_be_updated_and_active_invoice_can_be_cancelled_with_audit(): void
    {
        $actor = $this->superAdmin();
        $references = $this->procurement(receivedQuantity: 100);
        $invoice = $this->createInvoice($actor, $references);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('supplier-invoices.update', $invoice), $this->payload($references, [
                'other_cost' => 2500,
                'notes' => 'Biaya administrasi invoice.',
                'invoice_quantity' => 95,
            ]))
            ->assertOk()
            ->assertJsonPath('data.other_cost', 2500)
            ->assertJsonPath('data.notes', 'Biaya administrasi invoice.')
            ->assertJsonPath('data.matching_status', 'mismatch');

        $invoice->refresh();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.cancel', $invoice), ['reason' => 'Dokumen supplier diganti.'])
            ->assertOk()
            ->assertJsonPath('data.status', SupplierInvoiceStatus::Cancelled->value)
            ->assertJsonPath('data.cancellation_reason', 'Dokumen supplier diganti.');

        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_invoice.updated', 'auditable_id' => $invoice->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_invoice.cancelled', 'auditable_id' => $invoice->id]);
    }

    public function test_older_draft_cannot_redistribute_purchase_settlement_after_later_invoice_exists(): void
    {
        $actor = $this->superAdmin();
        $references = $this->procurement(receivedQuantity: 50);
        $references['purchase']->forceFill([
            'payment_method' => 'transfer',
            'payment_status' => 'paid',
            'paid_amount' => 99900,
            'cash_amount' => 0,
            'bank_amount' => 99900,
            'credit_note_amount' => 0,
        ])->save();

        $firstInvoice = $this->createInvoice($actor, $references, [
            'invoice_number' => 'INV-PI-ORDER-001',
        ]);
        $secondReceipt = GoodsReceipt::query()->create([
            'purchase_order_id' => $references['purchase']->id,
            'branch_id' => $references['branch']->id,
            'supplier_id' => $references['supplier']->id,
            'receipt_number' => 'GR-PI-ORDER-002',
            'receipt_date' => now()->toDateString(),
            'total_ordered_qty' => 100,
            'total_previous_received_qty' => 50,
            'total_received_qty' => 50,
            'total_remaining_qty' => 0,
            'verification_checklist' => [],
            'attachments' => [],
        ]);
        $secondReceiptItem = GoodsReceiptItem::query()->create([
            'goods_receipt_id' => $secondReceipt->id,
            'purchase_order_id' => $references['purchase']->id,
            'purchase_order_item_id' => $references['purchaseItem']->id,
            'medicine_id' => $references['medicine']->id,
            'unit_id' => $references['medicine']->medicine_unit_id,
            'ordered_quantity' => 100,
            'previous_received_quantity' => 50,
            'received_quantity' => 50,
            'remaining_quantity' => 0,
            'base_received_quantity' => 50,
            'conversion_factor' => 1,
            'batch_number' => 'BATCH-PI-ORDER-002',
            'expired_at' => now()->addYear()->toDateString(),
            'item_condition' => 'good',
        ]);
        $secondReferences = array_replace($references, [
            'receipt' => $secondReceipt,
            'receiptItem' => $secondReceiptItem,
        ]);
        $secondInvoice = $this->createInvoice($actor, $secondReferences, [
            'invoice_number' => 'INV-PI-ORDER-002',
        ]);

        $this->assertSame('49950.00', $firstInvoice->paid_amount);
        $this->assertSame('49950.00', $secondInvoice->paid_amount);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('supplier-invoices.update', $firstInvoice), $this->payload($references, [
                'invoice_number' => 'INV-PI-ORDER-001',
                'invoice_quantity' => 60,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame(99900.0, round((float) SupplierInvoice::query()
            ->where('purchase_order_id', $references['purchase']->id)
            ->sum('paid_amount'), 2));
    }

    public function test_lookup_and_procurement_reconciliation_use_official_invoice_quantity_and_outstanding(): void
    {
        $actor = $this->superAdmin();
        $references = $this->procurement(receivedQuantity: 90);
        $invoice = $this->createInvoice($actor, $references, ['invoice_quantity' => 100]);
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.register', $invoice))
            ->assertOk();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('supplier-invoices.lookup', ['purchase_order_id' => $references['purchase']->id]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_number', 'INV-PI-001')
            ->assertJsonPath('data.0.goods_receipt_id', $references['receipt']->id)
            ->assertJsonPath('data.0.outstanding_amount', 99900);

        $reconciliation = app(PurchaseService::class)->reconciliation($references['purchase']->fresh());
        $this->assertSame(100.0, $reconciliation['details'][0]['qty_invoice']);
        $this->assertSame(90.0, $reconciliation['details'][0]['qty_receive']);
        $this->assertSame('mismatch', $reconciliation['details'][0]['status']);
        $this->assertSame(1, $reconciliation['summary']['supplier_invoice_count']);
        $this->assertSame(99900.0, $reconciliation['summary']['outstanding_amount']);
        $this->assertSame('Belum Dibayar', $reconciliation['summary']['payment_status_label']);
    }

    public function test_attachment_preview_export_pdf_excel_print_and_document_registry_are_operational(): void
    {
        Storage::fake('local');
        $actor = $this->superAdmin();
        $references = $this->procurement(receivedQuantity: 100);
        $invoice = $this->createInvoice($actor, $references, [
            'attachments' => [UploadedFile::fake()->image('invoice.png', 640, 480)],
        ]);
        $attachment = $invoice->attachments()->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-invoices.attachments.preview', [$invoice, $attachment]))
            ->assertOk()
            ->assertHeader('content-type', 'image/png');

        $excel = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-invoices.export.detail', [$invoice, 'excel']));
        $excel->assertOk()->assertHeader('content-type', ImportExportService::EXCEL_MIME_TYPE);
        $this->assertStringStartsWith('PK', $excel->getContent());

        $pdf = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-invoices.export.detail', [$invoice, 'pdf']));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertGreaterThan(5000, strlen((string) $pdf->getContent()));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-invoices.preview', $invoice))
            ->assertOk()
            ->assertSee($invoice->invoice_number)
            ->assertSee('INVOICE SUPPLIER');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-invoices.print', $invoice))
            ->assertOk()
            ->assertSee('window.print()');

        $registry = DocumentRegistry::query()->where('source_type', SupplierInvoice::class)->where('source_id', $invoice->id)->firstOrFail();
        $this->assertSame('supplier-invoices.invoice', $registry->document_type);
        $this->assertTrue($registry->storageExists());
        $this->assertGreaterThanOrEqual(1, $registry->print_count);
        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_invoice.exported', 'auditable_id' => $invoice->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_invoice.printed', 'auditable_id' => $invoice->id]);
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    /** @return array<string, mixed> */
    private function procurement(float $receivedQuantity, ?Supplier $supplier = null): array
    {
        $branch = Branch::factory()->create();
        $supplier ??= Supplier::factory()->create(['lead_time_days' => 7, 'payment_term_days' => 30]);
        $medicine = Medicine::factory()->create();
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'purchase_number' => 'PO-PI-'.fake()->unique()->numerify('######'),
            'supplier_invoice_number' => null,
            'invoice_date' => null,
            'due_date' => null,
            'purchase_date' => now()->subDay()->toDateString(),
            'subtotal' => 100000,
            'discount_total' => 10000,
            'tax_total' => 9900,
            'grand_total' => 99900,
            'status' => PurchaseStatus::FullyReceived,
        ]);
        $purchaseItem = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'medicine_id' => $medicine->id,
            'unit_id' => $medicine->medicine_unit_id,
            'quantity' => 100,
            'received_quantity' => $receivedQuantity,
            'unit_price' => 1000,
            'discount_percent' => 10,
            'discount_amount' => 10000,
            'tax_base' => 90000,
            'tax_percent' => 11,
            'tax_amount' => 9900,
            'line_total' => 99900,
        ]);
        $receipt = GoodsReceipt::query()->create([
            'purchase_order_id' => $purchase->id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'GR-PI-'.fake()->unique()->numerify('######'),
            'receipt_date' => now()->toDateString(),
            'total_ordered_qty' => 100,
            'total_previous_received_qty' => 0,
            'total_received_qty' => $receivedQuantity,
            'total_remaining_qty' => max(100 - $receivedQuantity, 0),
            'verification_checklist' => [],
            'attachments' => [],
        ]);
        $receiptItem = GoodsReceiptItem::query()->create([
            'goods_receipt_id' => $receipt->id,
            'purchase_order_id' => $purchase->id,
            'purchase_order_item_id' => $purchaseItem->id,
            'medicine_id' => $medicine->id,
            'unit_id' => $medicine->medicine_unit_id,
            'ordered_quantity' => 100,
            'previous_received_quantity' => 0,
            'received_quantity' => $receivedQuantity,
            'remaining_quantity' => max(100 - $receivedQuantity, 0),
            'base_received_quantity' => $receivedQuantity,
            'conversion_factor' => 1,
            'batch_number' => 'BATCH-PI-001',
            'expired_at' => now()->addYear()->toDateString(),
            'item_condition' => 'good',
        ]);

        return compact('branch', 'supplier', 'medicine', 'purchase', 'purchaseItem', 'receipt', 'receiptItem');
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function payload(array $references, array $overrides = []): array
    {
        $invoiceQuantity = $overrides['invoice_quantity'] ?? $references['receiptItem']->received_quantity;
        $items = $overrides['items'] ?? [[
            'goods_receipt_item_id' => $references['receiptItem']->id,
            'invoice_quantity' => $invoiceQuantity,
        ]];

        return array_replace([
            'invoice_number' => 'INV-PI-001',
            'goods_receipt_id' => $references['receipt']->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'other_cost' => 0,
            'notes' => 'Invoice Supplier BA-PI-001.',
            'items' => $items,
        ], collect($overrides)->except(['invoice_quantity', 'items'])->all(), ['items' => $items]);
    }

    /** @param array<string, mixed> $overrides */
    private function createInvoice(User $actor, array $references, array $overrides = []): SupplierInvoice
    {
        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->post(route('supplier-invoices.store'), $this->payload($references, $overrides), ['Accept' => 'application/json']);
        $response->assertCreated();

        return SupplierInvoice::query()->latest('id')->firstOrFail()->load('attachments');
    }
}
