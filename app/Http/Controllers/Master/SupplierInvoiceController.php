<?php

namespace App\Http\Controllers\Master;

use App\Enums\SupplierInvoiceStatus;
use App\Enums\SupplierStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SupplierInvoice\StoreSupplierInvoiceRequest;
use App\Http\Requests\SupplierInvoice\UpdateSupplierInvoiceRequest;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierInvoiceAttachment;
use App\Services\Master\AuditTrailService;
use App\Services\Master\DocumentRegistryService;
use App\Services\Master\ImportExportService;
use App\Services\Master\SupplierInvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Yajra\DataTables\Facades\DataTables;

class SupplierInvoiceController extends Controller
{
    public function index(Request $request, SupplierInvoiceService $service): View
    {
        Gate::authorize('viewAny', SupplierInvoice::class);
        $invoices = SupplierInvoice::query();

        return view('master.supplier-invoices.index', [
            'invoiceKpis' => [
                'total' => (clone $invoices)->count(),
                'awaiting_payment' => (clone $invoices)->whereIn('status', [SupplierInvoiceStatus::Verified->value, SupplierInvoiceStatus::AwaitingPayment->value])->count(),
                'overdue' => (clone $invoices)->where('outstanding_amount', '>', 0)->whereDate('due_date', '<', now()->toDateString())->where('status', '!=', SupplierInvoiceStatus::Cancelled->value)->count(),
                'outstanding' => (float) (clone $invoices)->where('status', '!=', SupplierInvoiceStatus::Cancelled->value)->sum('outstanding_amount'),
            ],
            'statuses' => SupplierInvoiceStatus::cases(),
            'branches' => $request->user()->accessibleBranches(),
            'suppliers' => Supplier::query()->where('status', SupplierStatus::Active)->orderBy('name')->get(['id', 'code', 'name']),
            'purchaseOrders' => PurchaseOrder::query()->latest('purchase_date')->limit(500)->get(['id', 'purchase_number']),
            'goodsReceipts' => $service->eligibleGoodsReceipts()->limit(500)->get(),
        ]);
    }

    public function datatable(Request $request, SupplierInvoiceService $service): JsonResponse
    {
        Gate::authorize('viewAny', SupplierInvoice::class);
        $filters = $request->only([
            'supplier_id', 'branch_id', 'status', 'purchase_order_id', 'invoice_date_from',
            'invoice_date_to', 'due_date_from', 'due_date_to', 'outstanding',
        ]);
        $filters['search'] = $request->input('search.value', $request->input('search', ''));

        return DataTables::eloquent($service->query($filters))
            ->addColumn('invoice_date_label', fn (SupplierInvoice $invoice): string => date_id($invoice->invoice_date))
            ->addColumn('due_date_label', fn (SupplierInvoice $invoice): string => date_id($invoice->due_date))
            ->addColumn('supplier_name', fn (SupplierInvoice $invoice): string => $invoice->supplier?->name ?? '-')
            ->addColumn('purchase_number', fn (SupplierInvoice $invoice): string => $invoice->purchaseOrder?->purchase_number ?? '-')
            ->addColumn('goods_receipt_number', fn (SupplierInvoice $invoice): string => $invoice->goodsReceipt?->receipt_number ?? '-')
            ->addColumn('grand_total_label', fn (SupplierInvoice $invoice): string => currency($invoice->grand_total))
            ->addColumn('outstanding_amount_label', fn (SupplierInvoice $invoice): string => currency($invoice->outstanding_amount))
            ->addColumn('status_label', fn (SupplierInvoice $invoice): string => $invoice->status->label())
            ->addColumn('status_badge', fn (SupplierInvoice $invoice): string => $invoice->status->badge())
            ->addColumn('payment_status_label', fn (SupplierInvoice $invoice): string => $this->paymentStatusLabel($invoice->payment_status))
            ->addColumn('due_status', fn (SupplierInvoice $invoice): array => $this->dueStatus($invoice))
            ->addColumn('can_edit', fn (SupplierInvoice $invoice): bool => $request->user()->can('update', $invoice))
            ->addColumn('can_register', fn (SupplierInvoice $invoice): bool => $invoice->canRegister() && $request->user()->hasPermission('supplier-invoices.edit'))
            ->addColumn('can_verify', fn (SupplierInvoice $invoice): bool => $invoice->canVerify() && $request->user()->can('verify', $invoice))
            ->addColumn('can_cancel', fn (SupplierInvoice $invoice): bool => $request->user()->can('cancel', $invoice))
            ->toJson();
    }

