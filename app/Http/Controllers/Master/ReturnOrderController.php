<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReturnOrder\ApproveReturnOrderRequest;
use App\Http\Requests\ReturnOrder\StoreReturnOrderRequest;
use App\Models\Branch;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\ReturnReason;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\Master\ReportService;
use App\Services\Master\ReturnOrderService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class ReturnOrderController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', ReturnOrder::class);

        return view('master.returns.index', [
            'types' => ReturnOrderType::cases(),
            'statuses' => ReturnOrderStatus::cases(),
            'reasons' => ReturnReason::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['code', 'name']),
            'today' => now()->toDateString(),
            'dashboardUrl' => route('returns.dashboard'),
            'branches' => Branch::query()
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'sales' => Sale::query()->with('patient:id,patient_number,name')->latest('sale_date')->limit(200)->get(['id', 'branch_id', 'patient_id', 'sale_number', 'sale_date']),
            'exchangeSales' => Sale::query()->with('patient:id,patient_number,name')->latest('sale_date')->limit(200)->get(['id', 'branch_id', 'patient_id', 'sale_number', 'sale_date']),
            'purchases' => PurchaseOrder::query()->with('supplier:id,code,name,supports_expired_return')->latest('purchase_date')->limit(200)->get(['id', 'branch_id', 'supplier_id', 'purchase_number', 'purchase_date']),
            'goodsReceipts' => $this->goodsReceiptOptions(),
            'saleItems' => $this->saleItemOptions(),
            'purchaseItems' => $this->purchaseItemOptions(),
        ]);
    }

    public function datatable(Request $request, ReturnOrderService $service, ReportService $reportService): JsonResponse
    {
        Gate::authorize('viewAny', ReturnOrder::class);
        $reportService->markGenerated('supplier-returns.report', $request->user());

        return DataTables::eloquent($service->query(
            $request->string('type')->toString(),
            $request->string('status')->toString(),
            $request->string('branch_id')->toString()
        ))
            ->addColumn('return_date_label', fn (ReturnOrder $returnOrder): string => date_id($returnOrder->return_date))
            ->addColumn('type_label', fn (ReturnOrder $returnOrder): string => $returnOrder->type->label())
            ->addColumn('status_label', fn (ReturnOrder $returnOrder): string => $returnOrder->status->label())
            ->addColumn('branch_name', fn (ReturnOrder $returnOrder): string => $returnOrder->branch?->name ?? '-')
            ->addColumn('reference_number', fn (ReturnOrder $returnOrder): string => $returnOrder->sale?->sale_number ?? $returnOrder->purchaseOrder?->purchase_number ?? '-')
            ->addColumn('goods_receipt_number', fn (ReturnOrder $returnOrder): string => $returnOrder->goodsReceipt?->receipt_number ?? '-')
            ->addColumn('party_name', fn (ReturnOrder $returnOrder): string => $returnOrder->patient?->name ?? $returnOrder->supplier?->name ?? '-')
            ->addColumn('subtotal_label', fn (ReturnOrder $returnOrder): string => $this->money($returnOrder->subtotal))
            ->addColumn('approved_at_label', fn (ReturnOrder $returnOrder): string => $this->dateTimeValue($returnOrder->approved_at))
            ->addColumn('can_submit', fn (ReturnOrder $returnOrder): bool => $request->user()->can('submit', $returnOrder))
            ->addColumn('can_approve', fn (ReturnOrder $returnOrder): bool => $request->user()->can('approve', $returnOrder))
            ->addColumn('can_reject', fn (ReturnOrder $returnOrder): bool => $request->user()->can('reject', $returnOrder))
            ->addColumn('can_send', fn (ReturnOrder $returnOrder): bool => $request->user()->can('send', $returnOrder))
            ->addColumn('can_receive', fn (ReturnOrder $returnOrder): bool => $request->user()->can('receive', $returnOrder))
            ->addColumn('can_credit_note', fn (ReturnOrder $returnOrder): bool => $request->user()->can('creditNote', $returnOrder))
            ->addColumn('can_complete', fn (ReturnOrder $returnOrder): bool => $request->user()->can('complete', $returnOrder))
            ->addColumn('can_delete', fn (ReturnOrder $returnOrder): bool => $request->user()->can('delete', $returnOrder))
            ->toJson();
    }

    public function store(StoreReturnOrderRequest $request, ReturnOrderService $service): JsonResponse
    {
        $returnOrder = $service->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Retur berhasil dibuat.',
            'data' => $this->payload($returnOrder, $service),
        ], 201);
    }

    public function show(ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        Gate::authorize('view', $returnOrder);

        return response()->json([
            'data' => $this->payload($returnOrder->load([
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
            ]), $service),
        ]);
    }

    public function submit(Request $request, ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        Gate::authorize('submit', $returnOrder);

        $returnOrder = $service->submit($returnOrder, $request->user());

        return response()->json([
            'message' => 'Retur berhasil disubmit.',
            'data' => $this->payload($returnOrder, $service),
        ]);
    }

    public function approve(ApproveReturnOrderRequest $request, ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        $returnOrder = $service->approve($returnOrder, $request->user(), $request->validated('approval_notes'));

        return response()->json([
            'message' => 'Retur berhasil disetujui.',
            'data' => $this->payload($returnOrder, $service),
        ]);
    }

    public function reject(ApproveReturnOrderRequest $request, ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        $returnOrder = $service->reject($returnOrder, $request->user(), $request->validated('approval_notes'));

        return response()->json([
            'message' => 'Retur berhasil ditolak.',
            'data' => $this->payload($returnOrder, $service),
        ]);
    }

    public function send(Request $request, ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        Gate::authorize('send', $returnOrder);

        $validated = $request->validate([
            'pickup_method' => ['nullable', 'string', 'max:40', 'in:pickup_sales,self_delivery,courier'],
            'courier_name' => ['nullable', 'string', 'max:120'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'pickup_date' => ['nullable', 'date'],
            'shipping_date' => ['nullable', 'date'],
        ]);

        $returnOrder = $service->sendToSupplier($returnOrder, $request->user(), $validated);

        return response()->json([
            'message' => 'Retur berhasil dikirim ke supplier.',
            'data' => $this->payload($returnOrder, $service),
        ]);
    }

    public function receive(Request $request, ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        Gate::authorize('receive', $returnOrder);

        $validated = $request->validate([
            'delivered_date' => ['nullable', 'date'],
        ]);

        $returnOrder = $service->receiveBySupplier($returnOrder, $request->user(), $validated);

        return response()->json([
            'message' => 'Retur diterima supplier dan menunggu credit note.',
            'data' => $this->payload($returnOrder, $service),
        ]);
    }

    public function creditNote(Request $request, ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        Gate::authorize('creditNote', $returnOrder);

        $validated = $request->validate([
            'credit_note_number' => ['nullable', 'string', 'max:120'],
            'credit_note_date' => ['nullable', 'date'],
            'credit_note_reference' => ['nullable', 'string', 'max:160'],
            'credit_note_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
        ]);

        $returnOrder = $service->recordCreditNoteReference($returnOrder, $request->user(), $validated);

        return response()->json([
            'message' => 'Reference credit note berhasil dicatat.',
            'data' => $this->payload($returnOrder, $service),
        ]);
    }

    public function complete(Request $request, ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        Gate::authorize('complete', $returnOrder);

        $validated = $request->validate([
            'approval_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $returnOrder = $service->complete($returnOrder, $request->user(), $validated['approval_notes'] ?? null);

        return response()->json([
            'message' => 'Retur berhasil diselesaikan dan stok diperbarui.',
            'data' => $this->payload($returnOrder, $service),
        ]);
    }

    public function dashboard(Request $request, ReturnOrderService $service, ReportService $reportService): JsonResponse
    {
        Gate::authorize('viewAny', ReturnOrder::class);
        $reportService->markGenerated('supplier-returns.report', $request->user());

        return response()->json([
            'data' => $service->dashboard($request->string('branch_id')->toString()),
        ]);
    }

    public function destroy(ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        Gate::authorize('delete', $returnOrder);

        $service->cancel($returnOrder);

        return response()->json([
            'message' => 'Retur berhasil dibatalkan.',
        ]);
    }

    private function payload(ReturnOrder $returnOrder, ?ReturnOrderService $service = null): array
    {
        $reasonLabels = ReturnReason::query()->pluck('name', 'code');

        return [
            'id' => $returnOrder->id,
            'return_number' => $returnOrder->return_number,
            'supplier_invoice_number' => $returnOrder->supplier_invoice_number,
            'return_note_number' => $returnOrder->return_note_number,
            'type' => $returnOrder->type->value,
            'type_label' => $returnOrder->type->label(),
            'return_date' => $returnOrder->return_date?->toDateString(),
            'return_date_label' => date_id($returnOrder->return_date),
            'status' => $returnOrder->status->value,
            'status_label' => $returnOrder->status->label(),
            'branch_name' => $returnOrder->branch?->name,
            'reference_number' => $returnOrder->sale?->sale_number ?? $returnOrder->purchaseOrder?->purchase_number,
            'goods_receipt_number' => $returnOrder->goodsReceipt?->receipt_number,
            'exchange_sale_number' => $returnOrder->exchangeSale?->sale_number,
            'party_name' => $returnOrder->patient?->name ?? $returnOrder->supplier?->name,
            'supplier_supports_expired_return' => (bool) ($returnOrder->supplier?->supports_expired_return ?? false),
            'supplier_supports_expired_return_label' => ($returnOrder->supplier?->supports_expired_return ?? false) ? 'Retur ED tersedia' : 'Retur ED tidak tersedia',
            'subtotal' => $returnOrder->subtotal,
            'subtotal_label' => $this->money($returnOrder->subtotal),
            'submitted_by_name' => $returnOrder->submitter?->name,
            'submitted_at' => $this->dateTimeValue($returnOrder->submitted_at),
            'approved_by_name' => $returnOrder->approver?->name,
            'approved_at' => $this->dateTimeValue($returnOrder->approved_at),
            'sent_by_name' => $returnOrder->sender?->name,
            'sent_at' => $this->dateTimeValue($returnOrder->sent_at),
            'pickup_method' => $returnOrder->pickup_method,
            'pickup_method_label' => $this->pickupMethodLabel($returnOrder->pickup_method),
            'courier_name' => $returnOrder->courier_name,
            'tracking_number' => $returnOrder->tracking_number,
            'pickup_date' => $returnOrder->pickup_date?->toDateString(),
            'shipping_date' => $returnOrder->shipping_date?->toDateString(),
            'delivered_date' => $returnOrder->delivered_date?->toDateString(),
            'supplier_received_by_name' => $returnOrder->supplierReceiver?->name,
            'supplier_received_at' => $this->dateTimeValue($returnOrder->supplier_received_at),
            'waiting_credit_note_at' => $this->dateTimeValue($returnOrder->waiting_credit_note_at),
            'credit_note_created_by_name' => $returnOrder->creditNoteCreator?->name,
            'credit_note_created_at' => $this->dateTimeValue($returnOrder->credit_note_created_at),
            'credit_note_number' => $returnOrder->credit_note_number,
            'credit_note_date' => $returnOrder->credit_note_date?->toDateString(),
            'credit_note_reference' => $returnOrder->credit_note_reference,
            'credit_note_amount' => $returnOrder->credit_note_amount,
            'credit_note_amount_label' => $this->money($returnOrder->credit_note_amount),
            'outstanding_credit_amount' => $returnOrder->outstanding_credit_amount,
            'outstanding_credit_amount_label' => $this->money($returnOrder->outstanding_credit_amount),
            'credit_balance_amount' => $returnOrder->credit_balance_amount,
            'credit_balance_amount_label' => $this->money($returnOrder->credit_balance_amount),
            'credit_settlement_status' => $returnOrder->credit_settlement_status,
            'completed_by_name' => $returnOrder->completer?->name,
            'completed_at' => $this->dateTimeValue($returnOrder->completed_at),
            'attachments' => $returnOrder->attachments ?? [],
            'policy_warnings' => $returnOrder->policy_warnings ?? [],
            'supporting_documents' => $returnOrder->supporting_documents ?? [],
            'shipping_history' => $returnOrder->shipping_history ?? [],
            'timeline' => $service?->timeline($returnOrder) ?? [],
            'document_notes' => $returnOrder->document_notes,
            'notes' => $returnOrder->notes,
            'approval_notes' => $returnOrder->approval_notes,
            'items' => $returnOrder->items->map(fn (ReturnOrderItem $item): array => [
                'id' => $item->id,
                'medicine_name' => $item->medicine?->name,
                'quantity' => $item->quantity,
                'quantity_label' => number($item->quantity, 2),
                'sent_quantity' => $item->sent_quantity,
                'sent_quantity_label' => number($item->sent_quantity, 2),
                'completed_quantity' => $item->completed_quantity,
                'completed_quantity_label' => number($item->completed_quantity, 2),
                'goods_receipt_number' => $item->goodsReceiptItem?->receipt?->receipt_number,
                'batch_number' => $item->stock?->batch_number,
                'expired_at_label' => $item->stock?->expired_at ? date_id($item->stock->expired_at) : '-',
                'unit_price' => $item->unit_price,
                'unit_price_label' => $this->money($item->unit_price),
                'discount_amount' => $item->discount_amount,
                'discount_amount_label' => $this->money($item->discount_amount),
                'tax_base' => $item->tax_base,
                'tax_base_label' => $this->money($item->tax_base),
                'tax_percent' => $item->tax_percent,
                'tax_mode' => $item->tax_mode,
                'tax_amount' => $item->tax_amount,
                'tax_amount_label' => $this->money($item->tax_amount),
                'line_total' => $item->line_total,
                'line_total_label' => $this->money($item->line_total),
                'reason_code' => $item->reason_code,
                'reason_code_label' => $this->returnReasonLabel($item->reason_code, $reasonLabels->all()),
                'reason' => $item->reason,
                'notes' => $item->notes,
            ])->values(),
        ];
    }

    /**
     * @param  array<string, string>  $labels
     */
    private function returnReasonLabel(?string $reasonCode, array $labels): string
    {
        if ($reasonCode === null || $reasonCode === '') {
            return '-';
        }

        return $labels[$reasonCode] ?? str($reasonCode)->replace('_', ' ')->title()->toString();
    }

    private function goodsReceiptOptions()
    {
        return GoodsReceipt::query()
            ->with('supplier:id,code,name,supports_expired_return')
            ->latest('receipt_date')
            ->latest('id')
            ->limit(500)
            ->get(['id', 'purchase_order_id', 'supplier_id', 'receipt_number', 'receipt_date', 'supplier_invoice_number'])
            ->map(fn (GoodsReceipt $receipt): array => [
                'id' => $receipt->id,
                'purchase_order_id' => $receipt->purchase_order_id,
                'receipt_number' => $receipt->receipt_number,
                'receipt_date_label' => $receipt->receipt_date ? date_id($receipt->receipt_date) : '-',
                'supplier_invoice_number' => $receipt->supplier_invoice_number,
                'supplier_name' => $receipt->supplier?->name,
                'supplier_supports_expired_return' => (bool) ($receipt->supplier?->supports_expired_return ?? false),
            ])
            ->values();
    }

    private function saleItemOptions()
    {
        $returned = $this->returnedQuantities('sale_item_id');

        return SaleItem::query()
            ->with(['sale:id,sale_number,sale_date', 'medicine:id,name', 'unit:id,name,symbol', 'stock:id,batch_number,expired_at'])
            ->latest('id')
            ->limit(500)
            ->get(['id', 'sale_id', 'medicine_id', 'unit_id', 'medicine_stock_id', 'batch_number', 'expired_at', 'quantity', 'unit_price'])
            ->map(function (SaleItem $item) use ($returned): array {
                $returnedQuantity = round((float) ($returned[$item->id] ?? 0), 2);
                $sourceQuantity = round((float) $item->quantity, 2);
                $maxQuantity = max(round($sourceQuantity - $returnedQuantity, 2), 0);

                return [
                    'id' => $item->id,
                    'reference_id' => $item->sale_id,
                    'reference_number' => $item->sale?->sale_number,
                    'reference_date_label' => $item->sale?->sale_date ? date_id($item->sale->sale_date) : '-',
                    'medicine_name' => $item->medicine?->name,
                    'quantity' => $sourceQuantity,
                    'quantity_label' => number($sourceQuantity, 2),
                    'returned_quantity' => $returnedQuantity,
                    'returned_quantity_label' => number($returnedQuantity, 2),
                    'max_return_quantity' => $maxQuantity,
                    'max_return_quantity_label' => number($maxQuantity, 2),
                    'unit_symbol' => $item->unit?->symbol,
                    'unit_price' => (float) $item->unit_price,
                    'unit_price_label' => $this->money($item->unit_price),
                    'batch_number' => $item->batch_number ?: $item->stock?->batch_number,
                    'expired_at_label' => $item->expired_at ? date_id($item->expired_at) : ($item->stock?->expired_at ? date_id($item->stock->expired_at) : '-'),
                ];
            })
            ->filter(fn (array $item): bool => $item['max_return_quantity'] > 0)
            ->values();
    }

    private function purchaseItemOptions()
    {
        $returned = $this->returnedQuantities('goods_receipt_item_id');

        return GoodsReceiptItem::query()
            ->with([
                'receipt:id,purchase_order_id,receipt_number,receipt_date,supplier_invoice_number',
                'purchaseOrder:id,purchase_number,purchase_date',
                'purchaseOrderItem:id,unit_price',
                'medicine:id,name',
                'unit:id,name,symbol',
                'stock:id,batch_number,expired_at',
            ])
            ->latest('id')
            ->limit(500)
            ->get(['id', 'goods_receipt_id', 'purchase_order_id', 'purchase_order_item_id', 'medicine_id', 'unit_id', 'medicine_stock_id', 'batch_number', 'expired_at', 'received_quantity'])
            ->map(function (GoodsReceiptItem $item) use ($returned): array {
                $returnedQuantity = round((float) ($returned[$item->id] ?? 0), 2);
                $sourceQuantity = round((float) $item->received_quantity, 2);
                $maxQuantity = max(round($sourceQuantity - $returnedQuantity, 2), 0);

                return [
                    'id' => $item->id,
                    'reference_id' => $item->purchase_order_id,
                    'goods_receipt_id' => $item->goods_receipt_id,
                    'goods_receipt_number' => $item->receipt?->receipt_number,
                    'reference_number' => $item->purchaseOrder?->purchase_number,
                    'reference_date_label' => $item->purchaseOrder?->purchase_date ? date_id($item->purchaseOrder->purchase_date) : '-',
                    'receipt_date_label' => $item->receipt?->receipt_date ? date_id($item->receipt->receipt_date) : '-',
                    'medicine_name' => $item->medicine?->name,
                    'quantity' => $sourceQuantity,
                    'quantity_label' => number($sourceQuantity, 2),
                    'returned_quantity' => $returnedQuantity,
                    'returned_quantity_label' => number($returnedQuantity, 2),
                    'max_return_quantity' => $maxQuantity,
                    'max_return_quantity_label' => number($maxQuantity, 2),
                    'unit_symbol' => $item->unit?->symbol,
                    'unit_price' => (float) ($item->purchaseOrderItem?->unit_price ?? 0),
                    'unit_price_label' => $this->money($item->purchaseOrderItem?->unit_price ?? 0),
                    'batch_number' => $item->batch_number ?: $item->stock?->batch_number,
                    'expired_at_label' => $item->expired_at ? date_id($item->expired_at) : ($item->stock?->expired_at ? date_id($item->stock->expired_at) : '-'),
                ];
            })
            ->filter(fn (array $item): bool => $item['max_return_quantity'] > 0)
            ->values();
    }

    private function returnedQuantities(string $sourceColumn)
    {
        return ReturnOrderItem::query()
            ->selectRaw($sourceColumn.', SUM(quantity) as returned_quantity')
            ->whereNotNull($sourceColumn)
            ->whereHas('returnOrder', fn ($query) => $query->whereIn('status', [
                ReturnOrderStatus::Draft->value,
                ReturnOrderStatus::Submitted->value,
                ReturnOrderStatus::Pending->value,
                ReturnOrderStatus::Approved->value,
                ReturnOrderStatus::SentToSupplier->value,
                ReturnOrderStatus::Completed->value,
            ]))
            ->groupBy($sourceColumn)
            ->pluck('returned_quantity', $sourceColumn);
    }

    private function money(mixed $value): string
    {
        return currency($value);
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return datetime_id($value);
        }

        return '-';
    }

    private function pickupMethodLabel(?string $method): string
    {
        return match ($method) {
            'pickup_sales' => 'Pickup Sales',
            'self_delivery' => 'Self Delivery',
            'courier' => 'Courier',
            default => '-',
        };
    }
}
