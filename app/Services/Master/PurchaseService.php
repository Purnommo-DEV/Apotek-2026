<?php

namespace App\Services\Master;

use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;
use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\ProductPriceHistory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Foundation\ApprovalEngine;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\FinancialRecordingService;
use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\PricingEngine;
use App\Services\Foundation\ProductUnitConversionService;
use App\Services\Foundation\TaxEngine;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly ProductUnitConversionService $unitConversionService,
        private readonly InventoryEngine $inventoryEngine,
        private readonly PricingEngine $pricingEngine,
        private readonly TaxEngine $taxEngine,
        private readonly FinancialRecordingService $financialRecordingService,
        private readonly ProcurementLetterService $procurementLetterService,
        private readonly ApprovalEngine $approvalEngine,
        private readonly AuditTrailService $auditTrailService,
        private readonly CreditNoteService $creditNoteService
    ) {}

    /**
     * @return Builder<PurchaseOrder>
     */
    public function query(?string $status = null, ?string $branchId = null, ?string $supplierId = null): Builder
    {
        return PurchaseOrder::query()
            ->with(['branch:id,code,name', 'supplier:id,code,name', 'procurementLetter:id,code,name', 'creator:id,name,email', 'receiver:id,name,email'])
            ->withCount('items')
            ->when($status !== null && $status !== '', fn (Builder $query) => $status === PurchaseStatus::FullyReceived->value
                ? $query->whereIn('status', [PurchaseStatus::FullyReceived->value, PurchaseStatus::Received->value])
                : $query->where('status', $status))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($supplierId !== null && $supplierId !== '', fn (Builder $query) => $query->where('supplier_id', $supplierId))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $actor): PurchaseOrder {
            $supplier = Supplier::query()->findOrFail($data['supplier_id']);
            $procurementLetter = $this->procurementLetterService->resolveForPurchase($data['procurement_letter_id'] ?? null, $data['items']);
            $itemTotals = $this->totals($data['items'], $supplier);
            $charges = $this->charges($data);
            $totals = $this->purchaseTotals($itemTotals, $charges);
            $payment = $this->paymentAllocation($data, $totals['grand_total']);
            $purchaseNumber = $this->documentNumberService->resolve(
                $procurementLetter->document_number_type,
                $data['purchase_number'] ?? null,
                'purchase_orders',
                'purchase_number',
                null,
                Carbon::parse($data['purchase_date'])
            );

            $purchase = PurchaseOrder::query()->create([
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'],
                'procurement_letter_id' => $procurementLetter->id,
                'created_by' => $actor->id,
                'purchase_number' => $purchaseNumber,
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'delivery_note_number' => $data['delivery_note_number'] ?? null,
                'purchase_date' => $data['purchase_date'],
                'invoice_date' => $data['invoice_date'] ?? $data['purchase_date'],
                'received_date' => $data['received_date'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'salesman_name' => $data['salesman_name'] ?? null,
                'order_method' => $data['order_method'] ?? 'sales_visit',
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'grand_total' => $totals['grand_total'],
                'payment_method' => $data['payment_method'] ?? 'credit',
                'payment_status' => $this->paymentStatus($payment['paid_amount'], $totals['grand_total']),
                'paid_amount' => $payment['paid_amount'],
                'cash_amount' => $payment['cash_amount'],
                'bank_amount' => $payment['bank_amount'],
                'payment_reference_number' => $data['payment_reference_number'] ?? null,
                'admin_fee' => $charges['admin_fee'],
                'shipping_cost' => $charges['shipping_cost'],
                'status' => PurchaseStatus::Draft,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->syncItems($purchase, $data['items'], $supplier);
            $this->syncCreditNoteUsage($purchase, $actor, $data);
            $this->recordInitialStatus($purchase, $actor, $data['notes'] ?? null);

            return $purchase->load(['branch', 'supplier', 'procurementLetter', 'creator', 'receiver', 'items.medicine.unit', 'items.unit', 'statusHistories.user']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PurchaseOrder $purchase, array $data): PurchaseOrder
    {
        if (! $purchase->isDraft()) {
            throw ValidationException::withMessages([
                'purchase_number' => 'Pembelian hanya bisa diperbarui saat status draft.',
            ]);
        }

        return DB::transaction(function () use ($purchase, $data): PurchaseOrder {
            $supplier = Supplier::query()->findOrFail($data['supplier_id']);
            $procurementLetter = $this->procurementLetterService->resolveForPurchase($data['procurement_letter_id'] ?? null, $data['items']);
            $itemTotals = $this->totals($data['items'], $supplier);
            $charges = $this->charges($data);
            $totals = $this->purchaseTotals($itemTotals, $charges);
            $payment = $this->paymentAllocation($data, $totals['grand_total']);
            $preserveExistingPayment = $this->shouldPreserveExistingPayment($purchase, $payment);
            if ($preserveExistingPayment) {
                $payment = $this->existingPaymentAllocation($purchase);
            }
            $purchaseNumber = $this->documentNumberService->resolve(
                $procurementLetter->document_number_type,
                $data['purchase_number'] ?? null,
                'purchase_orders',
                'purchase_number',
                $purchase->id,
                Carbon::parse($data['purchase_date'])
            );

            $purchase->fill([
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'],
                'procurement_letter_id' => $procurementLetter->id,
                'purchase_number' => $purchaseNumber,
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'delivery_note_number' => $data['delivery_note_number'] ?? null,
                'purchase_date' => $data['purchase_date'],
                'invoice_date' => $data['invoice_date'] ?? $data['purchase_date'],
                'received_date' => $data['received_date'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'salesman_name' => $data['salesman_name'] ?? null,
                'order_method' => $data['order_method'] ?? $purchase->order_method ?? 'sales_visit',
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'grand_total' => $totals['grand_total'],
                'payment_method' => $preserveExistingPayment ? $purchase->payment_method : ($data['payment_method'] ?? $purchase->payment_method ?? 'credit'),
                'payment_status' => $this->paymentStatus($payment['paid_amount'], $totals['grand_total']),
                'paid_amount' => $payment['paid_amount'],
                'cash_amount' => $payment['cash_amount'],
                'bank_amount' => $payment['bank_amount'],
                'payment_reference_number' => $preserveExistingPayment ? $purchase->payment_reference_number : ($data['payment_reference_number'] ?? null),
                'admin_fee' => $charges['admin_fee'],
                'shipping_cost' => $charges['shipping_cost'],
                'notes' => $data['notes'] ?? null,
            ])->save();

            $purchase->items()->delete();
            $this->syncItems($purchase, $data['items'], $supplier);
            $this->syncCreditNoteUsage($purchase, auth()->user() instanceof User ? auth()->user() : User::query()->findOrFail($purchase->created_by), $data);

            return $purchase->load(['branch', 'supplier', 'procurementLetter', 'creator', 'receiver', 'items.medicine.unit', 'items.unit', 'statusHistories.user']);
        });
    }

    public function submit(PurchaseOrder $purchase, User $actor, ?string $notes = null): PurchaseOrder
    {
        return DB::transaction(function () use ($purchase, $actor, $notes): PurchaseOrder {
            $this->transition($purchase, PurchaseStatus::Submitted, $actor, $notes, 'submitted');

            return $purchase->load(['branch', 'supplier', 'procurementLetter', 'creator', 'receiver', 'items.medicine.unit', 'items.unit', 'statusHistories.user']);
        });
    }

    public function approve(PurchaseOrder $purchase, User $actor, ?string $notes = null): PurchaseOrder
    {
        $matrix = $this->approvalEngine->matrixFor('procurement', 'purchase-approval');

        if ($matrix !== null && ! $this->approvalEngine->canApprove($actor, 'procurement', 'purchase-approval')) {
            throw ValidationException::withMessages([
                'approval' => 'User tidak memiliki hak approval procurement.',
            ]);
        }

        return DB::transaction(function () use ($purchase, $actor, $notes): PurchaseOrder {
            $this->transition($purchase, PurchaseStatus::Approved, $actor, $notes, 'approved');

            return $purchase->load(['branch', 'supplier', 'procurementLetter', 'creator', 'receiver', 'items.medicine.unit', 'items.unit', 'statusHistories.user']);
        });
    }

    public function markOrdered(PurchaseOrder $purchase, User $actor, ?string $notes = null): PurchaseOrder
    {
        return DB::transaction(function () use ($purchase, $actor, $notes): PurchaseOrder {
            $this->transition($purchase, PurchaseStatus::Ordered, $actor, $notes, 'ordered');

            return $purchase->load(['branch', 'supplier', 'procurementLetter', 'creator', 'receiver', 'items.medicine.unit', 'items.unit', 'statusHistories.user']);
        });
    }

    public function close(PurchaseOrder $purchase, User $actor, ?string $notes = null): PurchaseOrder
    {
        return DB::transaction(function () use ($purchase, $actor, $notes): PurchaseOrder {
            $this->transition($purchase, PurchaseStatus::Closed, $actor, $notes, 'closed');

            return $purchase->load(['branch', 'supplier', 'procurementLetter', 'creator', 'receiver', 'items.medicine.unit', 'items.unit', 'items.stock', 'statusHistories.user']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function receive(PurchaseOrder $purchase, array $data, User $actor, array $attachments = []): PurchaseOrder
    {
        if (! $this->canReceiveWithCompatibility($purchase)) {
            throw ValidationException::withMessages([
                'notes' => 'Pembelian hanya bisa diterima sebelum status Fully Received, Closed, atau Cancelled.',
            ]);
        }

        return DB::transaction(function () use ($purchase, $data, $actor, $attachments): PurchaseOrder {
            $purchase->load(['items.medicine', 'items.unit', 'supplier']);
            $receiptDate = Carbon::parse($data['receipt_date'] ?? $purchase->received_date ?? now())->toDateString();
            $receiptItems = $this->receiptItems($purchase, $data['items'] ?? null);
            $this->ensureReceiptHasQuantity($receiptItems);
            $this->advanceToOrderedForReceive($purchase, $actor, $data['notes'] ?? null);

            $receiptNumber = $this->documentNumberService->resolve(
                'purchase-receipt',
                $data['receipt_number'] ?? null,
                'goods_receipts',
                'receipt_number',
                null,
                Carbon::parse($receiptDate),
                'receipt_number'
            );
            $currentReceived = round(collect($receiptItems)->sum('received_quantity'), 2);
            $totalOrdered = round($purchase->items->sum(fn (PurchaseOrderItem $item): float => (float) $item->quantity), 2);
            $totalPreviousReceived = round($purchase->items->sum(fn (PurchaseOrderItem $item): float => (float) $item->received_quantity), 2);
            $totalRemainingAfter = max(round($totalOrdered - $totalPreviousReceived - $currentReceived, 2), 0);

            $receipt = GoodsReceipt::query()->create([
                'purchase_order_id' => $purchase->id,
                'branch_id' => $purchase->branch_id,
                'supplier_id' => $purchase->supplier_id,
                'received_by' => $actor->id,
                'receipt_number' => $receiptNumber,
                'receipt_date' => $receiptDate,
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? $purchase->supplier_invoice_number,
                'delivery_note_number' => $data['delivery_note_number'] ?? $purchase->delivery_note_number,
                'verification_checklist' => $this->verificationChecklist($data, ! array_key_exists('items', $data)),
                'attachments' => $this->storeReceiptAttachments($attachments, $receiptNumber),
                'total_ordered_qty' => $totalOrdered,
                'total_previous_received_qty' => $totalPreviousReceived,
                'total_received_qty' => $currentReceived,
                'total_remaining_qty' => $totalRemainingAfter,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($receiptItems as $receiptItem) {
                /** @var PurchaseOrderItem $item */
                $item = $receiptItem['item'];
                $stock = $this->receiveItem(
                    $purchase,
                    $item,
                    $actor,
                    $receiptItem['received_quantity'],
                    $receiptItem['batch_number'],
                    $receiptItem['expired_at'],
                    $receiptNumber,
                    $receiptDate,
                    $data['notes'] ?? null
                );
                $newReceivedQuantity = round((float) $item->received_quantity + $receiptItem['received_quantity'], 2);
                $newBaseReceivedQuantity = round((float) ($item->base_received_quantity ?? 0) + $receiptItem['base_received_quantity'], 2);

                $receipt->items()->create([
                    'purchase_order_id' => $purchase->id,
                    'purchase_order_item_id' => $item->id,
                    'medicine_id' => $item->medicine_id,
                    'medicine_stock_id' => $stock->id,
                    'unit_id' => $item->unit_id,
                    'ordered_quantity' => $receiptItem['ordered_quantity'],
                    'previous_received_quantity' => $receiptItem['previous_received_quantity'],
                    'received_quantity' => $receiptItem['received_quantity'],
                    'remaining_quantity' => $receiptItem['remaining_quantity'],
                    'base_received_quantity' => $receiptItem['base_received_quantity'],
                    'conversion_factor' => $receiptItem['conversion_factor'],
                    'batch_number' => $receiptItem['batch_number'],
                    'expired_at' => $receiptItem['expired_at'],
                    'item_condition' => $receiptItem['item_condition'],
                    'notes' => $receiptItem['notes'],
                ]);

                $item->fill([
                    'medicine_stock_id' => $stock->id,
                    'received_quantity' => $newReceivedQuantity,
                    'base_received_quantity' => $newBaseReceivedQuantity,
                ])->save();

                $this->recordPurchasePriceOnce($purchase, $item->refresh(), $actor, $data['notes'] ?? null);
            }

            $purchase->fill([
                'received_by' => $actor->id,
                'received_at' => now(),
                'received_date' => $receiptDate,
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? $purchase->supplier_invoice_number,
                'delivery_note_number' => $data['delivery_note_number'] ?? $purchase->delivery_note_number,
                'notes' => $data['notes'] ?? $purchase->notes,
            ])->save();

            $purchase->load('items');
            $isFullyReceived = $purchase->items->every(
                fn (PurchaseOrderItem $item): bool => (float) $item->received_quantity + 0.000001 >= (float) $item->quantity
            );
            $targetStatus = $isFullyReceived ? PurchaseStatus::FullyReceived : PurchaseStatus::PartiallyReceived;
            $this->transition($purchase, $targetStatus, $actor, $data['notes'] ?? null, $targetStatus->value);

            if ($targetStatus === PurchaseStatus::FullyReceived) {
                $this->financialRecordingService->recordPurchaseReceived($purchase->refresh(), $actor);
            }

            $this->auditTrailService->record(
                'purchase.goods_received',
                $targetStatus === PurchaseStatus::FullyReceived ? 'fully_received' : 'partially_received',
                $actor->id,
                'purchases',
                $purchase,
                null,
                [
                    'receipt_number' => $receiptNumber,
                    'receipt_date' => $receiptDate,
                    'received_quantity' => $currentReceived,
                    'remaining_quantity' => $totalRemainingAfter,
                    'status' => $targetStatus->value,
                ],
                'Purchase '.$purchase->purchase_number.' received via '.$receiptNumber
            );

            return $purchase->load(['branch', 'supplier', 'procurementLetter', 'creator', 'receiver', 'items.medicine.unit', 'items.unit', 'items.stock', 'goodsReceipts.items.medicine', 'goodsReceipts.receiver', 'statusHistories.user']);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function reconciliation(PurchaseOrder $purchase): array
    {
        $purchase->loadMissing([
            'items.medicine.unit',
            'items.unit',
            'items.goodsReceiptItems',
            'goodsReceipts.items',
            'goodsReceipts.receiver',
            'supplier',
        ]);

        $invoiceAvailable = $this->supplierInvoiceAvailable($purchase);
        $details = $purchase->items
            ->map(fn (PurchaseOrderItem $item): array => $this->reconciliationDetail($purchase, $item, $invoiceAvailable))
            ->values()
            ->all();
        $summary = $this->reconciliationSummary($purchase, $details, $invoiceAvailable);

        return [
            'summary' => $summary,
            'details' => $details,
            'warnings' => $summary['warnings'],
            'history' => $this->reconciliationAuditHistory($purchase),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyReconciliation(PurchaseOrder $purchase, User $actor, ?string $notes = null): array
    {
        $result = $this->reconciliation($purchase);
        $summary = $result['summary'];

        $this->auditTrailService->record(
            'purchase.reconciliation_verified',
            'reconciliation_verified',
            $actor->id,
            'purchases',
            $purchase,
            null,
            [
                'status' => $summary['status'],
                'status_label' => $summary['status_label'],
                'total_qty_purchase' => $summary['total_qty_purchase'],
                'total_qty_receive' => $summary['total_qty_receive'],
                'total_qty_invoice' => $summary['total_qty_invoice'],
                'total_qty_difference' => $summary['total_qty_difference'],
                'total_value_difference' => $summary['total_value_difference'],
                'warning_count' => $summary['warning_count'],
                'notes' => $notes,
            ],
            'Purchase '.$purchase->purchase_number.' reconciliation verified as '.$summary['status_label']
        );

        return $this->reconciliation($purchase->refresh());
    }

    public function cancel(PurchaseOrder $purchase, ?User $actor = null, ?string $notes = null): void
    {
        if (! $purchase->canBeCancelled()) {
            throw ValidationException::withMessages([
                'purchase_number' => 'Pembelian hanya bisa dibatalkan sebelum diterima atau ditutup.',
            ]);
        }

        DB::transaction(function () use ($purchase, $actor, $notes): void {
            if ($actor instanceof User) {
                $this->creditNoteService->releasePurchaseUsage($purchase, $actor, 'Purchase cancelled, credit note usage released.');
            }

            $this->transition($purchase, PurchaseStatus::Cancelled, $actor, $notes, 'cancelled');
            $purchase->forceFill([
                'payment_status' => 'cancelled',
                'credit_note_amount' => 0,
                'credit_note_usage' => null,
            ])->save();

            $purchase->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncCreditNoteUsage(PurchaseOrder $purchase, User $actor, array $data): void
    {
        if (! array_key_exists('credit_note_usage_mode', $data)) {
            return;
        }

        $result = $this->creditNoteService->syncPurchaseUsage(
            $purchase->refresh(),
            $actor,
            (string) ($data['credit_note_usage_mode'] ?? 'none'),
            round((float) ($data['credit_note_usage_amount'] ?? 0), 2)
        );

        $nonCreditPaid = max(
            round((float) $purchase->cash_amount + (float) $purchase->bank_amount, 2),
            max(round((float) $purchase->paid_amount - (float) $purchase->credit_note_amount, 2), 0)
        );
        $paid = round($nonCreditPaid + $result['amount'], 2);

        $purchase->forceFill([
            'credit_note_amount' => $result['amount'],
            'credit_note_usage' => $result['entries'],
            'paid_amount' => $paid,
            'payment_status' => $this->paymentStatus($paid, (float) $purchase->grand_total),
        ])->save();
    }

    private function recordInitialStatus(PurchaseOrder $purchase, User $actor, ?string $notes): void
    {
        $purchase->statusHistories()->create([
            'user_id' => $actor->id,
            'from_status' => null,
            'to_status' => PurchaseStatus::Draft->value,
            'action' => 'created',
            'notes' => $notes,
            'changed_at' => now(),
        ]);

        $this->auditTrailService->record(
            'purchase.status_initialized',
            'status_initialized',
            $actor->id,
            'purchases',
            $purchase,
            null,
            ['status' => PurchaseStatus::Draft->value],
            'Purchase '.$purchase->purchase_number.' initialized as Draft'
        );
    }

    private function transition(PurchaseOrder $purchase, PurchaseStatus $target, ?User $actor, ?string $notes, string $action): void
    {
        $purchase->refresh();
        $from = $purchase->status;

        if ($from === $target || ($from === PurchaseStatus::Received && $target === PurchaseStatus::FullyReceived)) {
            return;
        }

        if (! $this->canTransition($from, $target)) {
            throw ValidationException::withMessages([
                'status' => 'Transisi status '.$from->label().' ke '.$target->label().' tidak valid.',
            ]);
        }

        $purchase->forceFill(['status' => $target])->save();
        $purchase->statusHistories()->create([
            'user_id' => $actor?->id,
            'from_status' => $from->value,
            'to_status' => $target->value,
            'action' => $action,
            'notes' => $notes,
            'changed_at' => now(),
        ]);

        $this->auditTrailService->record(
            'purchase.status_changed',
            'status_changed',
            $actor?->id,
            'purchases',
            $purchase,
            ['status' => $from->value],
            ['status' => $target->value],
            'Purchase '.$purchase->purchase_number.' status changed from '.$from->label().' to '.$target->label()
        );
    }

    private function canTransition(PurchaseStatus $from, PurchaseStatus $target): bool
    {
        $allowed = [
            PurchaseStatus::Draft->value => [PurchaseStatus::Submitted, PurchaseStatus::Cancelled],
            PurchaseStatus::Submitted->value => [PurchaseStatus::Approved, PurchaseStatus::Cancelled],
            PurchaseStatus::Approved->value => [PurchaseStatus::Ordered, PurchaseStatus::Cancelled],
            PurchaseStatus::Ordered->value => [PurchaseStatus::PartiallyReceived, PurchaseStatus::FullyReceived, PurchaseStatus::Cancelled],
            PurchaseStatus::PartiallyReceived->value => [PurchaseStatus::FullyReceived],
            PurchaseStatus::FullyReceived->value => [PurchaseStatus::Closed],
            PurchaseStatus::Received->value => [PurchaseStatus::Closed],
        ];

        return in_array($target, $allowed[$from->value] ?? [], true);
    }

    private function canReceiveWithCompatibility(PurchaseOrder $purchase): bool
    {
        return in_array($purchase->status, [
            PurchaseStatus::Draft,
            PurchaseStatus::Submitted,
            PurchaseStatus::Approved,
            PurchaseStatus::Ordered,
            PurchaseStatus::PartiallyReceived,
        ], true);
    }

    private function advanceToOrderedForReceive(PurchaseOrder $purchase, User $actor, ?string $notes): void
    {
        $path = match ($purchase->status) {
            PurchaseStatus::Draft => [PurchaseStatus::Submitted, PurchaseStatus::Approved, PurchaseStatus::Ordered],
            PurchaseStatus::Submitted => [PurchaseStatus::Approved, PurchaseStatus::Ordered],
            PurchaseStatus::Approved => [PurchaseStatus::Ordered],
            default => [],
        };

        foreach ($path as $status) {
            $this->transition($purchase, $status, $actor, $notes, 'auto_'.$status->value);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(PurchaseOrder $purchase, array $items, Supplier $supplier): void
    {
        foreach ($items as $item) {
            $medicine = Medicine::query()->findOrFail($item['medicine_id']);
            $unit = $this->unitConversionService->toBase($medicine, $item['quantity'], $item['unit_id'] ?? null, 'purchase');
            $line = $this->calculateLine($item, $supplier, $medicine);

            $purchase->items()->create([
                'medicine_id' => $item['medicine_id'],
                'unit_id' => $unit['unit_id'],
                'batch_number' => $item['batch_number'],
                'expired_at' => $item['expired_at'],
                'quantity' => $item['quantity'],
                'conversion_factor' => $unit['conversion_factor'],
                'base_quantity' => $unit['base_quantity'],
                'base_received_quantity' => 0,
                'unit_price' => $item['unit_price'],
                'discount_percent' => $item['discount_percent'] ?? 0,
                'discount_amount' => $line['discount_amount'],
                'tax_base' => $line['tax_base'],
                'tax_percent' => $line['tax_percent'],
                'tax_mode' => $line['tax_mode'],
                'tax_amount' => $line['tax_amount'],
                'line_total' => $line['line_total'],
                'notes' => $item['notes'] ?? null,
            ]);
        }
    }

    private function receiveItem(
        PurchaseOrder $purchase,
        PurchaseOrderItem $item,
        User $actor,
        float $receivedQuantity,
        string $batchNumber,
        string $expiredAt,
        string $receiptNumber,
        string $receiptDate,
        ?string $notes
    ): MedicineStock {
        $conversionFactor = (float) ($item->conversion_factor ?? 1);
        $baseQuantity = round($receivedQuantity * $conversionFactor, 2);

        return $this->inventoryEngine->increase([
            'branch_id' => $purchase->branch_id,
            'medicine_id' => $item->medicine_id,
            'unit_id' => $item->unit_id,
            'batch_number' => $batchNumber,
            'expired_at' => $expiredAt,
            'received_at' => $receiptDate,
            'quantity' => $baseQuantity,
            'reference_number' => $receiptNumber,
            'unit_quantity' => $receivedQuantity,
            'conversion_factor' => $conversionFactor,
            'notes' => $notes,
        ], StockMovementType::Purchase, $actor);
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $requestedItems
     * @return array<int, array<string, mixed>>
     */
    private function receiptItems(PurchaseOrder $purchase, ?array $requestedItems): array
    {
        $itemsById = $purchase->items->keyBy('id');

        if ($requestedItems === null) {
            return $purchase->items
                ->map(fn (PurchaseOrderItem $item): ?array => $this->receiptItemPayload($item, [
                    'received_quantity' => max(round((float) $item->quantity - (float) $item->received_quantity, 2), 0),
                    'batch_number' => $item->batch_number,
                    'expired_at' => $item->expired_at?->toDateString(),
                    'item_condition' => 'good',
                ]))
                ->filter()
                ->values()
                ->all();
        }

        $seen = [];
        $receiptItems = [];

        foreach ($requestedItems as $index => $row) {
            $itemId = (int) ($row['purchase_order_item_id'] ?? 0);

            if (isset($seen[$itemId])) {
                throw ValidationException::withMessages([
                    "items.{$index}.purchase_order_item_id" => 'Item pembelian tidak boleh diduplikasi dalam satu receive.',
                ]);
            }

            $seen[$itemId] = true;
            $item = $itemsById->get($itemId);

            if (! $item instanceof PurchaseOrderItem) {
                throw ValidationException::withMessages([
                    "items.{$index}.purchase_order_item_id" => 'Item pembelian tidak valid untuk PO ini.',
                ]);
            }

            $payload = $this->receiptItemPayload($item, $row, $index);

            if ($payload !== null) {
                $receiptItems[] = $payload;
            }
        }

        return $receiptItems;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function receiptItemPayload(PurchaseOrderItem $item, array $row, ?int $index = null): ?array
    {
        $receivedQuantity = round((float) ($row['received_quantity'] ?? 0), 2);

        if ($receivedQuantity <= 0) {
            return null;
        }

        $orderedQuantity = round((float) $item->quantity, 2);
        $previousReceived = round((float) $item->received_quantity, 2);
        $remainingBefore = max(round($orderedQuantity - $previousReceived, 2), 0);
        $field = $index === null ? 'items' : "items.{$index}.received_quantity";

        if ($receivedQuantity > $remainingBefore + 0.000001) {
            throw ValidationException::withMessages([
                $field => 'Qty receive tidak boleh lebih besar dari sisa qty pembelian.',
            ]);
        }

        $batchNumber = trim((string) ($row['batch_number'] ?? $item->batch_number));
        $expiredAt = filled($row['expired_at'] ?? null)
            ? Carbon::parse($row['expired_at'])->toDateString()
            : $item->expired_at?->toDateString();

        if ($batchNumber === '') {
            throw ValidationException::withMessages([
                $index === null ? 'items' : "items.{$index}.batch_number" => 'Batch wajib diisi saat receive.',
            ]);
        }

        if ($expiredAt === null) {
            throw ValidationException::withMessages([
                $index === null ? 'items' : "items.{$index}.expired_at" => 'Expired date wajib diisi saat receive.',
            ]);
        }

        $conversionFactor = (float) ($item->conversion_factor ?? 1);

        return [
            'item' => $item,
            'ordered_quantity' => $orderedQuantity,
            'previous_received_quantity' => $previousReceived,
            'received_quantity' => $receivedQuantity,
            'remaining_quantity' => max(round($remainingBefore - $receivedQuantity, 2), 0),
            'base_received_quantity' => round($receivedQuantity * $conversionFactor, 2),
            'conversion_factor' => $conversionFactor,
            'batch_number' => $batchNumber,
            'expired_at' => $expiredAt,
            'item_condition' => (string) ($row['item_condition'] ?? 'good'),
            'notes' => $row['notes'] ?? null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $receiptItems
     */
    private function ensureReceiptHasQuantity(array $receiptItems): void
    {
        if ($receiptItems === []) {
            throw ValidationException::withMessages([
                'items' => 'Minimal satu item harus memiliki qty receive lebih dari 0.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, bool>
     */
    private function verificationChecklist(array $data, bool $legacyCompatibility): array
    {
        return [
            'product_match' => $legacyCompatibility || filter_var($data['check_product_match'] ?? false, FILTER_VALIDATE_BOOL),
            'qty_match' => $legacyCompatibility || filter_var($data['check_qty_match'] ?? false, FILTER_VALIDATE_BOOL),
            'batch_match' => $legacyCompatibility || filter_var($data['check_batch_match'] ?? false, FILTER_VALIDATE_BOOL),
            'expired_match' => $legacyCompatibility || filter_var($data['check_expired_match'] ?? false, FILTER_VALIDATE_BOOL),
            'packaging_good' => $legacyCompatibility || filter_var($data['check_packaging_good'] ?? false, FILTER_VALIDATE_BOOL),
            'not_damaged' => $legacyCompatibility || filter_var($data['check_not_damaged'] ?? false, FILTER_VALIDATE_BOOL),
            'legacy_compatibility' => $legacyCompatibility,
        ];
    }

    /**
     * @param  array<int, mixed>  $attachments
     * @return array<int, array<string, mixed>>
     */
    private function storeReceiptAttachments(array $attachments, string $receiptNumber): array
    {
        $stored = [];

        foreach ($attachments as $attachment) {
            if (! $attachment instanceof UploadedFile) {
                continue;
            }

            $path = $attachment->store('purchase-receipts/'.$receiptNumber, 'public');
            $stored[] = [
                'path' => $path,
                'url' => Storage::disk('public')->url($path),
                'original_name' => $attachment->getClientOriginalName(),
                'mime_type' => $attachment->getClientMimeType(),
                'size' => $attachment->getSize(),
            ];
        }

        return $stored;
    }

    private function recordPurchasePriceOnce(PurchaseOrder $purchase, PurchaseOrderItem $item, User $actor, ?string $notes): void
    {
        $exists = ProductPriceHistory::query()
            ->where('purchase_order_item_id', $item->id)
            ->exists();

        if ($exists) {
            return;
        }

        $this->pricingEngine->recordPurchasePrice(
            $purchase,
            $item,
            $actor,
            $notes ?? 'Harga beli tercatat dari penerimaan pembelian.'
        );
    }

    private function supplierInvoiceAvailable(PurchaseOrder $purchase): bool
    {
        if (filled($purchase->supplier_invoice_number)) {
            return true;
        }

        return $purchase->goodsReceipts->contains(fn (GoodsReceipt $receipt): bool => filled($receipt->supplier_invoice_number));
    }

    /**
     * @return array<string, mixed>
     */
    private function reconciliationDetail(PurchaseOrder $purchase, PurchaseOrderItem $item, bool $invoiceAvailable): array
    {
        $qtyPurchase = round((float) $item->quantity, 2);
        $qtyReceive = $this->reconciliationReceivedQuantity($item);
        $qtyInvoice = $invoiceAvailable ? $qtyPurchase : 0.0;
        $pricePurchase = round((float) $item->unit_price, 2);
        $priceInvoice = $invoiceAvailable ? $pricePurchase : 0.0;
        $discountPurchase = round((float) $item->discount_amount, 2);
        $discountInvoice = $invoiceAvailable ? $discountPurchase : 0.0;
        $taxPurchase = round((float) $item->tax_amount, 2);
        $taxInvoice = $invoiceAvailable ? $taxPurchase : 0.0;
        $totalPurchase = round((float) $item->line_total, 2);
        $totalInvoice = $invoiceAvailable ? $totalPurchase : 0.0;
        $unitTotal = $qtyPurchase > 0 ? round($totalPurchase / $qtyPurchase, 6) : 0.0;
        $totalReceive = round($qtyReceive * $unitTotal, 2);
        $qtyDifference = round($qtyReceive - $qtyInvoice, 2);
        $purchaseReceiveDifference = round($qtyReceive - $qtyPurchase, 2);
        $priceDifference = round($priceInvoice - $pricePurchase, 2);
        $discountDifference = round($discountInvoice - $discountPurchase, 2);
        $taxDifference = round($taxInvoice - $taxPurchase, 2);
        $valueDifference = round($totalReceive - $totalInvoice, 2);
        $warnings = $this->reconciliationWarnings(
            $invoiceAvailable,
            $purchaseReceiveDifference,
            $qtyDifference,
            $priceDifference,
            $discountDifference,
            $taxDifference,
            $valueDifference
        );
        $status = $this->reconciliationLineStatus(
            $invoiceAvailable,
            $warnings,
            $qtyPurchase,
            $qtyDifference,
            $priceDifference,
            $discountDifference,
            $taxDifference,
            $valueDifference,
            $totalInvoice
        );

        return [
            'purchase_order_item_id' => $item->id,
            'medicine_id' => $item->medicine_id,
            'medicine_name' => $item->medicine?->name,
            'unit_symbol' => $item->unit?->symbol ?? $item->medicine?->unit?->symbol,
            'qty_purchase' => $qtyPurchase,
            'qty_purchase_label' => number($qtyPurchase, 2),
            'qty_receive' => $qtyReceive,
            'qty_receive_label' => number($qtyReceive, 2),
            'qty_invoice' => $qtyInvoice,
            'qty_invoice_label' => $invoiceAvailable ? number($qtyInvoice, 2) : '-',
            'price_purchase' => $pricePurchase,
            'price_purchase_label' => currency($pricePurchase),
            'price_invoice' => $priceInvoice,
            'price_invoice_label' => $invoiceAvailable ? currency($priceInvoice) : '-',
            'discount_purchase' => $discountPurchase,
            'discount_purchase_label' => currency($discountPurchase),
            'discount_invoice' => $discountInvoice,
            'discount_invoice_label' => $invoiceAvailable ? currency($discountInvoice) : '-',
            'tax_purchase' => $taxPurchase,
            'tax_purchase_label' => currency($taxPurchase),
            'tax_invoice' => $taxInvoice,
            'tax_invoice_label' => $invoiceAvailable ? currency($taxInvoice) : '-',
            'total_purchase' => $totalPurchase,
            'total_purchase_label' => currency($totalPurchase),
            'total_receive' => $totalReceive,
            'total_receive_label' => currency($totalReceive),
            'total_invoice' => $totalInvoice,
            'total_invoice_label' => $invoiceAvailable ? currency($totalInvoice) : '-',
            'qty_difference' => $qtyDifference,
            'qty_difference_label' => $invoiceAvailable ? number($qtyDifference, 2) : '-',
            'purchase_receive_qty_difference' => $purchaseReceiveDifference,
            'price_difference' => $priceDifference,
            'price_difference_label' => $invoiceAvailable ? currency($priceDifference) : '-',
            'discount_difference' => $discountDifference,
            'tax_difference' => $taxDifference,
            'value_difference' => $valueDifference,
            'value_difference_label' => $invoiceAvailable ? currency($valueDifference) : '-',
            'status' => $status,
            'status_label' => $this->reconciliationStatusLabel($status),
            'warnings' => $warnings,
            'notes' => $this->reconciliationNotes($invoiceAvailable, $warnings),
        ];
    }

    private function reconciliationReceivedQuantity(PurchaseOrderItem $item): float
    {
        $receiptQuantity = $item->relationLoaded('goodsReceiptItems')
            ? (float) $item->goodsReceiptItems->sum(fn ($receiptItem): float => (float) $receiptItem->received_quantity)
            : (float) $item->goodsReceiptItems()->sum('received_quantity');

        if ($receiptQuantity > 0) {
            return round($receiptQuantity, 2);
        }

        return round((float) $item->received_quantity, 2);
    }

    /**
     * @return array<int, string>
     */
    private function reconciliationWarnings(
        bool $invoiceAvailable,
        float $purchaseReceiveDifference,
        float $qtyDifference,
        float $priceDifference,
        float $discountDifference,
        float $taxDifference,
        float $valueDifference
    ): array {
        if (! $invoiceAvailable) {
            return ['Invoice supplier belum tersedia.'];
        }

        $warnings = [];

        if (abs($purchaseReceiveDifference) > 0.000001 || abs($qtyDifference) > 0.000001) {
            $warnings[] = 'Qty berbeda.';
        }

        if (abs($priceDifference) > 0.01) {
            $warnings[] = 'Harga berbeda.';
        }

        if (abs($discountDifference) > 0.01) {
            $warnings[] = 'Diskon berbeda.';
        }

        if (abs($taxDifference) > 0.01) {
            $warnings[] = 'Pajak berbeda.';
        }

        if (abs($valueDifference) > 0.01) {
            $warnings[] = 'Total berbeda.';
        }

        return $warnings;
    }

    /**
     * @param  array<int, string>  $warnings
     */
    private function reconciliationLineStatus(
        bool $invoiceAvailable,
        array $warnings,
        float $qtyPurchase,
        float $qtyDifference,
        float $priceDifference,
        float $discountDifference,
        float $taxDifference,
        float $valueDifference,
        float $totalInvoice
    ): string {
        if (! $invoiceAvailable) {
            return 'pending';
        }

        if ($warnings === []) {
            return 'matched';
        }

        $qtyTolerance = max(1.0, $qtyPurchase * 0.05);
        $valueTolerance = max(1000.0, $totalInvoice * 0.01);
        $hasCommercialMismatch = abs($priceDifference) > 0.01
            || abs($discountDifference) > 0.01
            || abs($taxDifference) > 0.01;
        $hasMajorQtyMismatch = abs($qtyDifference) > $qtyTolerance;
        $hasMajorValueMismatch = abs($valueDifference) > $valueTolerance;

        return ($hasCommercialMismatch || $hasMajorQtyMismatch || $hasMajorValueMismatch)
            ? 'mismatch'
            : 'partial_match';
    }

    /**
     * @param  array<int, array<string, mixed>>  $details
     * @return array<string, mixed>
     */
    private function reconciliationSummary(PurchaseOrder $purchase, array $details, bool $invoiceAvailable): array
    {
        $totalQtyPurchase = round(collect($details)->sum('qty_purchase'), 2);
        $totalQtyReceive = round(collect($details)->sum('qty_receive'), 2);
        $totalQtyInvoice = $invoiceAvailable ? round(collect($details)->sum('qty_invoice'), 2) : 0.0;
        $totalQtyDifference = $invoiceAvailable
            ? round(collect($details)->sum(fn (array $detail): float => abs((float) $detail['qty_difference'])), 2)
            : 0.0;
        $totalValueDifference = $invoiceAvailable
            ? round(collect($details)->sum(fn (array $detail): float => abs((float) $detail['value_difference'])), 2)
            : 0.0;
        $status = $this->reconciliationOverallStatus($invoiceAvailable, $details);
        $warnings = collect($details)
            ->flatMap(fn (array $detail): array => $detail['warnings'])
            ->unique()
            ->values()
            ->all();

        return [
            'purchase_number' => $purchase->purchase_number,
            'supplier_invoice_number' => $this->supplierInvoiceNumber($purchase),
            'invoice_available' => $invoiceAvailable,
            'total_item' => count($details),
            'total_qty_purchase' => $totalQtyPurchase,
            'total_qty_purchase_label' => number($totalQtyPurchase, 2),
            'total_qty_receive' => $totalQtyReceive,
            'total_qty_receive_label' => number($totalQtyReceive, 2),
            'total_qty_invoice' => $totalQtyInvoice,
            'total_qty_invoice_label' => $invoiceAvailable ? number($totalQtyInvoice, 2) : '-',
            'total_qty_difference' => $totalQtyDifference,
            'total_qty_difference_label' => $invoiceAvailable ? number($totalQtyDifference, 2) : '-',
            'total_value_difference' => $totalValueDifference,
            'total_value_difference_label' => $invoiceAvailable ? currency($totalValueDifference) : '-',
            'status' => $status,
            'status_label' => $this->reconciliationStatusLabel($status),
            'warning_count' => collect($details)->sum(fn (array $detail): int => count($detail['warnings'])),
            'warnings' => $warnings,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $details
     */
    private function reconciliationOverallStatus(bool $invoiceAvailable, array $details): string
    {
        if (! $invoiceAvailable) {
            return 'pending';
        }

        $statuses = collect($details)->pluck('status');

        if ($statuses->contains('mismatch')) {
            return 'mismatch';
        }

        if ($statuses->contains('partial_match')) {
            return 'partial_match';
        }

        return 'matched';
    }

    private function reconciliationStatusLabel(string $status): string
    {
        return match ($status) {
            'matched' => 'Matched',
            'partial_match' => 'Partial Match',
            'mismatch' => 'Mismatch',
            default => 'Pending',
        };
    }

    /**
     * @param  array<int, string>  $warnings
     */
    private function reconciliationNotes(bool $invoiceAvailable, array $warnings): string
    {
        if (! $invoiceAvailable) {
            return 'Menunggu faktur supplier.';
        }

        return $warnings === []
            ? 'Data purchase, receive, dan invoice sesuai.'
            : implode(' ', $warnings);
    }

    private function supplierInvoiceNumber(PurchaseOrder $purchase): ?string
    {
        if (filled($purchase->supplier_invoice_number)) {
            return $purchase->supplier_invoice_number;
        }

        return $purchase->goodsReceipts
            ->pluck('supplier_invoice_number')
            ->filter()
            ->first();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function reconciliationAuditHistory(PurchaseOrder $purchase): array
    {
        return AuditLog::query()
            ->with('user:id,name,email')
            ->where('event', 'purchase.reconciliation_verified')
            ->where('auditable_type', PurchaseOrder::class)
            ->where('auditable_id', $purchase->id)
            ->latest('created_at')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'created_at' => $log->created_at?->toDateTimeString(),
                'created_at_label' => $log->created_at ? datetime_id($log->created_at) : '-',
                'user_name' => $log->user?->name,
                'status' => $log->after['status'] ?? null,
                'status_label' => $log->after['status_label'] ?? '-',
                'notes' => $log->after['notes'] ?? null,
                'description' => $log->description,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, float>
     */
    private function totals(array $items, Supplier $supplier): array
    {
        return collect($items)->reduce(function (array $carry, array $item) use ($supplier): array {
            $medicine = Medicine::query()->findOrFail($item['medicine_id']);
            $line = $this->calculateLine($item, $supplier, $medicine);

            $carry['subtotal'] += $line['subtotal'];
            $carry['discount_total'] += $line['discount_amount'];
            $carry['tax_total'] += $line['tax_amount'];
            $carry['grand_total'] += $line['line_total'];

            return $carry;
        }, [
            'subtotal' => 0.0,
            'discount_total' => 0.0,
            'tax_total' => 0.0,
            'grand_total' => 0.0,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{admin_fee: float, shipping_cost: float}
     */
    private function charges(array $data): array
    {
        return [
            'admin_fee' => round((float) ($data['admin_fee'] ?? 0), 2),
            'shipping_cost' => round((float) ($data['shipping_cost'] ?? 0), 2),
        ];
    }

    /**
     * @param  array<string, float>  $itemTotals
     * @param  array{admin_fee: float, shipping_cost: float}  $charges
     * @return array{subtotal: float, discount_total: float, tax_total: float, grand_total: float}
     */
    private function purchaseTotals(array $itemTotals, array $charges): array
    {
        return [
            'subtotal' => round($itemTotals['subtotal'], 2),
            'discount_total' => round($itemTotals['discount_total'], 2),
            'tax_total' => round($itemTotals['tax_total'], 2),
            'grand_total' => round($itemTotals['grand_total'] + $charges['admin_fee'] + $charges['shipping_cost'], 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, float>
     */
    private function calculateLine(array $item, Supplier $supplier, Medicine $medicine): array
    {
        $quantity = (float) $item['quantity'];
        $unitPrice = (float) $item['unit_price'];
        $discountPercent = (float) ($item['discount_percent'] ?? 0);
        $subtotal = $quantity * $unitPrice;
        $discountAmount = $subtotal * ($discountPercent / 100);
        $tax = $this->taxEngine->purchaseLine($medicine, $supplier, $subtotal - $discountAmount);

        return [
            'subtotal' => round($subtotal, 2),
            'discount_amount' => round($discountAmount, 2),
            'tax_base' => $tax['tax_base'],
            'tax_percent' => $tax['tax_percent'],
            'tax_mode' => $tax['tax_mode'],
            'tax_amount' => $tax['tax_amount'],
            'line_total' => $tax['line_total'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    /**
     * @param  array<string, mixed>  $data
     * @return array{paid_amount: float, cash_amount: float, bank_amount: float}
     */
    private function paymentAllocation(array $data, float $grandTotal): array
    {
        $method = (string) ($data['payment_method'] ?? 'credit');
        $paidAmount = round((float) ($data['paid_amount'] ?? 0), 2);
        $cashAmount = round((float) ($data['cash_amount'] ?? 0), 2);
        $bankAmount = round((float) ($data['bank_amount'] ?? 0), 2);

        if ($cashAmount + $bankAmount > 0) {
            $paidAmount = round($cashAmount + $bankAmount, 2);
        } elseif ($paidAmount > 0) {
            if ($this->isCashMethod($method)) {
                $cashAmount = $paidAmount;
            } elseif ($this->isBankMethod($method)) {
                $bankAmount = $paidAmount;
            }
        }

        if ($paidAmount > $grandTotal) {
            throw ValidationException::withMessages([
                'paid_amount' => 'Nominal dibayar tidak boleh lebih besar dari grand total pembelian.',
            ]);
        }

        return [
            'paid_amount' => $paidAmount,
            'cash_amount' => $cashAmount,
            'bank_amount' => $bankAmount,
        ];
    }

    private function paymentStatus(float $paidAmount, float $grandTotal): string
    {
        if ($paidAmount <= 0) {
            return 'unpaid';
        }

        if ($paidAmount + 0.000001 >= $grandTotal) {
            return 'paid';
        }

        return 'partial';
    }

    /**
     * Keep the last stored payment when an edit payload comes back blank.
     *
     * This prevents the edit form from turning a partially paid or paid draft
     * purchase into unpaid just because the browser submitted empty/zero payment
     * fields during a non-payment edit.
     *
     * @param  array{paid_amount: float, cash_amount: float, bank_amount: float}  $payment
     */
    private function shouldPreserveExistingPayment(PurchaseOrder $purchase, array $payment): bool
    {
        $hasExistingPayment = round((float) $purchase->paid_amount, 2) > 0;
        $submittedBlankPayment = round($payment['paid_amount'] + $payment['cash_amount'] + $payment['bank_amount'], 2) <= 0;

        return $hasExistingPayment && $submittedBlankPayment && in_array($purchase->payment_status, ['partial', 'paid'], true);
    }

    /**
     * @return array{paid_amount: float, cash_amount: float, bank_amount: float}
     */
    private function existingPaymentAllocation(PurchaseOrder $purchase): array
    {
        return [
            'paid_amount' => round((float) $purchase->paid_amount, 2),
            'cash_amount' => round((float) $purchase->cash_amount, 2),
            'bank_amount' => round((float) $purchase->bank_amount, 2),
        ];
    }

    private function stockReceivedDate(PurchaseOrder $purchase): string
    {
        return $purchase->received_date?->toDateString()
            ?? $purchase->received_at?->toDateString()
            ?? now()->toDateString();
    }

    private function isCashMethod(?string $method): bool
    {
        return $method === 'cash';
    }

    private function isBankMethod(?string $method): bool
    {
        return in_array($method, ['transfer', 'qris', 'debit_card', 'credit_card', 'e_wallet'], true);
    }
}
