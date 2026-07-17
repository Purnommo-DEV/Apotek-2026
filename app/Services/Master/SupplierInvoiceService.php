<?php

namespace App\Services\Master;

use App\Enums\CreditNoteStatus;
use App\Enums\PurchaseStatus;
use App\Enums\SupplierInvoiceStatus;
use App\Enums\SupplierPaymentStatus;
use App\Models\AuditLog;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\DocumentRegistry;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierInvoiceAttachment;
use App\Models\SupplierInvoiceItem;
use App\Models\SupplierInvoiceStatusHistory;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Foundation\AttachmentLifecycleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class SupplierInvoiceService
{
    public function __construct(
        private readonly AuditTrailService $auditTrailService,
        private readonly AttachmentLifecycleService $attachmentLifecycleService
    ) {}

    /** @return Builder<SupplierInvoice> */
    public function query(array $filters = []): Builder
    {
        $term = trim((string) ($filters['search'] ?? ''));

        return SupplierInvoice::query()
            ->with([
                'branch:id,code,name',
                'supplier:id,code,name',
                'purchaseOrder:id,purchase_number',
                'goodsReceipt:id,receipt_number,receipt_date',
                'creator:id,name',
            ])
            ->when($term !== '', function (Builder $query) use ($term): void {
                $query->where(function (Builder $nested) use ($term): void {
                    $nested->where('invoice_number', 'like', "%{$term}%")
                        ->orWhereHas('supplier', fn (Builder $supplier): Builder => $supplier->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"))
                        ->orWhereHas('purchaseOrder', fn (Builder $purchase): Builder => $purchase->where('purchase_number', 'like', "%{$term}%"))
                        ->orWhereHas('goodsReceipt', fn (Builder $receipt): Builder => $receipt->where('receipt_number', 'like', "%{$term}%"));
                });
            })
            ->when(filled($filters['supplier_id'] ?? null), fn (Builder $query): Builder => $query->where('supplier_id', $filters['supplier_id']))
            ->when(filled($filters['branch_id'] ?? null), fn (Builder $query): Builder => $query->where('branch_id', $filters['branch_id']))
            ->when(filled($filters['status'] ?? null), fn (Builder $query): Builder => $query->where('status', $filters['status']))
            ->when(filled($filters['purchase_order_id'] ?? null), fn (Builder $query): Builder => $query->where('purchase_order_id', $filters['purchase_order_id']))
            ->when(filled($filters['invoice_date_from'] ?? null), fn (Builder $query): Builder => $query->whereDate('invoice_date', '>=', $filters['invoice_date_from']))
            ->when(filled($filters['invoice_date_to'] ?? null), fn (Builder $query): Builder => $query->whereDate('invoice_date', '<=', $filters['invoice_date_to']))
            ->when(filled($filters['due_date_from'] ?? null), fn (Builder $query): Builder => $query->whereDate('due_date', '>=', $filters['due_date_from']))
            ->when(filled($filters['due_date_to'] ?? null), fn (Builder $query): Builder => $query->whereDate('due_date', '<=', $filters['due_date_to']))
            ->when(($filters['outstanding'] ?? null) === 'open', fn (Builder $query): Builder => $query->where('outstanding_amount', '>', 0))
            ->when(($filters['outstanding'] ?? null) === 'settled', fn (Builder $query): Builder => $query->where('outstanding_amount', '<=', 0))
            ->latest('invoice_date')
            ->latest('id');
    }

    /** @return Builder<GoodsReceipt> */
    public function eligibleGoodsReceipts(?int $currentInvoiceId = null): Builder
    {
        return GoodsReceipt::query()
            ->with(['supplier:id,code,name', 'purchaseOrder:id,purchase_number,status'])
            ->whereHas('items')
            ->where(function (Builder $query) use ($currentInvoiceId): void {
                $query->whereDoesntHave('supplierInvoice')
                    ->when($currentInvoiceId !== null, fn (Builder $nested): Builder => $nested->orWhereHas('supplierInvoice', fn (Builder $invoice): Builder => $invoice->whereKey($currentInvoiceId)));
            })
            ->latest('receipt_date')
            ->latest('id');
    }

    /** @return array<string, mixed> */
    public function goodsReceiptContext(GoodsReceipt $receipt, ?SupplierInvoice $current = null): array
    {
        $receipt = GoodsReceipt::query()
            ->with([
                'branch:id,code,name',
                'supplier:id,code,name,lead_time_days,payment_term_days',
                'purchaseOrder:id,supplier_id,branch_id,purchase_number,purchase_date,status,subtotal,discount_total,tax_total,grand_total,supplier_invoice_number',
                'items.purchaseOrderItem:id,purchase_order_id,medicine_id,unit_id,quantity,received_quantity,unit_price,discount_percent,discount_amount,tax_percent,tax_amount,line_total',
                'items.medicine:id,code,name,medicine_unit_id,purchase_unit_id',
                'items.unit:id,name,symbol',
                'items.medicine.unit:id,name,symbol',
                'items.medicine.purchaseUnit:id,name,symbol',
            ])
            ->findOrFail($receipt->id);

        $existing = SupplierInvoice::query()->where('goods_receipt_id', $receipt->id)->first();
        if ($existing instanceof SupplierInvoice && (! $current instanceof SupplierInvoice || $existing->id !== $current->id)) {
            throw ValidationException::withMessages(['goods_receipt_id' => 'Goods Receiving ini sudah memiliki Invoice Supplier.']);
        }

        return [
            'goods_receipt' => [
                'id' => $receipt->id,
                'number' => $receipt->receipt_number,
                'date' => $receipt->receipt_date?->toDateString(),
                'date_label' => date_id($receipt->receipt_date),
                'status' => 'completed',
                'status_label' => 'Selesai Dicatat',
                'supplier_invoice_number' => $receipt->supplier_invoice_number,
                'total_received_quantity' => (float) $receipt->total_received_qty,
                'total_received_quantity_label' => number($receipt->total_received_qty, 2),
            ],
            'supplier' => [
                'id' => $receipt->supplier_id,
                'code' => $receipt->supplier?->code,
                'name' => $receipt->supplier?->name,
                'payment_term_days' => (int) ($receipt->supplier?->payment_term_days ?? 0),
            ],
            'purchase_order' => [
                'id' => $receipt->purchase_order_id,
                'number' => $receipt->purchaseOrder?->purchase_number,
                'date' => $receipt->purchaseOrder?->purchase_date?->toDateString(),
                'status' => $receipt->purchaseOrder?->status?->value,
                'status_label' => $receipt->purchaseOrder?->status?->label(),
                'grand_total' => (float) ($receipt->purchaseOrder?->grand_total ?? 0),
                'grand_total_label' => currency($receipt->purchaseOrder?->grand_total ?? 0),
            ],
            'items' => $receipt->items->map(function (GoodsReceiptItem $item) use ($current): array {
                $purchaseItem = $item->purchaseOrderItem;
                $currentItem = $current?->items?->firstWhere('goods_receipt_item_id', $item->id);
                $quantity = (float) ($currentItem?->invoice_quantity ?? $item->received_quantity);
                $line = $this->lineSnapshot($item, $quantity);

                return [
                    ...$line,
                    'invoice_quantity' => $quantity,
                    'invoice_quantity_label' => number($quantity, 2),
                    'purchase_order_item_id' => $purchaseItem?->id,
                ];
            })->values()->all(),
            'smart_information' => $this->supplierSmartInformation($receipt->supplier_id, $current?->id),
            'procurement_summary' => $this->procurementSummary($receipt->purchaseOrder, $receipt, $current),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $attachments
     */
    public function create(array $data, User $actor, array $attachments = []): SupplierInvoice
    {
        $pendingFiles = [];
        try {
            $result = DB::transaction(function () use ($data, $actor, $attachments, &$pendingFiles): SupplierInvoice {
                $receipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($data['goods_receipt_id']);
                $actor->authorizeBranch($receipt->branch_id);
                $this->assertReceiptAvailable($receipt);
                $this->assertLegacyInvoiceNumber($receipt, $data['invoice_number']);

                $invoice = SupplierInvoice::query()->create([
                    'branch_id' => $receipt->branch_id,
                    'supplier_id' => $receipt->supplier_id,
                    'purchase_order_id' => $receipt->purchase_order_id,
                    'goods_receipt_id' => $receipt->id,
                    'created_by' => $actor->id,
                    'invoice_number' => $data['invoice_number'],
                    'invoice_date' => $data['invoice_date'],
                    'due_date' => $data['due_date'],
                    'status' => SupplierInvoiceStatus::Draft,
                    'payment_status' => 'unpaid',
                    'other_cost' => round((float) ($data['other_cost'] ?? 0), 2),
                    'notes' => $data['notes'] ?? null,
                ]);

                $this->syncItems($invoice, $receipt, $data['items']);
                $this->recalculate($invoice);
                $this->storeAttachments($invoice, $attachments, $actor, $pendingFiles);
                $this->recordStatus($invoice, null, SupplierInvoiceStatus::Draft, $actor, 'Draf Invoice Supplier dibuat.');
                $this->audit('supplier_invoice.created', 'created', $invoice, $actor, null, $this->summary($invoice), 'Draf Invoice Supplier '.$invoice->invoice_number.' dibuat dari Goods Receiving '.$receipt->receipt_number.'.');

                return $this->load($invoice);
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);

        return $this->load($result);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $attachments
     */
    public function update(SupplierInvoice $invoice, array $data, User $actor, array $attachments = []): SupplierInvoice
    {
        $actor->authorizeBranch($invoice->branch_id);

        if (! $invoice->isEditable()) {
            throw ValidationException::withMessages(['status' => 'Hanya Invoice Supplier berstatus Draf yang dapat diubah.']);
        }

        $pendingFiles = [];
        $deletions = [];
        try {
            $result = DB::transaction(function () use ($invoice, $data, $actor, $attachments, &$pendingFiles, &$deletions): SupplierInvoice {
                $invoice = SupplierInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
                $before = $this->summary($invoice);
                $receipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($data['goods_receipt_id']);
                $actor->authorizeBranch($receipt->branch_id);
                $this->assertSettlementAllocationOrder($invoice);
                $this->assertReceiptAvailable($receipt, $invoice->id);
                $this->assertLegacyInvoiceNumber($receipt, $data['invoice_number']);

                $invoice->fill([
                    'branch_id' => $receipt->branch_id,
                    'supplier_id' => $receipt->supplier_id,
                    'purchase_order_id' => $receipt->purchase_order_id,
                    'goods_receipt_id' => $receipt->id,
                    'invoice_number' => $data['invoice_number'],
                    'invoice_date' => $data['invoice_date'],
                    'due_date' => $data['due_date'],
                    'other_cost' => round((float) ($data['other_cost'] ?? 0), 2),
                    'notes' => $data['notes'] ?? null,
                ])->save();

                $this->syncItems($invoice, $receipt, $data['items']);
                $this->recalculate($invoice);
                $removed = $this->removeAttachments($invoice, $data['remove_attachment_ids'] ?? [], $deletions);
                $uploaded = $this->storeAttachments($invoice, $attachments, $actor, $pendingFiles);
                $this->audit('supplier_invoice.updated', 'updated', $invoice, $actor, $before, $this->summary($invoice), 'Draf Invoice Supplier '.$invoice->invoice_number.' diperbarui.');
                if ($uploaded > 0 || $removed > 0) {
                    $this->audit('supplier_invoice.attachments_changed', 'attachments_changed', $invoice, $actor, null, ['uploaded' => $uploaded, 'removed' => $removed], 'Lampiran Invoice Supplier diperbarui.');
                }

                return $this->load($invoice);
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            $this->attachmentLifecycleService->cancelDeletions($deletions);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);
        $this->attachmentLifecycleService->commitDeletions($deletions);

        return $this->load($result);
    }

    public function register(SupplierInvoice $invoice, User $actor, ?string $notes = null): SupplierInvoice
    {
        $actor->authorizeBranch($invoice->branch_id);

        if (! $invoice->canRegister()) {
            throw ValidationException::withMessages(['status' => 'Hanya Draf yang dapat diregistrasi.']);
        }

        return DB::transaction(function () use ($invoice, $actor, $notes): SupplierInvoice {
            $invoice = SupplierInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $before = $this->summary($invoice);
            $this->transition($invoice, SupplierInvoiceStatus::Registered, $actor, $notes ?: 'Invoice Supplier diregistrasi.');
            $invoice->forceFill(['registered_by' => $actor->id, 'registered_at' => now()])->save();
            $this->syncLegacyReferences($invoice);
            $this->audit('supplier_invoice.registered', 'registered', $invoice, $actor, $before, $this->summary($invoice), 'Invoice Supplier '.$invoice->invoice_number.' diregistrasi.');

            return $this->load($invoice);
        });
    }

    public function verify(SupplierInvoice $invoice, User $actor, ?string $notes = null): SupplierInvoice
    {
        $actor->authorizeBranch($invoice->branch_id);

        if (! $invoice->canVerify()) {
            throw ValidationException::withMessages(['status' => 'Invoice Supplier harus berstatus Diregistrasi sebelum diverifikasi.']);
        }

        return DB::transaction(function () use ($invoice, $actor, $notes): SupplierInvoice {
            $invoice = SupplierInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $before = $this->summary($invoice);
            $this->transition($invoice, SupplierInvoiceStatus::Verified, $actor, $notes ?: 'Invoice Supplier diverifikasi.');
            $invoice->forceFill(['verified_by' => $actor->id, 'verified_at' => now()])->save();
            $this->audit('supplier_invoice.verified', 'verified', $invoice, $actor, $before, $this->summary($invoice), 'Invoice Supplier '.$invoice->invoice_number.' diverifikasi. Three-way matching tetap bersifat informasi.');

            return $this->load($invoice);
        });
    }

    public function markAwaitingPayment(SupplierInvoice $invoice, User $actor, ?string $notes = null): SupplierInvoice
    {
        $actor->authorizeBranch($invoice->branch_id);

        if (! $invoice->canAwaitPayment()) {
            throw ValidationException::withMessages(['status' => 'Invoice Supplier harus diverifikasi sebelum disiapkan untuk pembayaran.']);
        }

        return DB::transaction(function () use ($invoice, $actor, $notes): SupplierInvoice {
            $invoice = SupplierInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if (! $invoice->canAwaitPayment()) {
                throw ValidationException::withMessages(['status' => 'Invoice Supplier harus diverifikasi sebelum disiapkan untuk pembayaran.']);
            }

            $before = $this->summary($invoice);
            $isPrepaid = (float) $invoice->outstanding_amount <= 0;
            $target = $isPrepaid ? SupplierInvoiceStatus::Paid : SupplierInvoiceStatus::AwaitingPayment;
            $transitionNotes = $notes ?: ($isPrepaid
                ? 'Invoice telah diselesaikan oleh pembayaran atau Credit Note pada Purchase Order sumber.'
                : 'Invoice siap menjadi dasar pembayaran pada BA-PI-002.');
            $this->transition($invoice, $target, $actor, $transitionNotes);
            $invoice->forceFill([
                'awaiting_payment_at' => now(),
                'paid_at' => $isPrepaid ? now() : null,
            ])->save();
            $this->audit(
                $isPrepaid ? 'supplier_invoice.prepaid' : 'supplier_invoice.awaiting_payment',
                $isPrepaid ? 'paid' : 'awaiting_payment',
                $invoice,
                $actor,
                $before,
                $this->summary($invoice),
                $isPrepaid
                    ? 'Invoice Supplier '.$invoice->invoice_number.' berstatus lunas berdasarkan settlement Purchase Order sumber; tidak ada pembayaran ganda dibuat.'
                    : 'Invoice Supplier '.$invoice->invoice_number.' siap untuk proses pembayaran berikutnya. Tidak ada pembayaran atau pencatatan keuangan dibuat.'
            );

            return $this->load($invoice);
        });
    }

    public function cancel(SupplierInvoice $invoice, User $actor, string $reason): SupplierInvoice
    {
        $actor->authorizeBranch($invoice->branch_id);

        if (! $invoice->canCancel()) {
            throw ValidationException::withMessages(['status' => 'Invoice Supplier pada status ini tidak dapat dibatalkan.']);
        }

        return DB::transaction(function () use ($invoice, $actor, $reason): SupplierInvoice {
            $invoice = SupplierInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if (! $invoice->canCancel()) {
                throw ValidationException::withMessages(['status' => 'Invoice Supplier pada status ini tidak dapat dibatalkan.']);
            }

            $openPayment = SupplierPayment::query()
                ->where('supplier_invoice_id', $invoice->id)
                ->whereIn('status', [SupplierPaymentStatus::Draft->value, SupplierPaymentStatus::Verified->value])
                ->lockForUpdate()
                ->first(['id', 'payment_number']);

            if ($openPayment instanceof SupplierPayment) {
                throw ValidationException::withMessages([
                    'status' => 'Invoice masih memiliki pembayaran aktif '.$openPayment->payment_number.'. Batalkan pembayaran tersebut terlebih dahulu.',
                ]);
            }

            $before = $this->summary($invoice);
            $this->transition($invoice, SupplierInvoiceStatus::Cancelled, $actor, $reason);
            $invoice->forceFill([
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ])->save();
            $this->audit('supplier_invoice.cancelled', 'cancelled', $invoice, $actor, $before, $this->summary($invoice), 'Invoice Supplier '.$invoice->invoice_number.' dibatalkan: '.$reason);

            return $this->load($invoice);
        });
    }

    public function load(SupplierInvoice $invoice): SupplierInvoice
    {
        return $invoice->load([
            'branch:id,code,name',
            'supplier:id,code,name,lead_time_days,payment_term_days',
            'purchaseOrder:id,purchase_number,purchase_date,status,grand_total',
            'goodsReceipt:id,receipt_number,receipt_date,total_received_qty,delivery_note_number',
            'creator:id,name',
            'registrar:id,name',
            'verifier:id,name',
            'canceller:id,name',
            'items.medicine:id,code,name',
            'items.unit:id,name,symbol',
            'attachments.uploader:id,name',
            'statusHistories.user:id,name',
        ]);
    }

    /** @return array<string, mixed> */
    public function payload(SupplierInvoice $invoice, ?User $actor = null): array
    {
        $invoice = $this->load($invoice);
        $due = $this->dueDateStatus($invoice);
        $smart = $this->supplierSmartInformation($invoice->supplier_id, $invoice->id);
        $procurement = $this->procurementSummary($invoice->purchaseOrder, $invoice->goodsReceipt, $invoice);

        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'invoice_date' => $invoice->invoice_date?->toDateString(),
            'invoice_date_label' => date_id($invoice->invoice_date),
            'due_date' => $invoice->due_date?->toDateString(),
            'due_date_label' => date_id($invoice->due_date),
            'due_status' => $due['status'],
            'due_status_label' => $due['label'],
            'due_status_badge' => $due['badge'],
            'branch_id' => $invoice->branch_id,
            'branch_name' => $invoice->branch?->name,
            'supplier_id' => $invoice->supplier_id,
            'supplier_code' => $invoice->supplier?->code,
            'supplier_name' => $invoice->supplier?->name,
            'purchase_order_id' => $invoice->purchase_order_id,
            'purchase_number' => $invoice->purchaseOrder?->purchase_number,
            'goods_receipt_id' => $invoice->goods_receipt_id,
            'goods_receipt_number' => $invoice->goodsReceipt?->receipt_number,
            'goods_receipt_date_label' => date_id($invoice->goodsReceipt?->receipt_date),
            'status' => $invoice->status->value,
            'status_label' => $invoice->status->label(),
            'status_badge' => $invoice->status->badge(),
            'payment_status' => $invoice->payment_status,
            'payment_status_label' => $this->paymentStatusLabel($invoice->payment_status),
            'matching_status' => $invoice->matching_status,
            'matching_status_label' => $invoice->matching_status === 'matched' ? 'Sesuai' : 'Perlu Ditinjau',
            'matching_warnings' => $invoice->matching_warnings ?? [],
            'subtotal' => (float) $invoice->subtotal,
            'subtotal_label' => currency($invoice->subtotal),
            'discount_total' => (float) $invoice->discount_total,
            'discount_total_label' => currency($invoice->discount_total),
            'tax_total' => (float) $invoice->tax_total,
            'tax_total_label' => currency($invoice->tax_total),
            'other_cost' => (float) $invoice->other_cost,
            'other_cost_label' => currency($invoice->other_cost),
            'grand_total' => (float) $invoice->grand_total,
            'grand_total_label' => currency($invoice->grand_total),
            'credit_note_amount' => (float) $invoice->credit_note_amount,
            'credit_note_amount_label' => currency($invoice->credit_note_amount),
            'paid_amount' => (float) $invoice->paid_amount,
            'paid_amount_label' => currency($invoice->paid_amount),
            'outstanding_amount' => (float) $invoice->outstanding_amount,
            'outstanding_amount_label' => currency($invoice->outstanding_amount),
            'notes' => $invoice->notes,
            'cancellation_reason' => $invoice->cancellation_reason,
            'created_by_name' => $invoice->creator?->name,
            'registered_by_name' => $invoice->registrar?->name,
            'verified_by_name' => $invoice->verifier?->name,
            'items' => $invoice->items->map(fn ($item): array => [
                'id' => $item->id,
                'goods_receipt_item_id' => $item->goods_receipt_item_id,
                'product_name' => $item->product_name_snapshot,
                'sku' => $item->sku_snapshot,
                'unit' => $item->unit_snapshot,
                'ordered_quantity' => (float) $item->ordered_quantity,
                'ordered_quantity_label' => number($item->ordered_quantity, 2),
                'received_quantity' => (float) $item->received_quantity,
                'received_quantity_label' => number($item->received_quantity, 2),
                'invoice_quantity' => (float) $item->invoice_quantity,
                'invoice_quantity_label' => number($item->invoice_quantity, 2),
                'unit_price' => (float) $item->unit_price,
                'unit_price_label' => currency($item->unit_price),
                'discount_percent' => (float) $item->discount_percent,
                'discount_amount' => (float) $item->discount_amount,
                'discount_amount_label' => currency($item->discount_amount),
                'tax_percent' => (float) $item->tax_percent,
                'tax_amount' => (float) $item->tax_amount,
                'tax_amount_label' => currency($item->tax_amount),
                'subtotal' => (float) $item->subtotal,
                'subtotal_label' => currency($item->subtotal),
                'line_total' => (float) $item->line_total,
                'line_total_label' => currency($item->line_total),
                'matching_status' => $item->matching_status,
                'matching_status_label' => $item->matching_status === 'matched' ? 'Sesuai' : 'Perlu Ditinjau',
                'matching_warnings' => $item->matching_warnings ?? [],
            ])->values(),
            'attachments' => $invoice->attachments->map(fn (SupplierInvoiceAttachment $attachment): array => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'is_previewable' => str_starts_with((string) $attachment->mime_type, 'image/') || $attachment->mime_type === 'application/pdf',
                'size' => $attachment->size,
                'size_label' => number($attachment->size / 1024, 1).' KB',
                'uploaded_by' => $attachment->uploader?->name,
                'preview_url' => route('supplier-invoices.attachments.preview', [$invoice, $attachment]),
                'download_url' => route('supplier-invoices.attachments.download', [$invoice, $attachment]),
            ])->values(),
            'timeline' => $this->timeline($invoice),
            'audit_logs' => $this->auditHistory($invoice),
            'documents' => $this->documentHistory($invoice),
            'smart_information' => $smart,
            'procurement_summary' => $procurement,
            'can_edit' => $actor?->can('update', $invoice) ?? false,
            'can_register' => $invoice->canRegister() && ($actor?->hasPermission('supplier-invoices.edit') ?? false),
            'can_verify' => $invoice->canVerify() && ($actor?->can('verify', $invoice) ?? false),
            'can_await_payment' => $invoice->canAwaitPayment() && ($actor?->can('verify', $invoice) ?? false),
            'can_cancel' => $actor?->can('cancel', $invoice) ?? false,
            'preview_url' => route('supplier-invoices.preview', $invoice),
            'print_url' => route('supplier-invoices.print', $invoice),
            'excel_url' => route('supplier-invoices.export.detail', [$invoice, 'excel']),
            'pdf_url' => route('supplier-invoices.export.detail', [$invoice, 'pdf']),
            'detail_url' => route('supplier-invoices.index', ['supplier_invoice_id' => $invoice->id]),
        ];
    }

    /** @return array<string, mixed> */
    public function documentPayload(SupplierInvoice $invoice): array
    {
        $invoice = $this->load($invoice);

        return [
            'type' => 'supplier-invoices.invoice',
            'type_label' => 'Invoice Supplier',
            'number' => $invoice->invoice_number,
            'title' => 'INVOICE SUPPLIER',
            'auditable' => $invoice,
            'paper_size' => 'A4',
            'template' => ['key' => 'supplier-invoice-a4', 'label' => 'Supplier Invoice A4', 'paper_size' => 'A4'],
            'meta' => [
                ['label' => 'Supplier', 'value' => $invoice->supplier?->name ?? '-'],
                ['label' => 'Purchase Order', 'value' => $invoice->purchaseOrder?->purchase_number ?? '-'],
                ['label' => 'Goods Receiving', 'value' => $invoice->goodsReceipt?->receipt_number ?? '-'],
                ['label' => 'Tanggal Invoice', 'value' => date_id($invoice->invoice_date)],
                ['label' => 'Jatuh Tempo', 'value' => date_id($invoice->due_date)],
                ['label' => 'Status', 'value' => $invoice->status->label()],
            ],
            'items' => $invoice->items->map(fn ($item): array => [
                'product' => $item->product_name_snapshot,
                'sku' => $item->sku_snapshot,
                'quantity_po' => (float) $item->ordered_quantity,
                'quantity_receive' => (float) $item->received_quantity,
                'quantity_invoice' => (float) $item->invoice_quantity,
                'unit' => $item->unit_snapshot,
                'unit_price' => (float) $item->unit_price,
                'discount' => (float) $item->discount_amount,
                'tax' => (float) $item->tax_amount,
                'subtotal' => (float) $item->line_total,
                'matching' => $item->matching_status === 'matched' ? 'Sesuai' : 'Perlu Ditinjau',
            ])->all(),
            'totals' => [
                'subtotal' => (float) $invoice->subtotal,
                'discount_total' => (float) $invoice->discount_total,
                'tax_total' => (float) $invoice->tax_total,
                'other_cost' => (float) $invoice->other_cost,
                'grand_total' => (float) $invoice->grand_total,
                'credit_note_amount' => (float) $invoice->credit_note_amount,
                'outstanding_amount' => (float) $invoice->outstanding_amount,
            ],
            'footer_lines' => [
                'Invoice Supplier adalah dokumen tagihan supplier dan bukan bukti pembayaran.',
                'Three-way matching bersifat informasi dan tidak memblokir registrasi.',
            ],
            'actions' => [
                'preview_url' => route('supplier-invoices.preview', $invoice),
                'pdf_url' => route('supplier-invoices.export.detail', [$invoice, 'pdf']),
                'excel_url' => route('supplier-invoices.export.detail', [$invoice, 'excel']),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function supplierSmartInformation(int $supplierId, ?int $excludeInvoiceId = null): array
    {
        $openInvoices = SupplierInvoice::query()
            ->where('supplier_id', $supplierId)
            ->whereNotIn('status', [SupplierInvoiceStatus::Paid->value, SupplierInvoiceStatus::Cancelled->value])
            ->when($excludeInvoiceId !== null, fn (Builder $query): Builder => $query->where('id', '!=', $excludeInvoiceId));
        $lastPurchase = PurchaseOrder::query()->where('supplier_id', $supplierId)->latest('purchase_date')->latest('id')->first(['purchase_number', 'purchase_date']);
        $activeCreditNotes = CreditNote::query()
            ->where('supplier_id', $supplierId)
            ->whereIn('status', [CreditNoteStatus::Active->value, CreditNoteStatus::Partial->value]);
        $creditBalance = (float) CreditNoteLedger::query()
            ->where('supplier_id', $supplierId)
            ->whereIn('credit_note_id', (clone $activeCreditNotes)->select('id'))
            ->sum(DB::raw('credit_amount - debit_amount'));
        $activePurchaseOrders = PurchaseOrder::query()
            ->where('supplier_id', $supplierId)
            ->whereIn('status', [PurchaseStatus::Approved->value, PurchaseStatus::Ordered->value, PurchaseStatus::PartiallyReceived->value])
            ->count();
        $supplier = Supplier::query()->find($supplierId, ['id', 'lead_time_days']);

        return [
            'lead_time_days' => (int) ($supplier?->lead_time_days ?? 0),
            'last_purchase_number' => $lastPurchase?->purchase_number,
            'last_purchase_date' => $lastPurchase?->purchase_date?->toDateString(),
            'last_purchase_date_label' => date_id($lastPurchase?->purchase_date),
            'outstanding_invoice_count' => (clone $openInvoices)->where('outstanding_amount', '>', 0)->count(),
            'outstanding_invoice_amount' => (float) (clone $openInvoices)->sum('outstanding_amount'),
            'outstanding_invoice_amount_label' => currency((clone $openInvoices)->sum('outstanding_amount')),
            'has_outstanding_invoices' => (clone $openInvoices)->where('outstanding_amount', '>', 0)->exists(),
            'active_credit_note_count' => (clone $activeCreditNotes)->count(),
            'active_credit_note_balance' => round($creditBalance, 2),
            'active_credit_note_balance_label' => currency($creditBalance),
            'has_active_credit_note' => $creditBalance > 0,
            'active_purchase_order_count' => $activePurchaseOrders,
        ];
    }

    /** @return array<string, mixed> */
    private function procurementSummary(?PurchaseOrder $purchase, ?GoodsReceipt $receipt, ?SupplierInvoice $invoice): array
    {
        if (! $purchase instanceof PurchaseOrder || ! $receipt instanceof GoodsReceipt) {
            return [];
        }

        $supplierReturns = ReturnOrder::query()->where('purchase_order_id', $purchase->id);
        $creditNotes = CreditNote::query()->where('purchase_order_id', $purchase->id);
        $creditBalance = (float) CreditNoteLedger::query()
            ->whereIn('credit_note_id', (clone $creditNotes)->select('id'))
            ->sum(DB::raw('credit_amount - debit_amount'));

        return [
            'purchase_order' => ['number' => $purchase->purchase_number, 'value' => (float) $purchase->grand_total, 'value_label' => currency($purchase->grand_total), 'status_label' => $purchase->status?->label()],
            'goods_receiving' => ['number' => $receipt->receipt_number, 'date_label' => date_id($receipt->receipt_date), 'quantity' => (float) $receipt->total_received_qty, 'quantity_label' => number($receipt->total_received_qty, 2)],
            'supplier_invoice' => ['number' => $invoice?->invoice_number, 'value' => (float) ($invoice?->grand_total ?? 0), 'value_label' => currency($invoice?->grand_total ?? 0), 'status_label' => $invoice?->status?->label() ?? 'Belum Disimpan'],
            'supplier_return' => ['count' => (clone $supplierReturns)->count(), 'amount' => (float) (clone $supplierReturns)->sum('subtotal'), 'amount_label' => currency((clone $supplierReturns)->sum('subtotal'))],
            'credit_note' => ['count' => (clone $creditNotes)->count(), 'balance' => round($creditBalance, 2), 'balance_label' => currency($creditBalance)],
            'outstanding' => ['amount' => (float) ($invoice?->outstanding_amount ?? 0), 'amount_label' => currency($invoice?->outstanding_amount ?? 0)],
            'payment_status' => $invoice ? $this->paymentStatusLabel($invoice->payment_status) : 'Belum Ada Invoice',
        ];
    }

    /** @param array<int, array<string, mixed>> $items */
    private function syncItems(SupplierInvoice $invoice, GoodsReceipt $receipt, array $items): void
    {
        $receipt->loadMissing(['items.purchaseOrderItem', 'items.medicine.unit', 'items.medicine.purchaseUnit', 'items.unit']);
        $submitted = collect($items)->keyBy(fn (array $item): int => (int) $item['goods_receipt_item_id']);
        $expectedIds = $receipt->items->pluck('id')->sort()->values();
        $submittedIds = $submitted->keys()->map(fn ($id): int => (int) $id)->sort()->values();

        if ($expectedIds->all() !== $submittedIds->all()) {
            throw ValidationException::withMessages(['items' => 'Detail produk harus sama dengan seluruh item pada Goods Receiving yang dipilih.']);
        }

        $positiveCount = $submitted->filter(fn (array $item): bool => (float) $item['invoice_quantity'] > 0)->count();
        if ($positiveCount === 0) {
            throw ValidationException::withMessages(['items' => 'Minimal satu Qty Invoice harus lebih besar dari nol.']);
        }

        $invoice->items()->delete();
        foreach ($receipt->items as $receiptItem) {
            $quantity = round((float) $submitted->get($receiptItem->id)['invoice_quantity'], 2);
            $line = $this->lineSnapshot($receiptItem, $quantity);
            $invoice->items()->create(collect($line)->only((new SupplierInvoiceItem)->getFillable())->all());
        }
    }

    /** @return array<string, mixed> */
    private function lineSnapshot(GoodsReceiptItem $receiptItem, float $invoiceQuantity): array
    {
        $receiptItem->loadMissing(['purchaseOrderItem', 'medicine.unit', 'medicine.purchaseUnit', 'unit']);
        $purchaseItem = $receiptItem->purchaseOrderItem;
        if ($purchaseItem === null) {
            throw ValidationException::withMessages(['items' => 'Item Goods Receiving tidak memiliki detail Purchase Order.']);
        }

        $ordered = round((float) $purchaseItem->quantity, 2);
        $received = round((float) $receiptItem->received_quantity, 2);
        $invoiceQuantity = round($invoiceQuantity, 2);
        $unitPrice = round((float) $purchaseItem->unit_price, 2);
        $subtotal = round($invoiceQuantity * $unitPrice, 2);
        $discountPerUnit = $ordered > 0 ? (float) $purchaseItem->discount_amount / $ordered : 0;
        $taxPerUnit = $ordered > 0 ? (float) $purchaseItem->tax_amount / $ordered : 0;
        $discount = round($invoiceQuantity * $discountPerUnit, 2);
        $tax = round($invoiceQuantity * $taxPerUnit, 2);
        $lineTotal = round($subtotal - $discount + $tax, 2);
        $warnings = [];

        if (abs($ordered - $received) > 0.000001) {
            $warnings[] = 'Qty Receive berbeda dengan Qty PO.';
        }
        if (abs($invoiceQuantity - $received) > 0.000001) {
            $warnings[] = 'Qty Invoice berbeda dengan Qty Receive.';
        }
        if (abs($invoiceQuantity - $ordered) > 0.000001) {
            $warnings[] = 'Qty Invoice berbeda dengan Qty PO.';
        }

        return [
            'goods_receipt_item_id' => $receiptItem->id,
            'purchase_order_item_id' => $purchaseItem->id,
            'medicine_id' => $receiptItem->medicine_id,
            'unit_id' => $receiptItem->unit_id ?? $purchaseItem->unit_id,
            'product_name_snapshot' => $receiptItem->medicine?->name ?? 'Produk',
            'sku_snapshot' => $receiptItem->medicine?->code,
            'unit_snapshot' => $receiptItem->unit?->symbol ?? $receiptItem->medicine?->purchaseUnit?->symbol ?? $receiptItem->medicine?->unit?->symbol,
            'ordered_quantity' => $ordered,
            'ordered_quantity_label' => number($ordered, 2),
            'received_quantity' => $received,
            'received_quantity_label' => number($received, 2),
            'invoice_quantity' => $invoiceQuantity,
            'invoice_quantity_label' => number($invoiceQuantity, 2),
            'unit_price' => $unitPrice,
            'unit_price_label' => currency($unitPrice),
            'discount_percent' => (float) $purchaseItem->discount_percent,
            'discount_amount' => $discount,
            'discount_amount_label' => currency($discount),
            'tax_percent' => (float) $purchaseItem->tax_percent,
            'tax_amount' => $tax,
            'tax_amount_label' => currency($tax),
            'subtotal' => $subtotal,
            'subtotal_label' => currency($subtotal),
            'line_total' => $lineTotal,
            'line_total_label' => currency($lineTotal),
            'matching_status' => $warnings === [] ? 'matched' : 'mismatch',
            'matching_status_label' => $warnings === [] ? 'Sesuai' : 'Perlu Ditinjau',
            'matching_warnings' => $warnings,
        ];
    }

    private function recalculate(SupplierInvoice $invoice): void
    {
        $invoice->load('items');
        $subtotal = round((float) $invoice->items->sum('subtotal'), 2);
        $discount = round((float) $invoice->items->sum('discount_amount'), 2);
        $tax = round((float) $invoice->items->sum('tax_amount'), 2);
        $grandTotal = round($subtotal - $discount + $tax + (float) $invoice->other_cost, 2);
        $settlement = $this->purchaseSettlementAllocation($invoice, $grandTotal);
        $creditNoteAmount = $settlement['credit_note_amount'];
        $paidAmount = $settlement['paid_amount'];
        $outstanding = max(round($grandTotal - $creditNoteAmount - $paidAmount, 2), 0);
        $paymentStatus = $outstanding <= 0
            ? 'paid'
            : (($creditNoteAmount + $paidAmount) > 0 ? 'partial' : 'unpaid');
        $warnings = $invoice->items->flatMap(fn ($item): array => $item->matching_warnings ?? [])->unique()->values()->all();

        $invoice->forceFill([
            'subtotal' => $subtotal,
            'discount_total' => $discount,
            'tax_total' => $tax,
            'grand_total' => $grandTotal,
            'credit_note_amount' => $creditNoteAmount,
            'paid_amount' => $paidAmount,
            'outstanding_amount' => $outstanding,
            'payment_status' => $paymentStatus,
            'matching_status' => $warnings === [] ? 'matched' : 'mismatch',
            'matching_warnings' => $warnings,
        ])->save();
    }

    /** @return array{credit_note_amount: float, paid_amount: float} */
    private function purchaseSettlementAllocation(SupplierInvoice $invoice, float $grandTotal): array
    {
        $purchase = PurchaseOrder::query()->lockForUpdate()->find($invoice->purchase_order_id);
        if (! $purchase instanceof PurchaseOrder || $grandTotal <= 0) {
            return ['credit_note_amount' => 0.0, 'paid_amount' => 0.0];
        }

        $purchaseTotal = round((float) $purchase->grand_total, 2);
        $sourceCredit = min(round((float) $purchase->credit_note_amount, 2), $purchaseTotal);
        $sourceDirect = min(
            round((float) $purchase->cash_amount + (float) $purchase->bank_amount, 2),
            max(round($purchaseTotal - $sourceCredit, 2), 0)
        );
        $priorInvoiceCapacity = round((float) SupplierInvoice::query()
            ->where('purchase_order_id', $purchase->id)
            ->where('id', '<', $invoice->id)
            ->where('status', '!=', SupplierInvoiceStatus::Cancelled->value)
            ->sum('grand_total'), 2);

        $creditConsumedBefore = min($sourceCredit, $priorInvoiceCapacity);
        $remainingPriorCapacity = max(round($priorInvoiceCapacity - $creditConsumedBefore, 2), 0);
        $directConsumedBefore = min($sourceDirect, $remainingPriorCapacity);
        $creditAvailable = max(round($sourceCredit - $creditConsumedBefore, 2), 0);
        $directAvailable = max(round($sourceDirect - $directConsumedBefore, 2), 0);
        $creditForInvoice = min($creditAvailable, $grandTotal);
        $directForInvoice = min($directAvailable, max(round($grandTotal - $creditForInvoice, 2), 0));

        return [
            'credit_note_amount' => round($creditForInvoice, 2),
            'paid_amount' => round($directForInvoice, 2),
        ];
    }

    private function assertSettlementAllocationOrder(SupplierInvoice $invoice): void
    {
        $hasLaterInvoice = SupplierInvoice::query()
            ->where('purchase_order_id', $invoice->purchase_order_id)
            ->where('id', '>', $invoice->id)
            ->where('status', '!=', SupplierInvoiceStatus::Cancelled->value)
            ->exists();

        if (! $hasLaterInvoice) {
            return;
        }

        $purchase = PurchaseOrder::query()->lockForUpdate()->find($invoice->purchase_order_id);
        $sourceSettlement = round(
            (float) ($purchase?->cash_amount ?? 0)
            + (float) ($purchase?->bank_amount ?? 0)
            + (float) ($purchase?->credit_note_amount ?? 0),
            2
        );

        if ($sourceSettlement > 0) {
            throw ValidationException::withMessages([
                'status' => 'Invoice Supplier yang lebih lama tidak dapat diubah setelah settlement Purchase Order dialokasikan ke invoice berikutnya.',
            ]);
        }
    }

    private function assertReceiptAvailable(GoodsReceipt $receipt, ?int $currentInvoiceId = null): void
    {
        $existing = SupplierInvoice::query()->where('goods_receipt_id', $receipt->id)
            ->when($currentInvoiceId !== null, fn (Builder $query): Builder => $query->where('id', '!=', $currentInvoiceId))
            ->exists();

        if ($existing) {
            throw ValidationException::withMessages(['goods_receipt_id' => 'Goods Receiving ini sudah memiliki Invoice Supplier.']);
        }
    }

    private function assertLegacyInvoiceNumber(GoodsReceipt $receipt, string $invoiceNumber): void
    {
        if (filled($receipt->supplier_invoice_number) && strcasecmp((string) $receipt->supplier_invoice_number, $invoiceNumber) !== 0) {
            throw ValidationException::withMessages(['invoice_number' => 'Nomor invoice harus sama dengan nomor invoice yang sudah tercatat pada Goods Receiving.']);
        }
    }

    private function syncLegacyReferences(SupplierInvoice $invoice): void
    {
        $receipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($invoice->goods_receipt_id);
        if (blank($receipt->supplier_invoice_number)) {
            $receipt->forceFill(['supplier_invoice_number' => $invoice->invoice_number])->save();
        }

        $purchase = PurchaseOrder::query()->lockForUpdate()->findOrFail($invoice->purchase_order_id);
        $changes = [];
        if (blank($purchase->supplier_invoice_number)) {
            $changes['supplier_invoice_number'] = $invoice->invoice_number;
        }
        if ($purchase->invoice_date === null) {
            $changes['invoice_date'] = $invoice->invoice_date;
        }
        if ($purchase->due_date === null) {
            $changes['due_date'] = $invoice->due_date;
        }
        if ($changes !== []) {
            $purchase->forceFill($changes)->save();
        }
    }

    /** @param array<int, UploadedFile> $attachments */
    private function storeAttachments(SupplierInvoice $invoice, array $attachments, User $actor, array &$pendingFiles): int
    {
        if (count($attachments) > 10) {
            throw ValidationException::withMessages(['attachments' => 'Maksimal 10 lampiran dapat diunggah.']);
        }

        $count = 0;
        foreach ($attachments as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $extension = strtolower($file->getClientOriginalExtension());
            if (! $file->isValid()
                || ! in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true)
                || $file->getSize() > 10 * 1024 * 1024) {
                throw ValidationException::withMessages([
                    'attachments' => 'Lampiran Invoice Supplier harus berupa PDF atau gambar maksimal 10 MB.',
                ]);
            }
            $pending = $this->attachmentLifecycleService->stage(
                $file,
                'supplier-invoices/'.$invoice->id,
                'local',
                'attachments'
            );
            $attachment = $invoice->attachments()->create([
                'uploaded_by' => $actor->id,
                'disk' => 'local',
                'path' => $pending['temporary_path'],
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'content_hash' => hash_file('sha256', $file->getRealPath()),
            ]);
            $pendingFiles[] = $this->attachmentLifecycleService->bind($pending, $attachment, 'path');
            $count++;
        }

        if ($count > 0) {
            $this->audit('supplier_invoice.attachments_uploaded', 'uploaded', $invoice, $actor, null, ['count' => $count], $count.' lampiran Invoice Supplier diunggah.');
        }

        return $count;
    }

    /** @param array<int, int|string> $ids */
    private function removeAttachments(SupplierInvoice $invoice, array $ids, array &$deletions): int
    {
        $attachments = SupplierInvoiceAttachment::query()
            ->where('supplier_invoice_id', $invoice->id)
            ->whereIn('id', $ids)
            ->get();
        foreach ($attachments as $attachment) {
            $deletions[] = $this->attachmentLifecycleService->prepareDeletion(
                $attachment,
                'path',
                $attachment->disk,
                $attachment->path
            );
            $attachment->delete();
        }

        return $attachments->count();
    }

    private function transition(SupplierInvoice $invoice, SupplierInvoiceStatus $to, User $actor, ?string $notes): void
    {
        $from = $invoice->status;
        $invoice->forceFill(['status' => $to])->save();
        $this->recordStatus($invoice, $from, $to, $actor, $notes);
    }

    private function recordStatus(SupplierInvoice $invoice, ?SupplierInvoiceStatus $from, SupplierInvoiceStatus $to, User $actor, ?string $notes): void
    {
        SupplierInvoiceStatusHistory::query()->create([
            'supplier_invoice_id' => $invoice->id,
            'changed_by' => $actor->id,
            'from_status' => $from,
            'to_status' => $to,
            'notes' => $notes,
            'changed_at' => now(),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function timeline(SupplierInvoice $invoice): array
    {
        $history = $invoice->statusHistories->keyBy(fn (SupplierInvoiceStatusHistory $item): string => $item->to_status->value);
        $stages = [
            SupplierInvoiceStatus::Draft,
            SupplierInvoiceStatus::Registered,
            SupplierInvoiceStatus::Verified,
            SupplierInvoiceStatus::AwaitingPayment,
            SupplierInvoiceStatus::PartiallyPaid,
            SupplierInvoiceStatus::Paid,
        ];

        $currentIndex = array_search($invoice->status, $stages, true);

        return collect($stages)->map(function (SupplierInvoiceStatus $stage, int $index) use ($history, $currentIndex, $invoice): array {
            $entry = $history->get($stage->value);
            $reached = $entry !== null || ($currentIndex !== false && $index <= $currentIndex && $invoice->status !== SupplierInvoiceStatus::Cancelled);

            return [
                'status' => $stage->value,
                'label' => $stage->label(),
                'reached' => $reached,
                'current' => $invoice->status === $stage,
                'future_payment_stage' => in_array($stage, [SupplierInvoiceStatus::PartiallyPaid, SupplierInvoiceStatus::Paid], true),
                'changed_at' => $entry?->changed_at ? datetime_id($entry->changed_at) : null,
                'user_name' => $entry?->user?->name,
                'notes' => $entry?->notes,
            ];
        })->when($invoice->status === SupplierInvoiceStatus::Cancelled, fn ($items) => $items->push([
            'status' => SupplierInvoiceStatus::Cancelled->value,
            'label' => SupplierInvoiceStatus::Cancelled->label(),
            'reached' => true,
            'current' => true,
            'future_payment_stage' => false,
            'changed_at' => $invoice->cancelled_at ? datetime_id($invoice->cancelled_at) : null,
            'user_name' => $invoice->canceller?->name,
            'notes' => $invoice->cancellation_reason,
        ]))->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function auditHistory(SupplierInvoice $invoice): array
    {
        return AuditLog::query()
            ->with('user:id,name')
            ->where('auditable_type', SupplierInvoice::class)
            ->where('auditable_id', $invoice->id)
            ->latest('created_at')
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'event' => $log->event,
                'action' => $log->action,
                'description' => $log->description,
                'user_name' => $log->user?->name ?? 'System',
                'created_at' => $log->created_at ? datetime_id($log->created_at) : '-',
            ])->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function documentHistory(SupplierInvoice $invoice): array
    {
        return DocumentRegistry::query()
            ->where('source_type', SupplierInvoice::class)
            ->where('source_id', $invoice->id)
            ->latest('version')
            ->get()
            ->map(fn (DocumentRegistry $document): array => [
                'id' => $document->id,
                'document_number' => $document->document_number,
                'version' => $document->version,
                'status' => $document->status->value,
                'status_label' => $document->status->label(),
                'generated_at' => $document->generated_at ? datetime_id($document->generated_at) : '-',
                'download_url' => $document->storageExists() ? route('documents.download', $document) : null,
            ])->values()->all();
    }

    /** @return array{status: string, label: string, badge: string} */
    private function dueDateStatus(SupplierInvoice $invoice): array
    {
        if ((float) $invoice->outstanding_amount <= 0 || $invoice->status === SupplierInvoiceStatus::Paid) {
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

    /** @return array<string, mixed> */
    private function summary(SupplierInvoice $invoice): array
    {
        return [
            'invoice_number' => $invoice->invoice_number,
            'status' => $invoice->status->value,
            'payment_status' => $invoice->payment_status,
            'matching_status' => $invoice->matching_status,
            'branch_id' => $invoice->branch_id,
            'supplier_id' => $invoice->supplier_id,
            'purchase_order_id' => $invoice->purchase_order_id,
            'goods_receipt_id' => $invoice->goods_receipt_id,
            'invoice_date' => $invoice->invoice_date?->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(),
            'grand_total' => (float) $invoice->grand_total,
            'outstanding_amount' => (float) $invoice->outstanding_amount,
        ];
    }

    /** @param array<string, mixed>|null $before @param array<string, mixed>|null $after */
    private function audit(string $event, string $action, SupplierInvoice $invoice, User $actor, ?array $before, ?array $after, string $description): void
    {
        $this->auditTrailService->record($event, $action, $actor->id, 'supplier-invoices', $invoice, $before, $after, $description);
    }
}
