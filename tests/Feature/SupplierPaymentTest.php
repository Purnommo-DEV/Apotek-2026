<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Enums\SupplierInvoiceStatus;
use App\Enums\SupplierPaymentStatus;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\DocumentRegistry;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Master\ImportExportService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupplierPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_supplier_payment_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-payments.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_open_page_and_datatable_with_expected_columns(): void
    {
        $actor = $this->superAdmin();
        $invoice = $this->invoice();
        $payment = $this->createPayment($actor, $invoice);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-payments.index'))
            ->assertOk()
            ->assertSee('Pembayaran Supplier')
            ->assertSee('Catat Pembayaran');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('supplier-payments.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.payment_number', $payment->payment_number)
            ->assertJsonPath('data.0.invoice_number', $invoice->invoice_number)
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data' => [['amount_label', 'outstanding_before_label', 'outstanding_after_label', 'payment_method_label', 'status_label']]]);
    }

    public function test_draft_snapshots_invoice_uploads_proof_and_records_audit(): void
    {
        Storage::fake('local');
        $actor = $this->superAdmin();
        $invoice = $this->invoice();

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->post(route('supplier-payments.store'), $this->payload($invoice, [
                'amount' => 40000,
                'attachments' => [UploadedFile::fake()->image('bukti-transfer.png', 640, 480)],
            ]), ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.status', SupplierPaymentStatus::Draft->value)
            ->assertJsonPath('data.amount', 40000)
            ->assertJsonPath('data.outstanding_before', 100000)
            ->assertJsonPath('data.outstanding_after', 60000)
            ->assertJsonPath('data.payment_method', 'transfer')
            ->assertJsonCount(1, 'data.attachments');

        $payment = SupplierPayment::query()->firstOrFail();
        $attachment = $payment->attachments()->firstOrFail();
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertNotEmpty($payment->payment_number);
        $this->assertDatabaseHas('supplier_payment_status_histories', ['supplier_payment_id' => $payment->id, 'to_status' => SupplierPaymentStatus::Draft->value]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_payment.created', 'auditable_id' => $payment->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_payment.attachment_uploaded', 'auditable_id' => $payment->id]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-payments.attachments.preview', [$payment, $attachment]))
            ->assertOk()
            ->assertHeader('content-type', 'image/png');
    }

    public function test_payment_rejects_amount_above_outstanding_paid_cancelled_and_unready_invoice(): void
    {
        $actor = $this->superAdmin();
        $invoice = $this->invoice();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.store'), $this->payload($invoice, ['amount' => 100001]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        $invoice->forceFill(['status' => SupplierInvoiceStatus::Paid, 'payment_status' => 'paid', 'outstanding_amount' => 0])->save();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.store'), $this->payload($invoice, ['amount' => 1]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('supplier_invoice_id');

        $cancelled = $this->invoice(['invoice_number' => 'INV-PAY-CANCELLED', 'status' => SupplierInvoiceStatus::Cancelled]);
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.store'), $this->payload($cancelled))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('supplier_invoice_id');

        $verified = $this->invoice(['invoice_number' => 'INV-PAY-UNREADY', 'status' => SupplierInvoiceStatus::Verified]);
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.store'), $this->payload($verified))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('supplier_invoice_id');
    }

    public function test_verified_partial_settlement_reuses_supplier_debt_and_financial_recording(): void
    {
        $actor = $this->superAdmin();
        $invoice = $this->invoice();
        $payment = $this->createPayment($actor, $invoice, ['amount' => 40000, 'payment_method' => 'giro']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.verify', $payment), ['notes' => 'Bukti dan nominal valid.'])
            ->assertOk()
            ->assertJsonPath('data.status', SupplierPaymentStatus::Verified->value)
            ->assertJsonPath('data.verified_by_name', $actor->name);

        $this->assertDatabaseCount('supplier_debts', 0);
        $this->assertDatabaseCount('financial_records', 0);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.settle', $payment), ['notes' => 'Settlement giro dicatat.'])
            ->assertOk()
            ->assertJsonPath('data.status', SupplierPaymentStatus::PartiallyPaid->value)
            ->assertJsonPath('data.outstanding_after', 60000)
            ->assertJsonPath('data.payment_method', 'giro');

        $payment->refresh();
        $invoice->refresh();
        $debt = SupplierDebt::query()->firstOrFail();
        $this->assertSame(SupplierInvoiceStatus::PartiallyPaid, $invoice->status);
        $this->assertSame('partial', $invoice->payment_status);
        $this->assertSame('40000.00', $invoice->paid_amount);
        $this->assertSame('60000.00', $invoice->outstanding_amount);
        $this->assertSame($invoice->invoice_number, $debt->invoice_number);
        $this->assertSame($invoice->purchase_order_id, $debt->purchase_order_id);
        $this->assertSame('60000.00', $debt->remaining_amount);
        $this->assertNotNull($payment->supplier_debt_payment_id);
        $this->assertDatabaseHas('supplier_debt_payments', ['id' => $payment->supplier_debt_payment_id, 'amount' => 40000, 'payment_method' => 'transfer']);
        $this->assertDatabaseCount('financial_records', 1);
        $this->assertDatabaseHas('supplier_invoice_status_histories', ['supplier_invoice_id' => $invoice->id, 'to_status' => SupplierInvoiceStatus::PartiallyPaid->value]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_payment.settled', 'auditable_id' => $payment->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_invoice.payment_applied', 'auditable_id' => $invoice->id]);
    }

    public function test_second_payment_can_fully_settle_same_invoice_without_duplicate_debt(): void
    {
        $actor = $this->superAdmin();
        $invoice = $this->invoice();
        $first = $this->createPayment($actor, $invoice, ['amount' => 40000]);
        $this->settle($actor, $first);

        $second = $this->createPayment($actor, $invoice->refresh(), ['amount' => 60000, 'payment_method' => 'virtual_account', 'reference_number' => 'VA-0099']);
        $this->settle($actor, $second);

        $invoice->refresh();
        $second->refresh();
        $this->assertSame(SupplierInvoiceStatus::Paid, $invoice->status);
        $this->assertSame('paid', $invoice->payment_status);
        $this->assertSame('100000.00', $invoice->paid_amount);
        $this->assertSame('0.00', $invoice->outstanding_amount);
        $this->assertSame(SupplierPaymentStatus::Paid, $second->status);
        $this->assertDatabaseCount('supplier_debts', 1);
        $this->assertDatabaseCount('supplier_debt_payments', 2);
        $this->assertDatabaseCount('financial_records', 2);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.store'), $this->payload($invoice, ['amount' => 1]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('supplier_invoice_id');
    }

    public function test_draft_can_be_updated_or_cancelled_but_settled_payment_cannot_be_cancelled(): void
    {
        $actor = $this->superAdmin();
        $invoice = $this->invoice();
        $payment = $this->createPayment($actor, $invoice, ['amount' => 30000]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('supplier-payments.update', $payment), $this->payload($invoice, ['payment_number' => $payment->payment_number, 'amount' => 35000, 'payment_method' => 'cash']))
            ->assertOk()
            ->assertJsonPath('data.amount', 35000)
            ->assertJsonPath('data.outstanding_after', 65000)
            ->assertJsonPath('data.payment_method', 'cash');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.cancel', $payment), ['reason' => 'Referensi pembayaran diganti.'])
            ->assertOk()
            ->assertJsonPath('data.status', SupplierPaymentStatus::Cancelled->value);

        $replacement = $this->createPayment($actor, $invoice, ['amount' => 100000]);
        $this->settle($actor, $replacement);
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.cancel', $replacement), ['reason' => 'Tidak boleh.'])
            ->assertForbidden();

        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_payment.updated', 'auditable_id' => $payment->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'supplier_payment.cancelled', 'auditable_id' => $payment->id]);
    }

    public function test_invoice_cannot_be_cancelled_while_payment_is_active(): void
    {
        $actor = $this->superAdmin();
        $invoice = $this->invoice();
        $payment = $this->createPayment($actor, $invoice, ['amount' => 30000]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.cancel', $invoice), ['reason' => 'Tidak boleh melewati pembayaran aktif.'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame(SupplierInvoiceStatus::AwaitingPayment, $invoice->refresh()->status);
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.cancel', $payment), ['reason' => 'Pembayaran dibatalkan lebih dahulu.'])
            ->assertOk();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-invoices.cancel', $invoice->refresh()), ['reason' => 'Dokumen invoice tidak berlaku.'])
            ->assertOk()
            ->assertJsonPath('data.status', SupplierInvoiceStatus::Cancelled->value);
    }

    public function test_invoice_supplier_and_purchase_summary_endpoints_are_consistent(): void
    {
        $actor = $this->superAdmin();
        $invoice = $this->invoice();
        $payment = $this->createPayment($actor, $invoice, ['amount' => 40000]);
        $this->settle($actor, $payment);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('supplier-payments.invoices.summary', $invoice))
            ->assertOk()
            ->assertJsonPath('data.total_payment', 40000)
            ->assertJsonPath('data.outstanding_amount', 60000)
            ->assertJsonPath('data.payment_status_label', 'Sebagian Dibayar')
            ->assertJsonCount(1, 'data.history')
            ->assertJsonPath('data.history.0.payment_number', $payment->payment_number);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('supplier-payments.purchases.summary', $invoice->purchase_order_id))
            ->assertOk()
            ->assertJsonPath('data.invoice_count', 1)
            ->assertJsonPath('data.invoice_total', 100000)
            ->assertJsonPath('data.total_payment', 40000)
            ->assertJsonPath('data.outstanding_amount', 60000)
            ->assertJsonPath('data.latest_payment_number', $payment->payment_number);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('supplier-payments.suppliers.summary', $invoice->supplier_id))
            ->assertOk()
            ->assertJsonPath('data.outstanding_invoice_count', 1)
            ->assertJsonPath('data.paid_invoice_count', 0)
            ->assertJsonPath('data.latest_payment_number', $payment->payment_number);
    }

    public function test_excel_pdf_preview_print_and_document_registry_are_operational(): void
    {
        Storage::fake('local');
        $actor = $this->superAdmin();
        $invoice = $this->invoice();
        $payment = $this->createPayment($actor, $invoice, ['amount' => 100000]);
        $this->settle($actor, $payment);

        $excel = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-payments.export.detail', [$payment, 'excel']));
        $excel->assertOk()->assertHeader('content-type', ImportExportService::EXCEL_MIME_TYPE);
        $this->assertStringStartsWith('PK', $excel->getContent());

        $pdf = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-payments.export.detail', [$payment, 'pdf']));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertGreaterThan(5000, strlen((string) $pdf->getContent()));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-payments.preview', $payment))
            ->assertOk()
            ->assertSee($payment->payment_number)
            ->assertSee('BUKTI PEMBAYARAN SUPPLIER');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-payments.print', $payment))
            ->assertOk()
            ->assertSee('window.print()');

        $registry = DocumentRegistry::query()->where('source_type', SupplierPayment::class)->where('source_id', $payment->id)->firstOrFail();
        $this->assertSame('supplier-payments.receipt', $registry->document_type);
        $this->assertTrue($registry->storageExists());
        $this->assertGreaterThanOrEqual(1, $registry->print_count);
        $this->assertTrue(AuditLog::query()->where('event', 'supplier_payment.exported')->where('auditable_id', $payment->id)->exists());
        $this->assertTrue(AuditLog::query()->where('event', 'supplier_payment.printed')->where('auditable_id', $payment->id)->exists());
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    /** @param array<string, mixed> $overrides */
    private function invoice(array $overrides = []): SupplierInvoice
    {
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create(['payment_term_days' => 30]);
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'purchase_number' => 'PO-PAY-'.fake()->unique()->numerify('######'),
            'purchase_date' => now()->subDays(10)->toDateString(),
            'grand_total' => 100000,
            'payment_method' => 'credit',
            'payment_status' => 'unpaid',
            'status' => PurchaseStatus::FullyReceived,
        ]);
        $receipt = GoodsReceipt::query()->create([
            'purchase_order_id' => $purchase->id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'receipt_number' => 'GR-PAY-'.fake()->unique()->numerify('######'),
            'receipt_date' => now()->subDays(8)->toDateString(),
            'total_ordered_qty' => 10,
            'total_previous_received_qty' => 0,
            'total_received_qty' => 10,
            'total_remaining_qty' => 0,
        ]);

        return SupplierInvoice::query()->create(array_replace([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'purchase_order_id' => $purchase->id,
            'goods_receipt_id' => $receipt->id,
            'invoice_number' => 'INV-PAY-'.fake()->unique()->numerify('######'),
            'invoice_date' => now()->subDays(7)->toDateString(),
            'due_date' => now()->addDays(23)->toDateString(),
            'status' => SupplierInvoiceStatus::AwaitingPayment,
            'payment_status' => 'unpaid',
            'matching_status' => 'matched',
            'subtotal' => 100000,
            'discount_total' => 0,
            'tax_total' => 0,
            'other_cost' => 0,
            'grand_total' => 100000,
            'credit_note_amount' => 0,
            'paid_amount' => 0,
            'outstanding_amount' => 100000,
            'awaiting_payment_at' => now(),
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function payload(SupplierInvoice $invoice, array $overrides = []): array
    {
        return array_replace([
            'payment_number' => null,
            'supplier_invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'amount' => 40000,
            'payment_method' => 'transfer',
            'reference_number' => 'TRX-'.fake()->unique()->numerify('######'),
            'notes' => 'Pembayaran Invoice Supplier.',
        ], $overrides);
    }

    /** @param array<string, mixed> $overrides */
    private function createPayment(User $actor, SupplierInvoice $invoice, array $overrides = []): SupplierPayment
    {
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.store'), $this->payload($invoice, $overrides))
            ->assertCreated();

        return SupplierPayment::query()->latest('id')->firstOrFail();
    }

    private function settle(User $actor, SupplierPayment $payment): void
    {
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.verify', $payment))
            ->assertOk();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-payments.settle', $payment))
            ->assertOk();
    }
}
