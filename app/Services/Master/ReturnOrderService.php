<?php

namespace App\Services\Master;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\MedicineStock;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\ReturnReason;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Foundation\ApprovalEngine;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\FinancialRecordingService;
use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\PolicyEngine;
use App\Services\Foundation\TaxEngine;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ReturnOrderService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly FinancialRecordingService $financialRecordingService,
        private readonly InventoryEngine $inventoryEngine,
        private readonly TaxEngine $taxEngine,
        private readonly AuditTrailService $auditTrailService,
        private readonly ApprovalEngine $approvalEngine,
        private readonly PolicyEngine $policyEngine,
        private readonly CreditNoteService $creditNoteService
    ) {}

    public function query(?string $type = null, ?string $status = null, ?string $branchId = null): Builder
    {
        return ReturnOrder::query()
            ->with(['branch:id,code,name', 'sale:id,sale_number', 'exchangeSale:id,sale_number', 'purchaseOrder:id,purchase_number', 'goodsReceipt:id,receipt_number,supplier_invoice_number,receipt_date', 'patient:id,patient_number,name', 'supplier:id,code,name,supports_expired_return,return_expired_allowed,minimal_remaining_ed_days,return_window_days,maximum_return_days,required_return_documents,special_return_note', 'creator:id,name', 'approver:id,name', 'submitter:id,name', 'sender:id,name', 'completer:id,name', 'picker:id,name', 'supplierReceiver:id,name', 'creditNoteCreator:id,name'])
            ->withCount('items')
            ->when($type !== null && $type !== '', fn (Builder $query) => $query->where('type', $type))
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->latest('id');
    }

    public function create(array $data, User $actor): ReturnOrder
    {
        return DB::transaction(function () use ($data, $actor): ReturnOrder {
            $type = ReturnOrderType::from($data['type']);
            $reference = $type === ReturnOrderType::Sale
                ? Sale::query()->with('patient')->findOrFail($data['sale_id'])
                : PurchaseOrder::query()->with('supplier')->findOrFail($data['purchase_order_id']);
            $goodsReceipt = $type === ReturnOrderType::Purchase
                ? $this->goodsReceiptForPurchase($reference, $data['goods_receipt_id'] ?? null)
                : null;
            if ($type === ReturnOrderType::Purchase && $goodsReceipt === null) {
                throw ValidationException::withMessages([
                    'goods_receipt_id' => 'Supplier return wajib memilih goods receipt sumber.',
                ]);
            }
            $exchangeSale = $type === ReturnOrderType::Sale
                ? $this->exchangeSale($reference, $data['exchange_sale_id'] ?? null)
                : null;
            $returnNumber = $this->documentNumberService->resolve(
                $type === ReturnOrderType::Sale ? 'sale-return' : 'purchase-return',
                $data['return_number'] ?? null,
                'return_orders',
                'return_number',
                null,
                Carbon::parse($data['return_date'])
            );
            $storedAttachments = $this->storeAttachments($data['attachments'] ?? [], $returnNumber);

            $returnOrder = ReturnOrder::query()->create([
                'branch_id' => $reference->branch_id,
                'sale_id' => $type === ReturnOrderType::Sale ? $reference->id : null,
                'exchange_sale_id' => $exchangeSale?->id,
                'purchase_order_id' => $type === ReturnOrderType::Purchase ? $reference->id : null,
                'goods_receipt_id' => $goodsReceipt?->id,
                'patient_id' => $type === ReturnOrderType::Sale ? $reference->patient_id : null,
                'supplier_id' => $type === ReturnOrderType::Purchase ? $reference->supplier_id : null,
                'created_by' => $actor->id,
                'return_number' => $returnNumber,
                'supplier_invoice_number' => $type === ReturnOrderType::Purchase ? $goodsReceipt?->supplier_invoice_number : null,
                'return_note_number' => $data['return_note_number'] ?? $returnNumber,
                'type' => $type,
                'return_date' => $data['return_date'],
                'status' => $type === ReturnOrderType::Purchase ? ReturnOrderStatus::Draft : ReturnOrderStatus::Pending,
                'notes' => $data['notes'] ?? null,
                'attachments' => $storedAttachments,
                'supporting_documents' => $storedAttachments,
                'document_notes' => $data['document_notes'] ?? null,
            ]);

            $subtotal = 0.0;
            $requestedBySource = [];
            $policyItems = [];
            foreach ($data['items'] as $item) {
                $source = $type === ReturnOrderType::Sale
                    ? $this->saleReturnSource($reference, $item)
                    : $this->purchaseReturnSource($reference, $goodsReceipt, $item);

                $quantity = round((float) $item['quantity'], 2);
                $sourceKey = $type->value.':'.$source['source_column'].':'.$source['source_id'];
                $sourceQuantity = (float) $source['source_quantity'];
                $alreadyReturned = $this->returnedQuantityForSource($source['source_column'], (int) $source['source_id'])
                    + (float) ($requestedBySource[$sourceKey] ?? 0);
                $maxQuantity = max(round($sourceQuantity - $alreadyReturned, 2), 0);

                if ($quantity > $maxQuantity) {
                    throw ValidationException::withMessages([
                        'items' => 'Qty retur tidak boleh melebihi sisa qty yang dapat diretur. Maksimum saat ini '.$maxQuantity.'.',
                    ]);
                }

                $requestedBySource[$sourceKey] = round((float) ($requestedBySource[$sourceKey] ?? 0) + $quantity, 2);
                $policyItems[] = [
                    'reason_code' => $this->normalizeReasonCode($item['reason_code'] ?? null),
                    'expired_at' => $source['expired_at'] ?? null,
                    'receipt_date' => $source['receipt_date'] ?? null,
                    'goods_receipt_number' => $source['goods_receipt_number'] ?? null,
                    'medicine_name' => $source['medicine_name'] ?? null,
                ];

                $unitPrice = (float) $source['unit_price'];
                $conversionFactor = (float) ($source['conversion_factor'] ?? 1);
                $baseQuantity = round($quantity * $conversionFactor, 2);
                $taxSnapshot = $this->taxEngine->prorateSnapshot(
                    $quantity,
                    $sourceQuantity,
                    (float) ($source['discount_amount'] ?? 0),
                    (float) ($source['tax_base'] ?? max(((float) $source['line_total']) - ((float) ($source['tax_amount'] ?? 0)), 0)),
                    (float) ($source['tax_percent'] ?? 0),
                    (string) ($source['tax_mode'] ?? 'none'),
                    (float) ($source['tax_amount'] ?? 0),
                    (float) $source['line_total']
                );
                $subtotal += $taxSnapshot['line_total'];

                $returnOrder->items()->create([
                    'sale_item_id' => $source['sale_item_id'],
                    'purchase_order_item_id' => $source['purchase_order_item_id'],
                    'goods_receipt_item_id' => $source['goods_receipt_item_id'],
                    'medicine_id' => $source['medicine_id'],
                    'unit_id' => $source['unit_id'],
                    'medicine_stock_id' => $source['medicine_stock_id'],
                    'quantity' => $quantity,
                    'conversion_factor' => $conversionFactor,
                    'base_quantity' => $baseQuantity,
                    'unit_price' => $unitPrice,
                    'discount_amount' => $taxSnapshot['discount_amount'],
                    'tax_base' => $taxSnapshot['tax_base'],
                    'tax_percent' => $taxSnapshot['tax_percent'],
                    'tax_mode' => $taxSnapshot['tax_mode'],
                    'tax_amount' => $taxSnapshot['tax_amount'],
                    'line_total' => $taxSnapshot['line_total'],
                    'reason_code' => $this->normalizeReasonCode($item['reason_code'] ?? null),
                    'reason' => $item['reason'] ?? null,
                    'notes' => $item['notes'] ?? null,
                ]);
            }

            $policyWarnings = $type === ReturnOrderType::Purchase
                ? $this->supplierReturnPolicyWarnings($returnOrder, Carbon::parse($data['return_date']), $policyItems, count($storedAttachments))
                : [];

            $returnOrder->fill([
                'subtotal' => round($subtotal, 2),
                'policy_warnings' => $policyWarnings,
            ])->save();
            $this->audit($returnOrder, 'return.created', 'created', $actor, null, [
                'status' => $returnOrder->status->value,
                'type' => $returnOrder->type->value,
                'goods_receipt_id' => $returnOrder->goods_receipt_id,
                'policy_warning_count' => count($policyWarnings),
            ], 'Dokumen retur dibuat.');

            return $this->loadReturn($returnOrder);
        });
    }

    public function approve(ReturnOrder $returnOrder, User $actor, ?string $notes = null): ReturnOrder
    {
        if (! $returnOrder->canBeApproved()) {
            throw ValidationException::withMessages(['status' => 'Retur tidak berada pada status yang bisa diapprove.']);
        }

        return DB::transaction(function () use ($returnOrder, $actor, $notes): ReturnOrder {
            $returnOrder = ReturnOrder::query()->with('items')->lockForUpdate()->findOrFail($returnOrder->id);

            if ($returnOrder->type === ReturnOrderType::Sale) {
                $this->applyInventory($returnOrder, $actor);
            }

            $before = ['status' => $returnOrder->status->value];
            $nextStatus = $returnOrder->type === ReturnOrderType::Purchase
                ? ReturnOrderStatus::WaitingPickup
                : ReturnOrderStatus::Approved;

            $returnOrder->fill([
                'status' => $nextStatus,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_notes' => $notes,
            ])->save();

            if ($returnOrder->type === ReturnOrderType::Sale) {
                $this->financialRecordingService->recordReturnApproved($returnOrder->refresh(), $actor);
            }

            $this->audit($returnOrder, 'return.approved', 'approved', $actor, $before, [
                'status' => $nextStatus->value,
                'approval_notes' => $notes,
            ], 'Dokumen retur diapprove.');

            return $this->loadReturn($returnOrder);
        });
    }

    public function submit(ReturnOrder $returnOrder, User $actor): ReturnOrder
    {
        if (! $returnOrder->canBeSubmitted()) {
            throw ValidationException::withMessages(['status' => 'Hanya retur draft yang bisa disubmit.']);
        }

        $before = ['status' => $returnOrder->status->value];
        $returnOrder->fill([
            'status' => ReturnOrderStatus::WaitingApproval,
            'submitted_by' => $actor->id,
            'submitted_at' => now(),
        ])->save();

        $this->approvalEngine->request(
            'supplier-return',
            'approve',
            $actor,
            $returnOrder,
            [
                'return_number' => $returnOrder->return_number,
                'subtotal' => $returnOrder->subtotal,
                'supplier_id' => $returnOrder->supplier_id,
            ],
            'Supplier return menunggu approval.'
        );

        $this->audit($returnOrder, 'return.submitted', 'submitted', $actor, $before, [
            'status' => ReturnOrderStatus::WaitingApproval->value,
        ], 'Dokumen retur disubmit.');

        return $this->loadReturn($returnOrder);
    }

    /**
     * @param  array<string, mixed>  $shipment
     */
    public function sendToSupplier(ReturnOrder $returnOrder, User $actor, array $shipment = []): ReturnOrder
    {
        if (! $returnOrder->canBeSentToSupplier()) {
            throw ValidationException::withMessages(['status' => 'Hanya retur approved yang bisa dikirim ke supplier.']);
        }

        return DB::transaction(function () use ($returnOrder, $actor, $shipment): ReturnOrder {
            $returnOrder = ReturnOrder::query()->with('items')->lockForUpdate()->findOrFail($returnOrder->id);
            $before = ['status' => $returnOrder->status->value];

            foreach ($returnOrder->items as $item) {
                $item->fill(['sent_quantity' => $item->quantity])->save();
            }

            $returnOrder->fill([
                'status' => ReturnOrderStatus::Shipping,
                'sent_by' => $actor->id,
                'sent_at' => now(),
                'pickup_by' => $actor->id,
                'pickup_method' => $shipment['pickup_method'] ?? $returnOrder->pickup_method ?? 'self_delivery',
                'courier_name' => $shipment['courier_name'] ?? $returnOrder->courier_name,
                'tracking_number' => $shipment['tracking_number'] ?? $returnOrder->tracking_number,
                'pickup_date' => $shipment['pickup_date'] ?? $returnOrder->pickup_date ?? now()->toDateString(),
                'shipping_date' => $shipment['shipping_date'] ?? $returnOrder->shipping_date ?? now()->toDateString(),
                'shipping_history' => $this->appendHistory($returnOrder->shipping_history ?? [], 'shipping', $actor, [
                    'pickup_method' => $shipment['pickup_method'] ?? $returnOrder->pickup_method ?? 'self_delivery',
                    'courier_name' => $shipment['courier_name'] ?? $returnOrder->courier_name,
                    'tracking_number' => $shipment['tracking_number'] ?? $returnOrder->tracking_number,
                ]),
            ])->save();

            $this->audit($returnOrder, 'return.sent_to_supplier', 'sent', $actor, $before, [
                'status' => ReturnOrderStatus::Shipping->value,
                'shipment' => $shipment,
            ], 'Dokumen retur dikirim ke supplier.');

            return $this->loadReturn($returnOrder);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function receiveBySupplier(ReturnOrder $returnOrder, User $actor, array $data = []): ReturnOrder
    {
        if (! $returnOrder->canBeReceivedBySupplier()) {
            throw ValidationException::withMessages(['status' => 'Hanya retur yang sedang dikirim yang bisa ditandai diterima supplier.']);
        }

        $before = ['status' => $returnOrder->status->value];
        $receivedAt = now();
        $returnOrder->fill([
            'status' => ReturnOrderStatus::WaitingCreditNote,
            'supplier_received_by' => $actor->id,
            'supplier_received_at' => $receivedAt,
            'waiting_credit_note_at' => $receivedAt,
            'delivered_date' => $data['delivered_date'] ?? $returnOrder->delivered_date ?? $receivedAt->toDateString(),
            'shipping_history' => $this->appendHistory(
                $this->appendHistory($returnOrder->shipping_history ?? [], 'received_by_supplier', $actor, [
                    'delivered_date' => $data['delivered_date'] ?? $receivedAt->toDateString(),
                ]),
                'waiting_credit_note',
                $actor,
                ['credit_note_module' => 'hook_pending']
            ),
        ])->save();

        $this->audit($returnOrder, 'return.received_by_supplier', 'received_by_supplier', $actor, $before, [
            'status' => ReturnOrderStatus::WaitingCreditNote->value,
            'delivered_date' => $returnOrder->delivered_date?->toDateString(),
        ], 'Retur diterima supplier dan menunggu credit note.');

        return $this->loadReturn($returnOrder);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordCreditNoteReference(ReturnOrder $returnOrder, User $actor, array $data): ReturnOrder
    {
        if (! in_array($returnOrder->status, [
            ReturnOrderStatus::WaitingCreditNote,
            ReturnOrderStatus::ReceivedBySupplier,
        ], true)) {
            throw ValidationException::withMessages(['status' => 'Credit note hanya dapat dicatat setelah supplier menerima retur.']);
        }

        $amount = round((float) ($data['credit_note_amount'] ?? $returnOrder->subtotal), 2);
        $before = [
            'status' => $returnOrder->status->value,
            'credit_note_number' => $returnOrder->credit_note_number,
        ];

        $returnOrder->fill([
            'status' => ReturnOrderStatus::WaitingCreditNote,
            'credit_note_created_by' => $actor->id,
            'credit_note_created_at' => now(),
            'credit_note_number' => $data['credit_note_number'] ?? $returnOrder->credit_note_number,
            'credit_note_date' => $data['credit_note_date'] ?? now()->toDateString(),
            'credit_note_reference' => $data['credit_note_reference'] ?? $returnOrder->credit_note_reference,
            'credit_note_amount' => $amount,
            'outstanding_credit_amount' => $amount,
            'credit_balance_amount' => $amount,
            'credit_settlement_status' => 'credit_note_created',
            'shipping_history' => $this->appendHistory($returnOrder->shipping_history ?? [], 'credit_note_created', $actor, [
                'credit_note_number' => $data['credit_note_number'] ?? null,
                'credit_note_amount' => $amount,
            ]),
        ])->save();

        $creditNote = $this->creditNoteService->registerFromReturn($returnOrder->refresh(), $actor, [
            'credit_note_number' => $returnOrder->credit_note_number,
            'credit_note_date' => $returnOrder->credit_note_date?->toDateString(),
            'credit_note_reference' => $returnOrder->credit_note_reference,
            'credit_note_amount' => $amount,
        ]);

        $returnOrder->forceFill([
            'credit_balance_amount' => $this->creditNoteService->balance($creditNote),
            'outstanding_credit_amount' => $this->creditNoteService->balance($creditNote),
        ])->save();

        $this->audit($returnOrder, 'return.credit_note_created', 'credit_note_created', $actor, $before, [
            'status' => ReturnOrderStatus::WaitingCreditNote->value,
            'credit_note_number' => $returnOrder->credit_note_number,
            'credit_note_amount' => $amount,
            'credit_note_id' => $creditNote->id,
        ], 'Reference credit note supplier return dicatat.');

        return $this->loadReturn($returnOrder);
    }

    public function complete(ReturnOrder $returnOrder, User $actor, ?string $notes = null): ReturnOrder
    {
        if (! $returnOrder->canBeCompleted()) {
            throw ValidationException::withMessages(['status' => 'Hanya retur yang sudah dikirim ke supplier yang bisa diselesaikan.']);
        }

        return DB::transaction(function () use ($returnOrder, $actor, $notes): ReturnOrder {
            $returnOrder = ReturnOrder::query()->with('items')->lockForUpdate()->findOrFail($returnOrder->id);
            $before = ['status' => $returnOrder->status->value];

            if ($returnOrder->type === ReturnOrderType::Purchase) {
                $this->applyInventory($returnOrder, $actor);
            }

            foreach ($returnOrder->items as $item) {
                $item->fill(['completed_quantity' => $item->quantity])->save();
            }

            $returnOrder->fill([
                'status' => ReturnOrderStatus::Completed,
                'completed_by' => $actor->id,
                'completed_at' => now(),
                'credit_settlement_status' => 'settled',
                'outstanding_credit_amount' => 0,
                'credit_balance_amount' => 0,
                'shipping_history' => $this->appendHistory($returnOrder->shipping_history ?? [], 'completed', $actor, [
                    'settlement_status' => 'settled',
                ]),
                'approval_notes' => $notes ?? $returnOrder->approval_notes,
            ])->save();

            if ($returnOrder->type === ReturnOrderType::Purchase) {
                $this->financialRecordingService->recordReturnApproved($returnOrder->refresh(), $actor);
            }

            $this->audit($returnOrder, 'return.completed', 'completed', $actor, $before, [
                'status' => ReturnOrderStatus::Completed->value,
                'notes' => $notes,
            ], 'Dokumen retur selesai dan stok diperbarui.');

            return $this->loadReturn($returnOrder);
        });
    }

    public function reject(ReturnOrder $returnOrder, User $actor, ?string $notes = null): ReturnOrder
    {
        if (! $returnOrder->canBeRejected()) {
            throw ValidationException::withMessages(['status' => 'Retur tidak berada pada status yang bisa ditolak.']);
        }

        $before = ['status' => $returnOrder->status->value];
        $returnOrder->fill([
            'status' => ReturnOrderStatus::Rejected,
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'approval_notes' => $notes,
        ])->save();

        $this->audit($returnOrder, 'return.rejected', 'rejected', $actor, $before, [
            'status' => ReturnOrderStatus::Rejected->value,
            'approval_notes' => $notes,
        ], 'Dokumen retur ditolak.');

        return $this->loadReturn($returnOrder);
    }

    public function cancel(ReturnOrder $returnOrder): void
    {
        if (! $returnOrder->canBeCancelled()) {
            throw ValidationException::withMessages(['status' => 'Hanya retur draft/submitted/pending yang bisa dibatalkan.']);
        }

        $before = ['status' => $returnOrder->status->value];
        $returnOrder->fill(['status' => ReturnOrderStatus::Cancelled])->save();
        $this->audit($returnOrder, 'return.cancelled', 'cancelled', auth()->user(), $before, [
            'status' => ReturnOrderStatus::Cancelled->value,
        ], 'Dokumen retur dibatalkan.');
        $returnOrder->delete();
    }

    private function exchangeSale(Sale $sourceSale, mixed $exchangeSaleId): Sale
    {
        if ($exchangeSaleId === null || $exchangeSaleId === '') {
            throw ValidationException::withMessages([
                'exchange_sale_id' => 'Retur penjualan wajib memilih transaksi exchange pengganti.',
            ]);
        }

        $exchangeSale = Sale::query()->findOrFail($exchangeSaleId);

        if ($exchangeSale->status !== SaleStatus::Paid) {
            throw ValidationException::withMessages([
                'exchange_sale_id' => 'Transaksi exchange harus berstatus lunas.',
            ]);
        }

        if ((int) $exchangeSale->branch_id !== (int) $sourceSale->branch_id) {
            throw ValidationException::withMessages([
                'exchange_sale_id' => 'Transaksi exchange harus berada di cabang yang sama.',
            ]);
        }

        if ($sourceSale->patient_id !== null && (int) $exchangeSale->patient_id !== (int) $sourceSale->patient_id) {
            throw ValidationException::withMessages([
                'exchange_sale_id' => 'Transaksi exchange harus untuk pasien yang sama.',
            ]);
        }

        return $exchangeSale;
    }

    private function goodsReceiptForPurchase(PurchaseOrder $purchase, mixed $goodsReceiptId): ?GoodsReceipt
    {
        if ($goodsReceiptId === null || $goodsReceiptId === '') {
            return null;
        }

        $goodsReceipt = GoodsReceipt::query()->findOrFail($goodsReceiptId);

        if ((int) $goodsReceipt->purchase_order_id !== (int) $purchase->id) {
            throw ValidationException::withMessages([
                'goods_receipt_id' => 'Goods receipt tidak sesuai dengan purchase yang dipilih.',
            ]);
        }

        if ((int) $goodsReceipt->supplier_id !== (int) $purchase->supplier_id) {
            throw ValidationException::withMessages([
                'goods_receipt_id' => 'Supplier goods receipt tidak sesuai dengan purchase.',
            ]);
        }

        return $goodsReceipt;
    }

    /**
     * @return array<string, mixed>
     */
    private function saleReturnSource(Sale $sale, array $item): array
    {
        $source = SaleItem::query()
            ->with(['medicine:id,name', 'stock:id,expired_at'])
            ->findOrFail($item['sale_item_id']);

        if ((int) $source->sale_id !== (int) $sale->id) {
            throw ValidationException::withMessages(['items' => 'Item retur penjualan tidak sesuai dengan nomor penjualan.']);
        }

        return [
            'source_column' => 'sale_item_id',
            'source_id' => $source->id,
            'sale_item_id' => $source->id,
            'purchase_order_item_id' => null,
            'goods_receipt_item_id' => null,
            'medicine_id' => $source->medicine_id,
            'unit_id' => $source->unit_id,
            'medicine_stock_id' => $source->medicine_stock_id,
            'source_quantity' => (float) $source->quantity,
            'unit_price' => (float) $source->unit_price,
            'conversion_factor' => (float) ($source->conversion_factor ?? 1),
            'discount_amount' => (float) ($source->discount_amount ?? 0),
            'tax_base' => (float) ($source->tax_base ?? max(((float) $source->line_total) - ((float) ($source->tax_amount ?? 0)), 0)),
            'tax_percent' => (float) ($source->tax_percent ?? 0),
            'tax_mode' => (string) ($source->tax_mode ?? 'none'),
            'tax_amount' => (float) ($source->tax_amount ?? 0),
            'line_total' => (float) $source->line_total,
            'expired_at' => $source->expired_at ?? $source->stock?->expired_at,
            'receipt_date' => null,
            'goods_receipt_number' => null,
            'medicine_name' => $source->medicine?->name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function purchaseReturnSource(PurchaseOrder $purchase, ?GoodsReceipt $goodsReceipt, array $item): array
    {
        if (empty($item['goods_receipt_item_id'])) {
            throw ValidationException::withMessages([
                'items' => 'Supplier return wajib memilih item dari goods receipt.',
            ]);
        }

        $source = GoodsReceiptItem::query()
            ->with(['receipt', 'purchaseOrderItem', 'stock', 'medicine:id,name'])
            ->findOrFail($item['goods_receipt_item_id']);

        if ((int) $source->purchase_order_id !== (int) $purchase->id) {
            throw ValidationException::withMessages(['items' => 'Item goods receipt tidak sesuai dengan purchase yang dipilih.']);
        }

        if ($goodsReceipt !== null && (int) $source->goods_receipt_id !== (int) $goodsReceipt->id) {
            throw ValidationException::withMessages(['items' => 'Item tidak sesuai dengan goods receipt yang dipilih.']);
        }

        if ($source->stock === null) {
            throw ValidationException::withMessages(['items' => 'Batch stok untuk item goods receipt tidak ditemukan.']);
        }

        $purchaseItem = $source->purchaseOrderItem;

        return [
            'source_column' => 'goods_receipt_item_id',
            'source_id' => $source->id,
            'sale_item_id' => null,
            'purchase_order_item_id' => $source->purchase_order_item_id,
            'goods_receipt_item_id' => $source->id,
            'medicine_id' => $source->medicine_id,
            'unit_id' => $source->unit_id,
            'medicine_stock_id' => $source->medicine_stock_id,
            'source_quantity' => (float) $source->received_quantity,
            'unit_price' => (float) ($purchaseItem?->unit_price ?? 0),
            'conversion_factor' => (float) ($source->conversion_factor ?? $purchaseItem?->conversion_factor ?? 1),
            'discount_amount' => (float) ($purchaseItem?->discount_amount ?? 0),
            'tax_base' => (float) ($purchaseItem?->tax_base ?? max(((float) ($purchaseItem?->line_total ?? 0)) - ((float) ($purchaseItem?->tax_amount ?? 0)), 0)),
            'tax_percent' => (float) ($purchaseItem?->tax_percent ?? 0),
            'tax_mode' => (string) ($purchaseItem?->tax_mode ?? 'none'),
            'tax_amount' => (float) ($purchaseItem?->tax_amount ?? 0),
            'line_total' => (float) ($purchaseItem?->line_total ?? 0),
            'expired_at' => $source->expired_at ?? $source->stock?->expired_at,
            'receipt_date' => $source->receipt?->receipt_date,
            'goods_receipt_number' => $source->receipt?->receipt_number,
            'medicine_name' => $source->medicine?->name,
        ];
    }

    private function returnedQuantityForSource(string $sourceColumn, int $sourceId): float
    {
        return (float) ReturnOrderItem::query()
            ->where($sourceColumn, $sourceId)
            ->whereHas('returnOrder', fn ($query) => $query->whereIn('status', [
                ReturnOrderStatus::Draft->value,
                ReturnOrderStatus::WaitingApproval->value,
                ReturnOrderStatus::Submitted->value,
                ReturnOrderStatus::Pending->value,
                ReturnOrderStatus::Approved->value,
                ReturnOrderStatus::WaitingPickup->value,
                ReturnOrderStatus::Shipping->value,
                ReturnOrderStatus::SentToSupplier->value,
                ReturnOrderStatus::ReceivedBySupplier->value,
                ReturnOrderStatus::WaitingCreditNote->value,
                ReturnOrderStatus::Completed->value,
            ]))
            ->sum('quantity');
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, string>>
     */
    private function supplierReturnPolicyWarnings(ReturnOrder $returnOrder, Carbon $returnDate, array $items, int $attachmentCount): array
    {
        if (! $this->policyEngine->supplierReturnPolicyWarningEnabled()) {
            return [];
        }

        $returnOrder->loadMissing('supplier');
        $supplier = $returnOrder->supplier;
        if ($supplier === null) {
            return [];
        }

        $warnings = [];
        $requiredDocuments = collect($supplier->required_return_documents ?? [])->filter()->values();
        if ($requiredDocuments->isNotEmpty() && $attachmentCount === 0) {
            $warnings[] = [
                'code' => 'required_documents_missing',
                'severity' => 'warning',
                'message' => 'Supplier mensyaratkan dokumen: '.$requiredDocuments->implode(', ').'.',
            ];
        }

        if ($supplier->special_return_note) {
            $warnings[] = [
                'code' => 'supplier_special_note',
                'severity' => 'info',
                'message' => 'Catatan retur supplier: '.$supplier->special_return_note,
            ];
        }

        foreach ($items as $item) {
            $reason = (string) ($item['reason_code'] ?? '');
            $product = (string) ($item['medicine_name'] ?? 'Produk');
            $expiredAt = $item['expired_at'] ? Carbon::parse($item['expired_at']) : null;
            $receiptDate = $item['receipt_date'] ? Carbon::parse($item['receipt_date']) : null;

            if (in_array($reason, ['expired', 'near_expired'], true)
                && ! (bool) $supplier->return_expired_allowed) {
                $warnings[] = [
                    'code' => 'expired_return_not_allowed',
                    'severity' => 'warning',
                    'message' => "{$product}: supplier belum mengizinkan retur expired/near expired.",
                ];
            }

            if ($expiredAt !== null && (int) $supplier->minimal_remaining_ed_days > 0) {
                $remainingDays = $returnDate->diffInDays($expiredAt, false);
                if ($remainingDays < (int) $supplier->minimal_remaining_ed_days) {
                    $warnings[] = [
                        'code' => 'minimal_remaining_ed_not_met',
                        'severity' => 'warning',
                        'message' => "{$product}: sisa ED {$remainingDays} hari, di bawah minimal supplier {$supplier->minimal_remaining_ed_days} hari.",
                    ];
                }
            }

            $limitDays = max((int) $supplier->return_window_days, (int) $supplier->maximum_return_days);
            if ($receiptDate !== null && $limitDays > 0) {
                $ageDays = $receiptDate->diffInDays($returnDate, false);
                if ($ageDays > $limitDays) {
                    $warnings[] = [
                        'code' => 'return_window_exceeded',
                        'severity' => 'warning',
                        'message' => "{$product}: umur barang {$ageDays} hari sejak receipt, melewati batas retur supplier {$limitDays} hari.",
                    ];
                }
            }
        }

        return collect($warnings)
            ->unique(fn (array $warning): string => $warning['code'].'|'.$warning['message'])
            ->values()
            ->all();
    }

    private function normalizeReasonCode(?string $reason): ?string
    {
        if ($reason === null || $reason === '') {
            return null;
        }

        $reason = trim($reason);

        return ReturnReason::query()
            ->where('code', $reason)
            ->exists()
                ? $reason
                : null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $history
     * @param  array<string, mixed>  $meta
     * @return array<int, array<string, mixed>>
     */
    private function appendHistory(array $history, string $event, User $actor, array $meta = []): array
    {
        $history[] = [
            'event' => $event,
            'event_label' => $this->historyLabel($event),
            'user_id' => $actor->id,
            'user_name' => $actor->name,
            'at' => now()->toDateTimeString(),
            'meta' => $meta,
        ];

        return array_values($history);
    }

    private function historyLabel(string $event): string
    {
        return match ($event) {
            'shipping' => 'Shipping',
            'received_by_supplier' => 'Supplier Receive',
            'waiting_credit_note' => 'Waiting Credit Note',
            'credit_note_created' => 'Credit Note Reference',
            'completed' => 'Completed',
            default => str($event)->replace('_', ' ')->title()->toString(),
        };
    }

    private function applyInventory(ReturnOrder $returnOrder, User $actor): void
    {
        foreach ($returnOrder->items as $item) {
            $stock = $item->medicine_stock_id
                ? MedicineStock::query()->lockForUpdate()->findOrFail($item->medicine_stock_id)
                : null;

            if ($stock === null) {
                throw ValidationException::withMessages(['items' => 'Stok sumber retur tidak ditemukan.']);
            }

            $baseQuantity = (float) ($item->base_quantity ?? $item->quantity);
            $change = $returnOrder->type === ReturnOrderType::Sale ? $baseQuantity : -$baseQuantity;

            $this->inventoryEngine->applyToStock(
                $stock,
                $returnOrder->type === ReturnOrderType::Sale ? StockMovementType::SaleReturn : StockMovementType::PurchaseReturn,
                $change,
                $actor,
                [
                    'reference_number' => $returnOrder->return_number,
                    'notes' => $item->reason,
                    'unit_id' => $item->unit_id,
                    'unit_quantity' => (float) $item->quantity,
                    'conversion_factor' => (float) ($item->conversion_factor ?? 1),
                ]
            );
        }
    }

    /**
     * @param  array<int, mixed>  $attachments
     * @return array<int, array<string, mixed>>
     */
    private function storeAttachments(array $attachments, string $returnNumber): array
    {
        $stored = [];

        foreach ($attachments as $attachment) {
            if (! $attachment instanceof UploadedFile) {
                continue;
            }

            $path = $attachment->store('supplier-returns/'.$returnNumber, 'public');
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

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(ReturnOrder $returnOrder, string $event, string $action, ?User $actor, ?array $before, ?array $after, string $description): void
    {
        $this->auditTrailService->record(
            $event,
            $action,
            $actor?->id,
            'returns',
            $returnOrder,
            $before,
            $after,
            $description
        );
    }

    private function loadReturn(ReturnOrder $returnOrder): ReturnOrder
    {
        return $returnOrder->refresh()->load([
            'branch',
            'sale',
            'exchangeSale',
            'purchaseOrder',
            'goodsReceipt',
            'patient',
            'supplier',
            'creator',
            'approver',
            'submitter',
            'sender',
            'completer',
            'picker',
            'supplierReceiver',
            'creditNoteCreator',
            'items.medicine',
            'items.stock',
            'items.goodsReceiptItem.receipt',
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function timeline(ReturnOrder $returnOrder): array
    {
        $returnOrder->loadMissing(['creator:id,name', 'submitter:id,name', 'approver:id,name', 'sender:id,name', 'supplierReceiver:id,name', 'creditNoteCreator:id,name', 'completer:id,name']);

        $events = [
            ['event' => 'created', 'label' => 'Return Created', 'at' => $returnOrder->created_at, 'user' => $returnOrder->creator?->name, 'status' => ReturnOrderStatus::Draft->value],
            ['event' => 'waiting_approval', 'label' => 'Waiting Approval', 'at' => $returnOrder->submitted_at, 'user' => $returnOrder->submitter?->name, 'status' => ReturnOrderStatus::WaitingApproval->value],
            ['event' => 'waiting_pickup', 'label' => 'Waiting Pickup', 'at' => $returnOrder->approved_at, 'user' => $returnOrder->approver?->name, 'status' => ReturnOrderStatus::WaitingPickup->value],
            ['event' => 'shipping', 'label' => 'Shipping', 'at' => $returnOrder->sent_at, 'user' => $returnOrder->sender?->name, 'status' => ReturnOrderStatus::Shipping->value],
            ['event' => 'supplier_receive', 'label' => 'Supplier Receive', 'at' => $returnOrder->supplier_received_at, 'user' => $returnOrder->supplierReceiver?->name, 'status' => ReturnOrderStatus::ReceivedBySupplier->value],
            ['event' => 'waiting_credit_note', 'label' => 'Waiting Credit Note', 'at' => $returnOrder->waiting_credit_note_at, 'user' => $returnOrder->supplierReceiver?->name, 'status' => ReturnOrderStatus::WaitingCreditNote->value],
            ['event' => 'credit_note_reference', 'label' => 'Credit Note Reference', 'at' => $returnOrder->credit_note_created_at, 'user' => $returnOrder->creditNoteCreator?->name, 'status' => ReturnOrderStatus::WaitingCreditNote->value],
            ['event' => 'completed', 'label' => 'Completed', 'at' => $returnOrder->completed_at, 'user' => $returnOrder->completer?->name, 'status' => ReturnOrderStatus::Completed->value],
        ];

        return collect($events)
            ->filter(fn (array $event): bool => $event['at'] !== null)
            ->map(fn (array $event): array => [
                'event' => $event['event'],
                'label' => $event['label'],
                'status' => $event['status'],
                'at' => datetime_id($event['at']),
                'user' => $event['user'] ?? 'System',
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(?string $branchId = null): array
    {
        $base = ReturnOrder::query()
            ->where('type', ReturnOrderType::Purchase->value)
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId));

        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();

        $completed = (clone $base)
            ->where('status', ReturnOrderStatus::Completed->value)
            ->whereNotNull('completed_at')
            ->get(['created_at', 'completed_at']);

        $averageCompletionHours = $completed->avg(fn (ReturnOrder $returnOrder): float => $returnOrder->created_at->diffInHours($returnOrder->completed_at));
        $reasonLabels = ReturnReason::query()->pluck('name', 'code');

        return [
            'cards' => [
                'waiting_pickup' => (clone $base)->whereIn('status', [ReturnOrderStatus::WaitingPickup->value, ReturnOrderStatus::Approved->value])->count(),
                'shipping' => (clone $base)->whereIn('status', [ReturnOrderStatus::Shipping->value, ReturnOrderStatus::SentToSupplier->value])->count(),
                'waiting_credit_note' => (clone $base)->whereIn('status', [ReturnOrderStatus::WaitingCreditNote->value, ReturnOrderStatus::ReceivedBySupplier->value])->count(),
                'completed' => (clone $base)->where('status', ReturnOrderStatus::Completed->value)->count(),
                'rejected' => (clone $base)->where('status', ReturnOrderStatus::Rejected->value)->count(),
                'monthly_return_value' => round((float) (clone $base)->whereBetween('return_date', [$monthStart, $monthEnd])->sum('subtotal'), 2),
                'average_completion_hours' => round((float) ($averageCompletionHours ?? 0), 2),
            ],
            'supplier_ranking' => (clone $base)
                ->join('suppliers', 'suppliers.id', '=', 'return_orders.supplier_id')
                ->selectRaw('suppliers.name, COUNT(*) as total_returns, COALESCE(SUM(return_orders.subtotal), 0) as total_value')
                ->groupBy('suppliers.id', 'suppliers.name')
                ->orderByDesc('total_value')
                ->limit(5)
                ->get(),
            'top_reasons' => ReturnOrderItem::query()
                ->join('return_orders', 'return_orders.id', '=', 'return_order_items.return_order_id')
                ->where('return_orders.type', ReturnOrderType::Purchase->value)
                ->when($branchId !== null && $branchId !== '', fn ($query) => $query->where('return_orders.branch_id', $branchId))
                ->whereNotNull('return_order_items.reason_code')
                ->selectRaw('return_order_items.reason_code, COUNT(*) as total')
                ->groupBy('return_order_items.reason_code')
                ->orderByDesc('total')
                ->limit(5)
                ->get()
                ->map(fn ($row): array => [
                    'reason_code' => $row->reason_code,
                    'reason_label' => $reasonLabels[$row->reason_code] ?? str((string) $row->reason_code)->replace('_', ' ')->title()->toString(),
                    'total' => (int) $row->total,
                ]),
        ];
    }
}