    public function goodsReceiptContext(Request $request, GoodsReceipt $goodsReceipt, SupplierInvoiceService $service): JsonResponse
    {
        Gate::authorize('viewAny', SupplierInvoice::class);
        $current = null;
        if ($request->filled('current_invoice_id')) {
            $current = SupplierInvoice::query()->findOrFail($request->integer('current_invoice_id'));
            Gate::authorize('view', $current);
            $current = $service->load($current);
        }

        return response()->json(['data' => $service->goodsReceiptContext($goodsReceipt, $current)]);
    }

    public function lookup(Request $request, SupplierInvoiceService $service): JsonResponse
    {
        Gate::authorize('viewAny', SupplierInvoice::class);
        $validated = $request->validate([
            'purchase_order_id' => ['nullable', 'integer', 'exists:purchase_orders,id'],
            'goods_receipt_id' => ['nullable', 'integer', 'exists:goods_receipts,id'],
            'invoice_number' => ['nullable', 'string', 'max:120'],
        ]);

        $invoices = $service->query([
            'purchase_order_id' => $validated['purchase_order_id'] ?? null,
            'search' => $validated['invoice_number'] ?? null,
        ])->when(isset($validated['goods_receipt_id']), fn ($query) => $query->where('goods_receipt_id', $validated['goods_receipt_id']))
            ->limit(20)
            ->get();

        return response()->json(['data' => $invoices->map(fn (SupplierInvoice $invoice): array => [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'goods_receipt_id' => $invoice->goods_receipt_id,
            'goods_receipt_number' => $invoice->goodsReceipt?->receipt_number,
            'invoice_date_label' => date_id($invoice->invoice_date),
            'grand_total_label' => currency($invoice->grand_total),
            'outstanding_amount' => (float) $invoice->outstanding_amount,
            'outstanding_amount_label' => currency($invoice->outstanding_amount),
            'status' => $invoice->status->value,
            'status_label' => $invoice->status->label(),
            'payment_status_label' => $this->paymentStatusLabel($invoice->payment_status),
            'detail_url' => route('supplier-invoices.index', ['supplier_invoice_id' => $invoice->id]),
        ])->values()]);
    }

    public function store(StoreSupplierInvoiceRequest $request, SupplierInvoiceService $service): JsonResponse
    {
        $invoice = $service->create($request->validated(), $request->user(), $this->attachments($request));

        return response()->json([
            'message' => 'Draf Invoice Supplier berhasil dibuat.',
            'data' => $service->payload($invoice, $request->user()),
        ], 201);
    }

    public function show(Request $request, SupplierInvoice $supplierInvoice, SupplierInvoiceService $service): JsonResponse
    {
        Gate::authorize('view', $supplierInvoice);

        return response()->json(['data' => $service->payload($supplierInvoice, $request->user())]);
    }

    public function update(UpdateSupplierInvoiceRequest $request, SupplierInvoice $supplierInvoice, SupplierInvoiceService $service): JsonResponse
    {
        $invoice = $service->update($supplierInvoice, $request->validated(), $request->user(), $this->attachments($request));

        return response()->json([
            'message' => 'Draf Invoice Supplier berhasil diperbarui.',
            'data' => $service->payload($invoice, $request->user()),
        ]);
    }

    public function register(Request $request, SupplierInvoice $supplierInvoice, SupplierInvoiceService $service): JsonResponse
    {
        Gate::authorize('view', $supplierInvoice);
        abort_unless($request->user()->hasPermission('supplier-invoices.edit'), 403);
        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);
        $invoice = $service->register($supplierInvoice, $request->user(), $validated['notes'] ?? null);

