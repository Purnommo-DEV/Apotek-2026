<?php

namespace App\Http\Controllers\Master;

use App\Enums\SupplierPaymentStatus;
use App\Enums\SupplierStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SupplierPayment\StoreSupplierPaymentRequest;
use App\Http\Requests\SupplierPayment\UpdateSupplierPaymentRequest;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\SupplierPaymentAttachment;
use App\Services\Master\AuditTrailService;
use App\Services\Master\DocumentRegistryService;
use App\Services\Master\ImportExportService;
use App\Services\Master\SupplierPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Yajra\DataTables\Facades\DataTables;

class SupplierPaymentController extends Controller
{
    public function index(Request $request, SupplierPaymentService $service): View
    {
        Gate::authorize('viewAny', SupplierPayment::class);

        return view('master.supplier-payments.index', [
            'paymentKpis' => $service->kpis(),
            'statuses' => SupplierPaymentStatus::cases(),
            'branches' => $request->user()->accessibleBranches(),
            'suppliers' => Supplier::query()->where('status', SupplierStatus::Active)->orderBy('name')->get(['id', 'code', 'name']),
            'invoices' => $service->eligibleInvoices()->limit(500)->get(),
            'paymentMethods' => [
                'transfer' => 'Transfer Bank',
                'cash' => 'Tunai',
                'giro' => 'Giro',
                'virtual_account' => 'Virtual Account',
            ],
        ]);
    }

    public function datatable(Request $request, SupplierPaymentService $service): JsonResponse
    {
        Gate::authorize('viewAny', SupplierPayment::class);
        $filters = $request->only(['supplier_id', 'supplier_invoice_id', 'purchase_order_id', 'branch_id', 'status', 'payment_method', 'date_from', 'date_to']);
        $filters['search'] = $request->input('search.value', $request->input('search', ''));

        return DataTables::eloquent($service->query($filters))
            ->addColumn('supplier_name', fn (SupplierPayment $payment): string => $payment->supplier?->name ?? '-')
            ->addColumn('invoice_number', fn (SupplierPayment $payment): string => $payment->supplierInvoice?->invoice_number ?? '-')
            ->addColumn('payment_date_label', fn (SupplierPayment $payment): string => date_id($payment->payment_date))
            ->addColumn('amount_label', fn (SupplierPayment $payment): string => currency($payment->amount))
            ->addColumn('outstanding_before_label', fn (SupplierPayment $payment): string => currency($payment->outstanding_before))
            ->addColumn('outstanding_after_label', fn (SupplierPayment $payment): string => currency($payment->outstanding_after))
            ->addColumn('payment_method_label', fn (SupplierPayment $payment): string => $service->paymentMethodLabel($payment->payment_method))
            ->addColumn('status_label', fn (SupplierPayment $payment): string => $payment->status->label())
            ->addColumn('status_badge', fn (SupplierPayment $payment): string => $payment->status->badge())
            ->addColumn('can_edit', fn (SupplierPayment $payment): bool => $request->user()->can('update', $payment))
            ->addColumn('can_verify', fn (SupplierPayment $payment): bool => $request->user()->can('verify', $payment))
            ->addColumn('can_settle', fn (SupplierPayment $payment): bool => $request->user()->can('settle', $payment))
            ->addColumn('can_cancel', fn (SupplierPayment $payment): bool => $request->user()->can('cancel', $payment))
            ->toJson();
    }

    public function invoiceContext(Request $request, SupplierInvoice $supplierInvoice, SupplierPaymentService $service): JsonResponse
    {
        Gate::authorize('viewAny', SupplierPayment::class);

        return response()->json(['data' => $service->invoiceContext($supplierInvoice, $request->integer('current_payment_id') ?: null)]);
    }

    public function invoiceSummary(Request $request, SupplierInvoice $supplierInvoice, SupplierPaymentService $service): JsonResponse
    {
        Gate::authorize('viewAny', SupplierPayment::class);

        return response()->json(['data' => $service->invoiceSummary($supplierInvoice, $request->user())]);
    }

    public function supplierSummary(Supplier $supplier, SupplierPaymentService $service): JsonResponse
    {
        Gate::authorize('viewAny', SupplierPayment::class);

        return response()->json(['data' => $service->supplierSummary($supplier)]);
    }

    public function purchaseSummary(PurchaseOrder $purchase, SupplierPaymentService $service): JsonResponse
    {
        Gate::authorize('viewAny', SupplierPayment::class);

        return response()->json(['data' => $service->purchaseSummary($purchase)]);
    }

    public function store(StoreSupplierPaymentRequest $request, SupplierPaymentService $service): JsonResponse
    {
        $payment = $service->create($request->validated(), $request->user(), $this->attachments($request));

        return response()->json([
            'message' => 'Draf Pembayaran Supplier berhasil dibuat.',
            'data' => $service->payload($payment, $request->user()),
        ], 201);
    }

