<?php

namespace Tests\Feature;

use App\Enums\FinancialAccountType;
use App\Enums\FinancialPaymentStatus;
use App\Enums\FinancialRecordDirection;
use App\Enums\FinancialRecordStatus;
use App\Enums\FinancialRecordType;
use App\Enums\PatientReceivableStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SalePaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\SupplierDebtStatus;
use App\Enums\TaxClass;
use App\Models\Branch;
use App\Models\FinancialRecord;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\PatientReceivable;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ReturnOrder;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialRecordingTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_record_page_datatable_and_operational_expense_workflow(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('financial-records.index'))
            ->assertOk()
            ->assertSee('Pencatatan Keuangan Operasional');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('financial-records.operational-expenses.store'), [
                'branch_id' => $branch->id,
                'transaction_date' => '2026-07-03',
                'expense_category' => 'electricity',
                'payment_method' => 'transfer',
                'amount' => 150000,
                'reference_number' => 'PLN-001',
                'notes' => 'Tagihan listrik cabang.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.transaction_type', FinancialRecordType::OperationalExpense->value)
            ->assertJsonPath('data.account_type', FinancialAccountType::Bank->value);

        $this->assertDatabaseHas('financial_records', [
            'branch_id' => $branch->id,
            'reference_number' => 'PLN-001',
            'transaction_type' => FinancialRecordType::OperationalExpense->value,
            'direction' => FinancialRecordDirection::Expense->value,
            'account_type' => FinancialAccountType::Bank->value,
            'payment_method' => 'transfer',
            'payment_status' => FinancialPaymentStatus::Paid->value,
            'grand_total' => 150000,
            'bank_amount' => 150000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('financial-records.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }

    public function test_operational_expense_requires_source_and_prevents_duplicate_posting(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $payload = [
            'idempotency_key' => 'EXPENSE-FIN-001',
            'branch_id' => $branch->id,
            'transaction_date' => '2026-07-03',
            'expense_category' => 'electricity',
            'payment_method' => 'transfer',
            'amount' => 175000,
            'reference_number' => 'PLN-SOURCE-001',
            'notes' => 'Tagihan listrik berdasarkan invoice PLN.',
        ];

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('financial-records.operational-expenses.store'), collect($payload)->except(['reference_number', 'notes'])->all())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference_number', 'notes']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('financial-records.operational-expenses.store'), $payload)
            ->assertCreated();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('financial-records.operational-expenses.store'), $payload)
            ->assertCreated();

        $this->assertSame(1, FinancialRecord::query()
            ->where('transaction_type', FinancialRecordType::OperationalExpense->value)
            ->where('branch_id', $branch->id)
            ->where('reference_number', 'PLN-SOURCE-001')
            ->count());
        $this->assertDatabaseHas('financial_records', [
            'created_by' => $actor->id,
            'reference_number' => 'PLN-SOURCE-001',
            'notes' => 'Tagihan listrik berdasarkan invoice PLN.',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('financial-records.operational-expenses.store'), array_replace($payload, [
                'idempotency_key' => 'EXPENSE-FIN-002',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reference_number');
    }

    public function test_credit_purchase_rejects_untraceable_paid_amount(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($refs, [
                'purchase_number' => 'PO-FIN-UNTRACEABLE',
                'payment_method' => 'credit',
                'paid_amount' => 5000,
                'cash_amount' => 0,
                'bank_amount' => 0,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('paid_amount');

        $this->assertDatabaseMissing('purchase_orders', ['purchase_number' => 'PO-FIN-UNTRACEABLE']);
    }

    public function test_purchase_financial_record_is_created_only_after_receive(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($refs, [
                'purchase_number' => 'PO-FIN-001',
                'payment_method' => 'credit',
                'paid_amount' => 0,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.status', PurchaseStatus::Draft->value);

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-FIN-001')->firstOrFail();

        $this->assertDatabaseMissing('financial_records', [
            'reference_type' => PurchaseOrder::class,
            'reference_id' => $purchase->id,
            'transaction_type' => FinancialRecordType::PurchaseReceived->value,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), ['notes' => 'Receive untuk test finansial.'])
            ->assertOk();

        $this->assertDatabaseHas('financial_records', [
            'reference_type' => PurchaseOrder::class,
            'reference_id' => $purchase->id,
            'reference_number' => 'PO-FIN-001',
            'transaction_type' => FinancialRecordType::PurchaseReceived->value,
            'direction' => FinancialRecordDirection::Payable->value,
            'account_type' => FinancialAccountType::Payable->value,
            'payment_method' => 'credit',
            'payment_status' => FinancialPaymentStatus::Unpaid->value,
            'subtotal' => 20000,
            'discount_total' => 0,
            'tax_base_total' => 20000,
            'tax_total' => 0,
            'grand_total' => 20000,
            'paid_amount' => 0,
            'payable_amount' => 20000,
            'inventory_amount' => 20000,
        ]);
    }

    public function test_paid_purchase_records_cash_or_bank_without_double_tax(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($refs, [
                'purchase_number' => 'PO-CASH-001',
                'payment_method' => 'cash',
                'paid_amount' => 20000,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.tax_total', '0.00')
            ->assertJsonPath('data.grand_total', '20000.00');

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-CASH-001')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase))
            ->assertOk();

        $this->assertDatabaseHas('financial_records', [
            'reference_type' => PurchaseOrder::class,
            'reference_id' => $purchase->id,
            'transaction_type' => FinancialRecordType::PurchaseReceived->value,
            'direction' => FinancialRecordDirection::Expense->value,
            'account_type' => FinancialAccountType::Cash->value,
            'payment_status' => FinancialPaymentStatus::Paid->value,
            'tax_base_total' => 20000,
            'tax_total' => 0,
            'cash_amount' => 20000,
            'bank_amount' => 0,
            'payable_amount' => 0,
        ]);
    }

    public function test_sale_records_income_and_void_records_reversal(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();
        MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 10,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($refs, [
                'sale_number' => 'SL-FIN-001',
                'payment_method' => SalePaymentMethod::Cash->value,
                'paid_amount' => 25000,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.grand_total', '20000.00')
            ->assertJsonPath('data.change_amount', '5000.00');

        $sale = Sale::query()->where('sale_number', 'SL-FIN-001')->firstOrFail();

        $this->assertDatabaseHas('financial_records', [
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
            'transaction_type' => FinancialRecordType::SalePaid->value,
            'direction' => FinancialRecordDirection::Income->value,
            'account_type' => FinancialAccountType::Cash->value,
            'payment_status' => FinancialPaymentStatus::Paid->value,
            'subtotal' => 20000,
            'discount_total' => 0,
            'tax_base_total' => 20000,
            'tax_total' => 0,
            'grand_total' => 20000,
            'paid_amount' => 20000,
            'cash_amount' => 20000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('sales.destroy', $sale), ['void_notes' => 'Void untuk test finansial.'])
            ->assertOk();

        $this->assertDatabaseHas('financial_records', [
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
            'transaction_type' => FinancialRecordType::SalePaid->value,
            'status' => FinancialRecordStatus::Voided->value,
            'payment_status' => FinancialPaymentStatus::Cancelled->value,
        ]);
        $this->assertDatabaseHas('financial_records', [
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
            'transaction_type' => FinancialRecordType::SaleVoid->value,
            'direction' => FinancialRecordDirection::Reversal->value,
            'status' => FinancialRecordStatus::Posted->value,
            'tax_base_total' => 20000,
            'tax_total' => 0,
            'grand_total' => 20000,
        ]);
    }

    public function test_credit_sale_records_receivable_without_duplicate_manual_receivable_record(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();
        MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 10,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($refs, [
                'sale_number' => 'SL-CREDIT-FIN-001',
                'payment_method' => SalePaymentMethod::Credit->value,
                'paid_amount' => 0,
                'credit_term_days' => 7,
                'credit_due_date' => '2026-07-10',
            ]))
            ->assertCreated();

        $sale = Sale::query()->where('sale_number', 'SL-CREDIT-FIN-001')->firstOrFail();
        $receivable = PatientReceivable::query()->where('sale_id', $sale->id)->firstOrFail();

        $this->assertDatabaseHas('financial_records', [
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
            'transaction_type' => FinancialRecordType::SalePaid->value,
            'direction' => FinancialRecordDirection::Receivable->value,
            'account_type' => FinancialAccountType::Receivable->value,
            'payment_method' => SalePaymentMethod::Credit->value,
            'payment_status' => FinancialPaymentStatus::Unpaid->value,
            'receivable_amount' => 20000,
        ]);
        $this->assertDatabaseMissing('financial_records', [
            'reference_type' => PatientReceivable::class,
            'reference_id' => $receivable->id,
            'transaction_type' => FinancialRecordType::PatientReceivableCreated->value,
        ]);
    }

    public function test_credit_sale_down_payment_reconciles_receivable_and_void_lifecycle(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();
        MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 10,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($refs, [
                'sale_number' => 'SL-CREDIT-DP-001',
                'payment_method' => SalePaymentMethod::Credit->value,
                'paid_amount' => 5000,
            ]))
            ->assertCreated();

        $sale = Sale::query()->where('sale_number', 'SL-CREDIT-DP-001')->firstOrFail();
        $receivable = PatientReceivable::query()->where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame('15000.00', $receivable->amount);
        $this->assertDatabaseHas('financial_records', [
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
            'transaction_type' => FinancialRecordType::SalePaid->value,
            'direction' => FinancialRecordDirection::Receivable->value,
            'account_type' => FinancialAccountType::Mixed->value,
            'payment_status' => FinancialPaymentStatus::Partial->value,
            'grand_total' => 20000,
            'paid_amount' => 5000,
            'cash_amount' => 5000,
            'receivable_amount' => 15000,
            'outstanding_amount' => 15000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('sales.destroy', $sale), ['void_notes' => 'Batal sebelum piutang menerima pembayaran.'])
            ->assertOk();

        $this->assertSoftDeleted('patient_receivables', ['id' => $receivable->id]);
        $this->assertDatabaseHas('financial_records', [
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
            'transaction_type' => FinancialRecordType::SalePaid->value,
            'status' => FinancialRecordStatus::Voided->value,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($refs, [
                'sale_number' => 'SL-CREDIT-DP-002',
                'payment_method' => SalePaymentMethod::Credit->value,
                'paid_amount' => 5000,
            ]))
            ->assertCreated();

        $paidSale = Sale::query()->where('sale_number', 'SL-CREDIT-DP-002')->firstOrFail();
        $paidReceivable = PatientReceivable::query()->where('sale_id', $paidSale->id)->firstOrFail();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('patient-receivables.payments.store', $paidReceivable), [
                'payment_date' => '2026-07-03',
                'amount' => 1000,
                'payment_method' => 'cash',
                'reference_number' => 'AR-DP-PAY-001',
            ])
            ->assertCreated();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('sales.destroy', $paidSale), ['void_notes' => 'Tidak boleh tanpa refund.'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('void_notes');

        $this->assertSame(SaleStatus::Paid, $paidSale->refresh()->status);
        $this->assertDatabaseHas('patient_receivables', ['id' => $paidReceivable->id, 'deleted_at' => null]);
    }

    public function test_manual_supplier_debt_and_patient_receivable_records_are_updated_not_duplicated(): void
    {
        $this->travelTo('2026-07-01 12:00:00');

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $patient = Patient::factory()->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-debts.store'), [
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'invoice_number' => 'AP-FIN-001',
                'invoice_date' => '2026-07-01',
                'term_days' => 30,
                'due_date' => '2026-07-31',
                'amount' => 1000000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', SupplierDebtStatus::Unpaid->value);

        $debt = SupplierDebt::query()->where('invoice_number', 'AP-FIN-001')->firstOrFail();
        $this->assertSame(1, FinancialRecord::query()
            ->where('reference_type', SupplierDebt::class)
            ->where('reference_id', $debt->id)
            ->where('transaction_type', FinancialRecordType::SupplierDebtCreated->value)
            ->count());

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('supplier-debts.update', $debt), [
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'invoice_number' => 'AP-FIN-001',
                'invoice_date' => '2026-07-01',
                'term_days' => 30,
                'due_date' => '2026-07-31',
                'amount' => 1200000,
            ])
            ->assertOk();

        $this->assertSame(1, FinancialRecord::query()
            ->where('reference_type', SupplierDebt::class)
            ->where('reference_id', $debt->id)
            ->where('transaction_type', FinancialRecordType::SupplierDebtCreated->value)
            ->count());
        $this->assertDatabaseHas('financial_records', [
            'reference_type' => SupplierDebt::class,
            'reference_id' => $debt->id,
            'transaction_type' => FinancialRecordType::SupplierDebtCreated->value,
            'grand_total' => 1200000,
            'payable_amount' => 1200000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-debts.payments.store', $debt), [
                'payment_date' => '2026-07-03',
                'amount' => 200000,
                'payment_method' => 'transfer',
                'reference_number' => 'PAY-AP-FIN-001',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('financial_records', [
            'reference_number' => 'PAY-AP-FIN-001',
            'transaction_type' => FinancialRecordType::SupplierDebtPayment->value,
            'direction' => FinancialRecordDirection::Expense->value,
            'account_type' => FinancialAccountType::Bank->value,
            'bank_amount' => 200000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('patient-receivables.store'), [
                'branch_id' => $branch->id,
                'patient_id' => $patient->id,
                'invoice_number' => 'AR-FIN-001',
                'invoice_date' => '2026-07-01',
                'term_days' => 14,
                'due_date' => '2026-07-15',
                'amount' => 500000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', PatientReceivableStatus::Unpaid->value);

        $receivable = PatientReceivable::query()->where('invoice_number', 'AR-FIN-001')->firstOrFail();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('patient-receivables.payments.store', $receivable), [
                'payment_date' => '2026-07-03',
                'amount' => 125000,
                'payment_method' => 'cash',
                'reference_number' => 'PAY-AR-FIN-001',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('financial_records', [
            'reference_type' => PatientReceivable::class,
            'reference_id' => $receivable->id,
            'transaction_type' => FinancialRecordType::PatientReceivableCreated->value,
            'direction' => FinancialRecordDirection::Receivable->value,
            'receivable_amount' => 500000,
        ]);
        $this->assertDatabaseHas('financial_records', [
            'reference_number' => 'PAY-AR-FIN-001',
            'transaction_type' => FinancialRecordType::PatientReceivablePayment->value,
            'direction' => FinancialRecordDirection::Income->value,
            'account_type' => FinancialAccountType::Cash->value,
            'cash_amount' => 125000,
        ]);
    }

    public function test_return_approval_creates_financial_reversal_record(): void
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
            'purchase_number' => 'PO-RET-FIN-001',
            'status' => PurchaseStatus::Received,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'paid_amount' => 50000,
            'grand_total' => 50000,
        ]);
        $purchaseItem = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 5,
            'received_quantity' => 5,
            'unit_price' => 10000,
            'discount_amount' => 0,
            'tax_base' => 50000,
            'tax_percent' => 0,
            'tax_mode' => 'none',
            'tax_amount' => 0,
            'line_total' => 50000,
        ]);
        $receipt = GoodsReceipt::query()->create([
            'purchase_order_id' => $purchase->id,
            'branch_id' => $refs['branch']->id,
            'supplier_id' => $refs['supplier']->id,
            'received_by' => $actor->id,
            'receipt_number' => 'GR-FIN-001',
            'receipt_date' => '2026-07-03',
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
            'batch_number' => $stock->batch_number ?: 'FIN-RET-BATCH-001',
            'expired_at' => $stock->expired_at?->toDateString() ?: '2027-07-03',
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), [
                'return_number' => 'RT-FIN-001',
                'type' => ReturnOrderType::Purchase->value,
                'purchase_order_id' => $purchase->id,
                'goods_receipt_id' => $receipt->id,
                'return_date' => '2026-07-03',
                'items' => [[
                    'goods_receipt_item_id' => $receiptItem->id,
                    'quantity' => 2,
                    'reason_code' => 'damaged',
                    'reason' => 'Barang rusak.',
                ]],
            ])
            ->assertCreated();

        $returnOrder = ReturnOrder::query()->findOrFail($response->json('data.id'));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.submit', $returnOrder))
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::WaitingApproval->value);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.approve', $returnOrder->refresh()), ['approval_notes' => 'Setuju retur.'])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::WaitingPickup->value);

        $this->assertDatabaseMissing('financial_records', [
            'reference_type' => ReturnOrder::class,
            'reference_id' => $returnOrder->id,
            'transaction_type' => FinancialRecordType::PurchaseReturn->value,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.send', $returnOrder->refresh()))
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::Shipping->value);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.complete', $returnOrder->refresh()), ['approval_notes' => 'Selesai retur.'])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::Completed->value);

        $this->assertDatabaseHas('financial_records', [
            'reference_type' => ReturnOrder::class,
            'reference_id' => $returnOrder->id,
            'reference_number' => 'RT-FIN-001',
            'transaction_type' => FinancialRecordType::PurchaseReturn->value,
            'direction' => FinancialRecordDirection::Reversal->value,
            'account_type' => FinancialAccountType::Cash->value,
            'payment_status' => FinancialPaymentStatus::Paid->value,
            'subtotal' => 20000,
            'discount_total' => 0,
            'tax_base_total' => 20000,
            'tax_total' => 0,
            'grand_total' => 20000,
            'inventory_amount' => 20000,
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

    /**
     * @return array<string, mixed>
     */
    private function references(): array
    {
        return [
            'branch' => Branch::factory()->create(),
            'supplier' => Supplier::factory()->create(['is_pkp' => false]),
            'patient' => Patient::factory()->create(),
            'medicine' => Medicine::factory()->create([
                'purchase_price' => 10000,
                'selling_price' => 10000,
                'tax_percent' => 0,
                'tax_class' => TaxClass::NonTaxable->value,
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $refs
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function purchasePayload(array $refs, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $refs['branch']->id,
            'supplier_id' => $refs['supplier']->id,
            'purchase_number' => 'PO-FIN-DEFAULT',
            'purchase_date' => '2026-07-03',
            'payment_method' => 'credit',
            'paid_amount' => 0,
            'items' => [[
                'medicine_id' => $refs['medicine']->id,
                'batch_number' => 'FIN-BATCH-001',
                'expired_at' => '2027-07-03',
                'quantity' => 2,
                'unit_price' => 10000,
                'discount_percent' => 0,
            ]],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $refs
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function salePayload(array $refs, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'sale_number' => 'SL-FIN-DEFAULT',
            'sale_date' => '2026-07-03 10:00:00',
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 20000,
            'items' => [[
                'medicine_id' => $refs['medicine']->id,
                'quantity' => 2,
                'unit_price' => 10000,
                'discount_percent' => 0,
            ]],
        ], $overrides);
    }
}
