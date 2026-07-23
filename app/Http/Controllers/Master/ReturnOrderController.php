<?php

namespace App\Http\Controllers\Master;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReturnOrder\ApproveReturnOrderRequest;
use App\Http\Requests\ReturnOrder\StoreReturnOrderRequest;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\ReturnReason;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Warehouse;
use App\Services\Foundation\AttachmentLifecycleService;
use App\Services\Foundation\PolicyEngine;
use App\Services\Master\ReportService;
use App\Services\Master\ReturnOrderService;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class ReturnOrderController extends Controller
{
    public function downloadAttachment(
        string $returnOrder,
        string $kind,
        int $attachment,
        AttachmentLifecycleService $attachmentLifecycleService
    ): StreamedResponse {
        $returnOrder = ReturnOrder::withoutGlobalScope('accessible_branch')->findOrFail($returnOrder);
        Gate::authorize('view', $returnOrder);

        $attachments = $kind === 'inspection'
            ? $returnOrder->inspection_attachments
            : $returnOrder->attachments;
        $file = data_get($attachments, $attachment);
        abort_unless(is_array($file) && is_string($file['path'] ?? null), 404);
        $path = $file['path'];

        if (! Storage::disk('local')->exists($path) && Storage::disk('public')->exists($path)) {
            abort_unless($attachmentLifecycleService->relocateVerified('public', 'local', $path), 503);
        }

        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, (string) ($file['original_name'] ?? basename($path)));
    }

    public function index(Request $request, PolicyEngine $policyEngine): View
    {
        Gate::authorize('viewAny', ReturnOrder::class);
        $branchIds = $request->user()->accessibleBranchIds();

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
            'branches' => $request->user()->accessibleBranches(),
            'customerReturnPolicy' => [
                'same_day_only' => $policyEngine->customerReturnSameDayOnly(),
                'window_days' => $policyEngine->customerReturnWindowDays(),
                'required_checklist' => $policyEngine->customerReturnRequiredChecklist(),
            ],
            'warehouses' => Warehouse::query()
                ->whereIn('branch_id', $branchIds)
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'branch_id', 'code', 'name']),
            'sales' => Sale::query()->whereIn('branch_id', $branchIds)->with(['patient:id,patient_number,name', 'cashier:id,name'])->latest('created_at')->latest('id')->limit(200)->get(['id', 'branch_id', 'patient_id', 'cashier_id', 'sale_number', 'sale_date', 'status']),
            'exchangeSales' => Sale::query()->whereIn('branch_id', $branchIds)->with('patient:id,patient_number,name')->latest('created_at')->latest('id')->limit(200)->get(['id', 'branch_id', 'patient_id', 'sale_number', 'sale_date', 'payment_method', 'grand_total', 'status']),
            'purchases' => PurchaseOrder::query()->with('supplier:id,code,name,supports_expired_return')->latest('purchase_date')->limit(200)->get(['id', 'branch_id', 'supplier_id', 'purchase_number', 'purchase_date']),
            'goodsReceipts' => $this->goodsReceiptOptions(),
            'saleItems' => collect(),
            'purchaseItems' => collect(),
        ]);
    }

    public function sourceItems(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ReturnOrder::class);

        $validated = $request->validate([
            'type' => ['required', Rule::enum(ReturnOrderType::class)],
            'reference_id' => ['required', 'integer'],
            'goods_receipt_id' => ['nullable', 'integer'],
        ]);
        $branchIds = $request->user()->accessibleBranchIds();
        $type = ReturnOrderType::from($validated['type']);
        $referenceId = (int) $validated['reference_id'];
        $goodsReceiptId = isset($validated['goods_receipt_id'])
            ? (int) $validated['goods_receipt_id']
            : null;

        if ($type === ReturnOrderType::Sale) {
            Sale::query()
                ->whereIn('branch_id', $branchIds)
                ->findOrFail($referenceId);
            $items = $this->saleItemOptions($branchIds, $referenceId);
        } else {
            PurchaseOrder::query()
                ->whereIn('branch_id', $branchIds)
                ->findOrFail($referenceId);

            if ($goodsReceiptId !== null) {
                GoodsReceipt::query()
                    ->where('purchase_order_id', $referenceId)
                    ->findOrFail($goodsReceiptId);
            }

            $items = $this->purchaseItemOptions($referenceId, $goodsReceiptId);
        }

        return response()->json([
            'data' => [
                'type' => $type->value,
                'reference_id' => $referenceId,
                'goods_receipt_id' => $goodsReceiptId,
                'items' => $items,
            ],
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
            ->addColumn('governance_status', fn (ReturnOrder $returnOrder): string => (string) ($service->governance($returnOrder)['status'] ?? 'valid'))
            ->addColumn('governance_label', fn (ReturnOrder $returnOrder): string => (string) ($service->governance($returnOrder)['label'] ?? 'Lifecycle Valid'))
            ->addColumn('governance_warning_count', fn (ReturnOrder $returnOrder): int => count($service->governance($returnOrder)['warnings'] ?? []))
            ->addColumn('can_generate_customer_document', fn (ReturnOrder $returnOrder): bool => $returnOrder->type === ReturnOrderType::Sale
                && $returnOrder->status === ReturnOrderStatus::Completed
                && ($service->governance($returnOrder)['warnings'] ?? []) === [])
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
            ->addColumn('can_start_inspection', fn (ReturnOrder $returnOrder): bool => $request->user()->can('startInspection', $returnOrder))
            ->addColumn('can_complete_inspection', fn (ReturnOrder $returnOrder): bool => $request->user()->can('completeInspection', $returnOrder))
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
                'pharmacistApprover',
                'ownerApprover',
                'inspector',
                'inventoryPoster',
                'submitter',
                'sender',
                'completer',
                'picker',
                'supplierReceiver',
                'creditNoteCreator',
                'items.medicine',
                'items.stock',
                'items.dispositionWarehouse',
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
            'credit_note_amount' => [
                'nullable',
                'numeric',
                'min:0.01',
                'max:999999999999.99',
                function (string $attribute, mixed $value, callable $fail) use ($returnOrder): void {
                    if (round((float) $value, 2) > round((float) $returnOrder->subtotal, 2)) {
                        $fail('Nilai Credit Note tidak boleh melebihi nilai Supplier Return.');
                    }
                },
            ],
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

    public function startInspection(Request $request, ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        Gate::authorize('startInspection', $returnOrder);

        $validated = $request->validate([
            'inspection_notes' => ['required', 'string', 'max:2000'],
            'inspection_attachments' => ['nullable', 'array', 'max:5'],
            'inspection_attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf,mp4,mov,webm', 'max:20480'],
        ]);

        $attachments = $request->file('inspection_attachments', []);
        $attachments = is_array($attachments) ? $attachments : ($attachments !== null ? [$attachments] : []);

        $returnOrder = $service->startInspection($returnOrder, $request->user(), $validated['inspection_notes'], $attachments);

        return response()->json([
            'message' => 'Inspection Customer Return dimulai.',
            'data' => $this->payload($returnOrder, $service),
        ]);
    }

    public function completeInspection(Request $request, ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        Gate::authorize('completeInspection', $returnOrder);

        $validated = $request->validate([
            'inspection_notes' => ['required', 'string', 'max:2000'],
            'inspection_attachments' => ['nullable', 'array', 'max:5'],
            'inspection_attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf,mp4,mov,webm', 'max:20480'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', Rule::exists('return_order_items', 'id')->where('return_order_id', $returnOrder->id)],
            'items.*.inspection_result' => ['required', 'string', Rule::in(['LAYAK_JUAL', 'KARANTINA', 'MUSNAH'])],
            'items.*.inspection_note' => ['required', 'string', 'max:1000'],
            'items.*.disposition_warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')],
        ]);

        $attachments = $request->file('inspection_attachments', []);
        $attachments = is_array($attachments) ? $attachments : ($attachments !== null ? [$attachments] : []);

        $returnOrder = $service->completeInspection($returnOrder, $validated, $request->user(), $attachments);

        return response()->json([
            'message' => 'Inspection Customer Return selesai dan inventory posting diproses.',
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

        $service->cancel($returnOrder, request()->user());

        return response()->json([
            'message' => 'Retur berhasil dibatalkan.',
        ]);
    }

    private function payload(ReturnOrder $returnOrder, ?ReturnOrderService $service = null): array
    {
        $reasonLabels = ReturnReason::query()->pluck('name', 'code');
        $governance = $service?->governance($returnOrder) ?? [
            'status' => 'valid',
            'label' => 'Lifecycle Valid',
            'badge' => 'Lifecycle Valid',
            'locked' => false,
            'warnings' => [],
            'snapshot' => [],
        ];

        return [
            'id' => $returnOrder->id,
            'branch_id' => $returnOrder->branch_id,
            'return_number' => $returnOrder->return_number,
            'supplier_invoice_number' => $returnOrder->supplier_invoice_number,
            'return_note_number' => $returnOrder->return_note_number,
            'customer_return_note_number' => $returnOrder->customer_return_note_number,
            'exchange_settlement_note_number' => $returnOrder->exchange_settlement_note_number,
            'type' => $returnOrder->type->value,
            'type_label' => $returnOrder->type->label(),
            'return_date' => $returnOrder->return_date?->toDateString(),
            'return_date_label' => date_id($returnOrder->return_date),
            'status' => $returnOrder->status->value,
            'status_label' => $returnOrder->status->label(),
            'governance_status' => $governance['status'],
            'governance_label' => $governance['label'],
            'governance_badge' => $governance['badge'],
            'governance_locked' => $governance['locked'],
            'governance_warnings' => $governance['warnings'],
            'governance_snapshot' => $governance['snapshot'],
            'can_generate_customer_document' => $returnOrder->type === ReturnOrderType::Sale
                && $returnOrder->status === ReturnOrderStatus::Completed
                && ($governance['warnings'] ?? []) === [],
            'branch_name' => $returnOrder->branch?->name,
            'reference_number' => $returnOrder->sale?->sale_number ?? $returnOrder->purchaseOrder?->purchase_number,
            'goods_receipt_number' => $returnOrder->goodsReceipt?->receipt_number,
            'exchange_sale_number' => $returnOrder->exchangeSale?->sale_number,
            'party_name' => $returnOrder->patient?->name ?? $returnOrder->supplier?->name,
            'supplier_supports_expired_return' => (bool) ($returnOrder->supplier?->supports_expired_return ?? false),
            'supplier_supports_expired_return_label' => ($returnOrder->supplier?->supports_expired_return ?? false) ? 'Retur ED tersedia' : 'Retur ED tidak tersedia',
            'subtotal' => $returnOrder->subtotal,
            'subtotal_label' => $this->money($returnOrder->subtotal),
            'return_amount' => $returnOrder->return_amount,
            'return_amount_label' => $this->money($returnOrder->return_amount),
            'exchange_amount' => $returnOrder->exchange_amount,
            'exchange_amount_label' => $this->money($returnOrder->exchange_amount),
            'difference_amount' => $returnOrder->difference_amount,
            'difference_amount_label' => $this->money($returnOrder->difference_amount),
            'difference_type' => $returnOrder->difference_type,
            'difference_type_label' => $this->differenceTypeLabel($returnOrder->difference_type),
            'settlement_status' => $returnOrder->settlement_status,
            'settlement_status_label' => $this->settlementStatusLabel($returnOrder->settlement_status),
            'settled_at' => $this->dateTimeValue($returnOrder->settled_at),
            'settlement_calculated_at' => filled(data_get($returnOrder->settlement_snapshot, 'settlement_date'))
                ? datetime_id(Carbon::parse((string) data_get($returnOrder->settlement_snapshot, 'settlement_date')))
                : '-',
            'settlement_notes' => $returnOrder->settlement_notes,
            'settlement_snapshot' => $returnOrder->settlement_snapshot ?? [],
            'exchange_items' => $returnOrder->settlement_snapshot['exchange_items'] ?? [],
            'submitted_by_name' => $returnOrder->submitter?->name,
            'submitted_at' => $this->dateTimeValue($returnOrder->submitted_at),
            'approved_by_name' => $returnOrder->approver?->name,
            'approved_at' => $this->dateTimeValue($returnOrder->approved_at),
            'pharmacist_approved_by_name' => $returnOrder->pharmacistApprover?->name,
            'pharmacist_approved_at' => $this->dateTimeValue($returnOrder->pharmacist_approved_at),
            'owner_approved_by_name' => $returnOrder->ownerApprover?->name,
            'owner_approved_at' => $this->dateTimeValue($returnOrder->owner_approved_at),
            'approval_snapshot' => $returnOrder->approval_snapshot ?? [],
            'approval_history' => $returnOrder->approval_snapshot['history'] ?? [],
            'current_approval_status' => $this->approvalStatusLabel($returnOrder),
            'current_approver' => $this->currentApproverLabel($returnOrder),
            'approval_progress' => $this->approvalProgressLabel($returnOrder),
            'approval_locked' => in_array($returnOrder->status, [ReturnOrderStatus::Approved, ReturnOrderStatus::Completed], true),
            'inspection_status' => $returnOrder->inspection_status,
            'inspection_status_label' => $this->inspectionStatusLabel($returnOrder->inspection_status),
            'inspection_started_at' => $this->dateTimeValue($returnOrder->inspection_started_at),
            'inspection_completed_at' => $this->dateTimeValue($returnOrder->inspection_completed_at),
            'inspection_notes' => $returnOrder->inspection_notes,
            'inspected_by_name' => $returnOrder->inspector?->name,
            'inventory_posted_by_name' => $returnOrder->inventoryPoster?->name,
            'inventory_posted_at' => $this->dateTimeValue($returnOrder->inventory_posted_at),
            'inspection_snapshot' => $returnOrder->inspection_snapshot ?? [],
            'inspection_history' => $returnOrder->inspection_snapshot['history'] ?? [],
            'inspection_attachments' => $this->attachmentPayloads($returnOrder, 'inspection'),
            'disposition_summary' => $returnOrder->disposition_summary ?? [],
            'disposition_summary_label' => $this->dispositionSummaryLabel($returnOrder->disposition_summary ?? []),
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
            'attachments' => $this->attachmentPayloads($returnOrder, 'general'),
            'policy_warnings' => $returnOrder->policy_warnings ?? [],
            'supporting_documents' => $returnOrder->supporting_documents ?? [],
            'shipping_history' => $returnOrder->shipping_history ?? [],
            'timeline' => $service?->timeline($returnOrder) ?? [],
            'customer_return_checklist' => $returnOrder->customer_return_checklist ?? [],
            'customer_return_eligibility' => $returnOrder->customer_return_eligibility ?? [],
            'eligibility_checked_at' => $this->dateTimeValue($returnOrder->eligibility_checked_at),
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
                'inspection_result' => $item->inspection_result,
                'inspection_result_label' => $this->inspectionResultLabel($item->inspection_result),
                'disposition' => $item->disposition,
                'disposition_label' => $this->dispositionLabel($item->disposition),
                'inspection_note' => $item->inspection_note,
                'disposition_warehouse_id' => $item->disposition_warehouse_id,
                'disposition_warehouse_name' => $item->dispositionWarehouse?->name,
                'inventory_posted_at' => $this->dateTimeValue($item->inventory_posted_at),
            ])->values(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function attachmentPayloads(ReturnOrder $returnOrder, string $kind): array
    {
        $attachments = $kind === 'inspection'
            ? $returnOrder->inspection_attachments
            : $returnOrder->attachments;

        return collect($attachments ?? [])
            ->map(fn (array $attachment, int $index): array => array_merge($attachment, [
                'url' => route('returns.attachments.download', [$returnOrder->id, $kind, $index]),
            ]))
            ->values()
            ->all();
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

    /** @param list<int> $branchIds */
    private function saleItemOptions(array $branchIds, ?int $saleId = null)
    {
        $items = SaleItem::query()
            ->whereHas('sale', fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->when($saleId !== null, fn ($query) => $query->where('sale_id', $saleId))
            ->with(['sale:id,sale_number,sale_date', 'medicine:id,name', 'unit:id,name,symbol', 'stock:id,batch_number,expired_at'])
            ->latest('id')
            ->limit(500)
            ->get(['id', 'sale_id', 'medicine_id', 'unit_id', 'medicine_stock_id', 'batch_number', 'expired_at', 'quantity', 'unit_price', 'line_total']);
        $returned = $this->returnedQuantities('sale_item_id', $items->pluck('id')->all());

        return $items->map(function (SaleItem $item) use ($returned): array {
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
                    'line_total' => (float) $item->line_total,
                    'line_total_label' => $this->money($item->line_total),
                    'batch_number' => $item->batch_number ?: $item->stock?->batch_number,
                    'expired_at_label' => $item->expired_at ? date_id($item->expired_at) : ($item->stock?->expired_at ? date_id($item->stock->expired_at) : '-'),
                ];
            })
            ->filter(fn (array $item): bool => $item['max_return_quantity'] > 0)
            ->values();
    }

    private function purchaseItemOptions(?int $purchaseOrderId = null, ?int $goodsReceiptId = null)
    {
        $items = GoodsReceiptItem::query()
            ->whereHas('receipt')
            ->when($purchaseOrderId !== null, fn ($query) => $query->where('purchase_order_id', $purchaseOrderId))
            ->when($goodsReceiptId !== null, fn ($query) => $query->where('goods_receipt_id', $goodsReceiptId))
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
            ->get(['id', 'goods_receipt_id', 'purchase_order_id', 'purchase_order_item_id', 'medicine_id', 'unit_id', 'medicine_stock_id', 'batch_number', 'expired_at', 'received_quantity']);
        $returned = $this->returnedQuantities('goods_receipt_item_id', $items->pluck('id')->all());

        return $items->map(function (GoodsReceiptItem $item) use ($returned): array {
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

    /** @param list<int> $sourceIds */
    private function returnedQuantities(string $sourceColumn, array $sourceIds)
    {
        if ($sourceIds === []) {
            return collect();
        }

        return ReturnOrderItem::query()
            ->selectRaw($sourceColumn.', SUM(quantity) as returned_quantity')
            ->whereNotNull($sourceColumn)
            ->whereIn($sourceColumn, $sourceIds)
            ->whereHas('returnOrder', fn ($query) => $query->whereIn('status', [
                ReturnOrderStatus::Draft->value,
                ReturnOrderStatus::Submitted->value,
                ReturnOrderStatus::WaitingPharmacistApproval->value,
                ReturnOrderStatus::WaitingOwnerApproval->value,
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

    private function differenceTypeLabel(?string $type): string
    {
        return match ($type) {
            'MORE_EXPENSIVE' => 'Lebih Mahal',
            'CHEAPER' => 'Lebih Murah',
            'EQUAL' => 'Seimbang',
            default => '-',
        };
    }

    private function settlementStatusLabel(?string $status): string
    {
        return match ($status) {
            'pending' => 'Menunggu Perhitungan',
            'balanced' => 'Seimbang',
            'additional_payment_required' => 'Pembayaran Tambahan Tercatat',
            'refund_difference' => 'Selisih Pengembalian Dana Tercatat (Belum Dibayar)',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            default => '-',
        };
    }

    private function approvalStatusLabel(ReturnOrder $returnOrder): string
    {
        return match ($returnOrder->status) {
            ReturnOrderStatus::Draft => 'Draf',
            ReturnOrderStatus::Submitted => 'Diajukan',
            ReturnOrderStatus::WaitingPharmacistApproval => 'Menunggu Persetujuan Apoteker',
            ReturnOrderStatus::WaitingOwnerApproval => 'Menunggu Persetujuan Pemilik',
            ReturnOrderStatus::Approved => 'Disetujui',
            ReturnOrderStatus::Rejected => 'Ditolak',
            ReturnOrderStatus::Cancelled => 'Dibatalkan',
            default => $returnOrder->status->label(),
        };
    }

    private function currentApproverLabel(ReturnOrder $returnOrder): string
    {
        return match ($returnOrder->status) {
            ReturnOrderStatus::WaitingPharmacistApproval => 'Apoteker',
            ReturnOrderStatus::WaitingOwnerApproval => 'Pemilik',
            default => '-',
        };
    }

    private function approvalProgressLabel(ReturnOrder $returnOrder): string
    {
        return match ($returnOrder->status) {
            ReturnOrderStatus::Draft => 'Draf',
            ReturnOrderStatus::Submitted => 'Diajukan',
            ReturnOrderStatus::WaitingPharmacistApproval => 'Menunggu Apoteker',
            ReturnOrderStatus::WaitingOwnerApproval => 'Menunggu Pemilik',
            ReturnOrderStatus::Approved => 'Disetujui',
            ReturnOrderStatus::Rejected => 'Ditolak',
            ReturnOrderStatus::Cancelled => 'Dibatalkan',
            default => $returnOrder->status->label(),
        };
    }

    private function inspectionStatusLabel(?string $status): string
    {
        return match ($status) {
            'waiting_inspection' => 'Menunggu Pemeriksaan',
            'inspection_in_progress' => 'Pemeriksaan Berlangsung',
            'inspection_completed' => 'Pemeriksaan Selesai',
            default => '-',
        };
    }

    private function inspectionResultLabel(?string $result): string
    {
        return match ($result) {
            'LAYAK_JUAL' => 'Layak Jual',
            'KARANTINA' => 'Karantina',
            'MUSNAH' => 'Musnah',
            default => '-',
        };
    }

    private function dispositionLabel(?string $disposition): string
    {
        return match ($disposition) {
            'returned_to_stock' => 'Returned To Stock',
            'quarantined' => 'Quarantined',
            'destroyed' => 'Destroyed',
            default => '-',
        };
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function dispositionSummaryLabel(array $summary): string
    {
        return 'Layak Jual: '.number((float) ($summary['layak_jual'] ?? 0), 2)
            .' | Karantina: '.number((float) ($summary['karantina'] ?? 0), 2)
            .' | Musnah: '.number((float) ($summary['musnah'] ?? 0), 2);
    }
}