    public function show(Request $request, SupplierPayment $supplierPayment, SupplierPaymentService $service): JsonResponse
    {
        Gate::authorize('view', $supplierPayment);

        return response()->json(['data' => $service->payload($supplierPayment, $request->user())]);
    }

    public function update(UpdateSupplierPaymentRequest $request, SupplierPayment $supplierPayment, SupplierPaymentService $service): JsonResponse
    {
        $payment = $service->update($supplierPayment, $request->validated(), $request->user(), $this->attachments($request));

        return response()->json([
            'message' => 'Draf Pembayaran Supplier berhasil diperbarui.',
            'data' => $service->payload($payment, $request->user()),
        ]);
    }

    public function verify(Request $request, SupplierPayment $supplierPayment, SupplierPaymentService $service): JsonResponse
    {
        Gate::authorize('verify', $supplierPayment);
        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);
        $payment = $service->verify($supplierPayment, $request->user(), $validated['notes'] ?? null);

        return response()->json(['message' => 'Pembayaran Supplier berhasil diverifikasi.', 'data' => $service->payload($payment, $request->user())]);
    }

    public function settle(Request $request, SupplierPayment $supplierPayment, SupplierPaymentService $service): JsonResponse
    {
        Gate::authorize('settle', $supplierPayment);
        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);
        $payment = $service->settle($supplierPayment, $request->user(), $validated['notes'] ?? null);

        return response()->json(['message' => 'Settlement pembayaran berhasil dicatat melalui mekanisme keuangan existing.', 'data' => $service->payload($payment, $request->user())]);
    }

    public function cancel(Request $request, SupplierPayment $supplierPayment, SupplierPaymentService $service): JsonResponse
    {
        Gate::authorize('cancel', $supplierPayment);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $payment = $service->cancel($supplierPayment, $request->user(), $validated['reason']);

        return response()->json(['message' => 'Pembayaran Supplier berhasil dibatalkan sebelum settlement.', 'data' => $service->payload($payment, $request->user())]);
    }

    public function previewAttachment(string $supplierPayment, string $attachment): BinaryFileResponse
    {
        $supplierPayment = SupplierPayment::withoutGlobalScope('accessible_branch')->findOrFail($supplierPayment);
        Gate::authorize('view', $supplierPayment);
        $attachment = SupplierPaymentAttachment::withoutGlobalScope('accessible_branch_through')->findOrFail($attachment);
        $this->assertAttachment($supplierPayment, $attachment);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return response()->file(Storage::disk($attachment->disk)->path($attachment->path), [
            'Content-Type' => $attachment->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.str_replace('"', '', $attachment->original_name).'"',
        ]);
    }

    public function downloadAttachment(string $supplierPayment, string $attachment): BinaryFileResponse
    {
        $supplierPayment = SupplierPayment::withoutGlobalScope('accessible_branch')->findOrFail($supplierPayment);
        Gate::authorize('view', $supplierPayment);
        $attachment = SupplierPaymentAttachment::withoutGlobalScope('accessible_branch_through')->findOrFail($attachment);
        $this->assertAttachment($supplierPayment, $attachment);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name);
    }

    public function destroyAttachment(Request $request, string $supplierPayment, string $attachment, SupplierPaymentService $service): JsonResponse
    {
        $supplierPayment = SupplierPayment::withoutGlobalScope('accessible_branch')->findOrFail($supplierPayment);
        Gate::authorize('update', $supplierPayment);
        $attachment = SupplierPaymentAttachment::withoutGlobalScope('accessible_branch_through')->findOrFail($attachment);
        $this->assertAttachment($supplierPayment, $attachment);
        $payment = $service->removeAttachment($supplierPayment, $attachment, $request->user());

        return response()->json(['message' => 'Lampiran pembayaran berhasil dihapus.', 'data' => $service->payload($payment, $request->user())]);
    }

    public function export(Request $request, string $format, SupplierPaymentService $service, ImportExportService $exportService, AuditTrailService $auditTrailService)
    {
        abort_unless($request->user()->hasPermission('supplier-payments.export'), 403);
        abort_unless(in_array($format, ['excel', 'pdf'], true), 404);
        $filters = $request->query();
        $rows = $service->query($filters)->limit(5000)->get()->map(fn (SupplierPayment $payment): array => [
            $payment->payment_number,
            $payment->supplier?->name,
            $payment->supplierInvoice?->invoice_number,
            $payment->payment_date?->toDateString(),
            (float) $payment->amount,
            (float) $payment->outstanding_before,
            (float) $payment->outstanding_after,
            $service->paymentMethodLabel($payment->payment_method),
            $payment->reference_number,
            $payment->status->label(),
        ])->all();
        $headers = ['Nomor Pembayaran', 'Supplier', 'Invoice Supplier', 'Tanggal', 'Nominal Pembayaran', 'Outstanding Sebelum', 'Outstanding Sesudah', 'Metode', 'Referensi', 'Status'];
        $options = ['title' => 'Daftar Pembayaran Supplier', 'filters' => $filters, 'orientation' => 'landscape'];
        $binary = $format === 'excel' ? $exportService->excelHtml($headers, $rows, $options) : $exportService->pdf($headers, $rows, $options);
        $auditTrailService->record('supplier_payment.list_exported', 'exported', $request->user()->id, 'supplier-payments', null, null, ['format' => $format, 'row_count' => count($rows)], 'Daftar Pembayaran Supplier diekspor ke '.$format.'.');

        return response($binary, 200, [
            'Content-Type' => $format === 'excel' ? ImportExportService::EXCEL_MIME_TYPE : 'application/pdf',
            'Content-Disposition' => 'attachment; filename="supplier-payments-'.now()->format('YmdHis').'.'.($format === 'excel' ? ImportExportService::EXCEL_EXTENSION : 'pdf').'"',
        ]);
    }

    public function exportDetail(Request $request, SupplierPayment $supplierPayment, string $format, SupplierPaymentService $service, ImportExportService $exportService, DocumentRegistryService $registryService, AuditTrailService $auditTrailService)
    {
        Gate::authorize('export', $supplierPayment);
        abort_unless(in_array($format, ['excel', 'pdf'], true), 404);
        $payment = $service->load($supplierPayment);
        $headers = ['Nomor Pembayaran', 'Supplier', 'Invoice Supplier', 'Tanggal', 'Metode', 'Referensi', 'Nominal', 'Outstanding Sebelum', 'Outstanding Sesudah', 'Status'];
        $rows = [[
            $payment->payment_number,
            $payment->supplier?->name,
            $payment->supplierInvoice?->invoice_number,
            $payment->payment_date?->toDateString(),
            $service->paymentMethodLabel($payment->payment_method),
            $payment->reference_number,
            (float) $payment->amount,
            (float) $payment->outstanding_before,
            (float) $payment->outstanding_after,
            $payment->status->label(),
        ]];
        $options = ['title' => 'Bukti Pembayaran Supplier '.$payment->payment_number, 'filters' => ['supplier' => $payment->supplier?->name, 'invoice_supplier' => $payment->supplierInvoice?->invoice_number], 'orientation' => 'landscape'];
        $binary = $format === 'excel' ? $exportService->excelHtml($headers, $rows, $options) : $exportService->pdf($headers, $rows, $options);
        if ($format === 'pdf') {
            $registry = $registryService->ensureFromPrintDocument($service->documentPayload($payment), $request->user());
            $registryService->storePdf($registry, $binary, $request->user());
        }
        $auditTrailService->record('supplier_payment.exported', 'exported', $request->user()->id, 'supplier-payments', $payment, null, ['format' => $format], 'Pembayaran Supplier '.$payment->payment_number.' diekspor ke '.$format.'.');

        return response($binary, 200, [
            'Content-Type' => $format === 'excel' ? ImportExportService::EXCEL_MIME_TYPE : 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$payment->payment_number.'.'.($format === 'excel' ? ImportExportService::EXCEL_EXTENSION : 'pdf').'"',
        ]);
    }

    public function preview(Request $request, SupplierPayment $supplierPayment, SupplierPaymentService $service, DocumentRegistryService $registryService): View
    {
        Gate::authorize('view', $supplierPayment);
        $payment = $service->load($supplierPayment);
        $registry = $registryService->ensureFromPrintDocument($service->documentPayload($payment), $request->user());

        return view('master.supplier-payments.print', compact('payment', 'registry') + ['autoPrint' => false, 'service' => $service]);
    }

    public function print(Request $request, SupplierPayment $supplierPayment, SupplierPaymentService $service, DocumentRegistryService $registryService, AuditTrailService $auditTrailService): View
    {
        Gate::authorize('export', $supplierPayment);
        $payment = $service->load($supplierPayment);
        $registry = $registryService->ensureFromPrintDocument($service->documentPayload($payment), $request->user());
        $registryService->recordPrintActivity($registry, $request->user(), ['action' => 'print', 'status' => 'success', 'printer' => 'Browser Print', 'copy_count' => 1]);
        $auditTrailService->record('supplier_payment.printed', 'printed', $request->user()->id, 'supplier-payments', $payment, null, ['document_registry_id' => $registry->id], 'Bukti Pembayaran Supplier '.$payment->payment_number.' dicetak.');

        return view('master.supplier-payments.print', compact('payment', 'registry') + ['autoPrint' => true, 'service' => $service]);
    }

    /** @return array<int, UploadedFile> */
    private function attachments(Request $request): array
    {
        $files = $request->file('attachments', []);

        return is_array($files) ? $files : ($files !== null ? [$files] : []);
    }

    private function assertAttachment(SupplierPayment $payment, SupplierPaymentAttachment $attachment): void
    {
        abort_unless((int) $attachment->supplier_payment_id === (int) $payment->id, 404);
    }
}
