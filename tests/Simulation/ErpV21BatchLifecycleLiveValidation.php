<?php

declare(strict_types=1);

use App\Enums\BatchLifecycleState;
use App\Enums\MedicineStatus;
use App\Enums\PolicyEvaluationMode;
use App\Enums\PolicyEvaluationResult;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SalePaymentMethod;
use App\Enums\StockMovementType;
use App\Enums\SupplierInvoiceStatus;
use App\Enums\SupplierPaymentStatus;
use App\Enums\WarehouseStatus;
use App\Enums\WarehouseTransferStatus;
use App\Models\BatchLifecycleSnapshot;
use App\Models\Branch;
use App\Models\CreditNote;
use App\Models\FinancialRecord;
use App\Models\GoodsReceipt;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockReservation;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Services\Foundation\InventoryEngine;
use App\Services\Master\ProcurementDashboardService;
use App\Services\Master\ProcurementLetterService;
use App\Services\Master\PurchaseService;
use App\Services\Master\ReportService;
use App\Services\Master\ReturnOrderService;
use App\Services\Master\SaleService;
use App\Services\Master\StockService;
use App\Services\Master\SupplierInvoiceService;
use App\Services\Master\SupplierPaymentService;
use App\Services\Master\WarehouseTransferService;
use App\Services\Policy\Batch\BatchSnapshotStore;
use App\Services\Policy\Batch\BatchTraceabilityService;
use App\Services\Policy\Batch\EnterpriseBatchLifecycleService;
use App\Services\Policy\PolicyDecisionGateway;
use App\Services\Policy\PolicyEvaluationRequestFactory;
use App\Services\System\SystemSettingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

final class ErpV21BatchLifecycleLiveHarness extends TestCase
{
    public function bootHarness(): void
    {
        $this->setUp();
    }
}

