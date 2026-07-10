<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\MedicineStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\SupplierStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Purchase\ReceivePurchaseRequest;
use App\Http\Requests\Purchase\StorePurchaseRequest;
use App\Http\Requests\Purchase\UpdatePurchaseRequest;
use App\Models\Branch;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Medicine;
use App\Models\MedicineUnit;
use App\Models\ProcurementLetter;
use App\Models\ProductPriceHistory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Supplier;
use App\Services\Foundation\CostReferenceEngine;
use App\Services\Foundation\PolicyEngine;
use App\Services\Foundation\PricingEngine;
use App\Services\Foundation\TaxEngine;
use App\Services\Master\ProcurementLetterService;
use App\Services\Master\PurchaseService;
use App\Services\Master\ReportService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class PurchaseController extends Controller
{
    public function index(PolicyEngine $policyEngine, CostReferenceEngine $costReferenceEngine, ProcurementLetterService $procurementLetterService): View
    {
        Gate::authorize('viewAny', PurchaseOrder::class);

        $suppliers = Supplier::query()
            ->where('status', SupplierStatus::Active)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'tax_number', 'is_pkp', 'default_tax_mode']);
        $medicines = Medicine::query()
            ->with(['unit:id,name,symbol', 'baseUnit:id,name,symbol', 'purchaseUnit:id,name,symbol'])
            ->where('status', MedicineStatus::Active)
            ->orderBy('name')
            ->get(['id', 'barcode', 'internal_barcode', 'manufacturer_barcode', 'code', 'name', 'product_type', 'medicine_unit_id', 'base_unit_id', 'purchase_unit_id', 'manual_cost_reference', 'tax_class', 'uses_batch', 'uses_expiry']);
        $medicines->each(function (Medicine $medicine) use ($costReferenceEngine): void {
            $medicine->setAttribute('last_purchase_price_for_purchase', $costReferenceEngine->costFor($medicine) ?? 0);
        });
        $procurementLetters = $procurementLetterService->activeOptions();

        return view('master.purchases.index', [
            'statuses' => collect(PurchaseStatus::cases())
                ->reject(fn (PurchaseStatus $status): bool => $status === PurchaseStatus::Received)
                ->values()
                ->all(),
            'branches' => Branch::query()
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'suppliers' => $suppliers,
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

        return DataTables::eloquent($purchaseService->query(
            $request->string('status')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('supplier_id')->toString()
        ))
            ->addColumn('purchase_date_label', fn (PurchaseOrder $purchase): string => date_id($purchase->purchase_date))
            ->addColumn('supplier_invoice_number_label', fn (PurchaseOrder $purchase): string => $purchase->supplier_invoice_number ?: '-')
            ->addColumn('invoice_date_label', fn (PurchaseOrder $purchase): string => date_id($purchase->invoice_date))
            ->addColumn('due_date_label', fn (PurchaseOrder $purchase): string => date_id($purchase->due_date))
            ->addColumn('branch_name', fn (PurchaseOrder $purchase): string => $purchase->branch?->name ?? '-')
            ->addColumn('supplier_name', fn (PurchaseOrder $purchase): string => $purchase->supplier?->name ?? '-')
            ->addColumn('procurement_letter_label', fn (PurchaseOrder $purchase): string => $this->procurementLetterLabel($purchase))
            ->addColumn('order_method_label', fn (PurchaseOrder $purchase): string => $this->procurementOrderMethodLabel($purchase->order_method))
            ->addColumn('subtotal_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->subtotal))
            ->addColumn('discount_total_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->discount_total))
            ->addColumn('tax_total_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->tax_total))
            ->addColumn('grand_total_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->grand_total))
            ->addColumn('cash_amount_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->cash_amount))
            ->addColumn('bank_amount_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->bank_amount))
            ->addColumn('credit_note_amount_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->credit_note_amount))
            ->addColumn('payment_method_label', fn (PurchaseOrder $purchase): string => $this->purchasePaymentMethodLabel($purchase->payment_method))
            ->addColumn('payment_status_label', fn (PurchaseOrder $purchase): string => $this->purchasePaymentStatusLabel($purchase->payment_status))
            ->addColumn('paid_amount_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->paid_amount))
            ->addColumn('status_label', fn (PurchaseOrder $purchase): string => $purchase->status->label())
            ->addColumn('received_at_label', fn (PurchaseOrder $purchase): string => $this->dateTimeValue($purchase->received_at))
            ->addColumn('can_edit', fn (PurchaseOrder $purchase): bool => $purchase->isDraft() && $request->user()->can('update', $purchase))
            ->addColumn('can_submit', fn (PurchaseOrder $purchase): bool => $purchase->canBeSubmitted() && $request->user()->can('update', $purchase))
            ->addColumn('can_approve', fn (PurchaseOrder $purchase): bool => $purchase->canBeApproved() && $request->user()->can('update', $purchase))
            ->addColumn('can_order', fn (PurchaseOrder $purchase): bool => $purchase->canBeOrdered() && $request->user()->can('update', $purchase))
            ->addColumn('can_receive', fn (PurchaseOrder $purchase): bool => $purchase->canBeReceived() && $request->user()->can('receive', $purchase))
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
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'admin_fee' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'paid_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'cash_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'bank_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'credit_note_usage_mode' => ['nullable', 'string', 'in:none,all,partial'],
            'credit_note_usage_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'items' => ['nullable', 'array'],
            'items.*.row_index' => ['required_with:items', 'integer', 'min:0'],
            'items.*.medicine_id' => ['nullable', 'integer', 'exists:medicines,id'],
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

    public function store(StorePurchaseRequest $request, PurchaseService $purchaseService): JsonResponse
    {
        $purchase = $purchaseService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Draft pembelian berhasil dibuat.',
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
            ])),
        ]);
    }

    public function update(UpdatePurchaseRequest $request, PurchaseOrder $purchase, PurchaseService $purchaseService): JsonResponse
    {
        $purchase = $purchaseService->update($purchase, $request->validated());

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
        Gate::authorize('update', $purchase);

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
        ]);
        $defaultProcurementLetterId = $purchase->procurement_letter_id ?? $this->defaultProcurementLetterId($purchase);
        $effectiveProcurementLetter = $purchase->procurementLetter
            ?? ($defaultProcurementLetterId !== null ? ProcurementLetter::query()->find($defaultProcurementLetterId) : null);

        return [
            'id' => $purchase->id,
            'branch_id' => $purchase->branch_id,
            'branch_name' => $purchase->branch?->name,
            'branch_code' => $purchase->branch?->code,
            'supplier_id' => $purchase->supplier_id,
            'supplier_name' => $purchase->supplier?->name,
            'supplier_code' => $purchase->supplier?->code,
            'procurement_letter_id' => $purchase->procurement_letter_id,
            'procurement_letter_code' => $effectiveProcurementLetter?->code,
            'procurement_letter_name' => $effectiveProcurementLetter?->name,
            'procurement_letter_label' => $effectiveProcurementLetter
                ? $effectiveProcurementLetter->code.' - '.$effectiveProcurementLetter->name
                : '-',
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
            'status_histories' => $this->statusHistoryPayload($purchase),
            'receive_summary' => $this->receiveSummaryPayload($purchase),
            'goods_receipts' => $this->goodsReceiptPayload($purchase),
            'supplier_returns' => $this->supplierReturnPayload($purchase),
            'reconciliation' => app(PurchaseService::class)->reconciliation($purchase),
            'created_by_name' => $purchase->creator?->name,
            'received_by_name' => $purchase->receiver?->name,
            'notes' => $purchase->notes,
            'items' => $purchase->items->map(function (PurchaseOrderItem $item): array {
                $returnedQuantity = $this->returnedQuantityForPurchaseItem($item);
                $receivedQuantity = (float) $item->received_quantity;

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

    /**
     * @return array<string, mixed>
     */
    private function receiveSummaryPayload(PurchaseOrder $purchase): array
    {
        $purchase->loadMissing('items');
        $totalOrdered = round($purchase->items->sum(fn (PurchaseOrderItem $item): float => (float) $item->quantity), 2);
        $totalReceived = round($purchase->items->sum(fn (PurchaseOrderItem $item): float => (float) $item->received_quantity), 2);
        $totalRemaining = max(round($totalOrdered - $totalReceived, 2), 0);

        return [
            'total_item' => $purchase->items->count(),
            'total_qty' => $totalOrdered,
            'total_qty_label' => number($totalOrdered, 2),
            'total_qty_received' => $totalReceived,
            'total_qty_received_label' => number($totalReceived, 2),
            'total_qty_remaining' => $totalRemaining,
            'total_qty_remaining_label' => number($totalRemaining, 2),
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
                    'total_returnable_qty' => max(round((float) $receipt->total_received_qty - $returnedQuantity, 2), 0),
                    'total_returnable_qty_label' => number(max(round((float) $receipt->total_received_qty - $returnedQuantity, 2), 0), 2),
                    'total_remaining_qty' => $receipt->total_remaining_qty,
                    'total_remaining_qty_label' => number($receipt->total_remaining_qty, 2),
                    'verification_checklist' => $receipt->verification_checklist ?? [],
                    'attachments' => $receipt->attachments ?? [],
                    'notes' => $receipt->notes,
                    'items' => $receipt->items->map(function (GoodsReceiptItem $item): array {
                        $returnedQuantity = $this->returnedQuantityForGoodsReceiptItem($item);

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
                            'returnable_quantity' => max(round((float) $item->received_quantity - $returnedQuantity, 2), 0),
                            'returnable_quantity_label' => number(max(round((float) $item->received_quantity - $returnedQuantity, 2), 0), 2),
                            'remaining_quantity' => $item->remaining_quantity,
                            'remaining_quantity_label' => number($item->remaining_quantity, 2),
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