        return response()->json(['message' => 'Invoice Supplier berhasil diregistrasi.', 'data' => $service->payload($invoice, $request->user())]);
    }

    public function verify(Request $request, SupplierInvoice $supplierInvoice, SupplierInvoiceService $service): JsonResponse
    {
        Gate::authorize('verify', $supplierInvoice);
        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);
        $invoice = $service->verify($supplierInvoice, $request->user(), $validated['notes'] ?? null);

        return response()->json(['message' => 'Invoice Supplier berhasil diverifikasi.', 'data' => $service->payload($invoice, $request->user())]);
    }

    public function awaitingPayment(Request $request, SupplierInvoice $supplierInvoice, SupplierInvoiceService $service): JsonResponse
    {
        Gate::authorize('verify', $supplierInvoice);
        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);
        $invoice = $service->markAwaitingPayment($supplierInvoice, $request->user(), $validated['notes'] ?? null);

        return response()->json(['message' => 'Invoice Supplier ditandai menunggu pembayaran. Tidak ada transaksi pembayaran yang dibuat.', 'data' => $service->payload($invoice, $request->user())]);
    }

    public function cancel(Request $request, SupplierInvoice $supplierInvoice, SupplierInvoiceService $service): JsonResponse
    {
        Gate::authorize('cancel', $supplierInvoice);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $invoice = $service->cancel($supplierInvoice, $request->user(), $validated['reason']);

        return response()->json(['message' => 'Invoice Supplier berhasil dibatalkan.', 'data' => $service->payload($invoice, $request->user())]);
    }

    public function previewAttachment(string $supplierInvoice, string $attachment): BinaryFileResponse
    {
        $supplierInvoice = SupplierInvoice::withoutGlobalScope('accessible_branch')->findOrFail($supplierInvoice);
        Gate::authorize('view', $supplierInvoice);
        $attachment = SupplierInvoiceAttachment::withoutGlobalScope('accessible_branch_through')->findOrFail($attachment);
        $this->assertAttachment($supplierInvoice, $attachment);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return response()->file(Storage::disk($attachment->disk)->path($attachment->path), [
            'Content-Type' => $attachment->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.str_replace('"', '', $attachment->original_name).'"',
        ]);
    }

    public function downloadAttachment(string $supplierInvoice, string $attachment): BinaryFileResponse
    {
        $supplierInvoice = SupplierInvoice::withoutGlobalScope('accessible_branch')->findOrFail($supplierInvoice);
        Gate::authorize('view', $supplierInvoice);
        $attachment = SupplierInvoiceAttachment::withoutGlobalScope('accessible_branch_through')->findOrFail($attachment);
        $this->assertAttachment($supplierInvoice, $attachment);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name);
    }

    public function export(Request $request, string $format, SupplierInvoiceService $service, ImportExportService $exportService, AuditTrailService $auditTrailService)
    {
        abort_unless($request->user()->hasPermission('supplier-invoices.export'), 403);
        abort_unless(in_array($format, ['excel', 'pdf'], true), 404);
        $filters = $request->query();
        $rows = $service->query($filters)->limit(5000)->get()->map(fn (SupplierInvoice $invoice): array => [
            $invoice->invoice_number,
            $invoice->supplier?->name,
            $invoice->purchaseOrder?->purchase_number,
            $invoice->goodsReceipt?->receipt_number,
            $invoice->invoice_date?->toDateString(),
            $invoice->due_date?->toDateString(),
            (float) $invoice->grand_total,
            (float) $invoice->outstanding_amount,
            $invoice->status->label(),
            $this->paymentStatusLabel($invoice->payment_status),
        ])->all();
        $headers = ['Nomor Invoice Supplier', 'Supplier', 'Purchase Order', 'Goods Receiving', 'Tanggal Invoice', 'Tanggal Jatuh Tempo', 'Nilai Invoice', 'Outstanding', 'Status Invoice', 'Status Pembayaran'];
        $options = ['title' => 'Daftar Invoice Supplier', 'filters' => $filters, 'orientation' => 'landscape'];
        $binary = $format === 'excel' ? $exportService->excelHtml($headers, $rows, $options) : $exportService->pdf($headers, $rows, $options);
        $auditTrailService->record('supplier_invoice.list_exported', 'exported', $request->user()->id, 'supplier-invoices', null, null, ['format' => $format, 'row_count' => count($rows)], 'Daftar Invoice Supplier diekspor ke '.$format.'.');

        return response($binary, 200, [
            'Content-Type' => $format === 'excel' ? ImportExportService::EXCEL_MIME_TYPE : 'application/pdf',
            'Content-Disposition' => 'attachment; filename="supplier-invoices-'.now()->format('YmdHis').'.'.($format === 'excel' ? ImportExportService::EXCEL_EXTENSION : 'pdf').'"',
        ]);
    }

    public function exportDetail(Request $request, SupplierInvoice $supplierInvoice, string $format, SupplierInvoiceService $service, ImportExportService $exportService, DocumentRegistryService $registryService, AuditTrailService $auditTrailService)
    {
        Gate::authorize('export', $supplierInvoice);
        abort_unless(in_array($format, ['excel', 'pdf'], true), 404);
        $invoice = $service->load($supplierInvoice);
        [$headers, $rows] = $this->detailRows($invoice);
        $options = ['title' => 'Invoice Supplier '.$invoice->invoice_number, 'filters' => ['supplier' => $invoice->supplier?->name, 'purchase_order' => $invoice->purchaseOrder?->purchase_number, 'goods_receiving' => $invoice->goodsReceipt?->receipt_number], 'orientation' => 'landscape'];
        $binary = $format === 'excel' ? $exportService->excelHtml($headers, $rows, $options) : $exportService->pdf($headers, $rows, $options);

        if ($format === 'pdf') {
            $registry = $registryService->ensureFromPrintDocument($service->documentPayload($invoice), $request->user());
            $registryService->storePdf($registry, $binary, $request->user());
        }
        $auditTrailService->record('supplier_invoice.exported', 'exported', $request->user()->id, 'supplier-invoices', $invoice, null, ['format' => $format], 'Invoice Supplier '.$invoice->invoice_number.' diekspor ke '.$format.'.');

        return response($binary, 200, [
            'Content-Type' => $format === 'excel' ? ImportExportService::EXCEL_MIME_TYPE : 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$invoice->invoice_number.'.'.($format === 'excel' ? ImportExportService::EXCEL_EXTENSION : 'pdf').'"',
        ]);
    }

    public function preview(Request $request, SupplierInvoice $supplierInvoice, SupplierInvoiceService $service, DocumentRegistryService $registryService): View
    {
        Gate::authorize('view', $supplierInvoice);
        $invoice = $service->load($supplierInvoice);
        $registry = $registryService->ensureFromPrintDocument($service->documentPayload($invoice), $request->user());

        return view('master.supplier-invoices.print', compact('invoice', 'registry') + ['autoPrint' => false]);
    }

    public function print(Request $request, SupplierInvoice $supplierInvoice, SupplierInvoiceService $service, DocumentRegistryService $registryService, AuditTrailService $auditTrailService): View
    {
        Gate::authorize('export', $supplierInvoice);
        $invoice = $service->load($supplierInvoice);
        $registry = $registryService->ensureFromPrintDocument($service->documentPayload($invoice), $request->user());
        $registryService->recordPrintActivity($registry, $request->user(), ['action' => 'print', 'status' => 'success', 'printer' => 'Browser Print', 'copy_count' => 1]);
        $auditTrailService->record('supplier_invoice.printed', 'printed', $request->user()->id, 'supplier-invoices', $invoice, null, ['document_registry_id' => $registry->id], 'Invoice Supplier '.$invoice->invoice_number.' dicetak.');

        return view('master.supplier-invoices.print', compact('invoice', 'registry') + ['autoPrint' => true]);
    }

    /** @return array<int, UploadedFile> */
    private function attachments(Request $request): array
    {
        $files = $request->file('attachments', []);

        return is_array($files) ? $files : ($files !== null ? [$files] : []);
    }

    private function assertAttachment(SupplierInvoice $invoice, SupplierInvoiceAttachment $attachment): void
    {
        abort_unless((int) $attachment->supplier_invoice_id === (int) $invoice->id, 404);
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    private function detailRows(SupplierInvoice $invoice): array
    {
        return [
            ['SKU', 'Produk', 'Qty PO', 'Qty Receive', 'Qty Invoice', 'Satuan', 'Harga', 'Diskon', 'Pajak', 'Subtotal', 'Matching'],
            $invoice->items->map(fn ($item): array => [
                $item->sku_snapshot,
                $item->product_name_snapshot,
                (float) $item->ordered_quantity,
                (float) $item->received_quantity,
                (float) $item->invoice_quantity,
                $item->unit_snapshot,
                (float) $item->unit_price,
                (float) $item->discount_amount,
                (float) $item->tax_amount,
                (float) $item->line_total,
                $item->matching_status === 'matched' ? 'Sesuai' : 'Perlu Ditinjau',
            ])->all(),
        ];
    }

    /** @return array{status: string, label: string, badge: string} */
    private function dueStatus(SupplierInvoice $invoice): array
    {
        if ((float) $invoice->outstanding_amount <= 0) {
            return ['status' => 'paid', 'label' => 'Lunas', 'badge' => 'emerald'];
        }
        $days = now()->startOfDay()->diffInDays($invoice->due_date->copy()->startOfDay(), false);
        if ($days < 0) {
            return ['status' => 'overdue', 'label' => 'Terlambat', 'badge' => 'rose'];
        }
        if ($days <= 7) {
            return ['status' => 'due_soon', 'label' => 'Jatuh Tempo Segera', 'badge' => 'amber'];
        }

        return ['status' => 'safe', 'label' => 'Aman', 'badge' => 'emerald'];
    }

    private function paymentStatusLabel(string $status): string
    {
        return match ($status) {
            'partial' => 'Sebagian Dibayar',
            'paid' => 'Lunas',
            default => 'Belum Dibayar',
        };
    }
}
