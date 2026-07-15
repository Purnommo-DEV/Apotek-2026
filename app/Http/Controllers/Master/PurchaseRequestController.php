<?php

namespace App\Http\Controllers\Master;

use App\Enums\MedicineStatus;
use App\Enums\PurchaseRequestPriority;
use App\Enums\PurchaseRequestStatus;
use App\Enums\WarehouseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseRequest\StorePurchaseRequest;
use App\Http\Requests\PurchaseRequest\UpdatePurchaseRequest;
use App\Models\AuditLog;
use App\Models\Medicine;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestAttachment;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Master\AuditTrailService;
use App\Services\Master\DocumentRegistryService;
use App\Services\Master\ImportExportService;
use App\Services\Master\PurchaseRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Yajra\DataTables\Facades\DataTables;

class PurchaseRequestController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', PurchaseRequest::class);
        $purchaseRequests = PurchaseRequest::query();
        $branchIds = $request->user()->accessibleBranchIds();

        return view('master.purchase-requests.index', [
            'purchaseRequestKpis' => [
                'today' => (clone $purchaseRequests)->whereDate('request_date', now()->toDateString())->count(),
                'waiting_approval' => (clone $purchaseRequests)->whereIn('status', [
                    PurchaseRequestStatus::Submitted->value,
                    PurchaseRequestStatus::WaitingApproval->value,
                ])->count(),
                'approved' => (clone $purchaseRequests)->where('status', PurchaseRequestStatus::Approved->value)->count(),
                'rejected' => (clone $purchaseRequests)->where('status', PurchaseRequestStatus::Rejected->value)->count(),
                'ready_for_purchase_order' => (clone $purchaseRequests)
                    ->where('status', PurchaseRequestStatus::Approved->value)
                    ->whereNull('converted_purchase_order_id')
                    ->count(),
            ],
            'statuses' => PurchaseRequestStatus::cases(),
            'priorities' => PurchaseRequestPriority::cases(),
            'branches' => $request->user()->accessibleBranches(),
            'warehouses' => Warehouse::query()
                ->whereIn('branch_id', $branchIds)
                ->where('status', WarehouseStatus::Active)
                ->orderBy('name')
                ->get(['id', 'branch_id', 'code', 'name']),
            'requesters' => User::query()->accessibleTo(request()->user())
                ->whereIn('id', (clone $purchaseRequests)->select('requested_by'))
                ->orderBy('name')
                ->get(['id', 'name']),
            'medicines' => Medicine::query()
                ->with(['category:id,name', 'unit:id,name,symbol', 'purchaseUnit:id,name,symbol'])
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'barcode', 'name', 'medicine_category_id', 'medicine_unit_id', 'purchase_unit_id', 'rack']),
        ]);
    }

    public function datatable(Request $request, PurchaseRequestService $service): JsonResponse
    {
        Gate::authorize('viewAny', PurchaseRequest::class);
        $filters = $request->only(['branch_id', 'warehouse_id', 'status', 'priority', 'requested_by', 'date_from', 'date_to']);
        $filters['search'] = $request->input('search.value', $request->input('search', ''));

        return DataTables::eloquent($service->query($filters))
            ->addColumn('request_date_label', fn (PurchaseRequest $item): string => date_id($item->request_date))
            ->addColumn('requester_name', fn (PurchaseRequest $item): string => $item->requester?->name ?? '-')
            ->addColumn('branch_name', fn (PurchaseRequest $item): string => $item->branch?->name ?? '-')
            ->addColumn('warehouse_name', fn (PurchaseRequest $item): string => $item->warehouse?->name ?? '-')
            ->addColumn('total_quantity_label', fn (PurchaseRequest $item): string => number($item->total_quantity, 2))
            ->addColumn('priority_label', fn (PurchaseRequest $item): string => $item->priority->label())
            ->addColumn('status_label', fn (PurchaseRequest $item): string => $item->status->label())
            ->addColumn('status_badge', fn (PurchaseRequest $item): string => $item->status->badge())
            ->addColumn('can_edit', fn (PurchaseRequest $item): bool => $request->user()->can('update', $item))
            ->addColumn('can_submit', fn (PurchaseRequest $item): bool => $item->canSubmit() && $request->user()->hasPermission('purchase-requests.edit'))
            ->addColumn('can_cancel', fn (PurchaseRequest $item): bool => $item->canCancel() && $request->user()->hasPermission('purchase-requests.edit'))
            ->addColumn('can_delete', fn (PurchaseRequest $item): bool => $request->user()->can('delete', $item))
            ->toJson();
    }

    public function store(StorePurchaseRequest $request, PurchaseRequestService $service): JsonResponse
    {
        $purchaseRequest = $service->create($request->validated(), $request->user(), $this->attachments($request));

        return response()->json(['message' => 'Draft Permintaan Pembelian berhasil dibuat.', 'data' => $this->payload($purchaseRequest)], 201);
    }

    public function show(PurchaseRequest $purchaseRequest, PurchaseRequestService $service): JsonResponse
    {
        Gate::authorize('view', $purchaseRequest);

        return response()->json(['data' => $this->payload($service->load($purchaseRequest))]);
    }

    public function update(UpdatePurchaseRequest $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service): JsonResponse
    {
        $purchaseRequest = $service->update($purchaseRequest, $request->validated(), $request->user(), $this->attachments($request));

        return response()->json(['message' => 'Draft Permintaan Pembelian berhasil diperbarui.', 'data' => $this->payload($purchaseRequest)]);
    }

    public function submit(Request $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service): JsonResponse
    {
        Gate::authorize('update', $purchaseRequest);
        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);
        $purchaseRequest = $service->submit($purchaseRequest, $request->user(), $validated['notes'] ?? null);

        return response()->json(['message' => $purchaseRequest->status === PurchaseRequestStatus::Approved ? 'Permintaan Pembelian langsung disetujui.' : 'Permintaan Pembelian dikirim ke ApprovalEngine.', 'data' => $this->payload($purchaseRequest)]);
    }

    public function approve(Request $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service): JsonResponse
    {
        Gate::authorize('approve', $purchaseRequest);
        $validated = $request->validate(['approval_notes' => ['nullable', 'string', 'max:1000']]);
        $purchaseRequest = $service->approve($purchaseRequest, $request->user(), $validated['approval_notes'] ?? null);

        return response()->json(['message' => 'Permintaan Pembelian disetujui.', 'data' => $this->payload($purchaseRequest)]);
    }

    public function reject(Request $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service): JsonResponse
    {
        Gate::authorize('approve', $purchaseRequest);
        $validated = $request->validate(['approval_notes' => ['required', 'string', 'max:1000']]);
        $purchaseRequest = $service->reject($purchaseRequest, $request->user(), $validated['approval_notes']);

        return response()->json(['message' => 'Permintaan Pembelian ditolak.', 'data' => $this->payload($purchaseRequest)]);
    }

    public function cancel(Request $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service): JsonResponse
    {
        Gate::authorize('view', $purchaseRequest);
        abort_unless($request->user()->hasPermission('purchase-requests.edit'), 403);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $purchaseRequest = $service->cancel($purchaseRequest, $request->user(), $validated['reason']);

        return response()->json(['message' => 'Permintaan Pembelian dibatalkan.', 'data' => $this->payload($purchaseRequest)]);
    }

    public function destroy(Request $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service): JsonResponse
    {
        Gate::authorize('delete', $purchaseRequest);
        $service->delete($purchaseRequest, $request->user());

        return response()->json(['message' => 'Draft Permintaan Pembelian dihapus.']);
    }

    public function productInsight(Request $request, Medicine $medicine, PurchaseRequestService $service): JsonResponse
    {
        Gate::authorize('viewAny', PurchaseRequest::class);
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
        ]);
        $medicine->load(['category:id,name', 'unit:id,name,symbol', 'purchaseUnit:id,name,symbol']);

        return response()->json(['data' => $service->productInsight($medicine, (int) $validated['branch_id'], (int) $validated['warehouse_id'])]);
    }

    public function downloadAttachment(string $purchaseRequest, string $attachment): BinaryFileResponse
    {
        $purchaseRequest = PurchaseRequest::withoutGlobalScope('accessible_branch')->findOrFail($purchaseRequest);
        Gate::authorize('view', $purchaseRequest);
        $attachment = PurchaseRequestAttachment::withoutGlobalScope('accessible_branch_through')->findOrFail($attachment);
        abort_unless((int) $attachment->purchase_request_id === (int) $purchaseRequest->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name);
    }

    public function export(Request $request, string $format, PurchaseRequestService $service, ImportExportService $exportService, AuditTrailService $auditTrailService)
    {
        abort_unless($request->user()->hasPermission('purchase-requests.export'), 403);
        abort_unless(in_array($format, ['excel', 'pdf'], true), 404);
        $rows = $service->query($request->query())->limit(5000)->get()->map(fn (PurchaseRequest $item): array => [
            $item->request_number,
            $item->request_date?->toDateString(),
            $item->requester?->name,
            $item->branch?->name,
            $item->warehouse?->name,
            $item->product_count,
            (float) $item->total_quantity,
            $item->priority->label(),
            $item->status->label(),
            (float) $item->estimated_value,
        ])->all();
        $headers = ['Nomor PR', 'Tanggal', 'Pemohon', 'Cabang', 'Gudang', 'Jumlah Produk', 'Total Qty', 'Prioritas', 'Status', 'Nilai Estimasi'];
        $options = ['title' => 'Permintaan Pembelian', 'filters' => $request->query()];
        $binary = $format === 'excel' ? $exportService->excelHtml($headers, $rows, $options) : $exportService->pdf($headers, $rows, $options);
        $auditTrailService->record('purchase_request.exported', 'exported', $request->user()->id, 'purchase-requests', null, null, ['format' => $format, 'row_count' => count($rows)], 'Daftar Purchase Request diekspor ke '.$format.'.');

        return response($binary, 200, [
            'Content-Type' => $format === 'excel' ? ImportExportService::EXCEL_MIME_TYPE : 'application/pdf',
            'Content-Disposition' => 'attachment; filename="purchase-requests-'.now()->format('YmdHis').'.'.($format === 'excel' ? ImportExportService::EXCEL_EXTENSION : 'pdf').'"',
        ]);
    }

    public function exportDetail(Request $request, PurchaseRequest $purchaseRequest, string $format, PurchaseRequestService $service, ImportExportService $exportService, DocumentRegistryService $registryService, AuditTrailService $auditTrailService)
    {
        Gate::authorize('export', $purchaseRequest);
        abort_unless(in_array($format, ['excel', 'pdf'], true), 404);
        $purchaseRequest = $service->load($purchaseRequest);
        [$headers, $rows] = $this->detailRows($purchaseRequest);
        $options = ['title' => 'Permintaan Pembelian '.$purchaseRequest->request_number, 'filters' => ['status' => $purchaseRequest->status->label(), 'cabang' => $purchaseRequest->branch?->name, 'gudang' => $purchaseRequest->warehouse?->name]];
        $binary = $format === 'excel' ? $exportService->excelHtml($headers, $rows, $options) : $exportService->pdf($headers, $rows, $options);

        if ($format === 'pdf') {
            $registry = $registryService->ensureFromPrintDocument($service->documentPayload($purchaseRequest), $request->user());
            $registryService->storePdf($registry, $binary, $request->user());
        }
        $auditTrailService->record('purchase_request.exported', 'exported', $request->user()->id, 'purchase-requests', $purchaseRequest, null, ['format' => $format], 'Purchase Request '.$purchaseRequest->request_number.' diekspor ke '.$format.'.');

        return response($binary, 200, [
            'Content-Type' => $format === 'excel' ? ImportExportService::EXCEL_MIME_TYPE : 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$purchaseRequest->request_number.'.'.($format === 'excel' ? ImportExportService::EXCEL_EXTENSION : 'pdf').'"',
        ]);
    }

    public function preview(Request $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service, DocumentRegistryService $registryService): View
    {
        Gate::authorize('view', $purchaseRequest);
        $purchaseRequest = $service->load($purchaseRequest);
        $registry = $registryService->ensureFromPrintDocument($service->documentPayload($purchaseRequest), $request->user());

        return view('master.purchase-requests.print', compact('purchaseRequest', 'registry') + ['autoPrint' => false]);
    }

    public function print(Request $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service, DocumentRegistryService $registryService, AuditTrailService $auditTrailService): View
    {
        Gate::authorize('view', $purchaseRequest);
        abort_unless($request->user()->hasPermission('purchase-requests.export'), 403);
        $purchaseRequest = $service->load($purchaseRequest);
        $registry = $registryService->ensureFromPrintDocument($service->documentPayload($purchaseRequest), $request->user());
        $registryService->recordPrintActivity($registry, $request->user(), ['action' => 'print', 'status' => 'success', 'printer' => 'Browser Print', 'copy_count' => 1]);
        $auditTrailService->record('purchase_request.printed', 'printed', $request->user()->id, 'purchase-requests', $purchaseRequest, null, ['document_registry_id' => $registry->id], 'Purchase Request dicetak.');

        return view('master.purchase-requests.print', compact('purchaseRequest', 'registry') + ['autoPrint' => true]);
    }

    /** @return array<int, UploadedFile> */
    private function attachments(Request $request): array
    {
        $files = $request->file('attachments', []);

        return is_array($files) ? $files : ($files !== null ? [$files] : []);
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    private function detailRows(PurchaseRequest $purchaseRequest): array
    {
        return [
            ['SKU', 'Produk', 'Kategori', 'Qty', 'Satuan', 'Harga Beli Terakhir (Referensi)', 'Nilai Estimasi', 'Catatan'],
            $purchaseRequest->items->map(fn ($item): array => [
                $item->medicine?->code,
                $item->medicine?->name,
                $item->medicine?->category?->name,
                (float) $item->requested_quantity,
                $item->unit?->symbol ?? $item->medicine?->purchaseUnit?->symbol,
                (float) $item->last_purchase_price_snapshot,
                (float) $item->estimated_value,
                $item->notes,
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function payload(PurchaseRequest $purchaseRequest): array
    {
        return [
            'id' => $purchaseRequest->id,
            'request_number' => $purchaseRequest->request_number,
            'request_date' => $purchaseRequest->request_date?->toDateString(),
            'request_date_label' => date_id($purchaseRequest->request_date),
            'branch_id' => $purchaseRequest->branch_id,
            'branch_name' => $purchaseRequest->branch?->name,
            'warehouse_id' => $purchaseRequest->warehouse_id,
            'warehouse_name' => $purchaseRequest->warehouse?->name,
            'requested_by' => $purchaseRequest->requested_by,
            'requester_name' => $purchaseRequest->requester?->name,
            'priority' => $purchaseRequest->priority->value,
            'priority_label' => $purchaseRequest->priority->label(),
            'estimated_needed_date' => $purchaseRequest->estimated_needed_date?->toDateString(),
            'status' => $purchaseRequest->status->value,
            'status_label' => $purchaseRequest->status->label(),
            'status_badge' => $purchaseRequest->status->badge(),
            'lock_version' => (int) $purchaseRequest->lock_version,
            'notes' => $purchaseRequest->notes,
            'rejection_reason' => $purchaseRequest->rejection_reason,
            'cancellation_reason' => $purchaseRequest->cancellation_reason,
            'product_count' => $purchaseRequest->product_count,
            'total_quantity' => (float) $purchaseRequest->total_quantity,
            'total_quantity_label' => number($purchaseRequest->total_quantity, 2),
            'estimated_value' => (float) $purchaseRequest->estimated_value,
            'estimated_value_label' => currency($purchaseRequest->estimated_value),
            'submitted_at' => $purchaseRequest->submitted_at ? datetime_id($purchaseRequest->submitted_at) : null,
            'approved_at' => $purchaseRequest->approved_at ? datetime_id($purchaseRequest->approved_at) : null,
            'items' => $purchaseRequest->items->map(fn ($item): array => [
                'id' => $item->id,
                'medicine_id' => $item->medicine_id,
                'medicine_name' => $item->medicine?->name,
                'sku' => $item->medicine?->code,
                'category' => $item->medicine?->category?->name,
                'rack' => $item->medicine?->rack,
                'unit_id' => $item->unit_id,
                'unit_name' => $item->unit?->symbol ?? $item->medicine?->purchaseUnit?->symbol,
                'requested_quantity' => (float) $item->requested_quantity,
                'last_purchase_price' => (float) $item->last_purchase_price_snapshot,
                'last_purchase_price_label' => currency($item->last_purchase_price_snapshot),
                'estimated_value' => (float) $item->estimated_value,
                'estimated_value_label' => currency($item->estimated_value),
                'notes' => $item->notes,
            ])->values(),
            'attachments' => $purchaseRequest->attachments->map(fn (PurchaseRequestAttachment $attachment): array => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size' => $attachment->size,
                'size_label' => number($attachment->size / 1024, 1).' KB',
                'uploaded_by' => $attachment->uploader?->name,
                'download_url' => route('purchase-requests.attachments.download', [$purchaseRequest, $attachment]),
            ])->values(),
            'timeline' => $purchaseRequest->statusHistories->map(fn ($history): array => [
                'from_status' => $history->from_status?->label(),
                'to_status' => $history->to_status->value,
                'to_status_label' => $history->to_status->label(),
                'user_name' => $history->user?->name ?? 'System',
                'notes' => $history->notes,
                'changed_at' => datetime_id($history->changed_at),
            ])->values(),
            'approvals' => $purchaseRequest->approvalRequests->map(fn ($approval): array => [
                'id' => $approval->id,
                'matrix' => $approval->matrix?->name,
                'status' => $approval->status,
                'requester' => $approval->requester?->name,
                'approver' => $approval->approver?->name,
                'notes' => $approval->approval_notes,
                'created_at' => datetime_id($approval->created_at),
            ])->values(),
            'audit_logs' => AuditLog::query()
                ->with('user:id,name')
                ->where('auditable_type', PurchaseRequest::class)
                ->where('auditable_id', $purchaseRequest->id)
                ->latest('created_at')
                ->limit(50)
                ->get()
                ->map(fn (AuditLog $audit): array => [
                    'id' => $audit->id,
                    'event' => $audit->event,
                    'action' => $audit->action,
                    'description' => $audit->description,
                    'user_name' => $audit->user?->name ?? 'System',
                    'created_at' => datetime_id($audit->created_at),
                ])
                ->values(),
            'converted_purchase_order_id' => $purchaseRequest->converted_purchase_order_id,
            'converted_purchase_order_number' => $purchaseRequest->convertedPurchaseOrder?->purchase_number,
            'converted_purchase_order_url' => $purchaseRequest->converted_purchase_order_id
                ? route('purchases.index', ['purchase_id' => $purchaseRequest->converted_purchase_order_id])
                : null,
            'conversion_ready' => $purchaseRequest->canConvert(),
            'conversion_url' => $purchaseRequest->canConvert()
                ? route('purchases.index', ['action' => 'create', 'purchase_request_id' => $purchaseRequest->id])
                : null,
            'conversion_note' => $purchaseRequest->canConvert()
                ? 'Data kebutuhan siap diteruskan ke Purchase Order. Supplier dan nilai transaksi dilengkapi pada tahap berikutnya.'
                : ($purchaseRequest->convertedPurchaseOrder
                    ? 'Sudah terhubung dengan Purchase Order '.$purchaseRequest->convertedPurchaseOrder->purchase_number.'.'
                    : 'Purchase Request belum memenuhi syarat konversi.'),
            'can_edit' => request()->user()?->can('update', $purchaseRequest) ?? false,
            'can_submit' => $purchaseRequest->canSubmit() && (request()->user()?->hasPermission('purchase-requests.edit') ?? false),
            'can_cancel' => $purchaseRequest->canCancel() && (request()->user()?->hasPermission('purchase-requests.edit') ?? false),
            'can_approve' => request()->user()?->can('approve', $purchaseRequest) ?? false,
            'can_delete' => request()->user()?->can('delete', $purchaseRequest) ?? false,
            'preview_url' => route('purchase-requests.preview', $purchaseRequest),
            'print_url' => route('purchase-requests.print', $purchaseRequest),
            'pdf_url' => route('purchase-requests.export.detail', [$purchaseRequest, 'pdf']),
            'excel_url' => route('purchase-requests.export.detail', [$purchaseRequest, 'excel']),
        ];
    }
}
