<?php

namespace App\Services\Master;

use App\Enums\SupplierInvoiceStatus;
use App\Enums\SupplierPaymentStatus;
use App\Models\AuditLog;
use App\Models\CreditNote;
use App\Models\DocumentRegistry;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\SupplierInvoice;
use App\Models\SupplierInvoiceStatusHistory;
use App\Models\SupplierPayment;
use App\Models\SupplierPaymentAttachment;
use App\Models\SupplierPaymentStatusHistory;
use App\Models\User;
use App\Services\Foundation\AttachmentLifecycleService;
use App\Services\Foundation\DocumentNumberService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class SupplierPaymentService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly SupplierDebtService $supplierDebtService,
        private readonly AuditTrailService $auditTrailService,
        private readonly AttachmentLifecycleService $attachmentLifecycleService
    ) {}

    /** @param array<string, mixed> $filters */
    public function query(array $filters = []): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return SupplierPayment::query()
            ->with([
                'branch:id,code,name',
                'supplier:id,code,name',
                'supplierInvoice:id,invoice_number,purchase_order_id,goods_receipt_id,due_date,grand_total,outstanding_amount,payment_status,status',
                'supplierInvoice.purchaseOrder:id,purchase_number',
                'creator:id,name',
                'verifier:id,name',
                'settler:id,name',
            ])
            ->when(filled($filters['supplier_id'] ?? null), fn (Builder $query) => $query->where('supplier_id', $filters['supplier_id']))
            ->when(filled($filters['supplier_invoice_id'] ?? null), fn (Builder $query) => $query->where('supplier_invoice_id', $filters['supplier_invoice_id']))
            ->when(filled($filters['purchase_order_id'] ?? null), fn (Builder $query) => $query->whereHas('supplierInvoice', fn (Builder $invoice) => $invoice->where('purchase_order_id', $filters['purchase_order_id'])))
            ->when(filled($filters['branch_id'] ?? null), fn (Builder $query) => $query->where('branch_id', $filters['branch_id']))
            ->when(filled($filters['status'] ?? null), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(filled($filters['payment_method'] ?? null), fn (Builder $query) => $query->where('payment_method', $filters['payment_method']))
            ->when(filled($filters['date_from'] ?? null), fn (Builder $query) => $query->whereDate('payment_date', '>=', $filters['date_from']))
            ->when(filled($filters['date_to'] ?? null), fn (Builder $query) => $query->whereDate('payment_date', '<=', $filters['date_to']))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->where('payment_number', 'like', "%{$search}%")
                        ->orWhere('reference_number', 'like', "%{$search}%")
                        ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                        ->orWhereHas('supplierInvoice', fn (Builder $invoice) => $invoice->where('invoice_number', 'like', "%{$search}%"));
                });
            })
            ->latest('payment_date')
            ->latest('id');
    }

    public function eligibleInvoices(?int $currentPaymentId = null): Builder
    {
        $reservedInvoiceIds = SupplierPayment::query()
            ->select('supplier_invoice_id')
            ->whereIn('status', [SupplierPaymentStatus::Draft->value, SupplierPaymentStatus::Verified->value])
            ->when($currentPaymentId !== null, fn (Builder $query) => $query->where('id', '!=', $currentPaymentId));

        return SupplierInvoice::query()
            ->with([
                'branch:id,code,name',
                'supplier:id,code,name',
                'purchaseOrder:id,purchase_number,purchase_date',
                'goodsReceipt:id,receipt_number,receipt_date',
            ])
            ->whereIn('status', [SupplierInvoiceStatus::AwaitingPayment->value, SupplierInvoiceStatus::PartiallyPaid->value])
            ->where('outstanding_amount', '>', 0)
            ->whereNotIn('id', $reservedInvoiceIds)
            ->latest('due_date')
            ->latest('id');
    }

    /** @param array<string, mixed> $data @param array<int, UploadedFile> $attachments */
    public function create(array $data, User $actor, array $attachments = []): SupplierPayment
    {
        $pendingFiles = [];
        try {
            $result = DB::transaction(function () use ($data, $actor, $attachments, &$pendingFiles): SupplierPayment {
                $invoice = SupplierInvoice::query()->lockForUpdate()->findOrFail($data['supplier_invoice_id']);
                $actor->authorizeBranch($invoice->branch_id);
                $this->assertInvoiceCanReceivePayment($invoice);
                $this->assertNoOpenPayment($invoice);
                $amount = $this->validatedAmount($invoice, $data['amount']);
                $outstanding = round((float) $invoice->outstanding_amount, 2);

                $payment = SupplierPayment::query()->create([
                    'branch_id' => $invoice->branch_id,
                    'supplier_id' => $invoice->supplier_id,
                    'supplier_invoice_id' => $invoice->id,
                    'created_by' => $actor->id,
                    'payment_number' => $this->documentNumberService->resolve(
                        'supplier-payment',
                        $data['payment_number'] ?? null,
                        'supplier_payments',
                        'payment_number',
                        null,
                        Carbon::parse($data['payment_date'])
                    ),
                    'payment_date' => $data['payment_date'],
                    'invoice_total' => $invoice->grand_total,
                    'credit_note_amount' => $invoice->credit_note_amount,
                    'amount' => $amount,
                    'outstanding_before' => $outstanding,
                    'outstanding_after' => round($outstanding - $amount, 2),
                    'payment_method' => $data['payment_method'],
                    'reference_number' => $data['reference_number'] ?? null,
                    'status' => SupplierPaymentStatus::Draft,
                    'notes' => $data['notes'] ?? null,
                ]);

                $this->recordStatus($payment, null, SupplierPaymentStatus::Draft, $actor, 'Draf pembayaran dibuat.');
                $this->storeAttachments($payment, $attachments, $actor, $pendingFiles);
                $this->auditTrailService->record(
                    'supplier_payment.created',
                    'created',
                    $actor->id,
                    'supplier-payments',
                    $payment,
                    null,
                    $this->summary($payment),
                    'Draf pembayaran supplier '.$payment->payment_number.' dibuat.'
                );

                return $this->load($payment);
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);

        return $this->load($result);
    }

    /** @param array<string, mixed> $data @param array<int, UploadedFile> $attachments */
    public function update(SupplierPayment $payment, array $data, User $actor, array $attachments = []): SupplierPayment
    {
        $actor->authorizeBranch($payment->branch_id);

        $pendingFiles = [];
        try {
            $result = DB::transaction(function () use ($payment, $data, $actor, $attachments, &$pendingFiles): SupplierPayment {
                $payment = SupplierPayment::query()->lockForUpdate()->findOrFail($payment->id);
                if (! $payment->isEditable()) {
                    throw ValidationException::withMessages(['status' => 'Hanya pembayaran berstatus Draf yang dapat diubah.']);
                }

                $invoice = SupplierInvoice::query()->lockForUpdate()->findOrFail($data['supplier_invoice_id']);
                $actor->authorizeBranch($invoice->branch_id);
                $this->assertInvoiceCanReceivePayment($invoice);
                $this->assertNoOpenPayment($invoice, $payment->id);
                $amount = $this->validatedAmount($invoice, $data['amount']);
                $outstanding = round((float) $invoice->outstanding_amount, 2);
                $before = $this->summary($payment);

                $payment->fill([
                    'branch_id' => $invoice->branch_id,
                    'supplier_id' => $invoice->supplier_id,
                    'supplier_invoice_id' => $invoice->id,
                    'payment_number' => $this->documentNumberService->resolve(
                        'supplier-payment',
                        $data['payment_number'] ?? $payment->payment_number,
                        'supplier_payments',
                        'payment_number',
                        $payment->id,
                        Carbon::parse($data['payment_date'])
                    ),
                    'payment_date' => $data['payment_date'],
                    'invoice_total' => $invoice->grand_total,
                    'credit_note_amount' => $invoice->credit_note_amount,
                    'amount' => $amount,
                    'outstanding_before' => $outstanding,
                    'outstanding_after' => round($outstanding - $amount, 2),
                    'payment_method' => $data['payment_method'],
                    'reference_number' => $data['reference_number'] ?? null,
                    'notes' => $data['notes'] ?? null,
                ])->save();

                $this->storeAttachments($payment, $attachments, $actor, $pendingFiles);
                $this->auditTrailService->record(
                    'supplier_payment.updated',
                    'updated',
                    $actor->id,
                    'supplier-payments',
                    $payment,
                    $before,
                    $this->summary($payment->refresh()),
                    'Draf pembayaran supplier '.$payment->payment_number.' diperbarui.'
                );

                return $this->load($payment);
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);

        return $this->load($result);
    }

    public function verify(SupplierPayment $payment, User $actor, ?string $notes = null): SupplierPayment
    {
        $actor->authorizeBranch($payment->branch_id);

        return DB::transaction(function () use ($payment, $actor, $notes): SupplierPayment {
            $payment = SupplierPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if (! $payment->canVerify()) {
                throw ValidationException::withMessages(['status' => 'Pembayaran hanya dapat diverifikasi dari status Draf.']);
            }

            $invoice = SupplierInvoice::query()->lockForUpdate()->findOrFail($payment->supplier_invoice_id);
            $this->assertInvoiceCanReceivePayment($invoice);
            $this->assertNoOpenPayment($invoice, $payment->id);
            $this->validatedAmount($invoice, $payment->amount);
            $before = $this->summary($payment);

            $payment->forceFill([
                'status' => SupplierPaymentStatus::Verified,
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'outstanding_before' => $invoice->outstanding_amount,
                'outstanding_after' => round((float) $invoice->outstanding_amount - (float) $payment->amount, 2),
            ])->save();
            $this->recordStatus($payment, SupplierPaymentStatus::Draft, SupplierPaymentStatus::Verified, $actor, $notes ?: 'Pembayaran diverifikasi.');
            $this->auditTrailService->record(
                'supplier_payment.verified',
                'verified',
                $actor->id,
                'supplier-payments',
                $payment,
                $before,
                $this->summary($payment->refresh()),
                'Pembayaran supplier '.$payment->payment_number.' diverifikasi.'
            );

            return $this->load($payment);
        });
    }

    public function settle(SupplierPayment $payment, User $actor, ?string $notes = null): SupplierPayment
    {
        $actor->authorizeBranch($payment->branch_id);

        return DB::transaction(function () use ($payment, $actor, $notes): SupplierPayment {
            $payment = SupplierPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if (! $payment->canSettle()) {
                throw ValidationException::withMessages(['status' => 'Hanya pembayaran terverifikasi yang dapat dicatat sebagai settlement.']);
            }

            $invoice = SupplierInvoice::query()->lockForUpdate()->findOrFail($payment->supplier_invoice_id);
            $this->assertInvoiceCanReceivePayment($invoice);
            $amount = $this->validatedAmount($invoice, $payment->amount);
            $outstandingBefore = round((float) $invoice->outstanding_amount, 2);
            $outstandingAfter = max(round($outstandingBefore - $amount, 2), 0);
            $debt = $this->resolveDebt($invoice, $actor);

            if (round((float) $debt->remaining_amount, 2) !== $outstandingBefore) {
                throw ValidationException::withMessages([
                    'supplier_invoice_id' => 'Sisa hutang existing tidak sama dengan outstanding Invoice Supplier. Tinjau rekonsiliasi sebelum settlement.',
                ]);
            }

            $debtPayment = $this->supplierDebtService->pay($debt, [
                'payment_date' => $payment->payment_date?->toDateString(),
                'amount' => $amount,
                'payment_method' => $this->financialPaymentMethod($payment->payment_method),
                'reference_number' => $payment->reference_number ?: $payment->payment_number,
                'notes' => $notes ?: $payment->notes,
            ], $actor);

            $invoiceStatusBefore = $invoice->status;
            $invoiceStatusAfter = $outstandingAfter <= 0
                ? SupplierInvoiceStatus::Paid
                : SupplierInvoiceStatus::PartiallyPaid;
            $invoice->forceFill([
                'paid_amount' => round((float) $invoice->paid_amount + $amount, 2),
                'outstanding_amount' => $outstandingAfter,
                'payment_status' => $outstandingAfter <= 0 ? 'paid' : 'partial',
                'status' => $invoiceStatusAfter,
                'partially_paid_at' => $outstandingAfter > 0 ? now() : $invoice->partially_paid_at,
                'paid_at' => $outstandingAfter <= 0 ? now() : null,
            ])->save();
            SupplierInvoiceStatusHistory::query()->create([
                'supplier_invoice_id' => $invoice->id,
                'changed_by' => $actor->id,
                'from_status' => $invoiceStatusBefore,
                'to_status' => $invoiceStatusAfter,
                'notes' => 'Settlement '.$payment->payment_number.' sebesar '.currency($amount).'.',
                'changed_at' => now(),
            ]);

            $paymentStatus = $outstandingAfter <= 0 ? SupplierPaymentStatus::Paid : SupplierPaymentStatus::PartiallyPaid;
            $before = $this->summary($payment);
            $payment->forceFill([
                'supplier_debt_id' => $debt->id,
                'supplier_debt_payment_id' => $debtPayment->id,
                'settled_by' => $actor->id,
                'settled_at' => now(),
                'status' => $paymentStatus,
                'invoice_total' => $invoice->grand_total,
                'credit_note_amount' => $invoice->credit_note_amount,
                'outstanding_before' => $outstandingBefore,
                'outstanding_after' => $outstandingAfter,
            ])->save();
            $this->recordStatus($payment, SupplierPaymentStatus::Verified, $paymentStatus, $actor, $notes ?: 'Settlement pembayaran dicatat.');

            $this->auditTrailService->record(
                'supplier_payment.settled',
                'settled',
                $actor->id,
                'supplier-payments',
                $payment,
                $before,
                $this->summary($payment->refresh()),
                'Settlement '.$payment->payment_number.' dicatat melalui Supplier Debt existing.'
            );
            $this->auditTrailService->record(
                'supplier_invoice.payment_applied',
                'paid',
                $actor->id,
                'supplier-invoices',
                $invoice,
                ['status' => $invoiceStatusBefore->value, 'outstanding_amount' => $outstandingBefore],
                ['status' => $invoiceStatusAfter->value, 'outstanding_amount' => $outstandingAfter, 'supplier_payment_id' => $payment->id],
                'Pembayaran '.$payment->payment_number.' diterapkan ke Invoice Supplier '.$invoice->invoice_number.'.'
            );

            return $this->load($payment);
        });
    }

    public function cancel(SupplierPayment $payment, User $actor, string $reason): SupplierPayment
    {
        $actor->authorizeBranch($payment->branch_id);

        return DB::transaction(function () use ($payment, $actor, $reason): SupplierPayment {
            $payment = SupplierPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if (! $payment->canCancel()) {
                throw ValidationException::withMessages(['status' => 'Pembayaran yang sudah settlement tidak dapat dibatalkan dari modul operasional ini.']);
            }

            $from = $payment->status;
            $before = $this->summary($payment);
            $payment->forceFill([
                'status' => SupplierPaymentStatus::Cancelled,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ])->save();
            $this->recordStatus($payment, $from, SupplierPaymentStatus::Cancelled, $actor, $reason);
            $this->auditTrailService->record(
                'supplier_payment.cancelled',
                'cancelled',
                $actor->id,
                'supplier-payments',
                $payment,
                $before,
                $this->summary($payment->refresh()),
                'Pembayaran supplier '.$payment->payment_number.' dibatalkan sebelum settlement.'
            );

            return $this->load($payment);
        });
    }

    public function removeAttachment(SupplierPayment $payment, SupplierPaymentAttachment $attachment, User $actor): SupplierPayment
    {
        $actor->authorizeBranch($payment->branch_id);

        if (! $payment->isEditable() || (int) $attachment->supplier_payment_id !== (int) $payment->id) {
            throw ValidationException::withMessages(['attachment' => 'Lampiran hanya dapat dihapus dari pembayaran berstatus Draf.']);
        }

        $deletions = [];
        try {
            $result = DB::transaction(function () use ($payment, $attachment, $actor, &$deletions): SupplierPayment {
                $name = $attachment->original_name;
                $deletions[] = $this->attachmentLifecycleService->prepareDeletion(
                    $attachment,
                    'path',
                    $attachment->disk,
                    $attachment->path
                );
                $attachment->delete();
                $this->auditTrailService->record(
                    'supplier_payment.attachment_removed',
                    'attachment_removed',
                    $actor->id,
                    'supplier-payments',
                    $payment,
                    ['attachment' => $name],
                    null,
                    'Lampiran '.$name.' dihapus dari '.$payment->payment_number.'.'
                );

                return $this->load($payment->refresh());
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->cancelDeletions($deletions);
            throw $exception;
        }

        $this->attachmentLifecycleService->commitDeletions($deletions);

        return $this->load($result);
    }

    public function load(SupplierPayment $payment): SupplierPayment
    {
        return $payment->load([
            'branch:id,code,name',
            'supplier:id,code,name',
            'supplierInvoice.branch:id,code,name',
            'supplierInvoice.supplier:id,code,name',
            'supplierInvoice.purchaseOrder:id,purchase_number,purchase_date,status,grand_total',
            'supplierInvoice.purchaseOrder.purchaseRequest:id,request_number,converted_purchase_order_id',
            'supplierInvoice.goodsReceipt:id,receipt_number,receipt_date,delivery_note_number',
            'creator:id,name',
            'verifier:id,name',
            'settler:id,name',
            'canceller:id,name',
            'attachments.uploader:id,name',
            'statusHistories.user:id,name',
            'supplierDebt:id,invoice_number,status,remaining_amount',
            'supplierDebtPayment:id,supplier_debt_id,payment_date,amount,payment_method,reference_number,paid_by',
        ]);
    }

    /** @return array<string, mixed> */
    public function payload(SupplierPayment $payment, ?User $actor = null): array
    {
        $payment = $this->load($payment);
        $invoice = $payment->supplierInvoice;
        $due = $this->dueInformation($invoice);
        $progress = $this->invoiceProgress($invoice);

        return [
            'id' => $payment->id,
            'payment_number' => $payment->payment_number,
            'payment_date' => $payment->payment_date?->toDateString(),
            'payment_date_label' => date_id($payment->payment_date),
            'branch_id' => $payment->branch_id,
            'branch_name' => $payment->branch?->name,
            'supplier_id' => $payment->supplier_id,
            'supplier_name' => $payment->supplier?->name,
            'supplier_code' => $payment->supplier?->code,
            'supplier_invoice_id' => $payment->supplier_invoice_id,
            'invoice_number' => $invoice?->invoice_number,
            'purchase_order_id' => $invoice?->purchase_order_id,
            'purchase_number' => $invoice?->purchaseOrder?->purchase_number,
            'goods_receipt_id' => $invoice?->goods_receipt_id,
            'goods_receipt_number' => $invoice?->goodsReceipt?->receipt_number,
            'invoice_date_label' => date_id($invoice?->invoice_date),
            'due_date_label' => date_id($invoice?->due_date),
            'invoice_total' => (float) $payment->invoice_total,
            'invoice_total_label' => currency($payment->invoice_total),
            'credit_note_amount' => (float) $payment->credit_note_amount,
            'credit_note_amount_label' => currency($payment->credit_note_amount),
            'amount' => (float) $payment->amount,
            'amount_label' => currency($payment->amount),
            'outstanding_before' => (float) $payment->outstanding_before,
            'outstanding_before_label' => currency($payment->outstanding_before),
            'outstanding_after' => (float) $payment->outstanding_after,
            'outstanding_after_label' => currency($payment->outstanding_after),
            'payment_method' => $payment->payment_method,
            'payment_method_label' => $this->paymentMethodLabel($payment->payment_method),
            'reference_number' => $payment->reference_number,
            'status' => $payment->status->value,
            'status_label' => $payment->status->label(),
            'status_badge' => $payment->status->badge(),
            'notes' => $payment->notes,
            'cancellation_reason' => $payment->cancellation_reason,
            'created_by_name' => $payment->creator?->name,
            'verified_by_name' => $payment->verifier?->name,
            'settled_by_name' => $payment->settler?->name,
            'due_information' => $due,
            'aging' => $this->aging($invoice),
            'progress' => $progress,
            'smart_badges' => $this->smartBadges($invoice),
            'attachments' => $payment->attachments->map(fn (SupplierPaymentAttachment $attachment): array => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size' => $attachment->size,
                'size_label' => number($attachment->size / 1024, 1).' KB',
                'uploaded_by' => $attachment->uploader?->name,
                'preview_url' => route('supplier-payments.attachments.preview', [$payment, $attachment]),
                'download_url' => route('supplier-payments.attachments.download', [$payment, $attachment]),
                'can_delete' => $payment->isEditable() && ($actor?->can('update', $payment) ?? false),
            ])->values(),
            'timeline' => $this->timeline($payment),
            'audit_logs' => $this->auditHistory($payment),
            'documents' => $this->documentHistory($payment),
            'related_documents' => $this->relatedDocuments($payment),
            'supplier_debt_number' => $payment->supplierDebt?->invoice_number,
            'supplier_debt_payment_id' => $payment->supplier_debt_payment_id,
            'can_edit' => $actor?->can('update', $payment) ?? false,
            'can_verify' => $actor?->can('verify', $payment) ?? false,
            'can_settle' => $actor?->can('settle', $payment) ?? false,
            'can_cancel' => $actor?->can('cancel', $payment) ?? false,
            'preview_url' => route('supplier-payments.preview', $payment),
            'print_url' => route('supplier-payments.print', $payment),
            'excel_url' => route('supplier-payments.export.detail', [$payment, 'excel']),
            'pdf_url' => route('supplier-payments.export.detail', [$payment, 'pdf']),
            'detail_url' => route('supplier-payments.index', ['supplier_payment_id' => $payment->id]),
        ];
    }

    /** @return array<string, mixed> */
    public function invoiceContext(SupplierInvoice $invoice, ?int $currentPaymentId = null): array
    {
        $invoice->loadMissing(['branch:id,code,name', 'supplier:id,code,name', 'purchaseOrder:id,purchase_number', 'goodsReceipt:id,receipt_number,receipt_date']);
        $openPayment = SupplierPayment::query()
            ->where('supplier_invoice_id', $invoice->id)
            ->whereIn('status', [SupplierPaymentStatus::Draft->value, SupplierPaymentStatus::Verified->value])
            ->when($currentPaymentId !== null, fn (Builder $query) => $query->where('id', '!=', $currentPaymentId))
            ->first(['id', 'payment_number', 'status']);

        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'supplier_id' => $invoice->supplier_id,
            'supplier_name' => $invoice->supplier?->name,
            'supplier_code' => $invoice->supplier?->code,
            'branch_id' => $invoice->branch_id,
            'branch_name' => $invoice->branch?->name,
            'purchase_number' => $invoice->purchaseOrder?->purchase_number,
            'goods_receipt_number' => $invoice->goodsReceipt?->receipt_number,
            'invoice_date_label' => date_id($invoice->invoice_date),
            'due_date_label' => date_id($invoice->due_date),
            'grand_total' => (float) $invoice->grand_total,
            'grand_total_label' => currency($invoice->grand_total),
            'paid_amount' => (float) $invoice->paid_amount,
            'paid_amount_label' => currency($invoice->paid_amount),
            'credit_note_amount' => (float) $invoice->credit_note_amount,
            'credit_note_amount_label' => currency($invoice->credit_note_amount),
            'outstanding_amount' => (float) $invoice->outstanding_amount,
            'outstanding_amount_label' => currency($invoice->outstanding_amount),
            'status' => $invoice->status->value,
            'status_label' => $invoice->status->label(),
            'payment_status' => $invoice->payment_status,
            'payment_status_label' => $this->invoicePaymentStatusLabel($invoice->payment_status),
            'due_information' => $this->dueInformation($invoice),
            'aging' => $this->aging($invoice),
            'progress' => $this->invoiceProgress($invoice),
            'smart_badges' => $this->smartBadges($invoice),
            'has_open_payment' => $openPayment !== null,
            'open_payment' => $openPayment ? [
                'id' => $openPayment->id,
                'number' => $openPayment->payment_number,
                'status' => $openPayment->status->value,
                'detail_url' => route('supplier-payments.index', ['supplier_payment_id' => $openPayment->id]),
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    public function invoiceSummary(SupplierInvoice $invoice, ?User $actor = null): array
    {
        $invoice->loadMissing(['supplier:id,code,name', 'purchaseOrder:id,purchase_number', 'goodsReceipt:id,receipt_number']);
        $payments = SupplierPayment::query()
            ->with(['settler:id,name', 'creator:id,name'])
            ->where('supplier_invoice_id', $invoice->id)
            ->latest('payment_date')
            ->latest('id')
            ->get();
        $settled = $payments->filter(fn (SupplierPayment $payment): bool => $payment->status->isSettled());
        $open = $payments->first(fn (SupplierPayment $payment): bool => in_array($payment->status, [SupplierPaymentStatus::Draft, SupplierPaymentStatus::Verified], true));
        $canCreate = $actor?->hasPermission('supplier-payments.create')
            && in_array($invoice->status, [SupplierInvoiceStatus::AwaitingPayment, SupplierInvoiceStatus::PartiallyPaid], true)
            && (float) $invoice->outstanding_amount > 0
            && $open === null;

        return [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'total_payment' => round((float) $settled->sum(fn (SupplierPayment $payment): float => (float) $payment->amount), 2),
            'total_payment_label' => currency($settled->sum(fn (SupplierPayment $payment): float => (float) $payment->amount)),
            'outstanding_amount' => (float) $invoice->outstanding_amount,
            'outstanding_amount_label' => currency($invoice->outstanding_amount),
            'payment_status' => $invoice->payment_status,
            'payment_status_label' => $this->invoicePaymentStatusLabel($invoice->payment_status),
            'progress' => $this->invoiceProgress($invoice),
            'history' => $payments->map(fn (SupplierPayment $payment): array => [
                'id' => $payment->id,
                'payment_number' => $payment->payment_number,
                'payment_date_label' => date_id($payment->payment_date),
                'amount_label' => currency($payment->amount),
                'method_label' => $this->paymentMethodLabel($payment->payment_method),
                'reference_number' => $payment->reference_number,
                'user_name' => $payment->settler?->name ?? $payment->creator?->name ?? 'System',
                'status' => $payment->status->value,
                'status_label' => $payment->status->label(),
                'status_badge' => $payment->status->badge(),
                'detail_url' => route('supplier-payments.index', ['supplier_payment_id' => $payment->id]),
                'print_url' => $payment->status->isSettled() ? route('supplier-payments.print', $payment) : null,
            ])->values(),
            'can_create' => (bool) $canCreate,
            'create_url' => route('supplier-payments.index', ['invoice_id' => $invoice->id, 'action' => 'create']),
            'history_url' => route('supplier-payments.index', ['supplier_invoice_id' => $invoice->id]),
            'latest_print_url' => $settled->first() ? route('supplier-payments.print', $settled->first()) : null,
            'open_payment' => $open ? [
                'number' => $open->payment_number,
                'status_label' => $open->status->label(),
                'detail_url' => route('supplier-payments.index', ['supplier_payment_id' => $open->id]),
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    public function supplierSummary(Supplier $supplier): array
    {
        $invoices = SupplierInvoice::query()->where('supplier_id', $supplier->id)->where('status', '!=', SupplierInvoiceStatus::Cancelled->value);
        $settled = SupplierPayment::query()->where('supplier_id', $supplier->id)->whereIn('status', [SupplierPaymentStatus::PartiallyPaid->value, SupplierPaymentStatus::Paid->value]);
        $latest = (clone $settled)->latest('payment_date')->latest('id')->first();

        return [
            'outstanding_invoice_count' => (clone $invoices)->where('outstanding_amount', '>', 0)->count(),
            'outstanding_invoice_amount_label' => currency((clone $invoices)->sum('outstanding_amount')),
            'paid_invoice_count' => (clone $invoices)->where('payment_status', 'paid')->count(),
            'total_payment_label' => currency((clone $settled)->sum('amount')),
            'latest_payment_number' => $latest?->payment_number,
            'latest_payment_date_label' => date_id($latest?->payment_date),
            'latest_payment_amount_label' => currency($latest?->amount ?? 0),
            'list_url' => route('supplier-payments.index', ['supplier_id' => $supplier->id]),
        ];
    }

    /** @return array<string, mixed> */
    public function purchaseSummary(PurchaseOrder $purchase): array
    {
        $invoices = SupplierInvoice::query()->where('purchase_order_id', $purchase->id)->get();
        $payments = SupplierPayment::query()
            ->whereIn('supplier_invoice_id', $invoices->pluck('id'))
            ->whereIn('status', [SupplierPaymentStatus::PartiallyPaid->value, SupplierPaymentStatus::Paid->value]);
        $latest = (clone $payments)->latest('payment_date')->latest('id')->first();

        return [
            'invoice_count' => $invoices->count(),
            'invoice_numbers' => $invoices->pluck('invoice_number')->values(),
            'invoice_total' => round((float) $invoices->sum('grand_total'), 2),
            'invoice_total_label' => currency($invoices->sum('grand_total')),
            'total_payment' => round((float) (clone $payments)->sum('amount'), 2),
            'total_payment_label' => currency((clone $payments)->sum('amount')),
            'outstanding_amount' => round((float) $invoices->sum('outstanding_amount'), 2),
            'outstanding_amount_label' => currency($invoices->sum('outstanding_amount')),
            'payment_status_label' => $invoices->isEmpty()
                ? 'Belum Ada Invoice'
                : ($invoices->every(fn (SupplierInvoice $invoice): bool => $invoice->payment_status === 'paid') ? 'Lunas' : ($invoices->contains(fn (SupplierInvoice $invoice): bool => $invoice->payment_status === 'partial') ? 'Sebagian Dibayar' : 'Belum Dibayar')),
            'latest_payment_date_label' => date_id($latest?->payment_date),
            'latest_payment_number' => $latest?->payment_number,
            'list_url' => route('supplier-payments.index', ['purchase_order_id' => $purchase->id]),
        ];
    }

    /** @return array<string, mixed> */
    public function kpis(): array
    {
        $payments = SupplierPayment::query();

        return [
            'today' => (clone $payments)->whereDate('payment_date', now()->toDateString())->count(),
            'verified' => (clone $payments)->where('status', SupplierPaymentStatus::Verified->value)->count(),
            'partial' => (clone $payments)->where('status', SupplierPaymentStatus::PartiallyPaid->value)->count(),
            'paid' => (clone $payments)->where('status', SupplierPaymentStatus::Paid->value)->count(),
            'total_settled' => (float) (clone $payments)->whereIn('status', [SupplierPaymentStatus::PartiallyPaid->value, SupplierPaymentStatus::Paid->value])->sum('amount'),
        ];
    }

    /** @return array<string, mixed> */
    public function documentPayload(SupplierPayment $payment): array
    {
        $payment = $this->load($payment);

        return [
            'type' => 'supplier-payments.receipt',
            'type_label' => 'Bukti Pembayaran Supplier',
            'number' => $payment->payment_number,
            'title' => 'BUKTI PEMBAYARAN SUPPLIER',
            'auditable' => $payment,
            'paper_size' => 'A4',
            'template' => ['key' => 'supplier-payment-a4', 'label' => 'Supplier Payment A4', 'paper_size' => 'A4'],
            'meta' => [
                ['label' => 'Supplier', 'value' => $payment->supplier?->name ?? '-'],
                ['label' => 'Invoice Supplier', 'value' => $payment->supplierInvoice?->invoice_number ?? '-'],
                ['label' => 'Purchase Order', 'value' => $payment->supplierInvoice?->purchaseOrder?->purchase_number ?? '-'],
                ['label' => 'Tanggal Pembayaran', 'value' => date_id($payment->payment_date)],
                ['label' => 'Metode', 'value' => $this->paymentMethodLabel($payment->payment_method)],
                ['label' => 'Referensi', 'value' => $payment->reference_number ?: '-'],
                ['label' => 'Status', 'value' => $payment->status->label()],
            ],
            'items' => [[
                'description' => 'Pembayaran Invoice Supplier '.$payment->supplierInvoice?->invoice_number,
                'amount' => (float) $payment->amount,
                'outstanding_before' => (float) $payment->outstanding_before,
                'outstanding_after' => (float) $payment->outstanding_after,
            ]],
            'totals' => [
                'invoice_total' => (float) $payment->invoice_total,
                'credit_note_amount' => (float) $payment->credit_note_amount,
                'payment_amount' => (float) $payment->amount,
                'outstanding_before' => (float) $payment->outstanding_before,
                'outstanding_after' => (float) $payment->outstanding_after,
            ],
            'footer_lines' => [
                'Dokumen ini adalah bukti pencatatan pembayaran supplier.',
                'Settlement keuangan menggunakan Supplier Debt dan Financial Recording existing.',
            ],
            'actions' => [
                'preview_url' => route('supplier-payments.preview', $payment),
                'pdf_url' => route('supplier-payments.export.detail', [$payment, 'pdf']),
                'excel_url' => route('supplier-payments.export.detail', [$payment, 'excel']),
            ],
        ];
    }

    public function paymentMethodLabel(?string $method): string
    {
        return match ($method) {
            'cash' => 'Tunai',
            'giro' => 'Giro',
            'virtual_account' => 'Virtual Account',
            default => 'Transfer Bank',
        };
    }

    private function resolveDebt(SupplierInvoice $invoice, User $actor): SupplierDebt
    {
        $debt = SupplierDebt::query()->where('invoice_number', $invoice->invoice_number)->lockForUpdate()->first();
        if ($debt instanceof SupplierDebt) {
            if ((int) $debt->supplier_id !== (int) $invoice->supplier_id || (int) $debt->purchase_order_id !== (int) $invoice->purchase_order_id) {
                throw ValidationException::withMessages(['supplier_invoice_id' => 'Referensi hutang existing tidak sesuai dengan supplier atau Purchase Order invoice.']);
            }

            return $debt;
        }

        $termDays = max(Carbon::parse($invoice->invoice_date)->diffInDays(Carbon::parse($invoice->due_date), false), 0);

        return $this->supplierDebtService->create([
            'branch_id' => $invoice->branch_id,
            'supplier_id' => $invoice->supplier_id,
            'purchase_order_id' => $invoice->purchase_order_id,
            'invoice_number' => $invoice->invoice_number,
            'invoice_date' => $invoice->invoice_date?->toDateString(),
            'term_days' => $termDays,
            'due_date' => $invoice->due_date?->toDateString(),
            'amount' => (float) $invoice->outstanding_amount,
            'notes' => 'Payable operasional dari Invoice Supplier '.$invoice->invoice_number.'.',
        ], $actor);
    }

    private function assertInvoiceCanReceivePayment(SupplierInvoice $invoice): void
    {
        if ($invoice->status === SupplierInvoiceStatus::Paid || (float) $invoice->outstanding_amount <= 0) {
            throw ValidationException::withMessages(['supplier_invoice_id' => 'Invoice Supplier sudah lunas dan tidak dapat menerima pembayaran baru.']);
        }
        if ($invoice->status === SupplierInvoiceStatus::Cancelled) {
            throw ValidationException::withMessages(['supplier_invoice_id' => 'Invoice Supplier yang dibatalkan tidak dapat dibayar.']);
        }
        if (! in_array($invoice->status, [SupplierInvoiceStatus::AwaitingPayment, SupplierInvoiceStatus::PartiallyPaid], true)) {
            throw ValidationException::withMessages(['supplier_invoice_id' => 'Invoice Supplier harus berada pada status Menunggu Pembayaran atau Sebagian Dibayar.']);
        }
    }

    private function assertNoOpenPayment(SupplierInvoice $invoice, ?int $exceptPaymentId = null): void
    {
        $open = SupplierPayment::query()
            ->where('supplier_invoice_id', $invoice->id)
            ->whereIn('status', [SupplierPaymentStatus::Draft->value, SupplierPaymentStatus::Verified->value])
            ->when($exceptPaymentId !== null, fn (Builder $query) => $query->where('id', '!=', $exceptPaymentId))
            ->first();
        if ($open instanceof SupplierPayment) {
            throw ValidationException::withMessages([
                'supplier_invoice_id' => 'Invoice masih memiliki pembayaran aktif '.$open->payment_number.'. Selesaikan atau batalkan pembayaran tersebut terlebih dahulu.',
            ]);
        }
    }

    private function validatedAmount(SupplierInvoice $invoice, mixed $amount): float
    {
        $amount = round((float) $amount, 2);
        $outstanding = round((float) $invoice->outstanding_amount, 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal pembayaran harus lebih besar dari nol.']);
        }
        if ($amount > $outstanding) {
            throw ValidationException::withMessages(['amount' => 'Nominal pembayaran tidak boleh melebihi outstanding Invoice Supplier.']);
        }

        return $amount;
    }

    /** @param array<int, UploadedFile> $attachments */
    private function storeAttachments(SupplierPayment $payment, array $attachments, User $actor, array &$pendingFiles): void
    {
        if (count($attachments) > 10) {
            throw ValidationException::withMessages(['attachments' => 'Maksimal 10 lampiran dapat diunggah.']);
        }

        foreach ($attachments as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true)
                || $file->getSize() > 10 * 1024 * 1024) {
                throw ValidationException::withMessages([
                    'attachments' => 'Bukti pembayaran harus berupa PDF atau gambar maksimal 10 MB.',
                ]);
            }
            $pending = $this->attachmentLifecycleService->stage(
                $file,
                'supplier-payments/'.$payment->id,
                'local',
                'attachments'
            );
            $attachment = $payment->attachments()->create([
                'uploaded_by' => $actor->id,
                'disk' => 'local',
                'path' => $pending['temporary_path'],
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'content_hash' => hash_file('sha256', $file->getRealPath()) ?: null,
            ]);
            $pendingFiles[] = $this->attachmentLifecycleService->bind($pending, $attachment, 'path');
            $this->auditTrailService->record(
                'supplier_payment.attachment_uploaded',
                'attachment_uploaded',
                $actor->id,
                'supplier-payments',
                $payment,
                null,
                ['attachment_id' => $attachment->id, 'name' => $attachment->original_name],
                'Bukti pembayaran '.$attachment->original_name.' diunggah.'
            );
        }
    }

    private function recordStatus(SupplierPayment $payment, ?SupplierPaymentStatus $from, SupplierPaymentStatus $to, User $actor, ?string $notes): void
    {
        SupplierPaymentStatusHistory::query()->create([
            'supplier_payment_id' => $payment->id,
            'changed_by' => $actor->id,
            'from_status' => $from,
            'to_status' => $to,
            'notes' => $notes,
            'changed_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(SupplierPayment $payment): array
    {
        return [
            'payment_number' => $payment->payment_number,
            'supplier_invoice_id' => $payment->supplier_invoice_id,
            'payment_date' => $payment->payment_date?->toDateString(),
            'amount' => (float) $payment->amount,
            'outstanding_before' => (float) $payment->outstanding_before,
            'outstanding_after' => (float) $payment->outstanding_after,
            'payment_method' => $payment->payment_method,
            'reference_number' => $payment->reference_number,
            'status' => $payment->status->value,
        ];
    }

    private function financialPaymentMethod(string $method): string
    {
        return $method === 'cash' ? 'cash' : 'transfer';
    }

    /** @return array<string, mixed> */
    private function dueInformation(?SupplierInvoice $invoice): array
    {
        if (! $invoice instanceof SupplierInvoice) {
            return ['status' => 'unknown', 'label' => '-', 'message' => 'Tanggal jatuh tempo tidak tersedia.', 'days' => null, 'badge' => 'gray'];
        }
        if ((float) $invoice->outstanding_amount <= 0) {
            return ['status' => 'paid', 'label' => 'Lunas', 'message' => 'Invoice telah diselesaikan.', 'days' => 0, 'badge' => 'emerald'];
        }

        $days = now()->startOfDay()->diffInDays($invoice->due_date->copy()->startOfDay(), false);
        if ($days < 0) {
            return ['status' => 'overdue', 'label' => 'Terlambat', 'message' => 'Melewati jatuh tempo '.abs($days).' hari.', 'days' => $days, 'badge' => 'rose'];
        }
        if ($days <= 7) {
            return ['status' => 'due_soon', 'label' => 'Jatuh Tempo Segera', 'message' => 'Sisa '.$days.' hari menuju jatuh tempo.', 'days' => $days, 'badge' => 'amber'];
        }

        return ['status' => 'safe', 'label' => 'Aman', 'message' => 'Sisa '.$days.' hari menuju jatuh tempo.', 'days' => $days, 'badge' => 'emerald'];
    }

    /** @return array<string, mixed> */
    private function aging(?SupplierInvoice $invoice): array
    {
        if (! $invoice instanceof SupplierInvoice || (float) $invoice->outstanding_amount <= 0) {
            return ['bucket' => 'settled', 'label' => 'Selesai', 'days' => 0, 'badge' => 'emerald'];
        }
        $lateDays = max(abs(min(now()->startOfDay()->diffInDays($invoice->due_date->copy()->startOfDay(), false), 0)), 0);

        return match (true) {
            $lateDays === 0 => ['bucket' => 'current', 'label' => 'Belum Jatuh Tempo', 'days' => 0, 'badge' => 'blue'],
            $lateDays <= 30 => ['bucket' => '1_30', 'label' => '1-30 Hari', 'days' => $lateDays, 'badge' => 'amber'],
            $lateDays <= 60 => ['bucket' => '31_60', 'label' => '31-60 Hari', 'days' => $lateDays, 'badge' => 'orange'],
            $lateDays <= 90 => ['bucket' => '61_90', 'label' => '61-90 Hari', 'days' => $lateDays, 'badge' => 'rose'],
            default => ['bucket' => 'over_90', 'label' => '> 90 Hari', 'days' => $lateDays, 'badge' => 'rose'],
        };
    }

    /** @return array<string, mixed> */
    private function invoiceProgress(?SupplierInvoice $invoice): array
    {
        $total = (float) ($invoice?->grand_total ?? 0);
        $covered = min(round((float) ($invoice?->paid_amount ?? 0) + (float) ($invoice?->credit_note_amount ?? 0), 2), $total);
        $percentage = $total > 0 ? round(($covered / $total) * 100, 1) : 0;

        return ['percentage' => $percentage, 'label' => number($percentage, 1).'%', 'covered_label' => currency($covered), 'total_label' => currency($total)];
    }

    /** @return array<int, array<string, string>> */
    private function smartBadges(?SupplierInvoice $invoice): array
    {
        if (! $invoice instanceof SupplierInvoice) {
            return [];
        }
        $badges = [];
        if ($invoice->payment_status === 'paid') {
            $badges[] = ['label' => 'Lunas', 'badge' => 'emerald'];
        } elseif ($invoice->payment_status === 'partial') {
            $badges[] = ['label' => 'Pembayaran Sebagian', 'badge' => 'orange'];
        } else {
            $badges[] = ['label' => 'Belum Dibayar', 'badge' => 'gray'];
        }
        if ((float) $invoice->credit_note_amount > 0) {
            $badges[] = ['label' => 'Memiliki Credit Note', 'badge' => 'violet'];
        }
        if ((float) $invoice->outstanding_amount >= 10000000) {
            $badges[] = ['label' => 'Outstanding Tinggi', 'badge' => 'rose'];
        }

        return $badges;
    }

    /** @return array<int, array<string, mixed>> */
    private function timeline(SupplierPayment $payment): array
    {
        return $payment->statusHistories
            ->sort(function (SupplierPaymentStatusHistory $left, SupplierPaymentStatusHistory $right): int {
                $timeOrder = ($left->changed_at?->getTimestamp() ?? 0) <=> ($right->changed_at?->getTimestamp() ?? 0);

                return $timeOrder !== 0 ? $timeOrder : $left->id <=> $right->id;
            })
            ->map(fn (SupplierPaymentStatusHistory $history): array => [
                'status' => $history->to_status->value,
                'label' => $history->to_status->label(),
                'badge' => $history->to_status->badge(),
                'changed_at' => datetime_id($history->changed_at),
                'user_name' => $history->user?->name ?? 'System',
                'notes' => $history->notes,
                'current' => $payment->status === $history->to_status,
            ])->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function auditHistory(SupplierPayment $payment): array
    {
        return AuditLog::query()
            ->with('user:id,name')
            ->where('auditable_type', SupplierPayment::class)
            ->where('auditable_id', $payment->id)
            ->latest('created_at')
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (AuditLog $log): array => [
                'event' => $log->event,
                'action' => $log->action,
                'description' => $log->description,
                'user_name' => $log->user?->name ?? 'System',
                'created_at' => $log->created_at ? datetime_id($log->created_at) : '-',
            ])->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function documentHistory(SupplierPayment $payment): array
    {
        return DocumentRegistry::query()
            ->where('source_type', SupplierPayment::class)
            ->where('source_id', $payment->id)
            ->latest('version')
            ->get()
            ->map(fn (DocumentRegistry $document): array => [
                'document_number' => $document->document_number,
                'version' => $document->version,
                'status_label' => $document->status->label(),
                'generated_at' => $document->generated_at ? datetime_id($document->generated_at) : '-',
                'download_url' => $document->storageExists() ? route('documents.download', $document) : null,
            ])->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function relatedDocuments(SupplierPayment $payment): array
    {
        $invoice = $payment->supplierInvoice;
        $purchase = $invoice?->purchaseOrder;
        $documents = collect();
        $documents->push([
            'type' => 'Permintaan Pembelian',
            'number' => $purchase?->purchaseRequest?->request_number ?? 'Tidak menggunakan PR',
            'url' => route('purchase-requests.index', $purchase?->purchaseRequest ? ['purchase_request_id' => $purchase->purchaseRequest->id] : []),
        ]);
        if ($purchase) {
            $documents->push(['type' => 'Purchase Order', 'number' => $purchase->purchase_number, 'url' => route('purchases.index', ['purchase_id' => $purchase->id])]);
        }
        if ($invoice?->goodsReceipt) {
            $documents->push(['type' => 'Goods Receiving', 'number' => $invoice->goodsReceipt->receipt_number, 'url' => route('purchases.index', ['purchase_id' => $purchase?->id])]);
        }
        if ($invoice) {
            $documents->push(['type' => 'Invoice Supplier', 'number' => $invoice->invoice_number, 'url' => route('supplier-invoices.index', ['supplier_invoice_id' => $invoice->id])]);
        }
        $documents->push(['type' => 'Pembayaran Supplier', 'number' => $payment->payment_number, 'url' => route('supplier-payments.index', ['supplier_payment_id' => $payment->id])]);
        $supplierReturn = $purchase ? ReturnOrder::query()->where('purchase_order_id', $purchase->id)->latest('return_date')->latest('id')->first() : null;
        $documents->push(['type' => 'Supplier Return', 'number' => $supplierReturn?->return_number ?? 'Belum ada', 'url' => route('returns.index', ['purchase_order_id' => $purchase?->id])]);
        $creditNote = $purchase ? CreditNote::query()->where('purchase_order_id', $purchase->id)->latest('issued_date')->latest('id')->first() : null;
        $documents->push(['type' => 'Credit Note', 'number' => $creditNote?->credit_note_number ?? 'Belum ada', 'url' => route('credit-notes.index', ['purchase_order_id' => $purchase?->id])]);

        return $documents->values()->all();
    }

    private function invoicePaymentStatusLabel(?string $status): string
    {
        return match ($status) {
            'partial' => 'Sebagian Dibayar',
            'paid' => 'Lunas',
            default => 'Belum Dibayar',
        };
    }
}