function assertLive(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function actorForRole(string $role, Branch $branch, int $excludeId): ?User
{
    return User::query()
        ->with('roles.permissions')
        ->whereKeyNot($excludeId)
        ->whereHas('roles', fn ($query) => $query->where('name', $role))
        ->orderBy('id')
        ->get()
        ->first(fn (User $user): bool => $user->canAccessBranch($branch->id));
}

function loginAs(User $actor): void
{
    $actor->loadMissing('roles.permissions');
    Auth::login($actor);
}

$startedAt = microtime(true);
$run = '20260718-001';
$harness = new ErpV21BatchLifecycleLiveHarness('runTest');
$harness->bootHarness();
$outputPath = storage_path('app/erp-v21-005-batch-lifecycle-live-validation.json');

try {
    app(SystemSettingService::class)->seedDefaults();
    assertLive(SystemSetting::query()->where('key', 'batch_lifecycle_enabled')->value('value') === '1', 'Batch Lifecycle tidak aktif.');

    $actor = User::query()
        ->with('roles.permissions')
        ->whereHas('roles', fn ($query) => $query->where('name', 'super-admin'))
        ->orderBy('id')
        ->firstOrFail();
    loginAs($actor);

    $countsBefore = [
        'medicine_stocks' => MedicineStock::query()->withoutGlobalScopes()->count(),
        'stock_movements' => StockMovement::query()->withoutGlobalScopes()->count(),
        'batch_snapshots' => BatchLifecycleSnapshot::query()->withoutGlobalScopes()->count(),
        'sales' => Sale::query()->withoutGlobalScopes()->count(),
        'purchase_orders' => PurchaseOrder::query()->withoutGlobalScopes()->count(),
        'returns' => ReturnOrder::query()->withoutGlobalScopes()->count(),
        'financial_records' => FinancialRecord::query()->withoutGlobalScopes()->count(),
    ];

    $purchaseNumber = 'PO-V21-BATCH-'.$run;
    $purchase = PurchaseOrder::query()
        ->withoutGlobalScopes()
        ->with(['items.medicine', 'branch', 'supplier'])
        ->where('purchase_number', $purchaseNumber)
        ->first();

    if ($purchase instanceof PurchaseOrder) {
        $branch = $purchase->branch;
        $supplier = $purchase->supplier;
        $medicine = $purchase->items->firstOrFail()->medicine;
    } else {
        $branch = Branch::query()
            ->withCount(['warehouses' => fn ($query) => $query->where('status', WarehouseStatus::Active->value)])
            ->where('status', 'active')
            ->having('warehouses_count', '>=', 2)
            ->orderByDesc('warehouses_count')
            ->firstOrFail();
        $positiveMedicineIds = MedicineStock::query()
            ->withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->where('quantity', '>', 0)
            ->pluck('medicine_id');
        $medicine = Medicine::query()
            ->where('status', MedicineStatus::Active)
            ->where('uses_batch', true)
            ->where('uses_expiry', true)
            ->where('requires_prescription', false)
            ->whereNotIn('id', $positiveMedicineIds)
            ->orderBy('id')
            ->get()
            ->first(function (Medicine $candidate): bool {
                $classification = str($candidate->classification ?? '')
                    ->lower()
                    ->replace([' ', '-'], '_')
                    ->toString();

                if (in_array($classification, ['antibiotik', 'oot', 'prekursor', 'psikotropika', 'narkotika'], true)) {
                    return false;
                }

                try {
                    app(ProcurementLetterService::class)->resolveForPurchase(null, [[
                        'medicine_id' => $candidate->id,
                    ]]);

                    return true;
                } catch (Throwable) {
                    return false;
                }
            });
        if (! $medicine instanceof Medicine) {
            $validationCode = 'V21-BATCH-LIVE-'.$run;
            $medicine = Medicine::query()->where('code', $validationCode)->first();
            if (! $medicine instanceof Medicine) {
                $template = Medicine::query()
                    ->where('status', MedicineStatus::Active)
                    ->where('uses_batch', true)
                    ->where('uses_expiry', true)
                    ->where('requires_prescription', false)
                    ->orderBy('id')
                    ->get()
                    ->first(function (Medicine $candidate): bool {
                        $classification = str($candidate->classification ?? '')
                            ->lower()
                            ->replace([' ', '-'], '_')
                            ->toString();

                        return ! in_array($classification, ['antibiotik', 'oot', 'prekursor', 'psikotropika', 'narkotika'], true);
                    });
                assertLive($template instanceof Medicine, 'Template produk aman untuk isolasi validasi live tidak ditemukan.');
                $medicine = $template->replicate();
                $medicine->forceFill([
                    'code' => $validationCode,
                    'barcode' => '2992607180001',
                    'internal_barcode' => null,
                    'manufacturer_barcode' => null,
                    'name' => 'ERP v2.1 Batch Lifecycle Validation Product',
                    'generic_name' => 'Batch Lifecycle Validation',
                    'selling_price' => max((float) $template->selling_price, 1000),
                    'purchase_price' => max((float) $template->purchase_price, 500),
                    'manual_cost_reference' => max((float) ($template->manual_cost_reference ?: $template->purchase_price), 500),
                    'uses_batch' => true,
                    'uses_expiry' => true,
                    'requires_prescription' => false,
                    'status' => MedicineStatus::Active,
                    'notes' => 'Dedicated additive product for ERP-V21-005 live validation.',
                ])->save();
            }
        }
        $supplier = Supplier::query()->where('status', 'active')->orderBy('id')->firstOrFail();
    }

    assertLive($branch instanceof Branch, 'Cabang live tidak ditemukan.');
    assertLive($supplier instanceof Supplier, 'Supplier live tidak ditemukan.');
    assertLive($medicine instanceof Medicine, 'Produk live tidak ditemukan.');
    $warehouses = Warehouse::query()
        ->where('branch_id', $branch->id)
        ->where('status', WarehouseStatus::Active)
        ->orderBy('id')
        ->limit(2)
        ->get();
    assertLive($warehouses->count() === 2, 'Validasi transfer membutuhkan dua gudang aktif pada cabang yang sama.');
    $sourceWarehouse = $warehouses->first();
    $destinationWarehouse = $warehouses->last();

    $purchasePayload = [
        'idempotency_key' => 'erp-v21-batch-purchase-'.$run,
        'source_mode' => 'manual',
        'purchase_request_id' => null,
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'procurement_letter_id' => null,
        'purchase_number' => $purchaseNumber,
        'purchase_date' => now()->toDateString(),
        'invoice_date' => now()->toDateString(),
        'due_date' => now()->addDays(30)->toDateString(),
        'salesman_name' => 'ERP v2.1 Batch Validation',
        'order_method' => 'email',
        'payment_method' => 'credit',
        'paid_amount' => 0,
        'cash_amount' => 0,
        'bank_amount' => 0,
        'credit_note_usage_mode' => 'none',
        'credit_note_usage_amount' => 0,
        'admin_fee' => 0,
        'shipping_cost' => 0,
        'notes' => 'ERP-V21-005 live receiving validation.',
        'items' => [[
            'medicine_id' => $medicine->id,
            'unit_id' => $medicine->medicine_unit_id,
            'batch_number' => 'PLAN-V21-BATCH-'.$run,
            'expired_at' => now()->addYear()->toDateString(),
            'quantity' => 20,
            'unit_price' => max((float) ($medicine->manual_cost_reference ?: $medicine->purchase_price), 100),
            'discount_percent' => 0,
            'notes' => 'Two-stage mixed-batch receiving.',
        ]],
    ];
    $purchaseService = app(PurchaseService::class);
    if (! $purchase instanceof PurchaseOrder) {
        $purchase = $purchaseService->create($purchasePayload, $actor);
        $retryPurchase = $purchaseService->create($purchasePayload, $actor);
        assertLive($retryPurchase->is($purchase), 'Retry Purchase Order menghasilkan dokumen duplikat.');
    }
    $purchase->refresh();
    if ($purchase->status === PurchaseStatus::Draft) {
        $purchase = $purchaseService->submit($purchase, $actor, 'Live lifecycle submit.');
    }
    if ($purchase->status === PurchaseStatus::Submitted) {
        $purchase = $purchaseService->approve($purchase, $actor, 'Live lifecycle approval.');
    }
    if ($purchase->status === PurchaseStatus::Approved) {
        $purchase = $purchaseService->markOrdered($purchase, $actor, 'Live lifecycle ordered.');
    }
    $purchaseItem = $purchase->items()->firstOrFail();

    $firstReceiptNumber = 'GR-V21-BATCH-A-'.$run;
    $firstReceiptPayload = [
        'idempotency_key' => 'erp-v21-batch-receive-a-'.$run,
        'receipt_number' => $firstReceiptNumber,
        'receipt_date' => now()->toDateString(),
        'supplier_invoice_number' => 'INV-V21-BATCH-A-'.$run,
        'delivery_note_number' => 'SJ-V21-BATCH-A-'.$run,
        'check_product_match' => true,
        'check_qty_match' => false,
        'check_batch_match' => true,
        'check_expired_match' => true,
        'check_packaging_good' => true,
        'check_not_damaged' => true,
        'items' => [[
            'purchase_order_item_id' => $purchaseItem->id,
            'received_quantity' => 8,
            'batch_number' => 'V21-NEAR-'.$run,
            'expired_at' => now()->addDays(45)->toDateString(),
            'item_condition' => 'good',
            'notes' => 'Near-expired batch for FEFO validation.',
        ]],
        'notes' => 'Partial near-expired receiving for ERP-V21-005.',
    ];
    $firstReceipt = GoodsReceipt::query()->withoutGlobalScopes()->where('receipt_number', $firstReceiptNumber)->first();
    if (! $firstReceipt instanceof GoodsReceipt) {
        $purchaseService->receive($purchase, $firstReceiptPayload, $actor);
        $purchaseService->receive($purchase->refresh(), $firstReceiptPayload, $actor);
        assertLive(
            GoodsReceipt::query()->withoutGlobalScopes()->where('receipt_number', $firstReceiptNumber)->count() === 1,
            'Retry receiving pertama menghasilkan dokumen duplikat.'
        );
        $firstReceipt = GoodsReceipt::query()->withoutGlobalScopes()->where('receipt_number', $firstReceiptNumber)->firstOrFail();
    }

    $secondReceiptNumber = 'GR-V21-BATCH-B-'.$run;
    $secondReceiptPayload = [
        'idempotency_key' => 'erp-v21-batch-receive-b-'.$run,
        'receipt_number' => $secondReceiptNumber,
        'receipt_date' => now()->toDateString(),
        'supplier_invoice_number' => 'INV-V21-BATCH-B-'.$run,
        'delivery_note_number' => 'SJ-V21-BATCH-B-'.$run,
        'check_product_match' => true,
        'check_qty_match' => true,
        'check_batch_match' => true,
        'check_expired_match' => true,
        'check_packaging_good' => true,
        'check_not_damaged' => true,
        'items' => [[
            'purchase_order_item_id' => $purchaseItem->id,
            'received_quantity' => 12,
            'batch_number' => 'V21-FAR-'.$run,
            'expired_at' => now()->addYear()->toDateString(),
            'item_condition' => 'good',
            'notes' => 'Far-expiry batch for mixed FEFO validation.',
        ]],
        'notes' => 'Final receiving for ERP-V21-005.',
    ];
    $secondReceipt = GoodsReceipt::query()->withoutGlobalScopes()->where('receipt_number', $secondReceiptNumber)->first();
    if (! $secondReceipt instanceof GoodsReceipt) {
        $purchaseService->receive($purchase->refresh(), $secondReceiptPayload, $actor);
        $secondReceipt = GoodsReceipt::query()->withoutGlobalScopes()->where('receipt_number', $secondReceiptNumber)->firstOrFail();
    }
    $firstReceipt->load('items.stock');
    $secondReceipt->load('items.stock');
    $nearStock = $firstReceipt->items->firstOrFail()->stock;
    $farStock = $secondReceipt->items->firstOrFail()->stock;
    assertLive($nearStock instanceof MedicineStock && $farStock instanceof MedicineStock, 'Receiving tidak membentuk stock identity.');
    assertLive($nearStock->stock_identity !== $farStock->stock_identity, 'Dua batch receiving memakai stock identity yang sama.');

    $invoiceService = app(SupplierInvoiceService::class);
    $invoice = SupplierInvoice::query()->withoutGlobalScopes()->where('invoice_number', $firstReceiptPayload['supplier_invoice_number'])->first();
    if (! $invoice instanceof SupplierInvoice) {
        $invoice = $invoiceService->create([
            'invoice_number' => $firstReceiptPayload['supplier_invoice_number'],
            'goods_receipt_id' => $firstReceipt->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'other_cost' => 0,
            'notes' => 'ERP-V21-005 supplier invoice timeline.',
            'items' => $firstReceipt->items->map(fn ($item): array => [
                'goods_receipt_item_id' => $item->id,
                'invoice_quantity' => (float) $item->received_quantity,
            ])->all(),
        ], $actor);
    }
    if ($invoice->status === SupplierInvoiceStatus::Draft) {
        $invoice = $invoiceService->register($invoice, $actor, 'Invoice registered for lifecycle timeline.');
    }
    if ($invoice->status === SupplierInvoiceStatus::Registered) {
        $invoice = $invoiceService->verify($invoice, $actor, 'Three-way match verified.');
    }
    if ($invoice->status === SupplierInvoiceStatus::Verified) {
        $invoice = $invoiceService->markAwaitingPayment($invoice, $actor, 'Invoice ready for settlement.');
    }

    $paymentService = app(SupplierPaymentService::class);
    $paymentNumber = 'PAY-V21-BATCH-'.$run;
    $payment = SupplierPayment::query()->withoutGlobalScopes()->where('payment_number', $paymentNumber)->first();
    if (! $payment instanceof SupplierPayment) {
        $payment = $paymentService->create([
            'payment_number' => $paymentNumber,
            'supplier_invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'amount' => (float) $invoice->outstanding_amount,
            'payment_method' => 'transfer',
            'reference_number' => 'BANK-V21-BATCH-'.$run,
            'notes' => 'Full settlement for batch lifecycle timeline.',
        ], $actor);
    }
    if ($payment->status === SupplierPaymentStatus::Draft) {
        $payment = $paymentService->verify($payment, $actor, 'Payment evidence verified.');
    }
    if ($payment->status === SupplierPaymentStatus::Verified) {
        $payment = $paymentService->settle($payment, $actor, 'Payment settled through existing debt service.');
    }

    $inventory = app(InventoryEngine::class);
    $reservation = StockReservation::query()
        ->withoutGlobalScopes()
        ->where('medicine_stock_id', $nearStock->id)
        ->where('session_key', 'RES-V21-BATCH-'.$run)
        ->first();
    if (! $reservation instanceof StockReservation) {
        $reservation = $inventory->reserve($nearStock, 2, $actor, 'RES-V21-BATCH-'.$run, now()->addHour());
        $duplicateReservation = $inventory->reserve($nearStock, 2, $actor, 'RES-V21-BATCH-'.$run, now()->addHour());
        assertLive($duplicateReservation->is($reservation), 'Duplicate reservation membuat row baru.');
    }
    if ($reservation->status === 'reserved') {
        $reservation = $inventory->releaseReservation($reservation, $actor, 'released');
    }

    $saleNumber = 'SL-V21-BATCH-'.$run;
    $sale = Sale::query()->withoutGlobalScopes()->where('sale_number', $saleNumber)->first();
    if (! $sale instanceof Sale) {
        $salePayload = [
            'idempotency_key' => 'erp-v21-batch-sale-'.$run,
            'branch_id' => $branch->id,
            'patient_id' => null,
            'customer_type_id' => null,
            'prescription_id' => null,
            'transaction_type' => 'non_prescription',
            'promotion_id' => null,
            'cash_session_id' => null,
            'sale_number' => $saleNumber,
            'sale_date' => now()->toDateTimeString(),
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 0,
            'notes' => 'ERP-V21-005 mixed-batch FEFO POS validation.',
            'items' => [[
                'medicine_id' => $medicine->id,
                'unit_id' => $medicine->medicine_unit_id,
                'quantity' => 10,
                'unit_price' => null,
                'discount_percent' => 0,
                'notes' => 'Consume near batch then far batch.',
            ]],
        ];
        $preview = app(PolicyDecisionGateway::class)->evaluate(
            app(PolicyEvaluationRequestFactory::class)->fromSaleData($salePayload, $actor, PolicyEvaluationMode::Preview)
        );
        assertLive($preview->outcome === PolicyEvaluationResult::Allowed, 'Preview POS tidak diizinkan oleh Policy Engine.');
        assertLive(count($preview->batchDecision['lines'][0]['allocations'] ?? []) >= 2, 'Preview POS tidak menghasilkan mixed-batch FEFO.');
        $salePayload['paid_amount'] = (float) $preview->financialDecision['grand_total'];
        $sale = app(SaleService::class)->create($salePayload, $actor);
        $retrySale = app(SaleService::class)->create($salePayload, $actor);
        assertLive($retrySale->is($sale), 'Retry POS menghasilkan transaksi duplikat.');
    }
    $sale->load('items');
    assertLive($sale->items->count() >= 2, 'POS live tidak menggunakan minimal dua batch.');
    assertLive($sale->items->first()->medicine_stock_id === $nearStock->id, 'FEFO tidak memilih batch near-expired lebih dahulu.');

    $exchangeSaleNumber = 'SL-V21-EXCHANGE-'.$run;
    $exchangeSale = Sale::query()->withoutGlobalScopes()->where('sale_number', $exchangeSaleNumber)->first();
    if (! $exchangeSale instanceof Sale) {
        $exchangePayload = [
            'idempotency_key' => 'erp-v21-batch-exchange-sale-'.$run,
            'branch_id' => $branch->id,
            'patient_id' => null,
            'customer_type_id' => null,
            'prescription_id' => null,
            'transaction_type' => 'non_prescription',
            'promotion_id' => null,
            'cash_session_id' => null,
            'sale_number' => $exchangeSaleNumber,
            'sale_date' => now()->toDateTimeString(),
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 0,
            'notes' => 'ERP-V21-005 exchange sale for customer return workflow.',
            'items' => [[
                'medicine_id' => $medicine->id,
                'unit_id' => $medicine->medicine_unit_id,
                'quantity' => 2,
                'unit_price' => null,
                'discount_percent' => 0,
                'notes' => 'Exchange replacement transaction.',
            ]],
        ];
        $exchangePreview = app(PolicyDecisionGateway::class)->evaluate(
            app(PolicyEvaluationRequestFactory::class)->fromSaleData($exchangePayload, $actor, PolicyEvaluationMode::Preview)
        );
        assertLive($exchangePreview->outcome === PolicyEvaluationResult::Allowed, 'Preview POS exchange tidak diizinkan.');
        $exchangePayload['paid_amount'] = (float) $exchangePreview->financialDecision['grand_total'];
        $exchangeSale = app(SaleService::class)->create($exchangePayload, $actor);
    }

    $pharmacist = actorForRole('apoteker', $branch, $actor->id)
        ?? actorForRole('super-admin', $branch, $actor->id);
    assertLive($pharmacist instanceof User, 'Aktor approval customer return yang terpisah tidak ditemukan.');
    $owner = actorForRole('owner', $branch, $actor->id)
        ?? actorForRole('super-admin', $branch, $actor->id)
        ?? $pharmacist;
    $customerReturnNumber = 'RT-V21-CUSTOMER-'.$run;
    $customerReturn = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', $customerReturnNumber)->first();
    $returnService = app(ReturnOrderService::class);
    if (! $customerReturn instanceof ReturnOrder) {
        loginAs($actor);
        $customerReturn = $returnService->create([
            'idempotency_key' => 'erp-v21-customer-return-'.$run,
            'return_number' => $customerReturnNumber,
            'type' => ReturnOrderType::Sale->value,
            'sale_id' => $sale->id,
            'exchange_sale_id' => $exchangeSale->id,
            'return_date' => $sale->sale_date?->toDateString() ?? now()->toDateString(),
            'customer_checklist' => [
                'invoice' => true,
                'receipt' => true,
                'packaging' => true,
                'seal' => true,
                'box' => true,
                'accessories' => true,
            ],
            'notes' => 'ERP-V21-005 customer return lifecycle.',
            'items' => $sale->items->take(2)->map(fn ($item): array => [
                'sale_item_id' => $item->id,
                'quantity' => 1,
                'reason_code' => 'damaged',
                'reason' => 'Live validation return disposition.',
            ])->all(),
        ], $actor);
    }
    if ($customerReturn->status === ReturnOrderStatus::Draft) {
        loginAs($actor);
        $customerReturn = $returnService->submit($customerReturn, $actor);
    }
    if ($customerReturn->status === ReturnOrderStatus::WaitingPharmacistApproval) {
        loginAs($pharmacist);
        $customerReturn = $returnService->approve($customerReturn, $pharmacist, 'Pharmacist live approval.');
    }
    if ($customerReturn->status === ReturnOrderStatus::WaitingOwnerApproval) {
        loginAs($owner);
        $customerReturn = $returnService->approve($customerReturn, $owner, 'Owner live approval.');
    }
    loginAs($actor);
    if ($customerReturn->status === ReturnOrderStatus::Approved
        && in_array($customerReturn->inspection_status, [null, 'waiting_inspection'], true)) {
        $customerReturn = $returnService->startInspection(
            $customerReturn,
            $actor,
            'Live inspection started for quarantine and destroy.'
        );
    }
    if ($customerReturn->status === ReturnOrderStatus::Approved
        && $customerReturn->inspection_status === 'inspection_in_progress') {
        $returnItems = $customerReturn->items()->orderBy('id')->get();
        assertLive($returnItems->count() === 2, 'Customer return live tidak memiliki dua item disposition.');
        $customerReturn = $returnService->completeInspection($customerReturn, [
            'inspection_notes' => 'Live quarantine and destroy inspection completed.',
            'items' => [
                [
                    'id' => $returnItems[0]->id,
                    'inspection_result' => 'KARANTINA',
                    'inspection_note' => 'Segel perlu pemeriksaan lanjutan.',
                    'disposition_warehouse_id' => $destinationWarehouse->id,
                ],
                [
                    'id' => $returnItems[1]->id,
                    'inspection_result' => 'MUSNAH',
                    'inspection_note' => 'Unit rusak dan dimusnahkan.',
                ],
            ],
        ], $actor);
    }
    assertLive($customerReturn->refresh()->status === ReturnOrderStatus::Completed, 'Customer return live belum selesai.');
    $quarantineItem = $customerReturn->items()
        ->with('stock')
        ->where('disposition', 'quarantined')
        ->firstOrFail();
    $quarantineIdentity = MedicineStock::identityFor(
        (int) $branch->id,
        (int) $quarantineItem->disposition_warehouse_id,
        (int) $quarantineItem->medicine_id,
        (string) $quarantineItem->stock->batch_number,
        $quarantineItem->stock->expired_at
    );
    $quarantineStock = MedicineStock::query()
        ->withoutGlobalScopes()
        ->where('stock_identity', $quarantineIdentity)
        ->firstOrFail();

    $stockService = app(StockService::class);
    $transferBatch = 'V21-TRANSFER-'.$run;
    $transferAdjustment = [
        'idempotency_key' => 'erp-v21-transfer-adjustment-'.$run,
        'branch_id' => $branch->id,
        'warehouse_id' => $sourceWarehouse->id,
        'medicine_id' => $medicine->id,
        'batch_number' => $transferBatch,
        'expired_at' => now()->addMonths(9)->toDateString(),
        'received_at' => now()->toDateString(),
        'movement_type' => StockMovementType::AdjustmentIn->value,
        'quantity' => 5,
        'unit_id' => $medicine->medicine_unit_id,
        'reference_number' => 'ADJ-V21-TRANSFER-'.$run,
        'notes' => 'Traceable stock adjustment before warehouse transfer.',
    ];
    $transferSourceStock = $stockService->adjust($transferAdjustment, $actor);
    $stockService->adjust($transferAdjustment, $actor);
    assertLive(
        StockMovement::query()->withoutGlobalScopes()
            ->where('reference_number', $transferAdjustment['reference_number'])
            ->count() === 1,
        'Retry adjustment menghasilkan movement duplikat.'
    );

    $transferNumber = 'TRF-V21-BATCH-'.$run;
    $transferService = app(WarehouseTransferService::class);
    $transfer = WarehouseTransfer::query()->withoutGlobalScopes()->where('transfer_number', $transferNumber)->first();
    if (! $transfer instanceof WarehouseTransfer) {
        $transfer = $transferService->create([
            'source_warehouse_id' => $sourceWarehouse->id,
            'destination_warehouse_id' => $destinationWarehouse->id,
            'transfer_number' => $transferNumber,
            'requested_at' => now(),
            'notes' => 'ERP-V21-005 warehouse transfer.',
            'items' => [[
                'source_stock_id' => $transferSourceStock->id,
                'unit_id' => $medicine->medicine_unit_id,
                'requested_quantity' => 2,
                'notes' => 'Preserve batch lineage across warehouse identity.',
            ]],
        ], $actor);
    }
    if ($transfer->status === WarehouseTransferStatus::Requested) {
        $transfer = $transferService->approve($transfer, $actor);
    }
    if ($transfer->status === WarehouseTransferStatus::Approved) {
        $transfer = $transferService->ship($transfer, $actor);
    }
    if ($transfer->status === WarehouseTransferStatus::Shipped) {
        $transfer = $transferService->receive($transfer, $actor);
    }
    $transfer->load('items.destinationStock');
    $transferDestinationStock = $transfer->items->firstOrFail()->destinationStock;
    assertLive($transferDestinationStock instanceof MedicineStock, 'Transfer tidak membentuk destination stock identity.');
    assertLive($transferSourceStock->stock_identity !== $transferDestinationStock->stock_identity, 'Transfer memakai identity lokal yang sama untuk gudang berbeda.');

    $opname = StockOpname::query()
        ->withoutGlobalScopes()
        ->whereHas('items', fn ($query) => $query->where('medicine_stock_id', $transferDestinationStock->id))
        ->where('notes', 'ERP-V21-005 zero-difference stock opname.')
        ->first();
    if (! $opname instanceof StockOpname) {
        $opname = $stockService->opname([
            'idempotency_key' => 'erp-v21-batch-opname-'.$run,
            'medicine_stock_id' => $transferDestinationStock->id,
            'opname_date' => now()->toDateString(),
            'counted_quantity' => (float) $transferDestinationStock->quantity,
            'unit_id' => $medicine->medicine_unit_id,
            'notes' => 'ERP-V21-005 zero-difference stock opname.',
        ], $actor);
    }

    $expiredBatch = 'V21-EXPIRED-'.$run;
    $expiredIn = [
        'idempotency_key' => 'erp-v21-expired-in-'.$run,
        'branch_id' => $branch->id,
        'warehouse_id' => $sourceWarehouse->id,
        'medicine_id' => $medicine->id,
        'batch_number' => $expiredBatch,
        'expired_at' => now()->subDay()->toDateString(),
        'received_at' => now()->subYear()->toDateString(),
        'movement_type' => StockMovementType::AdjustmentIn->value,
        'quantity' => 1,
        'unit_id' => $medicine->medicine_unit_id,
        'reference_number' => 'ADJ-V21-EXPIRED-IN-'.$run,
        'notes' => 'Expired boundary evidence; never offered to POS.',
    ];
    $expiredStock = $stockService->adjust($expiredIn, $actor);
    if ((float) $expiredStock->quantity > 0) {
        $stockService->adjust(array_replace($expiredIn, [
            'idempotency_key' => 'erp-v21-expired-out-'.$run,
            'movement_type' => StockMovementType::AdjustmentOut->value,
            'reference_number' => 'ADJ-V21-EXPIRED-OUT-'.$run,
            'notes' => 'Remove expired boundary quantity after lifecycle capture.',
        ]), $actor);
    }

    $rollbackBatch = 'V21-ROLLBACK-'.$run;
    if (MedicineStock::query()->withoutGlobalScopes()->where('batch_number', $rollbackBatch)->doesntExist()) {
        try {
            DB::transaction(function () use ($stockService, $actor, $branch, $sourceWarehouse, $medicine, $rollbackBatch, $run): void {
                $stockService->adjust([
                    'idempotency_key' => 'erp-v21-rollback-'.$run,
                    'branch_id' => $branch->id,
                    'warehouse_id' => $sourceWarehouse->id,
                    'medicine_id' => $medicine->id,
                    'batch_number' => $rollbackBatch,
                    'expired_at' => now()->addYear()->toDateString(),
                    'received_at' => now()->toDateString(),
                    'movement_type' => StockMovementType::AdjustmentIn->value,
                    'quantity' => 1,
                    'unit_id' => $medicine->medicine_unit_id,
                    'reference_number' => 'ADJ-V21-ROLLBACK-'.$run,
                    'notes' => 'Forced outer transaction rollback validation.',
                ], $actor);
                throw new RuntimeException('ERP-V21-005 forced rollback.');
            });
        } catch (RuntimeException $exception) {
            assertLive($exception->getMessage() === 'ERP-V21-005 forced rollback.', 'Rollback gagal karena exception tidak sesuai.');
        }
    }
    assertLive(
        MedicineStock::query()->withoutGlobalScopes()->where('batch_number', $rollbackBatch)->doesntExist(),
        'Rollback meninggalkan medicine stock.'
    );
    assertLive(
        BatchLifecycleSnapshot::query()->withoutGlobalScopes()->where('reference_number', 'ADJ-V21-ROLLBACK-'.$run)->doesntExist(),
        'Rollback meninggalkan lifecycle snapshot.'
    );

    $supplierReturnNumber = 'RT-V21-SUPPLIER-'.$run;
    $supplierReturn = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', $supplierReturnNumber)->first();
    if (! $supplierReturn instanceof ReturnOrder) {
        $supplierReturn = $returnService->create([
            'idempotency_key' => 'erp-v21-supplier-return-'.$run,
            'return_number' => $supplierReturnNumber,
            'return_note_number' => $supplierReturnNumber,
            'type' => ReturnOrderType::Purchase->value,
            'purchase_order_id' => $purchase->id,
            'goods_receipt_id' => $secondReceipt->id,
            'return_date' => now()->toDateString(),
            'notes' => 'ERP-V21-005 supplier return and credit note.',
            'document_notes' => 'Live validation document trail.',
            'attachments' => [],
            'items' => [[
                'goods_receipt_item_id' => $secondReceipt->items()->firstOrFail()->id,
                'quantity' => 1,
                'reason_code' => 'damaged',
                'reason' => 'Damaged unit returned to supplier.',
                'notes' => 'Supplier return lifecycle validation.',
            ]],
        ], $actor);
    }
    if ($supplierReturn->status === ReturnOrderStatus::Draft) {
        $supplierReturn = $returnService->submit($supplierReturn, $actor);
    }
    if ($supplierReturn->status === ReturnOrderStatus::WaitingApproval) {
        loginAs($owner);
        $supplierReturn = $returnService->approve($supplierReturn, $owner, 'Supplier return approved.');
        loginAs($actor);
    }
    if ($supplierReturn->status === ReturnOrderStatus::WaitingPickup) {
        $supplierReturn = $returnService->sendToSupplier($supplierReturn, $actor, [
            'pickup_method' => 'courier',
            'courier_name' => 'ERP v2.1 Validation Courier',
            'tracking_number' => 'TRACK-V21-'.$run,
            'pickup_date' => now()->toDateString(),
            'shipping_date' => now()->toDateString(),
        ]);
    }
    if ($supplierReturn->status === ReturnOrderStatus::Shipping) {
        $supplierReturn = $returnService->receiveBySupplier($supplierReturn, $actor, [
            'delivered_date' => now()->toDateString(),
        ]);
    }
    if ($supplierReturn->status === ReturnOrderStatus::WaitingCreditNote) {
        $supplierReturn = $returnService->recordCreditNoteReference($supplierReturn, $actor, [
            'credit_note_number' => 'CN-V21-BATCH-'.$run,
            'credit_note_date' => now()->toDateString(),
            'credit_note_reference' => $secondReceiptPayload['supplier_invoice_number'],
            'credit_note_amount' => (float) $supplierReturn->subtotal,
        ]);
    }
    if ($supplierReturn->status === ReturnOrderStatus::CreditNoteRegistered) {
        $supplierReturn = $returnService->complete($supplierReturn, $actor, 'Supplier return completed after Credit Note.');
    }
    assertLive($supplierReturn->refresh()->status === ReturnOrderStatus::Completed, 'Supplier return live belum selesai.');

    $trackedStocks = collect([
        $nearStock->refresh(),
        $farStock->refresh(),
        $quarantineStock->refresh(),
        $transferSourceStock->refresh(),
        $transferDestinationStock->refresh(),
        $expiredStock->refresh(),
    ])->unique('id')->values();
    $traceService = app(BatchTraceabilityService::class);
    $snapshotStore = app(BatchSnapshotStore::class);
    $traceResults = [];
    foreach ($trackedStocks as $stock) {
        $trace = $traceService->trace($stock);
        assertLive($trace->complete(), 'Orphan event ditemukan pada stock identity '.$stock->stock_identity.'.');
        $snapshots = $snapshotStore->all($stock);
        assertLive($snapshots !== [], 'Snapshot lifecycle tidak ditemukan untuk '.$stock->stock_identity.'.');
        foreach ($snapshots as $snapshot) {
            assertLive($snapshot->verify(), 'Integrity snapshot gagal untuk '.$snapshot->snapshotUid.'.');
        }
        $ledgerQuantity = round((float) StockMovement::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->sum('quantity_change'), 2);
        assertLive(abs($ledgerQuantity - (float) $stock->quantity) <= 0.009, 'Inventory ledger mismatch untuk '.$stock->stock_identity.'.');
        $traceResults[] = [
            'medicine_stock_id' => (int) $stock->id,
            'stock_identity' => $stock->stock_identity,
            'batch_number' => $stock->batch_number,
            'quantity' => (float) $stock->quantity,
            'snapshot_count' => count($snapshots),
            'latest_state' => $snapshots[array_key_last($snapshots)]->state->value,
            'trace_node_count' => count($trace->nodes),
            'trace_link_count' => count($trace->links),
            'orphan_event_count' => count($trace->orphanEvents),
        ];
    }

    $nearTimeline = app(EnterpriseBatchLifecycleService::class)->timeline($nearStock);
    $replay = app(EnterpriseBatchLifecycleService::class)->replay($nearStock, CarbonImmutable::now()->addSecond());
    assertLive($nearTimeline !== [], 'Timeline batch near-expired kosong.');
    assertLive(is_array($replay) && ($replay['replay']['reevaluated'] ?? true) === false, 'Replay melakukan current-policy reevaluation.');
    assertLive(
        collect($nearTimeline)->contains(fn (array $row): bool => $row['state'] === BatchLifecycleState::NearExpired->value),
        'Timeline tidak mencatat NEAR_EXPIRED.'
    );
    assertLive(
        collect($nearTimeline)->contains(fn (array $row): bool => str_starts_with($row['event']['event_type'], 'supplier_invoice.')),
        'Timeline tidak mencatat Supplier Invoice.'
    );
    assertLive(
        collect($nearTimeline)->contains(fn (array $row): bool => str_starts_with($row['event']['event_type'], 'supplier_payment.')),
        'Timeline tidak mencatat Supplier Payment.'
    );

    $duplicateIdentityCount = DB::table('medicine_stocks')
        ->select('stock_identity')
        ->whereNotNull('stock_identity')
        ->groupBy('stock_identity')
        ->havingRaw('COUNT(*) > 1')
        ->count();
    assertLive($duplicateIdentityCount === 0, 'Duplicate stock identity ditemukan.');

    $saleMovementQuantity = abs((float) StockMovement::query()
        ->withoutGlobalScopes()
        ->where('movement_type', StockMovementType::Sale)
        ->where('reference_number', $sale->sale_number)
        ->sum('quantity_change'));
    assertLive(abs($saleMovementQuantity - (float) $sale->items->sum('base_quantity')) <= 0.009, 'POS inventory mismatch.');
    $saleFinancialAmount = (float) FinancialRecord::query()
        ->withoutGlobalScopes()
        ->where('reference_type', Sale::class)
        ->where('reference_id', $sale->id)
        ->sum('grand_total');
    assertLive(abs($saleFinancialAmount - (float) $sale->grand_total) <= 0.009, 'POS financial mismatch.');

    $today = now()->toDateString();
    $report = app(ReportService::class)->summary(
        $today,
        $today,
        (string) $branch->id,
        ['medicine_id' => (string) $medicine->id],
        null,
        $actor
    );
    $dashboard = app(ProcurementDashboardService::class)->summary([
        'from' => $today,
        'to' => $today,
        'period' => 'daily',
        'branch_id' => $branch->id,
    ]);
    assertLive((int) $report['sales_count'] >= 1, 'Reporting tidak membaca POS live.');
    assertLive((int) $report['purchase_count'] >= 1, 'Reporting tidak membaca Purchase Order live.');
    assertLive((int) $report['customer_return_count'] >= 1, 'Reporting tidak membaca Customer Return live.');
    assertLive(isset($dashboard['executive'], $dashboard['pipeline'], $dashboard['stock']), 'Dashboard procurement tidak lengkap.');

    $eventTypes = BatchLifecycleSnapshot::query()
        ->withoutGlobalScopes()
        ->whereIn('medicine_stock_id', $trackedStocks->pluck('id'))
        ->distinct()
        ->pluck('event_type')
        ->sort()
        ->values()
        ->all();
    foreach ([
        'stock_movement.purchase',
        'stock_movement.sale',
        'stock_movement.adjustment_in',
        'stock_movement.transfer_out',
        'stock_movement.transfer_in',
        'stock_movement.purchase_return',
        'reservation.reserved',
        'reservation.released',
        'return_disposition.quarantined',
        'return_disposition.destroyed',
        'credit_note.active',
        'stock_opname.counted',
    ] as $requiredEvent) {
        assertLive(in_array($requiredEvent, $eventTypes, true), 'Timeline event wajib tidak ditemukan: '.$requiredEvent.'.');
    }

    $countsAfter = [
        'medicine_stocks' => MedicineStock::query()->withoutGlobalScopes()->count(),
        'stock_movements' => StockMovement::query()->withoutGlobalScopes()->count(),
        'batch_snapshots' => BatchLifecycleSnapshot::query()->withoutGlobalScopes()->count(),
        'sales' => Sale::query()->withoutGlobalScopes()->count(),
        'purchase_orders' => PurchaseOrder::query()->withoutGlobalScopes()->count(),
        'returns' => ReturnOrder::query()->withoutGlobalScopes()->count(),
        'financial_records' => FinancialRecord::query()->withoutGlobalScopes()->count(),
    ];
    $result = [
        'status' => 'PASS',
        'validated_at' => CarbonImmutable::now()->toIso8601String(),
        'duration_seconds' => round(microtime(true) - $startedAt, 3),
        'database_mode' => 'LOCAL LIVE BUSINESS DATABASE v2 - additive, no reset',
        'actor_id' => (int) $actor->id,
        'branch_id' => (int) $branch->id,
        'medicine_id' => (int) $medicine->id,
        'medicine_code' => $medicine->code,
        'medicine_name' => $medicine->name,
        'supplier_id' => (int) $supplier->id,
        'transactions' => [
            'purchase_order' => $purchase->purchase_number,
            'receivings' => [$firstReceipt->receipt_number, $secondReceipt->receipt_number],
            'supplier_invoice' => $invoice->invoice_number,
            'supplier_payment' => $payment->payment_number,
            'reservation_id' => (int) $reservation->id,
            'sale' => $sale->sale_number,
            'exchange_sale' => $exchangeSale->sale_number,
            'sale_batch_count' => $sale->items->count(),
            'customer_return' => $customerReturn->return_number,
            'supplier_return' => $supplierReturn->return_number,
            'credit_note' => CreditNote::query()->withoutGlobalScopes()->where('return_order_id', $supplierReturn->id)->value('credit_note_number'),
            'transfer' => $transfer->transfer_number,
            'stock_opname' => $opname->opname_number,
            'expired_boundary_batch' => $expiredBatch,
            'rollback_batch_persisted' => false,
        ],
        'timeline_event_types' => $eventTypes,
        'tracked_stocks' => $traceResults,
        'replay' => [
            'snapshot_uid' => $replay['snapshot_uid'],
            'state' => $replay['state'],
            'integrity_verified' => $replay['replay']['integrity_verified'],
            'reevaluated' => $replay['replay']['reevaluated'],
        ],
        'reconciliation' => [
            'duplicate_stock_identity_count' => $duplicateIdentityCount,
            'sale_movement_quantity' => $saleMovementQuantity,
            'sale_item_quantity' => (float) $sale->items->sum('base_quantity'),
            'sale_financial_amount' => $saleFinancialAmount,
            'sale_grand_total' => (float) $sale->grand_total,
            'report_sales_count' => (int) $report['sales_count'],
            'report_purchase_count' => (int) $report['purchase_count'],
            'report_customer_return_count' => (int) $report['customer_return_count'],
            'dashboard_sections_verified' => ['executive', 'pipeline', 'stock'],
        ],
        'counts_before' => $countsBefore,
        'counts_after' => $countsAfter,
        'quality_gate' => [
            'batch_identity_single_source' => true,
            'timeline' => 'PASS',
            'snapshot' => 'PASS',
            'replay' => 'PASS',
            'traceability' => 'PASS',
            'fefo' => 'PASS',
            'policy_integration' => 'PASS',
            'pricing_integration' => 'PASS',
            'inventory_reconciliation' => 'PASS',
            'financial_reconciliation' => 'PASS',
            'dashboard' => 'PASS',
            'reporting' => 'PASS',
            'rollback' => 'PASS',
            'retry' => 'PASS',
        ],
    ];

    file_put_contents(
        $outputPath,
        json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL
    );
    fwrite(STDOUT, json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
    ).PHP_EOL);
} catch (Throwable $exception) {
    $failure = [
        'status' => 'FAIL',
        'validated_at' => CarbonImmutable::now()->toIso8601String(),
        'duration_seconds' => round(microtime(true) - $startedAt, 3),
        'error' => $exception->getMessage(),
        'type' => $exception::class,
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
    ];
    file_put_contents(
        $outputPath,
        json_encode($failure, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL
    );
    fwrite(STDERR, json_encode($failure, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
    exit(1);
}
