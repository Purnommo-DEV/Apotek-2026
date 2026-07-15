<?php

namespace App\Services\Master;

use App\Enums\MedicineStatus;
use App\Enums\PurchaseRequestStatus;
use App\Enums\PurchaseStatus;
use App\Models\ApprovalRequest;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\ProductSupplier;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestAttachment;
use App\Models\PurchaseRequestStatusHistory;
use App\Models\SaleItem;
use App\Models\StockReservation;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Foundation\ApprovalEngine;
use App\Services\Foundation\AttachmentLifecycleService;
use App\Services\Foundation\CostReferenceEngine;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\IdempotencyService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class PurchaseRequestService
{
    public const APPROVAL_MODULE = 'procurement';

    public const APPROVAL_ACTION = 'purchase-request';

    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly CostReferenceEngine $costReferenceEngine,
        private readonly ApprovalEngine $approvalEngine,
        private readonly AuditTrailService $auditTrailService,
        private readonly IdempotencyService $idempotencyService,
        private readonly AttachmentLifecycleService $attachmentLifecycleService
    ) {}

    public function query(array $filters = []): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return PurchaseRequest::query()
            ->with(['branch:id,code,name', 'warehouse:id,code,name', 'requester:id,name'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->where('request_number', 'like', "%{$search}%")
                        ->orWhereHas('requester', fn (Builder $user): Builder => $user->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('branch', fn (Builder $branch): Builder => $branch->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('warehouse', fn (Builder $warehouse): Builder => $warehouse->where('name', 'like', "%{$search}%"));
                });
            })
            ->when(filled($filters['branch_id'] ?? null), fn (Builder $query): Builder => $query->where('branch_id', $filters['branch_id']))
            ->when(filled($filters['warehouse_id'] ?? null), fn (Builder $query): Builder => $query->where('warehouse_id', $filters['warehouse_id']))
            ->when(filled($filters['status'] ?? null), fn (Builder $query): Builder => $query->where('status', $filters['status']))
            ->when(filled($filters['priority'] ?? null), fn (Builder $query): Builder => $query->where('priority', $filters['priority']))
            ->when(filled($filters['requested_by'] ?? null), fn (Builder $query): Builder => $query->where('requested_by', $filters['requested_by']))
            ->when(filled($filters['date_from'] ?? null), fn (Builder $query): Builder => $query->whereDate('request_date', '>=', $filters['date_from']))
            ->when(filled($filters['date_to'] ?? null), fn (Builder $query): Builder => $query->whereDate('request_date', '<=', $filters['date_to']))
            ->latest('request_date')
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $attachments
     */
    public function create(array $data, User $actor, array $attachments = []): PurchaseRequest
    {
        $actor->authorizeBranch($data['branch_id'] ?? null);
        $pendingFiles = [];

        try {
            $purchaseRequest = $this->idempotencyService->execute(
                'purchase-request:create',
                $data['idempotency_key'] ?? null,
                $actor,
                $data,
                function () use ($data, $actor, $attachments, &$pendingFiles): PurchaseRequest {
                    $this->validateWarehouse((int) $data['branch_id'], (int) $data['warehouse_id']);
                    $requestDate = Carbon::parse($data['request_date']);
                    $requestNumber = $this->documentNumberService->resolve(
                        'purchase-request',
                        $data['request_number'] ?? null,
                        'purchase_requests',
                        'request_number',
                        null,
                        $requestDate,
                        'request_number'
                    );

                    $purchaseRequest = PurchaseRequest::query()->create([
                        'branch_id' => $data['branch_id'],
                        'warehouse_id' => $data['warehouse_id'],
                        'requested_by' => $actor->id,
                        'request_number' => $requestNumber,
                        'request_date' => $data['request_date'],
                        'priority' => $data['priority'],
                        'estimated_needed_date' => $data['estimated_needed_date'] ?? null,
                        'status' => PurchaseRequestStatus::Draft,
                        'notes' => $data['notes'] ?? null,
                    ]);

                    $this->syncItems($purchaseRequest, $data['items']);
                    $this->storeAttachments($purchaseRequest, $attachments, $actor, $pendingFiles);
                    $this->recordStatus($purchaseRequest, null, PurchaseRequestStatus::Draft, $actor, 'Draft dibuat.');
                    $this->audit('purchase_request.created', 'created', $purchaseRequest, $actor, null, $this->summary($purchaseRequest), 'Draft Purchase Request dibuat.');

                    return $this->load($purchaseRequest);
                },
                'request_number'
            );
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);

        return $this->load($purchaseRequest);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $attachments
     */
    public function update(PurchaseRequest $purchaseRequest, array $data, User $actor, array $attachments = []): PurchaseRequest
    {
        $actor->authorizeBranch($purchaseRequest->branch_id);
        $actor->authorizeBranch($data['branch_id'] ?? $purchaseRequest->branch_id);

        if (! $purchaseRequest->isEditable()) {
            throw ValidationException::withMessages(['status' => 'Hanya Purchase Request berstatus Draft yang dapat diperbarui.']);
        }

        $expectedVersion = (int) ($data['lock_version'] ?? $purchaseRequest->lock_version ?? 0);

        $pendingFiles = [];
        $deletions = [];
        try {
            $result = DB::transaction(function () use ($purchaseRequest, $data, $actor, $attachments, $expectedVersion, &$pendingFiles, &$deletions): PurchaseRequest {
                $purchaseRequest = PurchaseRequest::query()->lockForUpdate()->findOrFail($purchaseRequest->id);
                if (! $purchaseRequest->isEditable()) {
                    throw ValidationException::withMessages(['status' => 'Hanya Purchase Request berstatus Draft yang dapat diperbarui.']);
                }

                if ((int) $purchaseRequest->lock_version !== $expectedVersion) {
                    throw ValidationException::withMessages([
                        'lock_version' => 'Draft telah diperbarui oleh pengguna lain. Muat ulang data sebelum menyimpan kembali.',
                    ]);
                }

                $this->validateWarehouse((int) $data['branch_id'], (int) $data['warehouse_id']);
                $before = $this->summary($purchaseRequest);

                $purchaseRequest->fill([
                    'branch_id' => $data['branch_id'],
                    'warehouse_id' => $data['warehouse_id'],
                    'request_number' => filled($data['request_number'] ?? null) ? $data['request_number'] : $purchaseRequest->request_number,
                    'request_date' => $data['request_date'],
                    'priority' => $data['priority'],
                    'estimated_needed_date' => $data['estimated_needed_date'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'lock_version' => $expectedVersion + 1,
                ])->save();

                $this->syncItems($purchaseRequest, $data['items']);
                $this->removeAttachments($purchaseRequest, $data['remove_attachment_ids'] ?? [], $deletions);
                $this->storeAttachments($purchaseRequest, $attachments, $actor, $pendingFiles);
                $this->audit('purchase_request.updated', 'updated', $purchaseRequest, $actor, $before, $this->summary($purchaseRequest), 'Draft Purchase Request diperbarui.');

                return $this->load($purchaseRequest);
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

    public function submit(PurchaseRequest $purchaseRequest, User $actor, ?string $notes = null): PurchaseRequest
    {
        $actor->authorizeBranch($purchaseRequest->branch_id);

        if (! $purchaseRequest->canSubmit()) {
            throw ValidationException::withMessages(['status' => 'Purchase Request harus Draft dan memiliki minimal satu produk.']);
        }

        return DB::transaction(function () use ($purchaseRequest, $actor, $notes): PurchaseRequest {
            $purchaseRequest = PurchaseRequest::query()->lockForUpdate()->findOrFail($purchaseRequest->id);
            if (! $purchaseRequest->canSubmit()) {
                throw ValidationException::withMessages(['status' => 'Purchase Request harus Draft dan memiliki minimal satu produk.']);
            }

            $this->transition($purchaseRequest, PurchaseRequestStatus::Submitted, $actor, $notes ?: 'Purchase Request diajukan.');
            $purchaseRequest->forceFill(['submitted_by' => $actor->id, 'submitted_at' => now()])->save();

            if ($this->requiresApproval()) {
                $approval = $this->approvalEngine->request(
                    self::APPROVAL_MODULE,
                    self::APPROVAL_ACTION,
                    $actor,
                    $purchaseRequest,
                    [
                        'request_number' => $purchaseRequest->request_number,
                        'branch_id' => $purchaseRequest->branch_id,
                        'warehouse_id' => $purchaseRequest->warehouse_id,
                        'product_count' => $purchaseRequest->product_count,
                        'total_quantity' => $purchaseRequest->total_quantity,
                        'estimated_value' => $purchaseRequest->estimated_value,
                    ],
                    $notes
                );
                $this->transition($purchaseRequest, PurchaseRequestStatus::WaitingApproval, $actor, 'Approval request #'.$approval->id.' dibuat melalui ApprovalEngine.');
            } else {
                $this->transition($purchaseRequest, PurchaseRequestStatus::Approved, $actor, 'Approved otomatis karena approval tidak diwajibkan oleh Approval Matrix.');
                $purchaseRequest->forceFill(['approved_by' => $actor->id, 'approved_at' => now()])->save();
            }

            $this->audit('purchase_request.submitted', 'submitted', $purchaseRequest, $actor, null, $this->summary($purchaseRequest), 'Purchase Request diajukan.');

            return $this->load($purchaseRequest);
        });
    }

    public function approve(PurchaseRequest $purchaseRequest, User $actor, ?string $notes = null, ?ApprovalRequest $approvalRequest = null): PurchaseRequest
    {
        $actor->authorizeBranch($purchaseRequest->branch_id);

        return DB::transaction(function () use ($purchaseRequest, $actor, $notes, $approvalRequest): PurchaseRequest {
            $purchaseRequest = PurchaseRequest::query()->lockForUpdate()->findOrFail($purchaseRequest->id);
            if (! in_array($purchaseRequest->status, [PurchaseRequestStatus::Submitted, PurchaseRequestStatus::WaitingApproval], true)) {
                throw ValidationException::withMessages(['status' => 'Purchase Request tidak sedang menunggu approval.']);
            }

            $approvalRequest = $approvalRequest instanceof ApprovalRequest
                ? ApprovalRequest::query()->lockForUpdate()->find($approvalRequest->id)
                : $purchaseRequest->approvalRequests()->where('status', 'pending')->lockForUpdate()->first();
            if ($approvalRequest instanceof ApprovalRequest) {
                $this->validateApproval($approvalRequest, $purchaseRequest);
                $approvalRequest->forceFill([
                    'status' => 'approved',
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                    'approval_notes' => $notes,
                ])->save();
            }

            $this->transition($purchaseRequest, PurchaseRequestStatus::Approved, $actor, $notes ?: 'Purchase Request disetujui.');
            $purchaseRequest->forceFill([
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'rejected_by' => null,
                'rejected_at' => null,
                'rejection_reason' => null,
            ])->save();
            $this->audit('purchase_request.approved', 'approved', $purchaseRequest, $actor, null, $this->summary($purchaseRequest), 'Purchase Request disetujui.');

            return $this->load($purchaseRequest);
        });
    }

    public function reject(PurchaseRequest $purchaseRequest, User $actor, string $reason, ?ApprovalRequest $approvalRequest = null): PurchaseRequest
    {
        $actor->authorizeBranch($purchaseRequest->branch_id);

        return DB::transaction(function () use ($purchaseRequest, $actor, $reason, $approvalRequest): PurchaseRequest {
            $purchaseRequest = PurchaseRequest::query()->lockForUpdate()->findOrFail($purchaseRequest->id);
            if (! in_array($purchaseRequest->status, [PurchaseRequestStatus::Submitted, PurchaseRequestStatus::WaitingApproval], true)) {
                throw ValidationException::withMessages(['status' => 'Purchase Request tidak sedang menunggu approval.']);
            }

            $approvalRequest = $approvalRequest instanceof ApprovalRequest
                ? ApprovalRequest::query()->lockForUpdate()->find($approvalRequest->id)
                : $purchaseRequest->approvalRequests()->where('status', 'pending')->lockForUpdate()->first();
            if ($approvalRequest instanceof ApprovalRequest) {
                $this->validateApproval($approvalRequest, $purchaseRequest);
                $approvalRequest->forceFill([
                    'status' => 'rejected',
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                    'approval_notes' => $reason,
                ])->save();
            }

            $this->transition($purchaseRequest, PurchaseRequestStatus::Rejected, $actor, $reason);
            $purchaseRequest->forceFill([
                'rejected_by' => $actor->id,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ])->save();
            $this->audit('purchase_request.rejected', 'rejected', $purchaseRequest, $actor, null, $this->summary($purchaseRequest), 'Purchase Request ditolak: '.$reason);

            return $this->load($purchaseRequest);
        });
    }

    public function cancel(PurchaseRequest $purchaseRequest, User $actor, string $reason): PurchaseRequest
    {
        $actor->authorizeBranch($purchaseRequest->branch_id);

        if (! $purchaseRequest->canCancel()) {
            throw ValidationException::withMessages(['status' => 'Purchase Request pada status ini tidak dapat dibatalkan.']);
        }

        return DB::transaction(function () use ($purchaseRequest, $actor, $reason): PurchaseRequest {
            $purchaseRequest = PurchaseRequest::query()->lockForUpdate()->findOrFail($purchaseRequest->id);
            if (! $purchaseRequest->canCancel()) {
                throw ValidationException::withMessages(['status' => 'Purchase Request pada status ini tidak dapat dibatalkan.']);
            }

            $purchaseRequest->approvalRequests()->where('status', 'pending')->update([
                'status' => 'rejected',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_notes' => 'Dibatalkan: '.$reason,
            ]);
            $this->transition($purchaseRequest, PurchaseRequestStatus::Cancelled, $actor, $reason);
            $purchaseRequest->forceFill([
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ])->save();
            $this->audit('purchase_request.cancelled', 'cancelled', $purchaseRequest, $actor, null, $this->summary($purchaseRequest), 'Purchase Request dibatalkan: '.$reason);

            return $this->load($purchaseRequest);
        });
    }

    public function convertToPurchaseOrder(PurchaseRequest $purchaseRequest, PurchaseOrder $purchaseOrder, User $actor): PurchaseRequest
    {
        $actor->authorizeBranch($purchaseRequest->branch_id);
        $actor->authorizeBranch($purchaseOrder->branch_id);

        return DB::transaction(function () use ($purchaseRequest, $purchaseOrder, $actor): PurchaseRequest {
            $purchaseRequest = PurchaseRequest::query()->lockForUpdate()->findOrFail($purchaseRequest->id);

            if (! $purchaseRequest->canConvert()) {
                throw ValidationException::withMessages([
                    'purchase_request_id' => 'Purchase Request harus berstatus Disetujui dan belum pernah dibuatkan Purchase Order.',
                ]);
            }

            $before = $this->summary($purchaseRequest);
            $this->transition(
                $purchaseRequest,
                PurchaseRequestStatus::ConvertedToPurchaseOrder,
                $actor,
                'Dikonversi menjadi Purchase Order '.$purchaseOrder->purchase_number.'.'
            );
            $purchaseRequest->forceFill([
                'converted_by' => $actor->id,
                'converted_purchase_order_id' => $purchaseOrder->id,
                'converted_at' => now(),
            ])->save();
            $this->audit(
                'purchase_request.converted',
                'converted',
                $purchaseRequest,
                $actor,
                $before,
                $this->summary($purchaseRequest),
                'Purchase Request '.$purchaseRequest->request_number.' dikonversi menjadi Purchase Order '.$purchaseOrder->purchase_number.'.'
            );
            $this->auditTrailService->record(
                'purchase.created_from_purchase_request',
                'converted',
                $actor->id,
                'purchases',
                $purchaseOrder,
                null,
                [
                    'purchase_request_id' => $purchaseRequest->id,
                    'purchase_request_number' => $purchaseRequest->request_number,
                    'purchase_order_id' => $purchaseOrder->id,
                    'purchase_order_number' => $purchaseOrder->purchase_number,
                ],
                'Purchase Order '.$purchaseOrder->purchase_number.' dibuat dari Purchase Request '.$purchaseRequest->request_number.'.'
            );

            return $this->load($purchaseRequest);
        });
    }

    public function delete(PurchaseRequest $purchaseRequest, User $actor): void
    {
        $actor->authorizeBranch($purchaseRequest->branch_id);

        if (! $purchaseRequest->isEditable()) {
            throw ValidationException::withMessages(['status' => 'Hanya Draft yang dapat dihapus.']);
        }

        $deletions = [];
        try {
            DB::transaction(function () use ($purchaseRequest, $actor, &$deletions): void {
                $summary = $this->summary($purchaseRequest);
                foreach ($purchaseRequest->attachments as $attachment) {
                    $deletions[] = $this->attachmentLifecycleService->prepareDeletion(
                        $attachment,
                        'path',
                        $attachment->disk,
                        $attachment->path
                    );
                }
                $this->audit('purchase_request.deleted', 'deleted', $purchaseRequest, $actor, $summary, null, 'Draft Purchase Request dihapus.');
                $purchaseRequest->delete();
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->cancelDeletions($deletions);
            throw $exception;
        }

        $this->attachmentLifecycleService->commitDeletions($deletions);
    }

    /**
     * @return array<string, mixed>
     */
    public function productInsight(Medicine $medicine, int $branchId, int $warehouseId): array
    {
        $stockQuery = MedicineStock::query()
            ->where('medicine_id', $medicine->id)
            ->where('branch_id', $branchId)
            ->where('warehouse_id', $warehouseId);
        if ($medicine->uses_expiry) {
            $stockQuery->whereDate('expired_at', '>=', now()->toDateString());
        }
        $currentStock = (float) $stockQuery->sum('quantity');
        $reservedStock = (float) StockReservation::query()
            ->where('medicine_id', $medicine->id)
            ->where('branch_id', $branchId)
            ->where('status', 'reserved')
            ->sum('reserved_quantity');
        $availableStock = max($currentStock - $reservedStock, 0);
        $activePurchaseItems = PurchaseOrderItem::query()
            ->where('medicine_id', $medicine->id)
            ->whereHas('purchaseOrder', fn (Builder $query): Builder => $query
                ->where('branch_id', $branchId)
                ->whereIn('status', [PurchaseStatus::Approved->value, PurchaseStatus::Ordered->value, PurchaseStatus::PartiallyReceived->value]));
        $orderedStock = (float) (clone $activePurchaseItems)
            ->selectRaw('COALESCE(SUM(CASE WHEN quantity > received_quantity THEN quantity - received_quantity ELSE 0 END), 0) AS outstanding')
            ->value('outstanding');
        $supplier = ProductSupplier::query()
            ->with('supplier:id,code,name')
            ->where('medicine_id', $medicine->id)
            ->where('status', 'active')
            ->orderByDesc('is_favorite')
            ->orderBy('priority_score')
            ->first();
        $sales90 = (float) SaleItem::query()
            ->where('medicine_id', $medicine->id)
            ->whereHas('sale', fn (Builder $query): Builder => $query
                ->where('branch_id', $branchId)
                ->where('status', 'paid')
                ->where('sale_date', '>=', now()->subDays(90)))
            ->sum('base_quantity');
        $monthSales = (float) SaleItem::query()
            ->where('medicine_id', $medicine->id)
            ->whereHas('sale', fn (Builder $query): Builder => $query
                ->where('branch_id', $branchId)
                ->where('status', 'paid')
                ->whereBetween('sale_date', [now()->startOfMonth(), now()->endOfMonth()]))
            ->sum('base_quantity');
        $dailyAverage = $sales90 / 90;
        $stockoutDays = $dailyAverage > 0 ? (int) ceil($availableStock / $dailyAverage) : null;
        $lastPurchasePrice = $this->costReferenceEngine->costFor($medicine) ?? 0;
        $leadTime = (int) ($supplier?->lead_time_days ?? 0);
        $minimum = (float) $medicine->minimum_stock;

        $warnings = [];
        if ($currentStock > $minimum) {
            $warnings[] = 'Stok saat ini masih di atas batas minimum.';
        }
        if ($orderedStock > 0) {
            $warnings[] = 'Produk memiliki Purchase Order aktif dengan sisa '.number($orderedStock, 2).' unit.';
        }
        if ((clone $activePurchaseItems)->whereHas('purchaseOrder', fn (Builder $query): Builder => $query->where('status', PurchaseStatus::PartiallyReceived->value))->exists()) {
            $warnings[] = 'Produk sedang dalam proses penerimaan barang.';
        }
        if ($supplier?->last_purchase_date?->gte(now()->subDays(30))) {
            $warnings[] = 'Produk baru dibeli pada '.date_id($supplier->last_purchase_date).'.';
        }

        return [
            'product' => [
                'id' => $medicine->id,
                'name' => $medicine->name,
                'category' => $medicine->category?->name ?? '-',
                'sku' => $medicine->code ?: ($medicine->barcode ?: '-'),
                'unit' => $medicine->purchaseUnit?->symbol ?? $medicine->unit?->symbol ?? '-',
                'unit_id' => $medicine->purchase_unit_id ?? $medicine->medicine_unit_id,
                'rack' => $medicine->rack ?: '-',
            ],
            'stock' => [
                'current' => $currentStock,
                'minimum' => $minimum,
                'maximum' => (float) $medicine->maximum_stock,
                'ordered' => $orderedStock,
                'estimated_arrival' => $orderedStock > 0 && $leadTime > 0 ? now()->addDays($leadTime)->toDateString() : null,
                'available' => $availableStock,
            ],
            'sales' => [
                'average_monthly' => round($sales90 / 3, 2),
                'current_month' => $monthSales,
                'estimated_stockout' => $stockoutDays === null ? null : now()->addDays($stockoutDays)->toDateString(),
            ],
            'purchase' => [
                'primary_supplier' => $supplier?->supplier?->name ?? '-',
                'last_purchase_price' => $lastPurchasePrice,
                'last_purchase_price_label' => currency($lastPurchasePrice),
                'last_purchase_date' => $supplier?->last_purchase_date?->toDateString(),
                'lead_time_days' => $leadTime,
            ],
            'warnings' => $warnings,
        ];
    }

    public function load(PurchaseRequest $purchaseRequest): PurchaseRequest
    {
        return $purchaseRequest->load([
            'branch:id,code,name',
            'warehouse:id,code,name',
            'requester:id,name,email',
            'submitter:id,name',
            'approver:id,name',
            'rejecter:id,name',
            'canceller:id,name',
            'convertedPurchaseOrder:id,purchase_number',
            'items.medicine.category:id,name',
            'items.medicine.purchaseUnit:id,name,symbol',
            'items.medicine.unit:id,name,symbol',
            'items.unit:id,name,symbol',
            'attachments.uploader:id,name',
            'statusHistories.user:id,name',
            'approvalRequests.matrix:id,name,module,action',
            'approvalRequests.requester:id,name',
            'approvalRequests.approver:id,name',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function documentPayload(PurchaseRequest $purchaseRequest): array
    {
        $purchaseRequest = $this->load($purchaseRequest);

        return [
            'type' => 'purchase-requests.request',
            'type_label' => 'Permintaan Pembelian',
            'number' => $purchaseRequest->request_number,
            'title' => 'PERMINTAAN PEMBELIAN',
            'auditable' => $purchaseRequest,
            'paper_size' => 'A4',
            'template' => ['key' => 'purchase-request-a4', 'label' => 'Purchase Request A4', 'paper_size' => 'A4'],
            'meta' => [
                ['label' => 'Tanggal', 'value' => date_id($purchaseRequest->request_date)],
                ['label' => 'Pemohon', 'value' => $purchaseRequest->requester?->name ?? '-'],
                ['label' => 'Cabang', 'value' => $purchaseRequest->branch?->name ?? '-'],
                ['label' => 'Gudang Tujuan', 'value' => $purchaseRequest->warehouse?->name ?? '-'],
                ['label' => 'Prioritas', 'value' => $purchaseRequest->priority->label()],
                ['label' => 'Status', 'value' => $purchaseRequest->status->label()],
            ],
            'items' => $purchaseRequest->items->map(fn ($item): array => [
                'product' => $item->medicine?->name ?? '-',
                'sku' => $item->medicine?->code ?? '-',
                'quantity' => (float) $item->requested_quantity,
                'unit' => $item->unit?->symbol ?? $item->medicine?->purchaseUnit?->symbol ?? '-',
                'notes' => $item->notes,
            ])->all(),
            'totals' => [
                'product_count' => $purchaseRequest->product_count,
                'total_quantity' => (float) $purchaseRequest->total_quantity,
                'estimated_value' => (float) $purchaseRequest->estimated_value,
            ],
            'footer_lines' => [
                'Dokumen ini merupakan permintaan perencanaan, bukan transaksi pembelian.',
                'Supplier, harga transaksi, pajak, dan diskon ditentukan pada Purchase Order.',
            ],
            'actions' => [
                'preview_url' => route('purchase-requests.preview', $purchaseRequest),
                'pdf_url' => route('purchase-requests.export.detail', [$purchaseRequest, 'pdf']),
                'excel_url' => route('purchase-requests.export.detail', [$purchaseRequest, 'excel']),
            ],
        ];
    }

    private function requiresApproval(): bool
    {
        $matrixExists = $this->approvalEngine->matrixFor(self::APPROVAL_MODULE, self::APPROVAL_ACTION) !== null;
        $value = SystemSetting::query()->where('key', 'purchase_request_requires_approval')->value('value');

        return $matrixExists && ($value === null || filter_var($value, FILTER_VALIDATE_BOOL));
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(PurchaseRequest $purchaseRequest, array $items): void
    {
        $purchaseRequest->items()->delete();
        $totalQuantity = 0.0;
        $estimatedValue = 0.0;

        foreach ($items as $index => $item) {
            $medicine = Medicine::query()->findOrFail($item['medicine_id']);
            if ($medicine->status !== MedicineStatus::Active) {
                throw ValidationException::withMessages([
                    "items.{$index}.medicine_id" => 'Produk nonaktif tidak dapat digunakan pada Purchase Request baru.',
                ]);
            }

            $quantity = round((float) $item['requested_quantity'], 2);
            $reference = round((float) ($this->costReferenceEngine->costFor($medicine) ?? 0), 2);
            $lineValue = round($quantity * $reference, 2);
            $purchaseRequest->items()->create([
                'medicine_id' => $medicine->id,
                'unit_id' => $item['unit_id'] ?? $medicine->purchase_unit_id ?? $medicine->medicine_unit_id,
                'requested_quantity' => $quantity,
                'last_purchase_price_snapshot' => $reference,
                'estimated_value' => $lineValue,
                'notes' => $item['notes'] ?? null,
            ]);
            $totalQuantity += $quantity;
            $estimatedValue += $lineValue;
        }

        $purchaseRequest->forceFill([
            'product_count' => count($items),
            'total_quantity' => round($totalQuantity, 2),
            'estimated_value' => round($estimatedValue, 2),
        ])->save();
    }

    /**
     * @param  array<int, UploadedFile>  $attachments
     */
    private function storeAttachments(PurchaseRequest $purchaseRequest, array $attachments, User $actor, array &$pendingFiles): void
    {
        if (count($attachments) > 10) {
            throw ValidationException::withMessages(['attachments' => 'Maksimal 10 lampiran dapat diunggah.']);
        }

        foreach ($attachments as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $extension = strtolower($file->getClientOriginalExtension());
            if (! $file->isValid()
                || ! in_array($extension, ['pdf', 'xls', 'xlsx', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp'], true)
                || $file->getSize() > 10 * 1024 * 1024) {
                throw ValidationException::withMessages([
                    'attachments' => 'Lampiran Purchase Request memiliki format atau ukuran yang tidak diizinkan.',
                ]);
            }
            $pending = $this->attachmentLifecycleService->stage(
                $file,
                'purchase-requests/'.$purchaseRequest->id,
                'local',
                'attachments'
            );
            $attachment = $purchaseRequest->attachments()->create([
                'uploaded_by' => $actor->id,
                'disk' => 'local',
                'path' => $pending['temporary_path'],
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
            $pendingFiles[] = $this->attachmentLifecycleService->bind($pending, $attachment, 'path');
        }
    }

    /** @param array<int, int|string> $ids */
    private function removeAttachments(PurchaseRequest $purchaseRequest, array $ids, array &$deletions): void
    {
        PurchaseRequestAttachment::query()
            ->where('purchase_request_id', $purchaseRequest->id)
            ->whereIn('id', $ids)
            ->get()
            ->each(function (PurchaseRequestAttachment $attachment) use (&$deletions): void {
                $deletions[] = $this->attachmentLifecycleService->prepareDeletion(
                    $attachment,
                    'path',
                    $attachment->disk,
                    $attachment->path
                );
                $attachment->delete();
            });
    }

    private function transition(PurchaseRequest $purchaseRequest, PurchaseRequestStatus $to, User $actor, ?string $notes): void
    {
        $from = $purchaseRequest->status;
        $purchaseRequest->forceFill(['status' => $to])->save();
        $this->recordStatus($purchaseRequest, $from, $to, $actor, $notes);
    }

    private function recordStatus(PurchaseRequest $purchaseRequest, ?PurchaseRequestStatus $from, PurchaseRequestStatus $to, User $actor, ?string $notes): void
    {
        PurchaseRequestStatusHistory::query()->create([
            'purchase_request_id' => $purchaseRequest->id,
            'changed_by' => $actor->id,
            'from_status' => $from,
            'to_status' => $to,
            'notes' => $notes,
            'changed_at' => now(),
        ]);
    }

    private function validateWarehouse(int $branchId, int $warehouseId): void
    {
        $valid = Warehouse::query()
            ->whereKey($warehouseId)
            ->where(function (Builder $query) use ($branchId): void {
                $query->whereNull('branch_id')
                    ->orWhere('branch_id', $branchId)
                    ->orWhereHas('mappings', fn (Builder $mapping): Builder => $mapping->where('branch_id', $branchId));
            })
            ->exists();

        if (! $valid) {
            throw ValidationException::withMessages(['warehouse_id' => 'Gudang tujuan tidak terhubung dengan cabang yang dipilih.']);
        }
    }

    private function validateApproval(ApprovalRequest $approvalRequest, PurchaseRequest $purchaseRequest): void
    {
        if ($approvalRequest->status !== 'pending'
            || $approvalRequest->module !== self::APPROVAL_MODULE
            || $approvalRequest->action !== self::APPROVAL_ACTION
            || ! $approvalRequest->approvable instanceof PurchaseRequest
            || (int) $approvalRequest->approvable_id !== (int) $purchaseRequest->id) {
            throw ValidationException::withMessages(['approval_request' => 'Approval request tidak valid untuk Purchase Request ini.']);
        }
    }

    /** @return array<string, mixed> */
    private function summary(PurchaseRequest $purchaseRequest): array
    {
        return [
            'request_number' => $purchaseRequest->request_number,
            'status' => $purchaseRequest->status->value,
            'priority' => $purchaseRequest->priority->value,
            'branch_id' => $purchaseRequest->branch_id,
            'warehouse_id' => $purchaseRequest->warehouse_id,
            'product_count' => $purchaseRequest->product_count,
            'total_quantity' => (float) $purchaseRequest->total_quantity,
            'estimated_value' => (float) $purchaseRequest->estimated_value,
            'converted_purchase_order_id' => $purchaseRequest->converted_purchase_order_id,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(string $event, string $action, PurchaseRequest $purchaseRequest, User $actor, ?array $before, ?array $after, string $description): void
    {
        $this->auditTrailService->record($event, $action, $actor->id, 'purchase-requests', $purchaseRequest, $before, $after, $description);
    }
}
