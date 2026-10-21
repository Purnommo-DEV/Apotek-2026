<?php

namespace App\Http\Controllers\Master;

use App\Enums\MedicineStatus;
use App\Enums\ProcurementLetterType;
use App\Enums\ProductType;
use App\Enums\PurchaseRequestStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\SupplierInvoiceStatus;
use App\Enums\SupplierStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Purchase\ReceivePurchaseRequest;
use App\Http\Requests\Purchase\StorePurchaseRequest;
use App\Http\Requests\Purchase\UpdatePurchaseRequest;
use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Medicine;
use App\Models\MedicineUnit;
use App\Models\ProcurementLetter;
use App\Models\ProductPriceHistory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequest;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Supplier;
use App\Services\Foundation\AttachmentLifecycleService;
use App\Services\Foundation\CostReferenceEngine;
use App\Services\Foundation\PolicyEngine;
use App\Services\Foundation\PricingEngine;
use App\Services\Foundation\TaxEngine;
use App\Services\Master\ProcurementLetterService;
use App\Services\Master\ProcurementLetterTypeAdvisor;
use App\Services\Master\PurchaseRequestService;
use App\Services\Master\PurchaseService;
use App\Services\Master\ReportService;
use App\Services\Master\SupplierService;
use App\Support\TransactionRetry;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class PurchaseController extends Controller
{
    public function downloadReceiptAttachment(
        string $purchase,
        string $receipt,
        int $attachment,
        AttachmentLifecycleService $attachmentLifecycleService
    ): StreamedResponse {
        $purchase = PurchaseOrder::withoutGlobalScope('accessible_branch')->findOrFail($purchase);
        Gate::authorize('view', $purchase);
        $receipt = GoodsReceipt::withoutGlobalScope('accessible_branch')->findOrFail($receipt);

        abort_unless((int) $receipt->purchase_order_id === (int) $purchase->id, 404);

        $file = data_get($receipt->attachments, $attachment);
        abort_unless(is_array($file) && is_string($file['path'] ?? null), 404);
        $path = $file['path'];

        if (! Storage::disk('local')->exists($path) && Storage::disk('public')->exists($path)) {
            abort_unless($attachmentLifecycleService->relocateVerified('public', 'local', $path), 503);
        }

        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, (string) ($file['original_name'] ?? basename($path)));
    }

    public function index(Request $request, PolicyEngine $policyEngine, CostReferenceEngine $costReferenceEngine, ProcurementLetterService $procurementLetterService, SupplierService $supplierService): View
    {
        Gate::authorize('viewAny', PurchaseOrder::class);

        $suppliers = Supplier::query()
            ->where('status', SupplierStatus::Active)
            ->orderBy('name')
            ->get([
                'id',
                'code',
                'name',
                'tax_number',
                'is_pkp',
                'default_tax_mode',
                'lead_time_days',
                'is_favorite',
                'priority_score',
                'payment_term_days',
                'status',
            ]);
        $medicines = Medicine::query()
            ->with(['unit:id,name,symbol', 'baseUnit:id,name,symbol', 'purchaseUnit:id,name,symbol'])
            ->where('status', MedicineStatus::Active)
            ->orderBy('name')
            ->get(['id', 'barcode', 'internal_barcode', 'manufacturer_barcode', 'code', 'name', 'product_type', 'medicine_unit_id', 'base_unit_id', 'purchase_unit_id', 'manual_cost_reference', 'tax_class', 'uses_batch', 'uses_expiry']);
        $medicines->each(function (Medicine $medicine) use ($costReferenceEngine): void {
            $medicine->setAttribute('last_purchase_price_for_purchase', $costReferenceEngine->costFor($medicine) ?? 0);
        });
        $procurementLetters = $procurementLetterService->activeOptions();
        $purchaseRequests = PurchaseRequest::query()
            ->with([
                'branch:id,code,name',
                'warehouse:id,code,name',
                'requester:id,name',
                'items.medicine:id,code,name,product_type,medicine_unit_id,purchase_unit_id,uses_batch,uses_expiry',
                'items.unit:id,name,symbol',
            ])
            ->where('status', PurchaseRequestStatus::Approved->value)
            ->whereNull('converted_purchase_order_id')
            ->oldest('estimated_needed_date')
            ->oldest('request_date')
            ->limit(200)
            ->get();

        return view('master.purchases.index', [
            'statuses' => collect(PurchaseStatus::cases())
                ->reject(fn (PurchaseStatus $status): bool => $status === PurchaseStatus::Received)
                ->values()
                ->all(),
            'branches' => $request->user()->accessibleBranches(),
            'suppliers' => $suppliers,
            'supplierSnapshots' => $supplierService->procurementSnapshots($suppliers),
            'purchaseRequestOptions' => $purchaseRequests
                ->map(fn (PurchaseRequest $purchaseRequest): array => $this->purchaseRequestOptionPayload($purchaseRequest))
                ->values()
                ->all(),
            'medicines' => $medicines,
            'units' => MedicineUnit::query()
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'symbol']),
            'procurementLetters' => $procurementLetters,
            'procurementLetterOptions' => $procurementLetters
                ->map(fn (ProcurementLetter $letter): array => [
                    'id' => $letter->id,
                    'code' => $letter->code,
                    'name' => $letter->name,
                    'product_types' => $letter->productTypes->pluck('product_type')->values()->all(),
                ])
                ->values()
                ->all(),
            'procurementLetterDefaultMap' => $procurementLetterService->defaultMap(),
            'procurementLetterTypes' => collect(ProcurementLetterType::cases())
                ->map(fn (ProcurementLetterType $type): array => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'short_label' => $type->shortLabel(),
                    'tone' => $type->badgeTone(),
                    'expected_product_types' => array_map(
                        static fn (ProductType $productType): string => $productType->value,
                        $type->expectedProductTypes()
                    ),
                ])
                ->values()
                ->all(),
            'productTypeLabels' => collect(ProductType::cases())
                ->mapWithKeys(fn (ProductType $type): array => [$type->value => $type->label()])
                ->all(),
            'orderMethodOptions' => $this->orderMethodOptions(),
            'workflowTimelineOptions' => collect(PurchaseStatus::workflowTimeline())
                ->map(fn (PurchaseStatus $status): array => [
                    'status' => $status->value,
                    'label' => $status->label(),
                    'is_active' => $status === PurchaseStatus::Draft,
                    'is_completed' => false,
                    'is_pending' => $status !== PurchaseStatus::Draft,
                ])
                ->values()
                ->all(),
            'purchaseTaxConfig' => [
                'enabled' => $policyEngine->purchaseTaxEnabled(),
                'overrideEnabled' => $policyEngine->taxOverrideEnabled(),
                'policy' => $policyEngine->purchaseTaxPolicy(),
                'percent' => $policyEngine->defaultPurchaseTaxPercent(),
                'rounding' => $policyEngine->taxRoundingMethod(),
                'precision' => $policyEngine->taxDecimalPrecision(),
            ],
        ]);
    }

    public function datatable(Request $request, PurchaseService $purchaseService, ReportService $reportService): JsonResponse
    {
        Gate::authorize('viewAny', PurchaseOrder::class);
        $reportService->markGenerated('procurement.operational', $request->user());

        $query = $purchaseService->query(
            $request->string('status')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('supplier_id')->toString()
        )->with(['supplierInvoices:id,purchase_order_id,status,payment_status,paid_amount,outstanding_amount,grand_total']);

        if ($request->boolean('receiving_ready')) {
            $query
                ->whereIn('status', [PurchaseStatus::Ordered->value, PurchaseStatus::PartiallyReceived->value])
                ->whereHas('items', fn ($items) => $items->whereColumn('received_quantity', '<', 'quantity'));
        }

        if ($request->integer('purchase_id') > 0) {
            $query->whereKey($request->integer('purchase_id'));
        }

        return DataTables::eloquent($query)
            ->addColumn('purchase_date_label', fn (PurchaseOrder $purchase): string => date_id($purchase->purchase_date))
            ->addColumn('supplier_invoice_number_label', fn (PurchaseOrder $purchase): string => $purchase->supplier_invoice_number ?: '-')
            ->addColumn('invoice_date_label', fn (PurchaseOrder $purchase): string => date_id($purchase->invoice_date))
            ->addColumn('due_date_label', fn (PurchaseOrder $purchase): string => date_id($purchase->due_date))
            ->addColumn('branch_name', fn (PurchaseOrder $purchase): string => $purchase->branch?->name ?? '-')
            ->addColumn('supplier_name', fn (PurchaseOrder $purchase): string => $purchase->supplier?->name ?? '-')
            ->addColumn('procurement_letter_label', fn (PurchaseOrder $purchase): string => $this->procurementLetterLabel($purchase))
            ->addColumn('procurement_letter_type', fn (PurchaseOrder $purchase): ?string => $purchase->procurement_letter_type?->value)
            ->addColumn('procurement_letter_type_label', fn (PurchaseOrder $purchase): string => $purchase->procurement_letter_type?->shortLabel() ?? 'BELUM DIPILIH')
            ->addColumn('procurement_letter_type_tone', fn (PurchaseOrder $purchase): string => $purchase->procurement_letter_type?->badgeTone() ?? 'gray')
            ->addColumn('order_method_label', fn (PurchaseOrder $purchase): string => $this->procurementOrderMethodLabel($purchase->order_method))
            ->addColumn('subtotal_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->subtotal))
            ->addColumn('discount_total_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->discount_total))
            ->addColumn('tax_total_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->tax_total))
            ->addColumn('grand_total_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->grand_total))
            ->addColumn('cash_amount_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->cash_amount))
            ->addColumn('bank_amount_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->bank_amount))
            ->addColumn('credit_note_amount_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->credit_note_amount))
            ->addColumn('payment_method_label', fn (PurchaseOrder $purchase): string => $this->purchasePaymentMethodLabel($purchase->payment_method))
            ->addColumn('payment_status_label', fn (PurchaseOrder $purchase): string => $this->purchasePaymentProjection($purchase)['status_label'])
            ->addColumn('paid_amount_label', fn (PurchaseOrder $purchase): string => $this->purchasePaymentProjection($purchase)['paid_amount_label'])
            ->addColumn('payment_source', fn (PurchaseOrder $purchase): string => $this->purchasePaymentProjection($purchase)['source'])
            ->addColumn('status_label', fn (PurchaseOrder $purchase): string => $purchase->status->label())
            ->addColumn('received_at_label', fn (PurchaseOrder $purchase): string => $this->dateTimeValue($purchase->received_at))
            ->addColumn('can_edit', fn (PurchaseOrder $purchase): bool => $purchase->isDraft() && $request->user()->can('update', $purchase))
            ->addColumn('can_submit', fn (PurchaseOrder $purchase): bool => $purchase->canBeSubmitted() && $request->user()->can('update', $purchase))
            ->addColumn('can_approve', fn (PurchaseOrder $purchase): bool => $purchase->canBeApproved() && $request->user()->can('approve', $purchase))
            ->addColumn('can_order', fn (PurchaseOrder $purchase): bool => $purchase->canBeOrdered() && $request->user()->can('update', $purchase))
            ->addColumn('can_receive', fn (PurchaseOrder $purchase): bool => $purchase->canBeReceived()
                && (bool) $purchase->getAttribute('has_outstanding_items')
                && $request->user()->can('receive', $purchase))
            ->addColumn('can_close', fn (PurchaseOrder $purchase): bool => $purchase->canBeClosed() && $request->user()->can('update', $purchase))
            ->addColumn('can_delete', fn (PurchaseOrder $purchase): bool => $purchase->canBeCancelled() && $request->user()->can('delete', $purchase))
            ->toJson();
    }

    public function supplierComparison(Medicine $medicine, PricingEngine $pricingEngine): JsonResponse
    {
        Gate::authorize('viewAny', PurchaseOrder::class);

        return response()->json([
            'data' => $pricingEngine->supplierComparison($medicine->id)
                ->map(fn ($productSupplier): array => [
                    'supplier_id' => $productSupplier->supplier_id,
                    'supplier_code' => $productSupplier->supplier?->code,
                    'supplier_name' => $productSupplier->supplier?->name,
                    'last_purchase_price' => $productSupplier->last_purchase_price,
                    'last_purchase_price_label' => $this->nullableMoney($productSupplier->last_purchase_price),
                    'average_purchase_price' => $productSupplier->average_purchase_price,
                    'average_purchase_price_label' => $this->nullableMoney($productSupplier->average_purchase_price),
                    'lowest_purchase_price' => $productSupplier->lowest_purchase_price,
                    'lowest_purchase_price_label' => $this->nullableMoney($productSupplier->lowest_purchase_price),
                    'last_purchase_date' => $productSupplier->last_purchase_date?->toDateString(),
                    'last_purchase_date_label' => date_id($productSupplier->last_purchase_date),
                    'lead_time_days' => $productSupplier->lead_time_days,
                    'is_favorite' => $productSupplier->is_favorite,
                    'priority_score' => $productSupplier->priority_score,
                    'status' => $productSupplier->status,
                ])
                ->values(),
        ]);
    }

    public function priceHistory(Medicine $medicine): JsonResponse
    {
        Gate::authorize('viewAny', PurchaseOrder::class);

        return response()->json([
            'data' => ProductPriceHistory::query()
                ->with([
                    'supplier:id,code,name',
                    'purchaseOrder:id,purchase_number',
                    'changer:id,name',
                ])
                ->where('medicine_id', $medicine->id)
                ->whereNotNull('purchase_order_id')
                ->whereNotNull('purchase_order_item_id')
                ->whereHas('purchaseOrder', fn ($query) => $query->whereIn('status', PurchaseStatus::receivedValues()))
                ->latest('effective_date')
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (ProductPriceHistory $history): array => [
                    'id' => $history->id,
                    'supplier_id' => $history->supplier_id,
                    'supplier_name' => $history->supplier?->name,
                    'supplier_code' => $history->supplier?->code,
                    'purchase_number' => $history->purchaseOrder?->purchase_number,
                    'old_purchase_price' => $history->old_purchase_price,
                    'old_purchase_price_label' => $this->nullableMoney($history->old_purchase_price),
                    'new_purchase_price' => $history->new_purchase_price,
                    'new_purchase_price_label' => $this->nullableMoney($history->new_purchase_price),
                    'recommended_selling_price' => $history->recommended_selling_price,
                    'recommended_selling_price_label' => $this->nullableMoney($history->recommended_selling_price),
                    'effective_date' => $history->effective_date?->toDateString(),
                    'effective_date_label' => date_id($history->effective_date),
                    'changed_by_name' => $history->changer?->name,
                    'change_notes' => $history->change_notes,
                ])
                ->values(),
        ]);
    }

    public function taxPreview(Request $request, TaxEngine $taxEngine): JsonResponse
    {
        Gate::authorize('viewAny', PurchaseOrder::class);

        $validated = $request->validate([
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('status', SupplierStatus::Active->value)->whereNull('deleted_at')],
            'admin_fee' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'paid_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'cash_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'bank_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'credit_note_usage_mode' => ['nullable', 'string', 'in:none,all,partial'],
            'credit_note_usage_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'items' => ['nullable', 'array'],
            'items.*.row_index' => ['required_with:items', 'integer', 'min:0'],
            'items.*.medicine_id' => ['nullable', 'integer', Rule::exists('medicines', 'id')->where('status', MedicineStatus::Active->value)->whereNull('deleted_at')],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $supplier = filled($validated['supplier_id'] ?? null)
            ? Supplier::query()->find((int) $validated['supplier_id'])
            : null;
        $medicineIds = collect($validated['items'] ?? [])->pluck('medicine_id')->filter()->unique()->values();
        $medicines = Medicine::query()
            ->whereIn('id', $medicineIds)
            ->get()
            ->keyBy('id');
        $totals = [
            'subtotal' => 0.0,
            'discount_total' => 0.0,
            'tax_base_total' => 0.0,
            'tax_total' => 0.0,
            'item_total' => 0.0,
            'total_qty' => 0.0,
        ];
        $lines = [];

        foreach ($validated['items'] ?? [] as $item) {
            $medicine = $medicines->get((int) ($item['medicine_id'] ?? 0));
            $quantity = round((float) ($item['quantity'] ?? 0), 2);
            $unitPrice = round((float) ($item['unit_price'] ?? 0), 2);
            $discountPercent = round((float) ($item['discount_percent'] ?? 0), 2);
            $subtotal = round($quantity * $unitPrice, 2);
            $discountAmount = round($subtotal * ($discountPercent / 100), 2);
            $amountAfterDiscount = max(round($subtotal - $discountAmount, 2), 0);
            $tax = $medicine instanceof Medicine && $supplier instanceof Supplier
                ? $taxEngine->purchaseLine($medicine, $supplier, $amountAfterDiscount)
                : $taxEngine->calculate($amountAfterDiscount, 0, TaxEngine::MODE_NONE);

            $totals['subtotal'] += $subtotal;
            $totals['discount_total'] += $discountAmount;
            $totals['tax_base_total'] += $tax['tax_base'];
            $totals['tax_total'] += $tax['tax_amount'];
            $totals['item_total'] += $tax['line_total'];
            $totals['total_qty'] += $quantity;
            $lines[] = [
                'row_index' => (int) $item['row_index'],
                'subtotal' => $subtotal,
                'subtotal_label' => $this->money($subtotal),
                'discount_amount' => $discountAmount,
                'discount_amount_label' => $this->money($discountAmount),
                'tax_base' => $tax['tax_base'],
                'tax_base_label' => $this->money($tax['tax_base']),
                'tax_percent' => $tax['tax_percent'],
                'tax_mode' => $tax['tax_mode'],
                'tax_amount' => $tax['tax_amount'],
                'tax_amount_label' => $this->money($tax['tax_amount']),
                'line_total' => $tax['line_total'],
                'line_total_label' => $this->money($tax['line_total']),
                'tax_info' => $tax['tax_mode'] === TaxEngine::MODE_NONE ? 'Non Tax' : 'PPN '.number($tax['tax_percent'], 2).'% - '.$this->taxModeLabel($tax['tax_mode']),
            ];
        }

        $adminFee = round((float) ($validated['admin_fee'] ?? 0), 2);
        $shippingCost = round((float) ($validated['shipping_cost'] ?? 0), 2);
        $grandTotal = round($totals['item_total'] + $adminFee + $shippingCost, 2);
        $cashAmount = round((float) ($validated['cash_amount'] ?? 0), 2);
        $bankAmount = round((float) ($validated['bank_amount'] ?? 0), 2);
        $creditNoteAmount = (string) ($validated['credit_note_usage_mode'] ?? 'none') === 'none'
            ? 0
            : round((float) ($validated['credit_note_usage_amount'] ?? 0), 2);
        $allocation = round($cashAmount + $bankAmount, 2);
        $paidAmount = ($allocation > 0 ? $allocation : round((float) ($validated['paid_amount'] ?? 0), 2)) + $creditNoteAmount;
        $paidAmount = min($paidAmount, $grandTotal);
        $outstanding = max(round($grandTotal - $paidAmount, 2), 0);

        return response()->json([
            'data' => [
                'items' => $lines,
                'item_count' => count($lines),
                'total_qty' => round($totals['total_qty'], 2),
                'total_qty_label' => number($totals['total_qty'], 2),
                'subtotal' => round($totals['subtotal'], 2),
                'subtotal_label' => $this->money($totals['subtotal']),
                'discount_total' => round($totals['discount_total'], 2),
                'discount_total_label' => $this->money($totals['discount_total']),
                'tax_base_total' => round($totals['tax_base_total'], 4),
                'tax_base_total_label' => $this->money($totals['tax_base_total']),
                'tax_total' => round($totals['tax_total'], 4),
                'tax_total_label' => $this->money($totals['tax_total']),
                'item_total' => round($totals['item_total'], 2),
                'item_total_label' => $this->money($totals['item_total']),
                'admin_fee' => $adminFee,
                'admin_fee_label' => $this->money($adminFee),
                'shipping_cost' => $shippingCost,
                'shipping_cost_label' => $this->money($shippingCost),
                'grand_total' => $grandTotal,
                'grand_total_label' => $this->money($grandTotal),
                'paid_amount' => $paidAmount,
                'paid_amount_label' => $this->money($paidAmount),
                'cash_amount' => $cashAmount,
                'cash_amount_label' => $this->money($cashAmount),
                'bank_amount' => $bankAmount,
                'bank_amount_label' => $this->money($bankAmount),
                'credit_note_amount' => $creditNoteAmount,
                'credit_note_amount_label' => $this->money($creditNoteAmount),
                'outstanding_amount' => $outstanding,
                'outstanding_amount_label' => $this->money($outstanding),
                'payment_status_label' => $paidAmount <= 0 ? 'Belum Bayar' : ($paidAmount >= $grandTotal ? 'Lunas' : 'Sebagian'),
            ],
        ]);
    }

    public function store(StorePurchaseRequest $request, PurchaseService $purchaseService, PurchaseRequestService $purchaseRequestService, TransactionRetry $transactionRetry): JsonResponse
    {
        $purchase = $transactionRetry->run(function () use ($request, $purchaseService, $purchaseRequestService): PurchaseOrder {
            $data = $request->validated();
            $purchaseRequest = null;

            if (($data['source_mode'] ?? 'manual') === 'purchase_request') {
                $purchaseRequest = PurchaseRequest::query()
                    ->with('items')
                    ->lockForUpdate()
                    ->findOrFail((int) $data['purchase_request_id']);
                Gate::authorize('view', $purchaseRequest);

                if (! $purchaseRequest->canConvert()) {
                    throw ValidationException::withMessages([
                        'purchase_request_id' => 'Purchase Request harus berstatus Disetujui dan belum pernah dibuatkan Purchase Order.',
                    ]);
                }

                $data = $this->mergePurchaseRequestSource($data, $purchaseRequest);
            }

            unset($data['source_mode'], $data['purchase_request_id']);
            $purchase = $purchaseService->create($data, $request->user());

            if ($purchaseRequest instanceof PurchaseRequest) {
                $purchaseRequestService->convertToPurchaseOrder($purchaseRequest, $purchase, $request->user());
            }

            return $purchase->refresh();
        }, 'purchase_number');

        return response()->json([
            'message' => $purchase->purchaseRequest()->exists()
                ? 'Draft Purchase Order berhasil dibuat dari Purchase Request.'
                : 'Draft pembelian berhasil dibuat.',
            'data' => $this->payload($purchase),
        ], 201);
    }

    public function show(PurchaseOrder $purchase, ReportService $reportService): JsonResponse
    {
        Gate::authorize('view', $purchase);
        $reportService->markGenerated('goods-receiving.report', request()->user());

        return response()->json([
            'data' => $this->payload($purchase->load([
                'branch',
                'supplier',
                'procurementLetter',
                'creator',
                'receiver',
                'items.medicine.unit',
                'items.unit',
                'items.stock',
                'items.goodsReceiptItems.returnItems.returnOrder',
                'goodsReceipts.items.medicine',
                'goodsReceipts.items.returnItems.returnOrder',
                'goodsReceipts.receiver',
                'returnOrders.items',
                'statusHistories.user',
                'purchaseRequest.branch',
                'purchaseRequest.warehouse',
                'purchaseRequest.requester',
                'purchaseRequest.items.medicine',
                'purchaseRequest.items.unit',
                'creditNotes',
            ])),
        ]);
    }

    public function update(UpdatePurchaseRequest $request, PurchaseOrder $purchase, PurchaseService $purchaseService): JsonResponse
    {
        $data = $request->validated();
        $purchaseRequest = $purchase->purchaseRequest()->with('items')->first();

        if ($purchaseRequest instanceof PurchaseRequest) {
            $data = $this->mergePurchaseRequestSource($data, $purchaseRequest);
        }

        $purchase = $purchaseService->update($purchase, $data, $request->user());

        return response()->json([
            'message' => 'Draft pembelian berhasil diperbarui.',
            'data' => $this->payload($purchase),
        ]);
    }

    public function receive(ReceivePurchaseRequest $request, PurchaseOrder $purchase, PurchaseService $purchaseService): JsonResponse
    {
        $attachments = $request->file('attachments', []);
        $attachments = is_array($attachments) ? $attachments : ($attachments !== null ? [$attachments] : []);
        $purchase = $purchaseService->receive(
            $purchase,
            $request->validated(),
            $request->user(),
            $attachments
        );

        return response()->json([
            'message' => 'Pembelian berhasil diterima dan stok diperbarui.',
            'data' => $this->payload($purchase),
        ]);
    }

    public function supplierReturnShortcut(Request $request, PurchaseOrder $purchase, PurchaseService $purchaseService): JsonResponse
    {
        Gate::authorize('view', $purchase);
        Gate::authorize('create', ReturnOrder::class);

        return response()->json([
            'message' => 'Shortcut supplier return dari selisih over delivery siap digunakan.',
            'data' => [
                'url' => route('returns.index'),
                'prefill' => $purchaseService->supplierReturnShortcut($purchase, $request->user()),
            ],
        ]);
    }

    public function submit(Request $request, PurchaseOrder $purchase, PurchaseService $purchaseService): JsonResponse
    {
        Gate::authorize('update', $purchase);

        $purchase = $purchaseService->submit($purchase, $request->user(), $this->workflowNotes($request));

        return response()->json([
            'message' => 'Pembelian berhasil disubmit.',
            'data' => $this->payload($purchase),
        ]);
    }

    public function approve(Request $request, PurchaseOrder $purchase, PurchaseService $purchaseService): JsonResponse
    {
        Gate::authorize('approve', $purchase);

        $purchase = $purchaseService->approve($purchase, $request->user(), $this->workflowNotes($request));

        return response()->json([
            'message' => 'Pembelian berhasil di-approve.',
            'data' => $this->payload($purchase),
        ]);
    }

    public function markOrdered(Request $request, PurchaseOrder $purchase, PurchaseService $purchaseService): JsonResponse
    {
        Gate::authorize('update', $purchase);

        $purchase = $purchaseService->markOrdered($purchase, $request->user(), $this->workflowNotes($request));

        return response()->json([
            'message' => 'Pembelian berhasil ditandai ordered.',
            'data' => $this->payload($purchase),
        ]);
    }

    public function close(Request $request, PurchaseOrder $purchase, PurchaseService $purchaseService): JsonResponse
    {
        Gate::authorize('update', $purchase);

        $purchase = $purchaseService->close($purchase, $request->user(), $this->workflowNotes($request));

        return response()->json([
            'message' => 'Pembelian berhasil ditutup.',
            'data' => $this->payload($purchase),
        ]);
    }

    public function verifyReconciliation(Request $request, PurchaseOrder $purchase, PurchaseService $purchaseService): JsonResponse
    {
        Gate::authorize('view', $purchase);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        return response()->json([
            'message' => 'Rekonsiliasi procurement berhasil diverifikasi.',
            'data' => $purchaseService->verifyReconciliation($purchase, $request->user(), $validated['notes'] ?? null),
        ]);
    }

    public function destroy(PurchaseOrder $purchase, PurchaseService $purchaseService): JsonResponse
    {
        Gate::authorize('delete', $purchase);

        $purchaseService->cancel($purchase, request()->user(), request()->string('notes')->toString() ?: null);

        return response()->json([
            'message' => 'Pembelian berhasil dibatalkan.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PurchaseOrder $purchase): array
    {
        $purchase->loadMissing([
            'items.medicine.unit',
            'items.unit',
            'items.goodsReceiptItems.returnItems.returnOrder',
            'goodsReceipts.items.medicine',
            'goodsReceipts.items.returnItems.returnOrder',
            'goodsReceipts.receiver',
            'returnOrders.items',
            'purchaseRequest.branch',
            'purchaseRequest.warehouse',
            'purchaseRequest.requester',
            'purchaseRequest.items.medicine',
            'purchaseRequest.items.unit',
            'creditNotes',
        ]);
        $defaultProcurementLetterId = $purchase->procurement_letter_id ?? $this->defaultProcurementLetterId($purchase);
        $effectiveProcurementLetter = $purchase->procurementLetter
            ?? ($defaultProcurementLetterId !== null ? ProcurementLetter::query()->find($defaultProcurementLetterId) : null);
        $supplierSnapshot = $purchase->supplier instanceof Supplier
            ? app(SupplierService::class)->procurementSnapshot($purchase->supplier)
            : [];
        $auditQuery = AuditLog::query()
            ->where('auditable_type', PurchaseOrder::class)
            ->where('auditable_id', $purchase->id);
        $auditCount = (clone $auditQuery)->count();
        $auditLogs = $auditQuery
            ->with('user:id,name')
            ->latest('created_at')
            ->latest('id')
            ->limit(50)
            ->get();
        $purchaseRequestPayload = $purchase->purchaseRequest instanceof PurchaseRequest
            ? $this->purchaseRequestOptionPayload($purchase->purchaseRequest)
            : null;
        $procurementLetterType = $purchase->procurement_letter_type;

        return [
            'id' => $purchase->id,
            'branch_id' => $purchase->branch_id,
            'branch_name' => $purchase->branch?->name,
            'branch_code' => $purchase->branch?->code,
            'supplier_id' => $purchase->supplier_id,
            'supplier_name' => $purchase->supplier?->name,
            'supplier_code' => $purchase->supplier?->code,
            'supplier_snapshot' => $supplierSnapshot,
            'purchase_request' => $purchaseRequestPayload,
            'procurement_letter_id' => $purchase->procurement_letter_id,
            'procurement_letter_code' => $effectiveProcurementLetter?->code,
            'procurement_letter_name' => $effectiveProcurementLetter?->name,
            'procurement_letter_label' => $effectiveProcurementLetter
                ? $effectiveProcurementLetter->code.' - '.$effectiveProcurementLetter->name
                : '-',
            'procurement_letter_type' => $procurementLetterType?->value,
            'procurement_letter_type_label' => $procurementLetterType?->label() ?? 'Belum dipilih',
            'procurement_letter_type_short_label' => $procurementLetterType?->shortLabel() ?? 'BELUM DIPILIH',
            'procurement_letter_type_tone' => $procurementLetterType?->badgeTone() ?? 'gray',
            'procurement_letter_type_warning' => app(ProcurementLetterTypeAdvisor::class)->warning($purchase),
            'default_procurement_letter_id' => $defaultProcurementLetterId,
            'purchase_number' => $purchase->purchase_number,
            'supplier_invoice_number' => $purchase->supplier_invoice_number,
            'delivery_note_number' => $purchase->delivery_note_number,
            'purchase_date' => $purchase->purchase_date?->toDateString(),
            'purchase_date_label' => date_id($purchase->purchase_date),
            'invoice_date' => $purchase->invoice_date?->toDateString(),
            'invoice_date_label' => date_id($purchase->invoice_date),
            'received_date' => $purchase->received_date?->toDateString(),
            'received_date_label' => date_id($purchase->received_date),
            'due_date' => $purchase->due_date?->toDateString(),
            'due_date_label' => date_id($purchase->due_date),
            'salesman_name' => $purchase->salesman_name,
            'order_method' => $purchase->order_method ?: 'sales_visit',
            'order_method_label' => $this->procurementOrderMethodLabel($purchase->order_method),
            'received_at' => $this->dateTimeValue($purchase->received_at),
            'subtotal' => $purchase->subtotal,
            'subtotal_label' => $this->money($purchase->subtotal),
            'discount_total' => $purchase->discount_total,
            'discount_total_label' => $this->money($purchase->discount_total),
            'tax_base_total' => $this->decimalValue($this->taxBaseTotal($purchase)),
            'tax_base_total_label' => $this->money($this->taxBaseTotal($purchase)),
            'tax_total' => $purchase->tax_total,
            'tax_total_label' => $this->money($purchase->tax_total),
            'admin_fee' => $purchase->admin_fee,
            'admin_fee_label' => $this->money($purchase->admin_fee),
            'shipping_cost' => $purchase->shipping_cost,
            'shipping_cost_label' => $this->money($purchase->shipping_cost),
            'grand_total' => $purchase->grand_total,
            'grand_total_label' => $this->money($purchase->grand_total),
            'payment_method' => $purchase->payment_method,
            'payment_method_label' => $this->purchasePaymentMethodLabel($purchase->payment_method),
            'payment_status' => $purchase->payment_status,
            'payment_status_label' => $this->purchasePaymentStatusLabel($purchase->payment_status),
            'paid_amount' => $purchase->paid_amount,
            'paid_amount_label' => $this->money($purchase->paid_amount),
            'cash_amount' => $purchase->cash_amount,
            'cash_amount_label' => $this->money($purchase->cash_amount),
            'bank_amount' => $purchase->bank_amount,
            'bank_amount_label' => $this->money($purchase->bank_amount),
            'credit_note_amount' => $purchase->credit_note_amount,
            'credit_note_amount_label' => $this->money($purchase->credit_note_amount),
            'credit_note_usage' => $purchase->credit_note_usage ?? [],
            'payment_reference_number' => $purchase->payment_reference_number,
            'status' => $purchase->status->value,
            'status_label' => $purchase->status->label(),
            'workflow_timeline' => $this->workflowTimeline($purchase),
            'procurement_timeline' => $this->procurementTimeline($purchase),
            'status_histories' => $this->statusHistoryPayload($purchase),
            'receive_summary' => $this->receiveSummaryPayload($purchase),
            'goods_receipts' => $this->goodsReceiptPayload($purchase),
            'supplier_returns' => $this->supplierReturnPayload($purchase),
            'reconciliation' => app(PurchaseService::class)->reconciliation($purchase),
            'procurement_summary' => [
                'purchase_request_label' => $purchaseRequestPayload['request_number'] ?? 'PO Manual',
                'goods_receipt_count' => $purchase->goodsReceipts->count(),
                'goods_receipt_quantity_label' => number($purchase->goodsReceipts->sum('total_received_qty'), 2),
                'supplier_invoice_label' => $purchase->supplier_invoice_number ?: 'Belum Dicatat',
                'supplier_return_count' => $purchase->returnOrders->count(),
                'credit_note_count' => $purchase->creditNotes->count(),
                'credit_note_amount_label' => currency($purchase->creditNotes->sum('initial_amount')),
                'audit_count' => $auditCount,
                'status_label' => $purchase->status->label(),
            ],
            'audit_logs' => $auditLogs->map(fn (AuditLog $audit): array => [
                'id' => $audit->id,
                'event' => $audit->event,
                'action' => $audit->action,
                'description' => $audit->description,
                'user_name' => $audit->user?->name ?? 'System',
                'created_at' => datetime_id($audit->created_at),
            ])->values(),
            'created_by_name' => $purchase->creator?->name,
            'received_by_name' => $purchase->receiver?->name,
            'notes' => $purchase->notes,
            'items' => $purchase->items->map(function (PurchaseOrderItem $item): array {
                $returnedQuantity = $this->returnedQuantityForPurchaseItem($item);
                $receivedQuantity = (float) $item->received_quantity;
                $netReceiveQuantity = max(round($receivedQuantity - $returnedQuantity, 2), 0);
                $outstandingQuantity = max(round((float) $item->quantity - $netReceiveQuantity, 2), 0);
                $overReceiveQuantity = max(round($netReceiveQuantity - (float) $item->quantity, 2), 0);
                $deliveryStatus = $this->deliveryStatus((float) $item->quantity, $receivedQuantity, $returnedQuantity);

                return [
                    'id' => $item->id,
                    'medicine_id' => $item->medicine_id,
                    'medicine_name' => $item->medicine?->name,
                    'medicine_barcode' => $item->medicine?->barcode,
                    'unit_id' => $item->unit_id,
                    'unit_symbol' => $item->unit?->symbol ?? $item->medicine?->unit?->symbol,
                    'conversion_factor' => $item->conversion_factor,
                    'base_quantity' => $item->base_quantity,
                    'base_received_quantity' => $item->base_received_quantity,
                    'batch_number' => $item->batch_number,
                    'expired_at' => $item->expired_at?->toDateString(),
                    'expired_at_label' => date_id($item->expired_at),
                    'quantity' => $item->quantity,
                    'quantity_label' => number($item->quantity, 2),
                    'received_quantity' => $item->received_quantity,
                    'received_quantity_label' => number($item->received_quantity, 2),
                    'returned_quantity' => $returnedQuantity,
                    'returned_quantity_label' => number($returnedQuantity, 2),
                    'net_received_quantity' => $netReceiveQuantity,
                    'net_received_quantity_label' => number($netReceiveQuantity, 2),
                    'outstanding_quantity' => $outstandingQuantity,
                    'outstanding_quantity_label' => number($outstandingQuantity, 2),
                    'over_receive_quantity' => $overReceiveQuantity,
                    'over_receive_quantity_label' => number($overReceiveQuantity, 2),
                    'delivery_status' => $deliveryStatus,
                    'delivery_status_label' => $this->deliveryStatusLabel($deliveryStatus),
                    'returnable_quantity' => max(round($receivedQuantity - $returnedQuantity, 2), 0),
                    'returnable_quantity_label' => number(max(round($receivedQuantity - $returnedQuantity, 2), 0), 2),
                    'remaining_quantity' => $this->remainingQuantity($item),
                    'remaining_quantity_label' => number($this->remainingQuantity($item), 2),
                    'unit_price' => $item->unit_price,
                    'unit_price_label' => $this->money($item->unit_price),
                    'discount_percent' => $item->discount_percent,
                    'discount_amount_label' => $this->money($item->discount_amount),
                    'tax_base' => $item->tax_base,
                    'tax_base_label' => $this->money($item->tax_base),
                    'tax_percent' => $item->tax_percent,
                    'tax_mode' => $item->tax_mode,
                    'tax_amount_label' => $this->money($item->tax_amount),
                    'line_total' => $item->line_total,
                    'line_total_label' => $this->money($item->line_total),
                    'notes' => $item->notes,
                ];
            })->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function purchaseRequestOptionPayload(PurchaseRequest $purchaseRequest): array
    {
        $purchaseRequest->loadMissing([
            'branch:id,code,name',
            'warehouse:id,code,name',
            'requester:id,name',
            'items.medicine:id,code,name,product_type,medicine_unit_id,purchase_unit_id,uses_batch,uses_expiry',
            'items.unit:id,name,symbol',
        ]);

        return [
            'id' => $purchaseRequest->id,
            'request_number' => $purchaseRequest->request_number,
            'request_date' => $purchaseRequest->request_date?->toDateString(),
            'request_date_label' => date_id($purchaseRequest->request_date),
            'status' => $purchaseRequest->status->value,
            'status_label' => $purchaseRequest->status->label(),
            'requester_name' => $purchaseRequest->requester?->name ?? '-',
            'branch_id' => $purchaseRequest->branch_id,
            'branch_name' => $purchaseRequest->branch?->name ?? '-',
            'branch_code' => $purchaseRequest->branch?->code,
            'warehouse_id' => $purchaseRequest->warehouse_id,
            'warehouse_name' => $purchaseRequest->warehouse?->name ?? '-',
            'warehouse_code' => $purchaseRequest->warehouse?->code,
            'priority' => $purchaseRequest->priority->value,
            'priority_label' => $purchaseRequest->priority->label(),
            'estimated_needed_date' => $purchaseRequest->estimated_needed_date?->toDateString(),
            'estimated_needed_date_label' => date_id($purchaseRequest->estimated_needed_date),
            'product_count' => $purchaseRequest->product_count,
            'total_quantity' => (float) $purchaseRequest->total_quantity,
            'total_quantity_label' => number($purchaseRequest->total_quantity, 2),
            'notes' => $purchaseRequest->notes,
            'detail_url' => route('purchase-requests.index', ['purchase_request_id' => $purchaseRequest->id]),
            'items' => $purchaseRequest->items->map(fn ($item): array => [
                'medicine_id' => $item->medicine_id,
                'medicine_name' => $item->medicine?->name,
                'medicine_code' => $item->medicine?->code,
                'unit_id' => $item->unit_id ?: $item->medicine?->purchase_unit_id ?: $item->medicine?->medicine_unit_id,
                'unit_symbol' => $item->unit?->symbol,
                'quantity' => (float) $item->requested_quantity,
                'unit_price' => (float) $item->last_purchase_price_snapshot,
                'discount_percent' => 0,
                'batch_number' => '',
                'expired_at' => null,
                'notes' => $item->notes,
            ])->values()->all(),
        ];
    }

    /**
     * Keep PR structural data authoritative while retaining PO commercial input.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mergePurchaseRequestSource(array $data, PurchaseRequest $purchaseRequest): array
    {
        $purchaseRequest->loadMissing('items');
        $commercialItems = collect($data['items'] ?? [])->keyBy(fn (array $item): int => (int) ($item['medicine_id'] ?? 0));

        $data['branch_id'] = $purchaseRequest->branch_id;
        $data['notes'] = filled($data['notes'] ?? null) ? $data['notes'] : $purchaseRequest->notes;
        $data['items'] = $purchaseRequest->items
            ->map(function ($sourceItem) use ($commercialItems): array {
                $commercial = (array) ($commercialItems->get((int) $sourceItem->medicine_id) ?? []);

                return [
                    'medicine_id' => $sourceItem->medicine_id,
                    'unit_id' => $sourceItem->unit_id ?: ($commercial['unit_id'] ?? null),
                    'batch_number' => $commercial['batch_number'] ?? null,
                    'expired_at' => $commercial['expired_at'] ?? null,
                    'quantity' => (float) $sourceItem->requested_quantity,
                    'unit_price' => (float) ($commercial['unit_price'] ?? $sourceItem->last_purchase_price_snapshot),
                    'discount_percent' => (float) ($commercial['discount_percent'] ?? 0),
                    'notes' => $sourceItem->notes,
                ];
            })
            ->values()
            ->all();

        return $data;
    }

    /** @return array<int, array<string, mixed>> */
    private function procurementTimeline(PurchaseOrder $purchase): array
    {
        $purchase->loadMissing(['statusHistories.user', 'goodsReceipts.receiver']);
        $histories = $purchase->statusHistories->sortBy('changed_at')->values();
        $historyFor = fn (array $statuses) => $histories->first(fn ($history): bool => in_array($history->to_status, $statuses, true));
        $created = $historyFor([PurchaseStatus::Draft->value]);
        $submitted = $historyFor([PurchaseStatus::Submitted->value]);
        $approved = $historyFor([PurchaseStatus::Approved->value]);
        $completed = $historyFor([
            PurchaseStatus::FullyReceived->value,
            PurchaseStatus::Received->value,
            PurchaseStatus::Closed->value,
        ]);
        $receipt = $purchase->goodsReceipts->sortBy('receipt_date')->first();
        $invoiceNumber = $purchase->supplier_invoice_number
            ?: $purchase->goodsReceipts->pluck('supplier_invoice_number')->filter()->first();
        $invoiceReached = filled($invoiceNumber);
        $invoiceStageReached = $invoiceReached && $receipt !== null;
        $completedReached = $purchase->status->isReceivedEquivalent() || $purchase->status === PurchaseStatus::Closed;
        $currentKey = match (true) {
            $completedReached => 'completed',
            $invoiceStageReached => 'supplier_invoice',
            $receipt !== null => 'goods_receiving',
            $approved !== null => 'approved',
            $submitted !== null => 'waiting_approval',
            default => 'created',
        };
        $stages = [
            [
                'key' => 'created',
                'label' => 'Purchase Order Dibuat',
                'reached' => true,
                'date' => $created?->changed_at ? datetime_id($created->changed_at) : datetime_id($purchase->created_at),
                'user_name' => $created?->user?->name ?? $purchase->creator?->name,
                'notes' => $created?->notes ?: 'Draft Purchase Order dibuat.',
            ],
            [
                'key' => 'waiting_approval',
                'label' => 'Menunggu Persetujuan',
                'reached' => $submitted !== null,
                'date' => $submitted?->changed_at ? datetime_id($submitted->changed_at) : null,
                'user_name' => $submitted?->user?->name,
                'notes' => $submitted?->notes ?: 'Belum diajukan untuk persetujuan.',
            ],
            [
                'key' => 'approved',
                'label' => 'Disetujui',
                'reached' => $approved !== null,
                'date' => $approved?->changed_at ? datetime_id($approved->changed_at) : null,
                'user_name' => $approved?->user?->name,
                'notes' => $approved?->notes ?: 'Belum disetujui.',
            ],
            [
                'key' => 'goods_receiving',
                'label' => 'Goods Receiving',
                'reached' => $receipt !== null,
                'date' => $receipt?->receipt_date ? date_id($receipt->receipt_date) : null,
                'user_name' => $receipt?->receiver?->name,
                'notes' => $receipt ? 'Penerimaan '.$receipt->receipt_number.' telah dicatat.' : 'Barang belum diterima.',
            ],
            [
                'key' => 'supplier_invoice',
                'label' => 'Invoice Supplier',
                'reached' => $invoiceStageReached,
                'date' => $invoiceStageReached ? date_id($purchase->invoice_date) : null,
                'user_name' => $invoiceStageReached ? $purchase->creator?->name : null,
                'notes' => match (true) {
                    $invoiceStageReached => 'Invoice '.$invoiceNumber.' telah direferensikan.',
                    $invoiceReached => 'Invoice '.$invoiceNumber.' telah direferensikan dan menunggu Goods Receiving.',
                    default => 'Invoice supplier belum dicatat.',
                },
            ],
            [
                'key' => 'completed',
                'label' => 'Selesai',
                'reached' => $completedReached,
                'date' => $completed?->changed_at ? datetime_id($completed->changed_at) : null,
                'user_name' => $completed?->user?->name,
                'notes' => $completedReached ? 'Proses penerimaan Purchase Order telah selesai.' : 'Proses procurement belum selesai.',
            ],
        ];

        return collect($stages)
            ->map(function (array $stage) use ($currentKey): array {
                $stage['is_active'] = $stage['key'] === $currentKey;
                $stage['is_completed'] = $stage['reached'] && ! $stage['is_active'];
                $stage['is_pending'] = ! $stage['reached'];

                return $stage;
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function receiveSummaryPayload(PurchaseOrder $purchase): array
    {
        $purchase->loadMissing(['items.goodsReceiptItems.returnItems.returnOrder', 'goodsReceipts']);
        $totalOrdered = round($purchase->items->sum(fn (PurchaseOrderItem $item): float => (float) $item->quantity), 2);
        $totalReceived = round($purchase->items->sum(fn (PurchaseOrderItem $item): float => (float) $item->received_quantity), 2);
        $totalReturned = round($purchase->items->sum(fn (PurchaseOrderItem $item): float => $this->returnedQuantityForPurchaseItem($item)), 2);
        $totalNetReceive = max(round($totalReceived - $totalReturned, 2), 0);
        $totalRemaining = max(round($totalOrdered - $totalNetReceive, 2), 0);
        $totalOverReceive = max(round($totalNetReceive - $totalOrdered, 2), 0);
        $totalDifference = round($totalNetReceive - $totalOrdered, 2);
        $deliveryStatus = $this->deliveryStatus($totalOrdered, $totalReceived, $totalReturned);

        return [
            'total_item' => $purchase->items->count(),
            'total_qty' => $totalOrdered,
            'total_qty_label' => number($totalOrdered, 2),
            'total_qty_received' => $totalReceived,
            'total_qty_received_label' => number($totalReceived, 2),
            'total_qty_returned' => $totalReturned,
            'total_qty_returned_label' => number($totalReturned, 2),
            'total_qty_net_receive' => $totalNetReceive,
            'total_qty_net_receive_label' => number($totalNetReceive, 2),
            'total_qty_remaining' => $totalRemaining,
            'total_qty_remaining_label' => number($totalRemaining, 2),
            'total_qty_outstanding' => $totalRemaining,
            'total_qty_outstanding_label' => number($totalRemaining, 2),
            'total_qty_over_receive' => $totalOverReceive,
            'total_qty_over_receive_label' => number($totalOverReceive, 2),
            'total_qty_difference' => $totalDifference,
            'total_qty_difference_label' => number($totalDifference, 2),
            'delivery_status' => $deliveryStatus,
            'delivery_status_label' => $this->deliveryStatusLabel($deliveryStatus),
            'delivery_warnings' => $this->deliveryWarnings($deliveryStatus),
            'can_create_supplier_return' => $totalOverReceive > 0,
            'receipt_count' => $purchase->goodsReceipts->count(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function goodsReceiptPayload(PurchaseOrder $purchase): array
    {
        $purchase->loadMissing(['goodsReceipts.items.medicine', 'goodsReceipts.items.returnItems.returnOrder', 'goodsReceipts.receiver']);

        return $purchase->goodsReceipts
            ->map(function (GoodsReceipt $receipt): array {
                $returnedQuantity = $receipt->items->sum(fn (GoodsReceiptItem $item): float => $this->returnedQuantityForGoodsReceiptItem($item));
                $netReceiveQuantity = max(round((float) $receipt->total_received_qty - $returnedQuantity, 2), 0);
                $afterReceiveQuantity = round((float) $receipt->total_previous_received_qty + $netReceiveQuantity, 2);
                $deliveryStatus = (string) data_get($receipt->verification_checklist, 'delivery_exception_status', $this->deliveryStatus(
                    (float) $receipt->total_ordered_qty,
                    (float) $receipt->total_previous_received_qty + (float) $receipt->total_received_qty,
                    $returnedQuantity
                ));

                return [
                    'id' => $receipt->id,
                    'receipt_number' => $receipt->receipt_number,
                    'receipt_date' => $receipt->receipt_date?->toDateString(),
                    'receipt_date_label' => date_id($receipt->receipt_date),
                    'supplier_invoice_number' => $receipt->supplier_invoice_number,
                    'delivery_note_number' => $receipt->delivery_note_number,
                    'received_by_name' => $receipt->receiver?->name,
                    'total_ordered_qty' => $receipt->total_ordered_qty,
                    'total_ordered_qty_label' => number($receipt->total_ordered_qty, 2),
                    'total_previous_received_qty' => $receipt->total_previous_received_qty,
                    'total_previous_received_qty_label' => number($receipt->total_previous_received_qty, 2),
                    'total_received_qty' => $receipt->total_received_qty,
                    'total_received_qty_label' => number($receipt->total_received_qty, 2),
                    'total_returned_qty' => round($returnedQuantity, 2),
                    'total_returned_qty_label' => number($returnedQuantity, 2),
                    'total_net_receive_qty' => $netReceiveQuantity,
                    'total_net_receive_qty_label' => number($netReceiveQuantity, 2),
                    'total_returnable_qty' => max(round((float) $receipt->total_received_qty - $returnedQuantity, 2), 0),
                    'total_returnable_qty_label' => number(max(round((float) $receipt->total_received_qty - $returnedQuantity, 2), 0), 2),
                    'total_remaining_qty' => $receipt->total_remaining_qty,
                    'total_remaining_qty_label' => number($receipt->total_remaining_qty, 2),
                    'total_after_receive_qty' => $afterReceiveQuantity,
                    'total_after_receive_qty_label' => number($afterReceiveQuantity, 2),
                    'total_difference_qty' => round($afterReceiveQuantity - (float) $receipt->total_ordered_qty, 2),
                    'total_difference_qty_label' => number(round($afterReceiveQuantity - (float) $receipt->total_ordered_qty, 2), 2),
                    'delivery_status' => $deliveryStatus,
                    'delivery_status_label' => $this->deliveryStatusLabel($deliveryStatus),
                    'verification_checklist' => $receipt->verification_checklist ?? [],
                    'attachments' => collect($receipt->attachments ?? [])
                        ->map(fn (array $attachment, int $index): array => array_merge($attachment, [
                            'url' => route('purchases.receipts.attachments.download', [$receipt->purchase_order_id, $receipt->id, $index]),
                        ]))
                        ->values()
                        ->all(),
                    'notes' => $receipt->notes,
                    'items' => $receipt->items->map(function (GoodsReceiptItem $item): array {
                        $returnedQuantity = $this->returnedQuantityForGoodsReceiptItem($item);
                        $netReceiveQuantity = max(round((float) $item->received_quantity - $returnedQuantity, 2), 0);
                        $afterReceiveQuantity = round((float) $item->previous_received_quantity + $netReceiveQuantity, 2);
                        $deliveryStatus = $this->deliveryStatus(
                            (float) $item->ordered_quantity,
                            (float) $item->previous_received_quantity + (float) $item->received_quantity,
                            $returnedQuantity
                        );

                        return [
                            'id' => $item->id,
                            'medicine_id' => $item->medicine_id,
                            'medicine_name' => $item->medicine?->name,
                            'ordered_quantity' => $item->ordered_quantity,
                            'ordered_quantity_label' => number($item->ordered_quantity, 2),
                            'previous_received_quantity' => $item->previous_received_quantity,
                            'previous_received_quantity_label' => number($item->previous_received_quantity, 2),
                            'received_quantity' => $item->received_quantity,
                            'received_quantity_label' => number($item->received_quantity, 2),
                            'returned_quantity' => $returnedQuantity,
                            'returned_quantity_label' => number($returnedQuantity, 2),
                            'net_received_quantity' => $netReceiveQuantity,
                            'net_received_quantity_label' => number($netReceiveQuantity, 2),
                            'returnable_quantity' => max(round((float) $item->received_quantity - $returnedQuantity, 2), 0),
                            'returnable_quantity_label' => number(max(round((float) $item->received_quantity - $returnedQuantity, 2), 0), 2),
                            'remaining_quantity' => $item->remaining_quantity,
                            'remaining_quantity_label' => number($item->remaining_quantity, 2),
                            'after_receive_quantity' => $afterReceiveQuantity,
                            'after_receive_quantity_label' => number($afterReceiveQuantity, 2),
                            'over_receive_quantity' => max(round($afterReceiveQuantity - (float) $item->ordered_quantity, 2), 0),
                            'over_receive_quantity_label' => number(max(round($afterReceiveQuantity - (float) $item->ordered_quantity, 2), 0), 2),
                            'delivery_status' => $deliveryStatus,
                            'delivery_status_label' => $this->deliveryStatusLabel($deliveryStatus),
                            'batch_number' => $item->batch_number,
                            'expired_at' => $item->expired_at?->toDateString(),
                            'expired_at_label' => date_id($item->expired_at),
                            'item_condition' => $item->item_condition,
                            'item_condition_label' => $this->itemConditionLabel($item->item_condition),
                            'notes' => $item->notes,
                        ];
                    })->values(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function supplierReturnPayload(PurchaseOrder $purchase): array
    {
        $purchase->loadMissing(['returnOrders.items', 'returnOrders.goodsReceipt']);

        return $purchase->returnOrders
            ->sortByDesc('return_date')
            ->map(fn (ReturnOrder $returnOrder): array => [
                'id' => $returnOrder->id,
                'return_number' => $returnOrder->return_number,
                'return_date_label' => date_id($returnOrder->return_date),
                'goods_receipt_number' => $returnOrder->goodsReceipt?->receipt_number,
                'status' => $returnOrder->status->value,
                'status_label' => $returnOrder->status->label(),
                'item_count' => $returnOrder->items->count(),
                'quantity' => round($returnOrder->items->sum(fn (ReturnOrderItem $item): float => (float) $item->quantity), 2),
                'quantity_label' => number($returnOrder->items->sum(fn (ReturnOrderItem $item): float => (float) $item->quantity), 2),
                'subtotal_label' => $this->money($returnOrder->subtotal),
            ])
            ->values()
            ->all();
    }

    private function returnedQuantityForPurchaseItem(PurchaseOrderItem $item): float
    {
        $item->loadMissing('goodsReceiptItems.returnItems.returnOrder');

        return round($item->goodsReceiptItems->sum(fn (GoodsReceiptItem $receiptItem): float => $this->returnedQuantityForGoodsReceiptItem($receiptItem)), 2);
    }

    private function returnedQuantityForGoodsReceiptItem(GoodsReceiptItem $item): float
    {
        $item->loadMissing('returnItems.returnOrder');

        return round($item->returnItems
            ->filter(fn (ReturnOrderItem $returnItem): bool => $returnItem->returnOrder?->status?->isOpenReturnable() === true || $returnItem->returnOrder?->status === ReturnOrderStatus::Completed)
            ->sum(fn (ReturnOrderItem $returnItem): float => (float) $returnItem->quantity), 2);
    }

    private function deliveryStatus(float|string $ordered, float|string $received, float|string $returned = 0): string
    {
        $ordered = round((float) $ordered, 2);
        $received = round((float) $received, 2);
        $returned = round((float) $returned, 2);
        $netReceive = max(round($received - $returned, 2), 0);

        if ($netReceive > $ordered + 0.000001) {
            return 'over_received';
        }

        if ($netReceive + 0.000001 < $ordered && $received > 0) {
            return 'partial_receive';
        }

        if ($ordered > 0 && $netReceive + 0.000001 >= $ordered) {
            return 'completed';
        }

        return 'pending';
    }

    private function deliveryStatusLabel(string $status): string
    {
        return match ($status) {
            'over_received' => 'Diterima Lebih',
            'partial_receive' => 'Diterima Sebagian',
            'completed' => 'Diterima Penuh',
            default => 'Menunggu Penerimaan',
        };
    }

    /**
     * @return array<int, string>
     */
    private function deliveryWarnings(string $status): array
    {
        return match ($status) {
            'over_received' => ['Supplier mengirim barang melebihi Purchase Order. Silakan lakukan konfirmasi kepada supplier.'],
            'partial_receive' => ['Masih terdapat barang yang belum diterima. Purchase masih dapat diproses kembali.'],
            default => [],
        };
    }

    private function remainingQuantity(PurchaseOrderItem $item): float
    {
        return max(round((float) $item->quantity - (float) $item->received_quantity, 2), 0);
    }

    private function workflowNotes(Request $request): ?string
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        return $validated['notes'] ?? null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function workflowTimeline(PurchaseOrder $purchase): array
    {
        $currentIndex = $this->statusWorkflowIndex($purchase->status);

        return collect(PurchaseStatus::workflowTimeline())
            ->map(function (PurchaseStatus $status, int $index) use ($currentIndex, $purchase): array {
                $active = $status->workflowKey() === $purchase->status->workflowKey();

                return [
                    'status' => $status->value,
                    'label' => $status->label(),
                    'is_active' => $active,
                    'is_completed' => $currentIndex !== null && $index < $currentIndex,
                    'is_pending' => $currentIndex === null || $index > $currentIndex,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function statusHistoryPayload(PurchaseOrder $purchase): array
    {
        $purchase->loadMissing('statusHistories.user');

        return $purchase->statusHistories
            ->sortByDesc('changed_at')
            ->map(fn ($history): array => [
                'id' => $history->id,
                'from_status' => $history->from_status,
                'from_status_label' => $this->statusLabelFromValue($history->from_status),
                'to_status' => $history->to_status,
                'to_status_label' => $this->statusLabelFromValue($history->to_status),
                'action' => $history->action,
                'changed_at' => $this->dateTimeValue($history->changed_at),
                'user_name' => $history->user?->name,
                'notes' => $history->notes,
            ])
            ->values()
            ->all();
    }

    private function statusLabelFromValue(?string $status): string
    {
        if ($status === null || $status === '') {
            return '-';
        }

        return PurchaseStatus::tryFrom($status)?->label() ?? str($status)->headline()->toString();
    }

    private function statusWorkflowIndex(PurchaseStatus $status): ?int
    {
        $keys = collect(PurchaseStatus::workflowTimeline())
            ->map(fn (PurchaseStatus $item): string => $item->workflowKey())
            ->values()
            ->all();
        $index = array_search($status->workflowKey(), $keys, true);

        return $index === false ? null : (int) $index;
    }

    private function money(mixed $value): string
    {
        return currency($value);
    }

    private function nullableMoney(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        return $this->money($value);
    }

    private function taxBaseTotal(PurchaseOrder $purchase): float
    {
        if ($purchase->relationLoaded('items')) {
            return round((float) $purchase->items->sum(fn (PurchaseOrderItem $item): float => (float) $item->tax_base), 2);
        }

        return round(max((float) $purchase->subtotal - (float) $purchase->discount_total, 0), 2);
    }

    private function decimalValue(mixed $value): float
    {
        return round((float) ($value ?? 0), 2);
    }

    private function defaultProcurementLetterId(PurchaseOrder $purchase): ?int
    {
        $purchase->loadMissing('items.medicine');

        $productType = $purchase->items
            ->map(fn (PurchaseOrderItem $item): ?string => $this->productTypeValue($item->medicine?->product_type))
            ->filter()
            ->first();

        if ($productType === null) {
            return null;
        }

        return ProcurementLetter::query()
            ->where('is_active', true)
            ->whereHas('productTypes', fn ($query) => $query
                ->where('product_type', $productType)
                ->where('is_default', true))
            ->orderBy('id')
            ->value('id');
    }

    private function procurementLetterLabel(PurchaseOrder $purchase): string
    {
        $letter = $purchase->procurementLetter;

        if ($letter === null) {
            $defaultId = $this->defaultProcurementLetterId($purchase);
            $letter = $defaultId !== null ? ProcurementLetter::query()->find($defaultId) : null;
        }

        return $letter ? $letter->code.' - '.$letter->name : '-';
    }

    private function productTypeValue(mixed $productType): ?string
    {
        if ($productType instanceof \BackedEnum) {
            return (string) $productType->value;
        }

        return $productType !== null && $productType !== '' ? (string) $productType : null;
    }

    private function purchasePaymentMethodLabel(?string $method): string
    {
        return match ($method) {
            'cash' => 'Tunai',
            'transfer' => 'Transfer',
            'qris' => 'QRIS',
            'debit_card' => 'Kartu Debit',
            'credit_card' => 'Kartu Kredit',
            'e_wallet' => 'E-Wallet',
            'credit' => 'Tempo',
            default => '-',
        };
    }

    /**
     * @return array<string, string>
     */
    private function orderMethodOptions(): array
    {
        return [
            'sales_visit' => 'Sales Visit',
            'whatsapp' => 'WhatsApp',
            'phone' => 'Telepon',
            'email' => 'Email',
            'marketplace' => 'Marketplace / E-Catalog',
            'other' => 'Lainnya',
        ];
    }

    private function procurementOrderMethodLabel(?string $method): string
    {
        return $this->orderMethodOptions()[$method ?: 'sales_visit'] ?? 'Lainnya';
    }

    private function purchasePaymentStatusLabel(?string $status): string
    {
        return match ($status) {
            'unpaid' => 'Belum Bayar',
            'partial' => 'Sebagian',
            'paid' => 'Lunas',
            'cancelled' => 'Dibatalkan',
            default => '-',
        };
    }

    /**
     * @return array{status: string, status_label: string, paid_amount: float, paid_amount_label: string, outstanding_amount: float, source: string}
     */
    private function purchasePaymentProjection(PurchaseOrder $purchase): array
    {
        $purchase->loadMissing('supplierInvoices');
        $officialInvoices = $purchase->supplierInvoices->filter(fn ($invoice): bool => in_array($invoice->status, [
            SupplierInvoiceStatus::Registered,
            SupplierInvoiceStatus::Verified,
            SupplierInvoiceStatus::AwaitingPayment,
            SupplierInvoiceStatus::PartiallyPaid,
            SupplierInvoiceStatus::Paid,
        ], true));

        if ($officialInvoices->isEmpty()) {
            $status = (string) ($purchase->payment_status ?: 'unpaid');
            $paidAmount = round((float) $purchase->paid_amount, 2);

            return [
                'status' => $status,
                'status_label' => $this->purchasePaymentStatusLabel($status),
                'paid_amount' => $paidAmount,
                'paid_amount_label' => $this->money($paidAmount),
                'outstanding_amount' => max(round((float) $purchase->grand_total - $paidAmount, 2), 0),
                'source' => 'purchase_order',
            ];
        }

        $paidAmount = round((float) $officialInvoices->sum('paid_amount'), 2);
        $outstandingAmount = round((float) $officialInvoices->sum('outstanding_amount'), 2);
        $status = $officialInvoices->every(fn ($invoice): bool => $invoice->payment_status === 'paid')
            ? 'paid'
            : ($officialInvoices->contains(fn ($invoice): bool => in_array($invoice->payment_status, ['partial', 'paid'], true)) ? 'partial' : 'unpaid');

        return [
            'status' => $status,
            'status_label' => $this->purchasePaymentStatusLabel($status),
            'paid_amount' => $paidAmount,
            'paid_amount_label' => $this->money($paidAmount),
            'outstanding_amount' => $outstandingAmount,
            'source' => 'supplier_invoice',
        ];
    }

    private function itemConditionLabel(?string $condition): string
    {
        return match ($condition) {
            'hold' => 'Hold / Perlu Cek',
            'damaged' => 'Rusak',
            default => 'Baik',
        };
    }

    private function taxModeLabel(?string $mode): string
    {
        return match ($mode) {
            TaxEngine::MODE_INCLUDE => 'Include Tax',
            TaxEngine::MODE_EXCLUDE => 'Exclude Tax',
            default => 'Non Tax',
        };
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return datetime_id($value);
        }

        return '-';
    }
}
