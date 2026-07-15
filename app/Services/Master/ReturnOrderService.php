<?php

namespace App\Services\Master;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Models\ApprovalRequest;
use App\Models\DocumentRegistry;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\MedicineStock;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\ReturnReason;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Foundation\ApprovalEngine;
use App\Services\Foundation\AttachmentLifecycleService;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\FinancialRecordingService;
use App\Services\Foundation\IdempotencyService;
use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\PolicyEngine;
use App\Services\Foundation\TaxEngine;
use App\Support\TransactionRetry;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ReturnOrderService
{
    /**
     * @var array<string, string>
     */
    private const CUSTOMER_RETURN_CHECKLIST_LABELS = [
        'invoice' => 'Invoice',
        'receipt' => 'Struk',
        'packaging' => 'Kemasan',
        'seal' => 'Segel',
        'box' => 'Kotak',
        'accessories' => 'Seluruh Komponen',
    ];

    /**
     * @var array<string, string>
     */
    private const EXCHANGE_DIFFERENCE_TYPE_LABELS = [
        'MORE_EXPENSIVE' => 'Lebih Mahal',
        'CHEAPER' => 'Lebih Murah',
        'EQUAL' => 'Seimbang',
    ];

    /**
     * @var array<string, string>
     */
    private const EXCHANGE_SETTLEMENT_STATUS_LABELS = [
        'pending' => 'Pending',
        'balanced' => 'Balanced',
        'additional_payment_required' => 'Additional Payment Required',
        'refund_difference' => 'Refund Difference',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    private const CUSTOMER_RETURN_APPROVAL_MODULE = 'returns';

    private const CUSTOMER_RETURN_PHARMACIST_ACTION = 'customer-return-pharmacist';

    private const CUSTOMER_RETURN_OWNER_ACTION = 'customer-return-owner';

    private const INSPECTION_WAITING = 'waiting_inspection';

    private const INSPECTION_IN_PROGRESS = 'inspection_in_progress';

    private const INSPECTION_COMPLETED = 'inspection_completed';

    private const INSPECTION_RESULT_SELLABLE = 'LAYAK_JUAL';

    private const INSPECTION_RESULT_QUARANTINE = 'KARANTINA';

    private const INSPECTION_RESULT_DESTROY = 'MUSNAH';

    private const DISPOSITION_RETURNED_TO_STOCK = 'returned_to_stock';

    private const DISPOSITION_QUARANTINED = 'quarantined';

    private const DISPOSITION_DESTROYED = 'destroyed';

    private const GOVERNANCE_VALID = 'valid';

    private const GOVERNANCE_WARNING = 'warning';

    private const GOVERNANCE_LOCKED = 'locked';

    private const GOVERNANCE_INVALID_TRANSITION = 'return.customer_governance_invalid_transition';

    private const GOVERNANCE_DUPLICATE_POSTING = 'return.customer_governance_duplicate_posting';

    private const GOVERNANCE_INVALID_INSPECTION = 'return.customer_governance_invalid_inspection';

    private const GOVERNANCE_INVALID_APPROVAL = 'return.customer_governance_invalid_approval';

    private const GOVERNANCE_VALIDATION_FAILED = 'return.customer_governance_validation_failed';

    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly SaleService $saleService,
        private readonly DocumentRegistryService $documentRegistryService,
        private readonly FinancialRecordingService $financialRecordingService,
        private readonly InventoryEngine $inventoryEngine,
        private readonly TaxEngine $taxEngine,
        private readonly AuditTrailService $auditTrailService,
        private readonly ApprovalEngine $approvalEngine,
        private readonly PolicyEngine $policyEngine,
        private readonly CreditNoteService $creditNoteService,
        private readonly IdempotencyService $idempotencyService,
        private readonly TransactionRetry $transactionRetry,
        private readonly AttachmentLifecycleService $attachmentLifecycleService
    ) {}

    public function query(?string $type = null, ?string $status = null, ?string $branchId = null): Builder
    {
        return ReturnOrder::query()
            ->with(['branch:id,code,name', 'sale:id,sale_number', 'exchangeSale:id,sale_number', 'purchaseOrder:id,purchase_number', 'goodsReceipt:id,receipt_number,supplier_invoice_number,receipt_date', 'patient:id,patient_number,name', 'supplier:id,code,name,supports_expired_return,return_expired_allowed,minimal_remaining_ed_days,return_window_days,maximum_return_days,required_return_documents,special_return_note', 'creator:id,name', 'approver:id,name', 'pharmacistApprover:id,name', 'ownerApprover:id,name', 'inspector:id,name', 'inventoryPoster:id,name', 'submitter:id,name', 'sender:id,name', 'completer:id,name', 'picker:id,name', 'supplierReceiver:id,name', 'creditNoteCreator:id,name'])
            ->withCount('items')
            ->when($type !== null && $type !== '', fn (Builder $query) => $query->where('type', $type))
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->latest('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function governance(ReturnOrder $returnOrder): array
    {
        if ($returnOrder->type !== ReturnOrderType::Sale) {
            return [
                'status' => self::GOVERNANCE_VALID,
                'label' => 'Lifecycle Valid',
                'badge' => 'Lifecycle Valid',
                'locked' => false,
                'warnings' => [],
                'snapshot' => [],
            ];
        }

        $warnings = $this->customerReturnGovernanceWarnings($returnOrder);
        $locked = $this->isCustomerReturnTerminal($returnOrder);
        $status = $warnings === []
            ? ($locked ? self::GOVERNANCE_LOCKED : self::GOVERNANCE_VALID)
            : self::GOVERNANCE_WARNING;

        return [
            'status' => $status,
            'label' => match ($status) {
                self::GOVERNANCE_LOCKED => 'Lifecycle Locked',
                self::GOVERNANCE_WARNING => 'Lifecycle Warning',
                default => 'Lifecycle Valid',
            },
            'badge' => match ($status) {
                self::GOVERNANCE_LOCKED => 'Lifecycle Locked',
                self::GOVERNANCE_WARNING => 'Lifecycle Warning',
                default => 'Lifecycle Valid',
            },
            'locked' => $locked,
            'warnings' => $warnings,
            'snapshot' => [
                'settlement_resolved' => $this->customerReturnSettlementResolved($returnOrder),
                'approval_completed' => $this->customerReturnApprovalCompleted($returnOrder),
                'inspection_completed' => $this->customerReturnInspectionCompleted($returnOrder),
                'inventory_posted' => $this->customerReturnInventoryPosted($returnOrder),
                'document_final' => $this->customerReturnFinalDocumentExists($returnOrder),
            ],
        ];
    }

    public function validateCustomerReturnDocumentGeneration(ReturnOrder $returnOrder, ?User $actor, string $documentType): void
    {
        if ($actor instanceof User) {
            $actor->authorizeBranch($returnOrder->branch_id);
        }

        if ($returnOrder->type !== ReturnOrderType::Sale) {
            return;
        }

        if (! in_array($documentType, ['returns.customer-return-note', 'returns.exchange-settlement-note'], true)) {
            return;
        }

        if ($returnOrder->status !== ReturnOrderStatus::Completed) {
            $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_INVALID_TRANSITION,
                'generate_document',
                $actor,
                'document',
                'Dokumen final Customer Return hanya dapat dibuat setelah lifecycle Completed.',
                ['current_status' => $returnOrder->status?->value, 'document_type' => $documentType]
            );
        }

        $governance = $this->governance($returnOrder);
        if (($governance['status'] ?? self::GOVERNANCE_VALID) === self::GOVERNANCE_WARNING) {
            $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_VALIDATION_FAILED,
                'generate_document',
                $actor,
                'document',
                'Dokumen final Customer Return belum dapat dibuat karena lifecycle memiliki warning.',
                ['document_type' => $documentType, 'warnings' => $governance['warnings'] ?? []]
            );
        }
    }

    public function create(array $data, User $actor): ReturnOrder
    {
        $type = ReturnOrderType::from($data['type']);
        $pendingFiles = [];

        try {
            /** @var ReturnOrder $createdReturn */
            $createdReturn = $this->idempotencyService->execute(
                'return-order:create',
                $data['idempotency_key'] ?? null,
                $actor,
                $data,
                function () use ($data, $actor, $type, &$pendingFiles): ReturnOrder {
                    $saleReference = null;
                    $customerChecklist = null;
                    $customerEligibility = null;

                    if ($type === ReturnOrderType::Sale) {
                        $saleIds = collect([$data['sale_id'] ?? null, $data['exchange_sale_id'] ?? null])
                            ->filter(fn (mixed $id): bool => is_numeric($id))
                            ->map(fn (mixed $id): int => (int) $id)
                            ->unique()
                            ->sort()
                            ->values();
                        Sale::query()->whereKey($saleIds)->orderBy('id')->lockForUpdate()->get();

                        $saleReference = $this->customerReturnSale($data['sale_id'] ?? null, $actor);
                        $customerChecklist = $this->customerReturnChecklist($data['customer_checklist'] ?? [], $actor, $saleReference);
                        $customerEligibility = $this->customerReturnEligibility($saleReference, $data, $actor, $customerChecklist);
                    }

                    $reference = $type === ReturnOrderType::Sale
                        ? $saleReference
                        : PurchaseOrder::query()->with('supplier')->lockForUpdate()->findOrFail($data['purchase_order_id']);
                    $actor->authorizeBranch($reference?->branch_id);

                    if ($type === ReturnOrderType::Purchase && filled($data['goods_receipt_id'] ?? null)) {
                        GoodsReceipt::query()->whereKey($data['goods_receipt_id'])->lockForUpdate()->first();
                    }

                    $goodsReceipt = $type === ReturnOrderType::Purchase
                        ? $this->goodsReceiptForPurchase($reference, $data['goods_receipt_id'] ?? null)
                        : null;
                    if ($type === ReturnOrderType::Purchase && $goodsReceipt === null) {
                        throw ValidationException::withMessages([
                            'goods_receipt_id' => 'Supplier return wajib memilih goods receipt sumber.',
                        ]);
                    }
                    $exchangeSale = $type === ReturnOrderType::Sale
                        ? $this->exchangeSale($reference, $data['exchange_sale_id'] ?? null)
                        : null;
                    $this->lockReturnSources($type, $data['items']);
                    $returnNumber = $this->documentNumberService->resolve(
                        $type === ReturnOrderType::Sale ? 'sale-return' : 'purchase-return',
                        $data['return_number'] ?? null,
                        'return_orders',
                        'return_number',
                        null,
                        Carbon::parse($data['return_date'])
                    );
                    $pendingStart = count($pendingFiles);
                    $storedAttachments = $this->storeAttachments($data['attachments'] ?? [], $returnNumber, $pendingFiles);

                    $returnOrder = ReturnOrder::query()->create([
                        'branch_id' => $reference->branch_id,
                        'sale_id' => $type === ReturnOrderType::Sale ? $reference->id : null,
                        'exchange_sale_id' => $exchangeSale?->id,
                        'purchase_order_id' => $type === ReturnOrderType::Purchase ? $reference->id : null,
                        'goods_receipt_id' => $goodsReceipt?->id,
                        'patient_id' => $type === ReturnOrderType::Sale ? $reference->patient_id : null,
                        'supplier_id' => $type === ReturnOrderType::Purchase ? $reference->supplier_id : null,
                        'created_by' => $actor->id,
                        'return_number' => $returnNumber,
                        'supplier_invoice_number' => $type === ReturnOrderType::Purchase ? $goodsReceipt?->supplier_invoice_number : null,
                        'return_note_number' => $data['return_note_number'] ?? $returnNumber,
                        'type' => $type,
                        'return_date' => $data['return_date'],
                        'status' => ReturnOrderStatus::Draft,
                        'notes' => $data['notes'] ?? null,
                        'attachments' => $storedAttachments,
                        'supporting_documents' => $storedAttachments,
                        'document_notes' => $data['document_notes'] ?? null,
                        'customer_return_checklist' => $type === ReturnOrderType::Sale ? $customerChecklist : null,
                        'customer_return_eligibility' => $type === ReturnOrderType::Sale ? $customerEligibility : null,
                        'eligibility_checked_at' => $type === ReturnOrderType::Sale ? now() : null,
                    ]);
                    for ($index = $pendingStart; $index < count($pendingFiles); $index++) {
                        $pendingFiles[$index] = $this->attachmentLifecycleService->bind(
                            $pendingFiles[$index],
                            $returnOrder,
                            ['attachments', 'supporting_documents'],
                            true
                        );
                    }

                    $subtotal = 0.0;
                    $requestedBySource = [];
                    $policyItems = [];
                    $customerReturnItems = [];
                    foreach ($data['items'] as $item) {
                        $source = $type === ReturnOrderType::Sale
                            ? $this->saleReturnSource($reference, $item)
                            : $this->purchaseReturnSource($reference, $goodsReceipt, $item);

                        $quantity = round((float) $item['quantity'], 2);
                        $sourceKey = $type->value.':'.$source['source_column'].':'.$source['source_id'];
                        $sourceQuantity = (float) $source['source_quantity'];
                        $alreadyReturned = $this->returnedQuantityForSource($source['source_column'], (int) $source['source_id'])
                            + (float) ($requestedBySource[$sourceKey] ?? 0);
                        $maxQuantity = max(round($sourceQuantity - $alreadyReturned, 2), 0);

                        if ($quantity > $maxQuantity) {
                            throw ValidationException::withMessages([
                                'items' => 'Qty retur tidak boleh melebihi sisa qty yang dapat diretur. Maksimum saat ini '.$maxQuantity.'.',
                            ]);
                        }

                        $requestedBySource[$sourceKey] = round((float) ($requestedBySource[$sourceKey] ?? 0) + $quantity, 2);
                        if ($type === ReturnOrderType::Sale) {
                            $customerReturnItems[] = [
                                'sale_item_id' => $source['sale_item_id'],
                                'medicine_id' => $source['medicine_id'],
                                'medicine_name' => $source['medicine_name'] ?? null,
                                'source_quantity' => $sourceQuantity,
                                'already_returned_quantity' => round($alreadyReturned, 2),
                                'requested_quantity' => $quantity,
                                'max_return_quantity' => $maxQuantity,
                                'reason_code' => $this->normalizeReasonCode($item['reason_code'] ?? null),
                            ];
                        }
                        $policyItems[] = [
                            'reason_code' => $this->normalizeReasonCode($item['reason_code'] ?? null),
                            'expired_at' => $source['expired_at'] ?? null,
                            'receipt_date' => $source['receipt_date'] ?? null,
                            'goods_receipt_number' => $source['goods_receipt_number'] ?? null,
                            'medicine_name' => $source['medicine_name'] ?? null,
                        ];

                        $unitPrice = (float) $source['unit_price'];
                        $conversionFactor = (float) ($source['conversion_factor'] ?? 1);
                        $baseQuantity = round($quantity * $conversionFactor, 2);
                        $taxSnapshot = $this->taxEngine->prorateSnapshot(
                            $quantity,
                            $sourceQuantity,
                            (float) ($source['discount_amount'] ?? 0),
                            (float) ($source['tax_base'] ?? max(((float) $source['line_total']) - ((float) ($source['tax_amount'] ?? 0)), 0)),
                            (float) ($source['tax_percent'] ?? 0),
                            (string) ($source['tax_mode'] ?? 'none'),
                            (float) ($source['tax_amount'] ?? 0),
                            (float) $source['line_total']
                        );
                        $subtotal += $taxSnapshot['line_total'];

                        $returnOrder->items()->create([
                            'sale_item_id' => $source['sale_item_id'],
                            'purchase_order_item_id' => $source['purchase_order_item_id'],
                            'goods_receipt_item_id' => $source['goods_receipt_item_id'],
                            'medicine_id' => $source['medicine_id'],
                            'unit_id' => $source['unit_id'],
                            'medicine_stock_id' => $source['medicine_stock_id'],
                            'quantity' => $quantity,
                            'conversion_factor' => $conversionFactor,
                            'base_quantity' => $baseQuantity,
                            'unit_price' => $unitPrice,
                            'discount_amount' => $taxSnapshot['discount_amount'],
                            'tax_base' => $taxSnapshot['tax_base'],
                            'tax_percent' => $taxSnapshot['tax_percent'],
                            'tax_mode' => $taxSnapshot['tax_mode'],
                            'tax_amount' => $taxSnapshot['tax_amount'],
                            'line_total' => $taxSnapshot['line_total'],
                            'reason_code' => $this->normalizeReasonCode($item['reason_code'] ?? null),
                            'reason' => $item['reason'] ?? null,
                            'notes' => $item['notes'] ?? null,
                        ]);
                    }

                    if ($type === ReturnOrderType::Sale && $customerEligibility !== null) {
                        $customerEligibility['items'] = $customerReturnItems;
                        $customerEligibility['returnable_quantity'] = round(collect($customerReturnItems)->sum('max_return_quantity'), 2);
                        $customerEligibility['requested_quantity'] = round(collect($customerReturnItems)->sum('requested_quantity'), 2);
                    }

                    $policyWarnings = $type === ReturnOrderType::Purchase
                        ? $this->supplierReturnPolicyWarnings($returnOrder, Carbon::parse($data['return_date']), $policyItems, count($storedAttachments))
                        : [];
                    $settlement = $type === ReturnOrderType::Sale
                        ? $this->exchangeSettlement($returnOrder, $reference, $exchangeSale, round($subtotal, 2), $data['settlement_notes'] ?? $data['notes'] ?? null)
                        : null;

                    $returnOrder->fill([
                        'subtotal' => round($subtotal, 2),
                        'return_amount' => $settlement['return_amount'] ?? 0,
                        'exchange_amount' => $settlement['exchange_amount'] ?? 0,
                        'difference_amount' => $settlement['difference_amount'] ?? 0,
                        'difference_type' => $settlement['difference_type'] ?? null,
                        'settlement_status' => $settlement['settlement_status'] ?? null,
                        'settled_at' => $settlement['settled_at'] ?? null,
                        'settlement_notes' => $settlement['settlement_notes'] ?? null,
                        'settlement_snapshot' => $settlement['settlement_snapshot'] ?? null,
                        'policy_warnings' => $policyWarnings,
                        'customer_return_eligibility' => $type === ReturnOrderType::Sale ? $customerEligibility : null,
                    ])->save();
                    if ($type === ReturnOrderType::Sale) {
                        $returnOrder->refresh();
                        $this->financialRecordingService->recordExchangeSettlement($returnOrder, $actor);
                    }

                    $this->audit($returnOrder, 'return.created', 'created', $actor, null, [
                        'status' => $returnOrder->status->value,
                        'type' => $returnOrder->type->value,
                        'goods_receipt_id' => $returnOrder->goods_receipt_id,
                        'policy_warning_count' => count($policyWarnings),
                    ], 'Dokumen retur dibuat.');

                    if ($type === ReturnOrderType::Sale) {
                        $this->audit($returnOrder, 'return.customer_eligibility_checked', 'checked', $actor, null, [
                            'sale_id' => $returnOrder->sale_id,
                            'sale_number' => $reference->sale_number,
                            'return_date' => $returnOrder->return_date?->toDateString(),
                            'eligibility' => $customerEligibility,
                        ], 'Eligibility Customer Return berhasil dicek.');

                        $this->audit($returnOrder, 'return.customer_checklist_completed', 'completed', $actor, null, [
                            'checklist' => $customerChecklist,
                        ], 'Checklist Customer Return dinyatakan lengkap.');

                        $this->audit($returnOrder, 'return.exchange_created', 'created', $actor, null, [
                            'source_sale_id' => $returnOrder->sale_id,
                            'source_sale_number' => $reference->sale_number,
                            'exchange_sale_id' => $returnOrder->exchange_sale_id,
                            'exchange_sale_number' => $exchangeSale?->sale_number,
                        ], 'Exchange customer return dibuat.');

                        $this->audit($returnOrder, 'return.settlement_calculated', 'calculated', $actor, null, [
                            'return_amount' => $returnOrder->return_amount,
                            'exchange_amount' => $returnOrder->exchange_amount,
                            'difference_amount' => $returnOrder->difference_amount,
                            'difference_type' => $returnOrder->difference_type,
                            'settlement_status' => $returnOrder->settlement_status,
                        ], 'Settlement exchange customer dihitung otomatis.');

                        if ($returnOrder->difference_type === 'MORE_EXPENSIVE') {
                            $this->audit($returnOrder, 'return.difference_payment', 'paid', $actor, null, [
                                'difference_amount' => $returnOrder->difference_amount,
                                'settlement_status' => $returnOrder->settlement_status,
                            ], 'Selisih exchange lebih mahal dicatat sebagai pembayaran tambahan.');
                        } elseif ($returnOrder->difference_type === 'CHEAPER') {
                            $this->audit($returnOrder, 'return.difference_refund_recorded', 'recorded', $actor, null, [
                                'difference_amount' => $returnOrder->difference_amount,
                                'settlement_status' => $returnOrder->settlement_status,
                            ], 'Selisih exchange lebih murah dicatat sebagai refund difference tanpa auto refund.');
                        } elseif ($returnOrder->difference_type === 'EQUAL') {
                            $this->audit($returnOrder, 'return.settlement_completed', 'completed', $actor, null, [
                                'difference_amount' => $returnOrder->difference_amount,
                                'settlement_status' => $returnOrder->settlement_status,
                            ], 'Settlement exchange customer balanced dan selesai.');
                        }
                    }

                    return $this->loadReturn($returnOrder);
                },
                'return_number'
            );
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            if ($type === ReturnOrderType::Sale && $exception instanceof ValidationException) {
                $this->persistCustomerReturnCreateFailure($data, $actor, $exception);
            }

            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);

        return $this->loadReturn($createdReturn);
    }

    public function approve(ReturnOrder $returnOrder, User $actor, ?string $notes = null): ReturnOrder
    {
        $actor->authorizeBranch($returnOrder->branch_id);

        if (! $returnOrder->canBeApproved()) {
            if ($returnOrder->type === ReturnOrderType::Sale) {
                $this->failCustomerReturnGovernance(
                    $returnOrder,
                    self::GOVERNANCE_INVALID_APPROVAL,
                    'approve',
                    $actor,
                    'status',
                    'Customer Return belum berada pada tahap approval yang valid.',
                    ['current_status' => $returnOrder->status?->value]
                );
            }

            throw ValidationException::withMessages(['status' => 'Retur tidak berada pada status yang bisa diapprove.']);
        }

        return $this->transactionRetry->run(function () use ($returnOrder, $actor, $notes): ReturnOrder {
            $returnOrder = ReturnOrder::query()->with('items')->lockForUpdate()->findOrFail($returnOrder->id);
            if (! $returnOrder->canBeApproved()) {
                throw ValidationException::withMessages(['status' => 'Retur tidak berada pada status yang bisa diapprove.']);
            }

            if ($returnOrder->type === ReturnOrderType::Sale) {
                return $this->approveCustomerReturn($returnOrder, $actor, $notes);
            }

            $before = ['status' => $returnOrder->status->value];

            $returnOrder->fill([
                'status' => ReturnOrderStatus::WaitingPickup,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_notes' => $notes,
            ])->save();

            $this->audit($returnOrder, 'return.approved', 'approved', $actor, $before, [
                'status' => ReturnOrderStatus::WaitingPickup->value,
                'approval_notes' => $notes,
            ], 'Dokumen retur diapprove.');

            return $this->loadReturn($returnOrder);
        }, 'status');
    }

    public function submit(ReturnOrder $returnOrder, User $actor): ReturnOrder
    {
        $actor->authorizeBranch($returnOrder->branch_id);

        if (! $returnOrder->canBeSubmitted()) {
            if ($returnOrder->type === ReturnOrderType::Sale) {
                $this->failCustomerReturnGovernance(
                    $returnOrder,
                    self::GOVERNANCE_INVALID_TRANSITION,
                    'submit',
                    $actor,
                    'status',
                    'Customer Return hanya dapat disubmit dari status Draft.',
                    ['current_status' => $returnOrder->status?->value, 'target_status' => ReturnOrderStatus::Submitted->value]
                );
            }

            throw ValidationException::withMessages(['status' => 'Hanya retur draft yang bisa disubmit.']);
        }

        return $this->transactionRetry->run(function () use ($returnOrder, $actor): ReturnOrder {
            $returnOrder = ReturnOrder::query()->lockForUpdate()->findOrFail($returnOrder->id);
            if (! $returnOrder->canBeSubmitted()) {
                throw ValidationException::withMessages(['status' => 'Hanya retur draft yang bisa disubmit.']);
            }

            $before = ['status' => $returnOrder->status->value];
            $submittedAt = now();

            if ($returnOrder->type === ReturnOrderType::Sale) {
                $this->assertCustomerReturnTransition($returnOrder, ReturnOrderStatus::Submitted, 'submit', $actor);

                $returnOrder->fill([
                    'status' => ReturnOrderStatus::Submitted,
                    'submitted_by' => $actor->id,
                    'submitted_at' => $submittedAt,
                    'approval_snapshot' => $this->appendApprovalSnapshot($returnOrder->approval_snapshot ?? [], 'submitted', $actor, [
                        'status' => ReturnOrderStatus::Submitted->value,
                    ]),
                ])->save();

                $this->audit($returnOrder, 'return.customer_submitted', 'submitted', $actor, $before, [
                    'status' => ReturnOrderStatus::Submitted->value,
                    'submitted_at' => $submittedAt->toDateTimeString(),
                ], 'Customer Return Submitted.');

                return $this->routeCustomerReturnApproval($returnOrder->refresh(), $actor);
            }

            $returnOrder->fill([
                'status' => ReturnOrderStatus::WaitingApproval,
                'submitted_by' => $actor->id,
                'submitted_at' => $submittedAt,
            ])->save();

            $this->approvalEngine->request(
                'supplier-return',
                'approve',
                $actor,
                $returnOrder,
                [
                    'return_number' => $returnOrder->return_number,
                    'subtotal' => $returnOrder->subtotal,
                    'supplier_id' => $returnOrder->supplier_id,
                ],
                'Supplier return menunggu approval.'
            );

            $this->audit($returnOrder, 'return.submitted', 'submitted', $actor, $before, [
                'status' => ReturnOrderStatus::WaitingApproval->value,
            ], 'Dokumen retur disubmit.');

            return $this->loadReturn($returnOrder);
        }, 'status');
    }

    /**
     * @param  array<string, mixed>  $shipment
     */
    public function sendToSupplier(ReturnOrder $returnOrder, User $actor, array $shipment = []): ReturnOrder
    {
        $actor->authorizeBranch($returnOrder->branch_id);

        if (! $returnOrder->canBeSentToSupplier()) {
            throw ValidationException::withMessages(['status' => 'Hanya retur approved yang bisa dikirim ke supplier.']);
        }

        return $this->transactionRetry->run(function () use ($returnOrder, $actor, $shipment): ReturnOrder {
            $returnOrder = ReturnOrder::query()->with('items')->lockForUpdate()->findOrFail($returnOrder->id);
            if (! $returnOrder->canBeSentToSupplier()) {
                throw ValidationException::withMessages(['status' => 'Hanya retur approved yang bisa dikirim ke supplier.']);
            }

            $before = ['status' => $returnOrder->status->value];

            foreach ($returnOrder->items as $item) {
                $item->fill(['sent_quantity' => $item->quantity])->save();
            }

            $returnOrder->fill([
                'status' => ReturnOrderStatus::Shipping,
                'sent_by' => $actor->id,
                'sent_at' => now(),
                'pickup_by' => $actor->id,
                'pickup_method' => $shipment['pickup_method'] ?? $returnOrder->pickup_method ?? 'self_delivery',
                'courier_name' => $shipment['courier_name'] ?? $returnOrder->courier_name,
                'tracking_number' => $shipment['tracking_number'] ?? $returnOrder->tracking_number,
                'pickup_date' => $shipment['pickup_date'] ?? $returnOrder->pickup_date ?? now()->toDateString(),
                'shipping_date' => $shipment['shipping_date'] ?? $returnOrder->shipping_date ?? now()->toDateString(),
                'shipping_history' => $this->appendHistory($returnOrder->shipping_history ?? [], 'shipping', $actor, [
                    'pickup_method' => $shipment['pickup_method'] ?? $returnOrder->pickup_method ?? 'self_delivery',
                    'courier_name' => $shipment['courier_name'] ?? $returnOrder->courier_name,
                    'tracking_number' => $shipment['tracking_number'] ?? $returnOrder->tracking_number,
                ]),
            ])->save();

            $this->audit($returnOrder, 'return.sent_to_supplier', 'sent', $actor, $before, [
                'status' => ReturnOrderStatus::Shipping->value,
                'shipment' => $shipment,
            ], 'Dokumen retur dikirim ke supplier.');

            return $this->loadReturn($returnOrder);
        }, 'status');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function receiveBySupplier(ReturnOrder $returnOrder, User $actor, array $data = []): ReturnOrder
    {
        $actor->authorizeBranch($returnOrder->branch_id);

        if (! $returnOrder->canBeReceivedBySupplier()) {
            throw ValidationException::withMessages(['status' => 'Hanya retur yang sedang dikirim yang bisa ditandai diterima supplier.']);
        }

        return $this->transactionRetry->run(function () use ($returnOrder, $actor, $data): ReturnOrder {
            $returnOrder = ReturnOrder::query()->lockForUpdate()->findOrFail($returnOrder->id);
            if (! $returnOrder->canBeReceivedBySupplier()) {
                throw ValidationException::withMessages(['status' => 'Hanya retur yang sedang dikirim yang bisa ditandai diterima supplier.']);
            }

            $before = ['status' => $returnOrder->status->value];
            $receivedAt = now();
            $returnOrder->fill([
                'status' => ReturnOrderStatus::WaitingCreditNote,
                'supplier_received_by' => $actor->id,
                'supplier_received_at' => $receivedAt,
                'waiting_credit_note_at' => $receivedAt,
                'delivered_date' => $data['delivered_date'] ?? $returnOrder->delivered_date ?? $receivedAt->toDateString(),
                'shipping_history' => $this->appendHistory(
                    $this->appendHistory($returnOrder->shipping_history ?? [], 'received_by_supplier', $actor, [
                        'delivered_date' => $data['delivered_date'] ?? $receivedAt->toDateString(),
                    ]),
                    'waiting_credit_note',
                    $actor,
                    ['credit_note_module' => 'hook_pending']
                ),
            ])->save();

            $this->audit($returnOrder, 'return.received_by_supplier', 'received_by_supplier', $actor, $before, [
                'status' => ReturnOrderStatus::WaitingCreditNote->value,
                'delivered_date' => $returnOrder->delivered_date?->toDateString(),
            ], 'Retur diterima supplier dan menunggu credit note.');

            return $this->loadReturn($returnOrder);
        }, 'status');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordCreditNoteReference(ReturnOrder $returnOrder, User $actor, array $data): ReturnOrder
    {
        $actor->authorizeBranch($returnOrder->branch_id);

        return $this->transactionRetry->run(function () use ($returnOrder, $actor, $data): ReturnOrder {
            $returnOrder = ReturnOrder::query()->lockForUpdate()->findOrFail($returnOrder->id);
            if (! in_array($returnOrder->status, [
                ReturnOrderStatus::WaitingCreditNote,
                ReturnOrderStatus::ReceivedBySupplier,
            ], true)) {
                throw ValidationException::withMessages(['status' => 'Credit note hanya dapat dicatat setelah supplier menerima retur.']);
            }

            $amount = round((float) ($data['credit_note_amount'] ?? $returnOrder->subtotal), 2);
            $returnValue = round((float) $returnOrder->subtotal, 2);
            if ($amount <= 0 || $amount > $returnValue) {
                throw ValidationException::withMessages([
                    'credit_note_amount' => 'Nilai Credit Note harus lebih besar dari nol dan tidak boleh melebihi nilai Supplier Return sebesar '.currency($returnValue).'.',
                ]);
            }

            $before = [
                'status' => $returnOrder->status->value,
                'credit_note_number' => $returnOrder->credit_note_number,
            ];

            $returnOrder->fill([
                'status' => ReturnOrderStatus::WaitingCreditNote,
                'credit_note_created_by' => $actor->id,
                'credit_note_created_at' => now(),
                'credit_note_number' => $data['credit_note_number'] ?? $returnOrder->credit_note_number,
                'credit_note_date' => $data['credit_note_date'] ?? now()->toDateString(),
                'credit_note_reference' => $data['credit_note_reference'] ?? $returnOrder->credit_note_reference,
                'credit_note_amount' => $amount,
                'outstanding_credit_amount' => $amount,
                'credit_balance_amount' => $amount,
                'credit_settlement_status' => 'credit_note_created',
                'shipping_history' => $this->appendHistory($returnOrder->shipping_history ?? [], 'credit_note_created', $actor, [
                    'credit_note_number' => $data['credit_note_number'] ?? null,
                    'credit_note_amount' => $amount,
                ]),
            ])->save();

            $creditNote = $this->creditNoteService->registerFromReturn($returnOrder->refresh(), $actor, [
                'credit_note_number' => $returnOrder->credit_note_number,
                'credit_note_date' => $returnOrder->credit_note_date?->toDateString(),
                'credit_note_reference' => $returnOrder->credit_note_reference,
                'credit_note_amount' => $amount,
            ]);

            $returnOrder->forceFill([
                'credit_balance_amount' => $this->creditNoteService->balance($creditNote),
                'outstanding_credit_amount' => $this->creditNoteService->balance($creditNote),
            ])->save();

            $this->audit($returnOrder, 'return.credit_note_created', 'credit_note_created', $actor, $before, [
                'status' => ReturnOrderStatus::WaitingCreditNote->value,
                'credit_note_number' => $returnOrder->credit_note_number,
                'credit_note_amount' => $amount,
                'credit_note_id' => $creditNote->id,
            ], 'Reference credit note supplier return dicatat.');

            return $this->loadReturn($returnOrder);
        }, 'status');
    }

    public function complete(ReturnOrder $returnOrder, User $actor, ?string $notes = null): ReturnOrder
    {
        $actor->authorizeBranch($returnOrder->branch_id);

        if (! $returnOrder->canBeCompleted()) {
            if ($returnOrder->type === ReturnOrderType::Sale) {
                $this->failCustomerReturnGovernance(
                    $returnOrder,
                    self::GOVERNANCE_INVALID_TRANSITION,
                    'complete',
                    $actor,
                    'status',
                    'Customer Return sale hanya dapat Completed melalui inspection dan inventory posting.',
                    ['current_status' => $returnOrder->status?->value, 'target_status' => ReturnOrderStatus::Completed->value]
                );
            }

            throw ValidationException::withMessages(['status' => 'Hanya retur yang sudah dikirim ke supplier yang bisa diselesaikan.']);
        }

        return $this->transactionRetry->run(function () use ($returnOrder, $actor, $notes): ReturnOrder {
            $returnOrder = ReturnOrder::query()->with('items')->lockForUpdate()->findOrFail($returnOrder->id);
            if (! $returnOrder->canBeCompleted()) {
                throw ValidationException::withMessages(['status' => 'Hanya retur yang sudah dikirim ke supplier yang bisa diselesaikan.']);
            }

            $before = ['status' => $returnOrder->status->value];

            if ($returnOrder->type === ReturnOrderType::Purchase) {
                $this->applyInventory($returnOrder, $actor);
            }

            foreach ($returnOrder->items as $item) {
                $item->fill(['completed_quantity' => $item->quantity])->save();
            }

            $returnOrder->fill([
                'status' => ReturnOrderStatus::Completed,
                'completed_by' => $actor->id,
                'completed_at' => now(),
                'credit_settlement_status' => 'settled',
                'outstanding_credit_amount' => 0,
                'credit_balance_amount' => 0,
                'shipping_history' => $this->appendHistory($returnOrder->shipping_history ?? [], 'completed', $actor, [
                    'settlement_status' => 'settled',
                ]),
                'approval_notes' => $notes ?? $returnOrder->approval_notes,
            ])->save();

            if ($returnOrder->type === ReturnOrderType::Purchase) {
                $this->financialRecordingService->recordReturnApproved($returnOrder->refresh(), $actor);
            }

            $this->audit($returnOrder, 'return.completed', 'completed', $actor, $before, [
                'status' => ReturnOrderStatus::Completed->value,
                'notes' => $notes,
            ], 'Dokumen retur selesai dan stok diperbarui.');

            return $this->loadReturn($returnOrder);
        }, 'status');
    }

    public function reject(ReturnOrder $returnOrder, User $actor, ?string $notes = null): ReturnOrder
    {
        $actor->authorizeBranch($returnOrder->branch_id);

        if (! $returnOrder->canBeRejected()) {
            if ($returnOrder->type === ReturnOrderType::Sale) {
                $this->failCustomerReturnGovernance(
                    $returnOrder,
                    self::GOVERNANCE_INVALID_APPROVAL,
                    'reject',
                    $actor,
                    'status',
                    'Customer Return tidak berada pada tahap rejection yang valid.',
                    ['current_status' => $returnOrder->status?->value]
                );
            }

            throw ValidationException::withMessages(['status' => 'Retur tidak berada pada status yang bisa ditolak.']);
        }

        if ($returnOrder->type === ReturnOrderType::Sale) {
            return $this->transactionRetry->run(function () use ($returnOrder, $actor, $notes): ReturnOrder {
                $returnOrder = ReturnOrder::query()->lockForUpdate()->findOrFail($returnOrder->id);
                if (! $returnOrder->canBeRejected()) {
                    throw ValidationException::withMessages(['status' => 'Retur tidak berada pada status yang bisa ditolak.']);
                }

                $this->ensureCustomerReturnApprover($returnOrder, $actor);
                $this->assertCustomerReturnTransition($returnOrder, ReturnOrderStatus::Rejected, 'reject', $actor);
                $before = ['status' => $returnOrder->status->value];
                $stage = $returnOrder->status === ReturnOrderStatus::WaitingOwnerApproval ? 'owner_rejected' : 'pharmacist_rejected';

                $this->resolvePendingApprovalRequest($returnOrder)?->fill([
                    'status' => 'rejected',
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                    'approval_notes' => $notes,
                ])->save();

                $returnOrder->fill([
                    'status' => ReturnOrderStatus::Rejected,
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                    'approval_notes' => $notes,
                    'approval_snapshot' => $this->appendApprovalSnapshot($returnOrder->approval_snapshot ?? [], $stage, $actor, [
                        'status' => ReturnOrderStatus::Rejected->value,
                        'notes' => $notes,
                    ]),
                ])->save();

                $this->audit($returnOrder, 'return.customer_rejected', 'rejected', $actor, $before, [
                    'status' => ReturnOrderStatus::Rejected->value,
                    'approval_notes' => $notes,
                    'stage' => $stage,
                ], 'Customer Return Rejected.');

                $this->audit($returnOrder, 'return.rejected', 'rejected', $actor, $before, [
                    'status' => ReturnOrderStatus::Rejected->value,
                    'approval_notes' => $notes,
                ], 'Dokumen retur ditolak.');

                return $this->loadReturn($returnOrder);
            }, 'status');
        }

        return $this->transactionRetry->run(function () use ($returnOrder, $actor, $notes): ReturnOrder {
            $returnOrder = ReturnOrder::query()->lockForUpdate()->findOrFail($returnOrder->id);
            if (! $returnOrder->canBeRejected()) {
                throw ValidationException::withMessages(['status' => 'Retur tidak berada pada status yang bisa ditolak.']);
            }

            $before = ['status' => $returnOrder->status->value];
            $returnOrder->fill([
                'status' => ReturnOrderStatus::Rejected,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_notes' => $notes,
            ])->save();

            $this->audit($returnOrder, 'return.rejected', 'rejected', $actor, $before, [
                'status' => ReturnOrderStatus::Rejected->value,
                'approval_notes' => $notes,
            ], 'Dokumen retur ditolak.');

            return $this->loadReturn($returnOrder);
        }, 'status');
    }

    public function cancel(ReturnOrder $returnOrder, User $actor): void
    {
        $actor->authorizeBranch($returnOrder->branch_id);

        if (! $returnOrder->canBeCancelled()) {
            if ($returnOrder->type === ReturnOrderType::Sale) {
                $this->failCustomerReturnGovernance(
                    $returnOrder,
                    self::GOVERNANCE_INVALID_TRANSITION,
                    'cancel',
                    $actor,
                    'status',
                    'Customer Return yang sudah final/rejected/cancelled tidak dapat dibatalkan atau diaktifkan kembali.',
                    ['current_status' => $returnOrder->status?->value, 'target_status' => ReturnOrderStatus::Cancelled->value]
                );
            }

            throw ValidationException::withMessages(['status' => 'Hanya retur draft/submitted/pending yang bisa dibatalkan.']);
        }

        $this->transactionRetry->run(function () use ($returnOrder, $actor): void {
            $returnOrder = ReturnOrder::query()->lockForUpdate()->findOrFail($returnOrder->id);
            if (! $returnOrder->canBeCancelled()) {
                throw ValidationException::withMessages(['status' => 'Hanya retur draft/submitted/pending yang bisa dibatalkan.']);
            }

            $before = ['status' => $returnOrder->status->value];

            if ($returnOrder->type === ReturnOrderType::Sale) {
                $this->assertCustomerReturnTransition($returnOrder, ReturnOrderStatus::Cancelled, 'cancel', $actor);

                ApprovalRequest::query()
                    ->where('approvable_type', $returnOrder->getMorphClass())
                    ->where('approvable_id', $returnOrder->id)
                    ->where('module', self::CUSTOMER_RETURN_APPROVAL_MODULE)
                    ->whereIn('action', [self::CUSTOMER_RETURN_PHARMACIST_ACTION, self::CUSTOMER_RETURN_OWNER_ACTION])
                    ->where('status', 'pending')
                    ->update([
                        'status' => 'rejected',
                        'approved_by' => $actor->id,
                        'approved_at' => now(),
                        'approval_notes' => 'Customer Return dibatalkan sebelum approval selesai.',
                        'updated_at' => now(),
                    ]);
            }

            $returnOrder->fill([
                'status' => ReturnOrderStatus::Cancelled,
                'settlement_status' => $returnOrder->type === ReturnOrderType::Sale && $returnOrder->settlement_status !== null
                    ? 'cancelled'
                    : $returnOrder->settlement_status,
                'approval_snapshot' => $returnOrder->type === ReturnOrderType::Sale
                    ? $this->appendApprovalSnapshot($returnOrder->approval_snapshot ?? [], 'cancelled', $actor, [
                        'status' => ReturnOrderStatus::Cancelled->value,
                    ])
                    : $returnOrder->approval_snapshot,
            ])->save();
            $this->audit($returnOrder, 'return.cancelled', 'cancelled', $actor, $before, [
                'status' => ReturnOrderStatus::Cancelled->value,
                'settlement_status' => $returnOrder->settlement_status,
            ], 'Dokumen retur dibatalkan.');

            if ($returnOrder->type === ReturnOrderType::Sale) {
                $this->audit($returnOrder, 'return.customer_cancelled', 'cancelled', $actor, $before, [
                    'status' => ReturnOrderStatus::Cancelled->value,
                    'settlement_status' => $returnOrder->settlement_status,
                ], 'Customer Return Cancelled.');
            }

            $returnOrder->delete();
        }, 'status');
    }

    private function routeCustomerReturnApproval(ReturnOrder $returnOrder, User $actor): ReturnOrder
    {
        $before = ['status' => $returnOrder->status->value];

        if ($this->policyEngine->customerReturnRequiresPharmacist()) {
            $this->assertCustomerReturnTransition($returnOrder, ReturnOrderStatus::WaitingPharmacistApproval, 'route_pharmacist_approval', $actor);

            $returnOrder->fill([
                'status' => ReturnOrderStatus::WaitingPharmacistApproval,
                'approval_snapshot' => $this->appendApprovalSnapshot($returnOrder->approval_snapshot ?? [], 'waiting_pharmacist_approval', $actor, [
                    'status' => ReturnOrderStatus::WaitingPharmacistApproval->value,
                    'current_approver' => 'Apoteker',
                    'approval_amount' => $this->customerReturnApprovalAmount($returnOrder),
                ]),
            ])->save();

            $this->createCustomerApprovalRequest($returnOrder, self::CUSTOMER_RETURN_PHARMACIST_ACTION, $actor);

            $this->audit($returnOrder, 'return.customer_waiting_pharmacist_approval', 'waiting_pharmacist_approval', $actor, $before, [
                'status' => ReturnOrderStatus::WaitingPharmacistApproval->value,
                'current_approver' => 'Apoteker',
            ], 'Customer Return Waiting Pharmacist Approval.');

            return $this->loadReturn($returnOrder);
        }

        if ($this->customerReturnNeedsOwnerApproval($returnOrder)) {
            $this->assertCustomerReturnTransition($returnOrder, ReturnOrderStatus::WaitingOwnerApproval, 'route_owner_approval', $actor);

            $returnOrder->fill([
                'status' => ReturnOrderStatus::WaitingOwnerApproval,
                'approval_snapshot' => $this->appendApprovalSnapshot($returnOrder->approval_snapshot ?? [], 'waiting_owner_approval', $actor, [
                    'status' => ReturnOrderStatus::WaitingOwnerApproval->value,
                    'current_approver' => 'Owner',
                    'approval_amount' => $this->customerReturnApprovalAmount($returnOrder),
                    'owner_threshold' => $this->policyEngine->customerReturnOwnerThreshold(),
                ]),
            ])->save();

            $this->createCustomerApprovalRequest($returnOrder, self::CUSTOMER_RETURN_OWNER_ACTION, $actor);

            $this->audit($returnOrder, 'return.customer_waiting_owner_approval', 'waiting_owner_approval', $actor, $before, [
                'status' => ReturnOrderStatus::WaitingOwnerApproval->value,
                'approval_amount' => $this->customerReturnApprovalAmount($returnOrder),
                'owner_threshold' => $this->policyEngine->customerReturnOwnerThreshold(),
            ], 'Customer Return Waiting Owner Approval.');

            return $this->loadReturn($returnOrder);
        }

        return $this->finalizeCustomerReturnApproval($returnOrder, $actor, null, $before, 'auto_approved');
    }

    private function approveCustomerReturn(ReturnOrder $returnOrder, User $actor, ?string $notes): ReturnOrder
    {
        $this->ensureCustomerReturnApprover($returnOrder, $actor);

        return match ($returnOrder->status) {
            ReturnOrderStatus::WaitingPharmacistApproval => $this->approveCustomerReturnByPharmacist($returnOrder, $actor, $notes),
            ReturnOrderStatus::WaitingOwnerApproval => $this->approveCustomerReturnByOwner($returnOrder, $actor, $notes),
            default => $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_INVALID_APPROVAL,
                'approve',
                $actor,
                'status',
                'Customer Return belum berada pada tahap approval yang valid.',
                ['current_status' => $returnOrder->status?->value]
            ),
        };
    }

    private function approveCustomerReturnByPharmacist(ReturnOrder $returnOrder, User $actor, ?string $notes): ReturnOrder
    {
        $before = ['status' => $returnOrder->status->value];
        $approvedAt = now();

        $this->resolvePendingApprovalRequest($returnOrder)?->fill([
            'status' => 'approved',
            'approved_by' => $actor->id,
            'approved_at' => $approvedAt,
            'approval_notes' => $notes,
        ])->save();

        $returnOrder->fill([
            'pharmacist_approved_by' => $actor->id,
            'pharmacist_approved_at' => $approvedAt,
            'approval_notes' => $notes,
            'approval_snapshot' => $this->appendApprovalSnapshot($returnOrder->approval_snapshot ?? [], 'pharmacist_approved', $actor, [
                'status' => ReturnOrderStatus::WaitingPharmacistApproval->value,
                'notes' => $notes,
            ]),
        ])->save();

        $this->audit($returnOrder, 'return.customer_pharmacist_approved', 'approved', $actor, $before, [
            'status' => $returnOrder->status->value,
            'notes' => $notes,
        ], 'Customer Return Pharmacist Approved.');

        if ($this->customerReturnNeedsOwnerApproval($returnOrder)) {
            $this->assertCustomerReturnTransition($returnOrder, ReturnOrderStatus::WaitingOwnerApproval, 'pharmacist_approval', $actor);

            $returnOrder->fill([
                'status' => ReturnOrderStatus::WaitingOwnerApproval,
                'approval_snapshot' => $this->appendApprovalSnapshot($returnOrder->approval_snapshot ?? [], 'waiting_owner_approval', $actor, [
                    'status' => ReturnOrderStatus::WaitingOwnerApproval->value,
                    'current_approver' => 'Owner',
                    'approval_amount' => $this->customerReturnApprovalAmount($returnOrder),
                    'owner_threshold' => $this->policyEngine->customerReturnOwnerThreshold(),
                ]),
            ])->save();

            $this->createCustomerApprovalRequest($returnOrder, self::CUSTOMER_RETURN_OWNER_ACTION, $actor);

            $this->audit($returnOrder, 'return.customer_waiting_owner_approval', 'waiting_owner_approval', $actor, $before, [
                'status' => ReturnOrderStatus::WaitingOwnerApproval->value,
                'approval_amount' => $this->customerReturnApprovalAmount($returnOrder),
                'owner_threshold' => $this->policyEngine->customerReturnOwnerThreshold(),
            ], 'Customer Return Waiting Owner Approval.');

            return $this->loadReturn($returnOrder);
        }

        return $this->finalizeCustomerReturnApproval($returnOrder, $actor, $notes, $before, 'pharmacist_approved');
    }

    private function approveCustomerReturnByOwner(ReturnOrder $returnOrder, User $actor, ?string $notes): ReturnOrder
    {
        $before = ['status' => $returnOrder->status->value];
        $approvedAt = now();

        $this->resolvePendingApprovalRequest($returnOrder)?->fill([
            'status' => 'approved',
            'approved_by' => $actor->id,
            'approved_at' => $approvedAt,
            'approval_notes' => $notes,
        ])->save();

        $returnOrder->fill([
            'owner_approved_by' => $actor->id,
            'owner_approved_at' => $approvedAt,
            'approval_notes' => $notes,
            'approval_snapshot' => $this->appendApprovalSnapshot($returnOrder->approval_snapshot ?? [], 'owner_approved', $actor, [
                'status' => ReturnOrderStatus::WaitingOwnerApproval->value,
                'notes' => $notes,
            ]),
        ])->save();

        $this->audit($returnOrder, 'return.customer_owner_approved', 'approved', $actor, $before, [
            'status' => ReturnOrderStatus::Approved->value,
            'notes' => $notes,
        ], 'Customer Return Owner Approved.');

        return $this->finalizeCustomerReturnApproval($returnOrder, $actor, $notes, $before, 'owner_approved');
    }

    private function finalizeCustomerReturnApproval(ReturnOrder $returnOrder, User $actor, ?string $notes, array $before, string $stage): ReturnOrder
    {
        $approvedAt = now();
        $this->assertCustomerReturnTransition($returnOrder, ReturnOrderStatus::Approved, 'finalize_approval', $actor);

        $returnOrder->fill([
            'status' => ReturnOrderStatus::Approved,
            'inspection_status' => self::INSPECTION_WAITING,
            'approved_by' => $actor->id,
            'approved_at' => $approvedAt,
            'approval_notes' => $notes ?? $returnOrder->approval_notes,
            'approval_snapshot' => $this->appendApprovalSnapshot($returnOrder->approval_snapshot ?? [], 'approved', $actor, [
                'status' => ReturnOrderStatus::Approved->value,
                'stage' => $stage,
                'approval_locked' => true,
            ]),
            'inspection_snapshot' => $this->appendInspectionSnapshot($returnOrder->inspection_snapshot ?? [], 'waiting_inspection', $actor, [
                'status' => self::INSPECTION_WAITING,
            ]),
        ])->save();

        $this->financialRecordingService->recordReturnApproved($returnOrder->refresh(), $actor);

        $this->audit($returnOrder, 'return.approved', 'approved', $actor, $before, [
            'status' => ReturnOrderStatus::Approved->value,
            'approval_notes' => $notes,
            'stage' => $stage,
        ], 'Dokumen retur diapprove.');

        return $this->loadReturn($returnOrder);
    }

    /**
     * @param  array<int, mixed>  $attachments
     */
    public function startInspection(ReturnOrder $returnOrder, User $actor, ?string $notes = null, array $attachments = []): ReturnOrder
    {
        $actor->authorizeBranch($returnOrder->branch_id);

        if ($returnOrder->type !== ReturnOrderType::Sale || $returnOrder->status !== ReturnOrderStatus::Approved) {
            if ($returnOrder->type === ReturnOrderType::Sale) {
                $this->failCustomerReturnGovernance(
                    $returnOrder,
                    self::GOVERNANCE_INVALID_INSPECTION,
                    'start_inspection',
                    $actor,
                    'status',
                    'Inspection tidak dapat dimulai sebelum approval selesai.',
                    ['current_status' => $returnOrder->status?->value, 'required_status' => ReturnOrderStatus::Approved->value]
                );
            }

            throw ValidationException::withMessages(['status' => 'Hanya Customer Return approved yang dapat masuk inspection.']);
        }

        if (! in_array($returnOrder->inspection_status, [null, self::INSPECTION_WAITING], true)) {
            $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_INVALID_INSPECTION,
                'start_inspection',
                $actor,
                'inspection_status',
                'Inspection sudah berjalan atau sudah selesai.',
                ['current_inspection_status' => $returnOrder->inspection_status]
            );
        }

        if (! filled($notes)) {
            throw ValidationException::withMessages(['inspection_notes' => 'Catatan inspection wajib diisi.']);
        }

        $pendingFiles = [];
        try {
            $result = DB::transaction(function () use ($returnOrder, $actor, $notes, $attachments, &$pendingFiles): ReturnOrder {
                $returnOrder = ReturnOrder::query()->lockForUpdate()->findOrFail($returnOrder->id);
                $this->assertCustomerReturnInspectionCanStart($returnOrder, $actor);
                $before = [
                    'inspection_status' => $returnOrder->inspection_status,
                ];
                $pendingStart = count($pendingFiles);
                $storedAttachments = $this->storeInspectionAttachments($attachments, $returnOrder->return_number, $pendingFiles);
                $inspectionAttachments = array_merge($returnOrder->inspection_attachments ?? [], $storedAttachments);

                $returnOrder->fill([
                    'inspection_status' => self::INSPECTION_IN_PROGRESS,
                    'inspected_by' => $actor->id,
                    'inspection_started_at' => now(),
                    'inspection_notes' => $notes,
                    'inspection_attachments' => $inspectionAttachments,
                    'inspection_snapshot' => $this->appendInspectionSnapshot($returnOrder->inspection_snapshot ?? [], 'inspection_started', $actor, [
                        'status' => self::INSPECTION_IN_PROGRESS,
                        'notes' => $notes,
                        'attachment_count' => count($inspectionAttachments),
                    ]),
                ])->save();
                for ($index = $pendingStart; $index < count($pendingFiles); $index++) {
                    $pendingFiles[$index] = $this->attachmentLifecycleService->bind(
                        $pendingFiles[$index],
                        $returnOrder,
                        'inspection_attachments',
                        true
                    );
                }

                $this->audit($returnOrder, 'return.customer_inspection_started', 'inspection_started', $actor, $before, [
                    'inspection_status' => self::INSPECTION_IN_PROGRESS,
                    'inspection_notes' => $notes,
                    'attachment_count' => count($inspectionAttachments),
                ], 'Customer Return Inspection Started.');

                return $this->loadReturn($returnOrder);
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);

        return $this->loadReturn($result);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, mixed>  $attachments
     */
    public function completeInspection(ReturnOrder $returnOrder, array $data, User $actor, array $attachments = []): ReturnOrder
    {
        $actor->authorizeBranch($returnOrder->branch_id);

        if ($returnOrder->type !== ReturnOrderType::Sale || $returnOrder->status !== ReturnOrderStatus::Approved) {
            if ($returnOrder->type === ReturnOrderType::Sale) {
                $this->failCustomerReturnGovernance(
                    $returnOrder,
                    self::GOVERNANCE_INVALID_INSPECTION,
                    'complete_inspection',
                    $actor,
                    'status',
                    'Inspection hanya dapat diselesaikan setelah approval selesai.',
                    ['current_status' => $returnOrder->status?->value, 'required_status' => ReturnOrderStatus::Approved->value]
                );
            }

            throw ValidationException::withMessages(['status' => 'Hanya Customer Return approved yang dapat diselesaikan inspection-nya.']);
        }

        if ($returnOrder->inspection_status !== self::INSPECTION_IN_PROGRESS) {
            $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_INVALID_INSPECTION,
                'complete_inspection',
                $actor,
                'inspection_status',
                'Inspection harus dimulai sebelum diselesaikan.',
                ['current_inspection_status' => $returnOrder->inspection_status]
            );
        }

        if (! filled($data['inspection_notes'] ?? null)) {
            throw ValidationException::withMessages(['inspection_notes' => 'Catatan inspection wajib diisi.']);
        }

        $returnOrder->loadMissing('items');
        $this->assertCustomerReturnInventoryCanPost($returnOrder, $actor);

        $pendingFiles = [];
        try {
            $result = DB::transaction(function () use ($returnOrder, $data, $actor, $attachments, &$pendingFiles): ReturnOrder {
                $returnOrder = ReturnOrder::query()
                    ->with(['items.stock', 'items.medicine'])
                    ->lockForUpdate()
                    ->findOrFail($returnOrder->id);
                $this->assertCustomerReturnInventoryCanPost($returnOrder, $actor);
                $before = [
                    'status' => $returnOrder->status->value,
                    'inspection_status' => $returnOrder->inspection_status,
                ];
                $items = collect($data['items'] ?? [])->keyBy(fn (array $item): int => (int) $item['id']);

                if ($items->count() !== $returnOrder->items->count()) {
                    throw ValidationException::withMessages(['items' => 'Semua item Customer Return wajib memiliki hasil inspection.']);
                }

                $pendingStart = count($pendingFiles);
                $storedAttachments = $this->storeInspectionAttachments($attachments, $returnOrder->return_number, $pendingFiles);
                $inspectionAttachments = array_merge($returnOrder->inspection_attachments ?? [], $storedAttachments);
                $summary = [
                    'layak_jual' => 0.0,
                    'karantina' => 0.0,
                    'musnah' => 0.0,
                    'total_items' => $returnOrder->items->count(),
                ];

                foreach ($returnOrder->items as $item) {
                    $payload = $items->get($item->id);
                    if (! is_array($payload)) {
                        throw ValidationException::withMessages(['items' => 'Semua item Customer Return wajib memiliki hasil inspection.']);
                    }

                    $this->applyCustomerInspectionItem($returnOrder, $item, $payload, $actor, $summary);
                }

                $returnOrder->fill([
                    'inspection_status' => self::INSPECTION_COMPLETED,
                    'inspected_by' => $returnOrder->inspected_by ?? $actor->id,
                    'inventory_posted_by' => $actor->id,
                    'inspection_completed_at' => now(),
                    'inventory_posted_at' => now(),
                    'inspection_notes' => $data['inspection_notes'],
                    'inspection_attachments' => $inspectionAttachments,
                    'disposition_summary' => $this->normalizeDispositionSummary($summary),
                    'inspection_snapshot' => $this->appendInspectionSnapshot($returnOrder->inspection_snapshot ?? [], 'inspection_completed', $actor, [
                        'status' => self::INSPECTION_COMPLETED,
                        'summary' => $this->normalizeDispositionSummary($summary),
                        'notes' => $data['inspection_notes'],
                        'attachment_count' => count($inspectionAttachments),
                    ]),
                ])->save();
                for ($index = $pendingStart; $index < count($pendingFiles); $index++) {
                    $pendingFiles[$index] = $this->attachmentLifecycleService->bind(
                        $pendingFiles[$index],
                        $returnOrder,
                        'inspection_attachments',
                        true
                    );
                }

                $registry = $this->registerInspectionDocument($returnOrder->refresh()->load(['items.medicine', 'items.stock', 'items.dispositionWarehouse']), $actor);
                $this->assertCustomerReturnCompletionReady($returnOrder, $actor, $registry);

                $returnOrder->fill([
                    'status' => ReturnOrderStatus::Completed,
                    'completed_by' => $actor->id,
                    'completed_at' => now(),
                    'inspection_snapshot' => $this->appendInspectionSnapshot($returnOrder->inspection_snapshot ?? [], 'inventory_posting_completed', $actor, [
                        'status' => ReturnOrderStatus::Completed->value,
                        'document_registry_id' => $registry->id,
                    ]),
                ])->save();

                $this->audit($returnOrder, 'return.customer_inspection_updated', 'inspection_updated', $actor, $before, [
                    'item_count' => $returnOrder->items->count(),
                    'summary' => $returnOrder->disposition_summary,
                ], 'Customer Return Inspection Updated.');

                $this->audit($returnOrder, 'return.customer_inspection_completed', 'inspection_completed', $actor, $before, [
                    'status' => ReturnOrderStatus::Completed->value,
                    'inspection_status' => self::INSPECTION_COMPLETED,
                    'summary' => $returnOrder->disposition_summary,
                    'document_registry_id' => $registry->id,
                ], 'Customer Return Inspection Completed dan inventory posting selesai.');

                return $this->loadReturn($returnOrder);
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);

        return $this->loadReturn($result);
    }

    private function createCustomerApprovalRequest(ReturnOrder $returnOrder, string $action, User $actor): ApprovalRequest
    {
        return $this->approvalEngine->request(
            self::CUSTOMER_RETURN_APPROVAL_MODULE,
            $action,
            $actor,
            $returnOrder,
            [
                'return_number' => $returnOrder->return_number,
                'return_amount' => round((float) $returnOrder->return_amount, 2),
                'exchange_amount' => round((float) $returnOrder->exchange_amount, 2),
                'difference_amount' => round((float) $returnOrder->difference_amount, 2),
                'approval_amount' => $this->customerReturnApprovalAmount($returnOrder),
                'owner_threshold' => $this->policyEngine->customerReturnOwnerThreshold(),
                'current_stage' => $action === self::CUSTOMER_RETURN_OWNER_ACTION ? 'Owner' : 'Apoteker',
            ],
            $action === self::CUSTOMER_RETURN_OWNER_ACTION
                ? 'Customer Return menunggu approval owner.'
                : 'Customer Return menunggu approval apoteker.'
        );
    }

    private function resolvePendingApprovalRequest(ReturnOrder $returnOrder): ?ApprovalRequest
    {
        $action = match ($returnOrder->status) {
            ReturnOrderStatus::WaitingOwnerApproval => self::CUSTOMER_RETURN_OWNER_ACTION,
            ReturnOrderStatus::WaitingPharmacistApproval => self::CUSTOMER_RETURN_PHARMACIST_ACTION,
            default => null,
        };

        if ($action === null) {
            return null;
        }

        return ApprovalRequest::query()
            ->where('approvable_type', $returnOrder->getMorphClass())
            ->where('approvable_id', $returnOrder->id)
            ->where('module', self::CUSTOMER_RETURN_APPROVAL_MODULE)
            ->where('action', $action)
            ->where('status', 'pending')
            ->latest('id')
            ->first();
    }

    private function ensureCustomerReturnApprover(ReturnOrder $returnOrder, User $actor): void
    {
        if ((int) $returnOrder->created_by === (int) $actor->id) {
            $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_INVALID_APPROVAL,
                'approve',
                $actor,
                'approval',
                'Pembuat Customer Return tidak boleh approval transaksi miliknya sendiri.',
                ['current_status' => $returnOrder->status?->value]
            );
        }

        if ($actor->isSuperAdmin() && $actor->hasPermission('returns.approve')) {
            return;
        }

        $action = match ($returnOrder->status) {
            ReturnOrderStatus::WaitingPharmacistApproval => self::CUSTOMER_RETURN_PHARMACIST_ACTION,
            ReturnOrderStatus::WaitingOwnerApproval => self::CUSTOMER_RETURN_OWNER_ACTION,
            default => null,
        };

        if ($action === null || ! $this->approvalEngine->canApprove($actor, self::CUSTOMER_RETURN_APPROVAL_MODULE, $action)) {
            $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_INVALID_APPROVAL,
                'approve',
                $actor,
                'approval',
                'User tidak memiliki hak approval Customer Return pada tahap ini.',
                ['current_status' => $returnOrder->status?->value, 'approval_action' => $action]
            );
        }
    }

    private function customerReturnNeedsOwnerApproval(ReturnOrder $returnOrder): bool
    {
        return $this->policyEngine->customerReturnRequiresOwner()
            && $this->customerReturnApprovalAmount($returnOrder) > $this->policyEngine->customerReturnOwnerThreshold();
    }

    private function customerReturnApprovalAmount(ReturnOrder $returnOrder): float
    {
        return round(max(
            (float) $returnOrder->exchange_amount,
            (float) $returnOrder->return_amount,
            abs((float) $returnOrder->difference_amount),
            (float) $returnOrder->subtotal
        ), 2);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function appendApprovalSnapshot(array $snapshot, string $event, ?User $actor, array $meta = []): array
    {
        $history = $snapshot['history'] ?? [];
        $history[] = [
            'event' => $event,
            'event_label' => str($event)->replace('_', ' ')->title()->toString(),
            'user_id' => $actor?->id,
            'user_name' => $actor?->name ?? 'System',
            'at' => now()->toISOString(),
            'meta' => $meta,
        ];

        return array_merge($snapshot, [
            'current_status' => $meta['status'] ?? ($snapshot['current_status'] ?? null),
            'current_approver' => $meta['current_approver'] ?? ($snapshot['current_approver'] ?? null),
            'approval_amount' => $meta['approval_amount'] ?? ($snapshot['approval_amount'] ?? null),
            'owner_threshold' => $meta['owner_threshold'] ?? ($snapshot['owner_threshold'] ?? null),
            'approval_locked' => (bool) ($meta['approval_locked'] ?? ($snapshot['approval_locked'] ?? false)),
            'history' => array_values($history),
        ]);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function appendInspectionSnapshot(array $snapshot, string $event, ?User $actor, array $meta = []): array
    {
        $history = $snapshot['history'] ?? [];
        $history[] = [
            'event' => $event,
            'event_label' => str($event)->replace('_', ' ')->title()->toString(),
            'user_id' => $actor?->id,
            'user_name' => $actor?->name ?? 'System',
            'at' => now()->toISOString(),
            'meta' => $meta,
        ];

        return array_merge($snapshot, [
            'current_status' => $meta['status'] ?? ($snapshot['current_status'] ?? null),
            'summary' => $meta['summary'] ?? ($snapshot['summary'] ?? null),
            'document_registry_id' => $meta['document_registry_id'] ?? ($snapshot['document_registry_id'] ?? null),
            'history' => array_values($history),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, float|int>  $summary
     */
    private function applyCustomerInspectionItem(ReturnOrder $returnOrder, ReturnOrderItem $item, array $payload, User $actor, array &$summary): void
    {
        $result = (string) ($payload['inspection_result'] ?? '');
        $note = trim((string) ($payload['inspection_note'] ?? ''));

        if (! in_array($result, [self::INSPECTION_RESULT_SELLABLE, self::INSPECTION_RESULT_QUARANTINE, self::INSPECTION_RESULT_DESTROY], true)) {
            throw ValidationException::withMessages(['items' => 'Hasil inspection item tidak valid.']);
        }

        if ($note === '') {
            throw ValidationException::withMessages(['items' => 'Catatan inspection per item wajib diisi.']);
        }

        $baseQuantity = round((float) ($item->base_quantity ?? $item->quantity), 2);
        $dispositionWarehouseId = null;
        $disposition = match ($result) {
            self::INSPECTION_RESULT_SELLABLE => self::DISPOSITION_RETURNED_TO_STOCK,
            self::INSPECTION_RESULT_QUARANTINE => self::DISPOSITION_QUARANTINED,
            self::INSPECTION_RESULT_DESTROY => self::DISPOSITION_DESTROYED,
        };

        if ($result === self::INSPECTION_RESULT_SELLABLE) {
            $this->postCustomerReturnStock($returnOrder, $item, $actor, $item->stock?->warehouse_id, 'Item Returned To Stock: '.$note);
            $summary['layak_jual'] = round((float) $summary['layak_jual'] + $baseQuantity, 2);
            $this->audit($returnOrder, 'return.customer_item_returned_to_stock', 'item_returned_to_stock', $actor, null, [
                'return_order_item_id' => $item->id,
                'medicine_id' => $item->medicine_id,
                'quantity' => $baseQuantity,
                'inspection_result' => $result,
                'disposition' => $disposition,
            ], 'Item Customer Return dikembalikan ke stok.');
        }

        if ($result === self::INSPECTION_RESULT_QUARANTINE) {
            $dispositionWarehouseId = $this->validatedQuarantineWarehouseId($payload['disposition_warehouse_id'] ?? null, (int) $returnOrder->branch_id);
            $this->postCustomerReturnStock($returnOrder, $item, $actor, $dispositionWarehouseId, 'Item Quarantined: '.$note);
            $summary['karantina'] = round((float) $summary['karantina'] + $baseQuantity, 2);
            $this->audit($returnOrder, 'return.customer_item_quarantined', 'item_quarantined', $actor, null, [
                'return_order_item_id' => $item->id,
                'medicine_id' => $item->medicine_id,
                'quantity' => $baseQuantity,
                'inspection_result' => $result,
                'disposition' => $disposition,
                'warehouse_id' => $dispositionWarehouseId,
            ], 'Item Customer Return dipindahkan ke lokasi karantina.');
        }

        if ($result === self::INSPECTION_RESULT_DESTROY) {
            $summary['musnah'] = round((float) $summary['musnah'] + $baseQuantity, 2);
            $this->audit($returnOrder, 'return.customer_item_destroyed', 'item_destroyed', $actor, null, [
                'return_order_item_id' => $item->id,
                'medicine_id' => $item->medicine_id,
                'quantity' => $baseQuantity,
                'inspection_result' => $result,
                'disposition' => $disposition,
            ], 'Item Customer Return ditandai musnah tanpa penghapusan stok langsung.');
        }

        $item->fill([
            'inspection_result' => $result,
            'disposition' => $disposition,
            'inspection_note' => $note,
            'disposition_warehouse_id' => $dispositionWarehouseId,
            'inventory_posted_at' => now(),
            'inventory_posted_by' => $actor->id,
        ])->save();
    }

    private function postCustomerReturnStock(ReturnOrder $returnOrder, ReturnOrderItem $item, User $actor, ?int $warehouseId, string $notes): MedicineStock
    {
        $sourceStock = $item->stock;
        if (! $sourceStock instanceof MedicineStock) {
            throw ValidationException::withMessages(['items' => 'Stok sumber Customer Return tidak ditemukan.']);
        }

        $baseQuantity = round((float) ($item->base_quantity ?? $item->quantity), 2);

        return $this->inventoryEngine->increase([
            'branch_id' => $sourceStock->branch_id,
            'warehouse_id' => $warehouseId,
            'medicine_id' => $item->medicine_id,
            'batch_number' => $sourceStock->batch_number,
            'expired_at' => $sourceStock->expired_at?->toDateString(),
            'received_at' => $sourceStock->received_at?->toDateString(),
            'quantity' => $baseQuantity,
            'unit_id' => $item->unit_id,
            'unit_quantity' => (float) $item->quantity,
            'conversion_factor' => (float) ($item->conversion_factor ?? 1),
            'reference_number' => $returnOrder->return_number,
            'notes' => $notes,
        ], StockMovementType::SaleReturn, $actor);
    }

    private function validatedQuarantineWarehouseId(mixed $warehouseId, int $branchId): int
    {
        if ($warehouseId === null || $warehouseId === '') {
            throw ValidationException::withMessages([
                'items' => 'Warehouse karantina wajib dipilih untuk hasil inspection KARANTINA.',
            ]);
        }

        $warehouse = Warehouse::query()->findOrFail((int) $warehouseId);
        if ((int) $warehouse->branch_id !== $branchId) {
            throw ValidationException::withMessages([
                'items' => 'Warehouse karantina harus berada pada cabang Customer Return.',
            ]);
        }

        return (int) $warehouse->id;
    }

    /**
     * @param  array<string, float|int>  $summary
     * @return array<string, float|int>
     */
    private function normalizeDispositionSummary(array $summary): array
    {
        return [
            'layak_jual' => round((float) ($summary['layak_jual'] ?? 0), 2),
            'karantina' => round((float) ($summary['karantina'] ?? 0), 2),
            'musnah' => round((float) ($summary['musnah'] ?? 0), 2),
            'total_items' => (int) ($summary['total_items'] ?? 0),
        ];
    }

    private function assertCustomerReturnTransition(ReturnOrder $returnOrder, ReturnOrderStatus $targetStatus, string $action, ?User $actor): void
    {
        if ($returnOrder->type !== ReturnOrderType::Sale) {
            return;
        }

        if ($this->isCustomerReturnTerminal($returnOrder)) {
            $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_INVALID_TRANSITION,
                $action,
                $actor,
                'status',
                'Customer Return yang sudah final/rejected/cancelled tidak dapat diproses kembali.',
                ['current_status' => $returnOrder->status?->value, 'target_status' => $targetStatus->value]
            );
        }

        $allowed = match ($returnOrder->status) {
            ReturnOrderStatus::Draft => [ReturnOrderStatus::Submitted, ReturnOrderStatus::Cancelled],
            ReturnOrderStatus::Submitted => [
                ReturnOrderStatus::WaitingPharmacistApproval,
                ReturnOrderStatus::WaitingOwnerApproval,
                ReturnOrderStatus::Approved,
                ReturnOrderStatus::Rejected,
                ReturnOrderStatus::Cancelled,
            ],
            ReturnOrderStatus::WaitingPharmacistApproval => [
                ReturnOrderStatus::WaitingOwnerApproval,
                ReturnOrderStatus::Approved,
                ReturnOrderStatus::Rejected,
                ReturnOrderStatus::Cancelled,
            ],
            ReturnOrderStatus::WaitingOwnerApproval => [
                ReturnOrderStatus::Approved,
                ReturnOrderStatus::Rejected,
                ReturnOrderStatus::Cancelled,
            ],
            ReturnOrderStatus::Approved => [ReturnOrderStatus::Completed],
            default => [],
        };

        if (! in_array($targetStatus, $allowed, true)) {
            $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_INVALID_TRANSITION,
                $action,
                $actor,
                'status',
                'Transisi Customer Return tidak sesuai lifecycle resmi.',
                ['current_status' => $returnOrder->status?->value, 'target_status' => $targetStatus->value]
            );
        }
    }

    private function assertCustomerReturnInspectionCanStart(ReturnOrder $returnOrder, User $actor): void
    {
        if ($returnOrder->type !== ReturnOrderType::Sale) {
            return;
        }

        if ($returnOrder->status !== ReturnOrderStatus::Approved || $returnOrder->approved_at === null) {
            $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_INVALID_INSPECTION,
                'start_inspection',
                $actor,
                'status',
                'Inspection tidak dapat dimulai sebelum approval selesai.',
                ['current_status' => $returnOrder->status?->value, 'approved_at' => $returnOrder->approved_at?->toDateTimeString()]
            );
        }

        if (! in_array($returnOrder->inspection_status, [null, self::INSPECTION_WAITING], true)) {
            $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_INVALID_INSPECTION,
                'start_inspection',
                $actor,
                'inspection_status',
                'Inspection sudah berjalan atau sudah selesai.',
                ['current_inspection_status' => $returnOrder->inspection_status]
            );
        }
    }

    private function assertCustomerReturnInventoryCanPost(ReturnOrder $returnOrder, User $actor): void
    {
        if ($returnOrder->type !== ReturnOrderType::Sale) {
            return;
        }

        if ($returnOrder->inspection_status !== self::INSPECTION_IN_PROGRESS) {
            $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_INVALID_INSPECTION,
                'inventory_posting',
                $actor,
                'inspection_status',
                'Inventory posting tidak dapat dilakukan sebelum inspection in progress dan siap diselesaikan.',
                ['current_inspection_status' => $returnOrder->inspection_status]
            );
        }

        if ($returnOrder->inventory_posted_at !== null || $returnOrder->items->contains(fn (ReturnOrderItem $item): bool => $item->inventory_posted_at !== null)) {
            $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_DUPLICATE_POSTING,
                'inventory_posting',
                $actor,
                'inventory_posted_at',
                'Inventory Customer Return sudah pernah diposting.',
                [
                    'inventory_posted_at' => $returnOrder->inventory_posted_at?->toDateTimeString(),
                    'posted_item_count' => $returnOrder->items->filter(fn (ReturnOrderItem $item): bool => $item->inventory_posted_at !== null)->count(),
                ]
            );
        }
    }

    private function assertCustomerReturnCompletionReady(ReturnOrder $returnOrder, User $actor, DocumentRegistry $registry): void
    {
        if ($returnOrder->type !== ReturnOrderType::Sale) {
            return;
        }

        $snapshot = [
            'settlement_resolved' => $this->customerReturnSettlementResolved($returnOrder),
            'approval_completed' => $this->customerReturnApprovalCompleted($returnOrder),
            'inspection_completed' => $this->customerReturnInspectionCompleted($returnOrder),
            'inventory_posted' => $this->customerReturnInventoryPosted($returnOrder),
            'document_registry_id' => $registry->id,
            'document_final' => $registry->exists,
        ];

        if (in_array(false, [
            $snapshot['settlement_resolved'],
            $snapshot['approval_completed'],
            $snapshot['inspection_completed'],
            $snapshot['inventory_posted'],
            $snapshot['document_final'],
        ], true)) {
            $this->failCustomerReturnGovernance(
                $returnOrder,
                self::GOVERNANCE_INVALID_TRANSITION,
                'complete',
                $actor,
                'status',
                'Customer Return belum memenuhi seluruh syarat Completed.',
                $snapshot
            );
        }
    }

    private function isCustomerReturnTerminal(ReturnOrder $returnOrder): bool
    {
        return in_array($returnOrder->status, [
            ReturnOrderStatus::Completed,
            ReturnOrderStatus::Rejected,
            ReturnOrderStatus::Cancelled,
        ], true);
    }

    private function customerReturnSettlementResolved(ReturnOrder $returnOrder): bool
    {
        return $returnOrder->exchange_sale_id !== null
            && $returnOrder->settlement_snapshot !== null
            && in_array($returnOrder->settlement_status, [
                'balanced',
                'additional_payment_required',
                'refund_difference',
                'completed',
            ], true);
    }

    private function customerReturnApprovalCompleted(ReturnOrder $returnOrder): bool
    {
        return $returnOrder->approved_at !== null
            && $returnOrder->approved_by !== null
            && (bool) ($returnOrder->approval_snapshot['approval_locked'] ?? false);
    }

    private function customerReturnInspectionCompleted(ReturnOrder $returnOrder): bool
    {
        return $returnOrder->inspection_status === self::INSPECTION_COMPLETED
            && $returnOrder->inspection_completed_at !== null
            && $returnOrder->items->every(fn (ReturnOrderItem $item): bool => filled($item->inspection_result) && filled($item->disposition));
    }

    private function customerReturnInventoryPosted(ReturnOrder $returnOrder): bool
    {
        return $returnOrder->inventory_posted_at !== null
            && $returnOrder->inventory_posted_by !== null
            && $returnOrder->items->every(fn (ReturnOrderItem $item): bool => $item->inventory_posted_at !== null);
    }

    private function customerReturnFinalDocumentExists(ReturnOrder $returnOrder): bool
    {
        $documentRegistryId = $returnOrder->inspection_snapshot['document_registry_id'] ?? null;
        if ($documentRegistryId !== null && DocumentRegistry::query()
            ->whereKey($documentRegistryId)
            ->where('document_type', 'returns.customer-return-inspection')
            ->where('source_type', ReturnOrder::class)
            ->where('source_id', $returnOrder->id)
            ->exists()) {
            return true;
        }

        return DocumentRegistry::query()
            ->where('document_type', 'returns.customer-return-inspection')
            ->where('source_type', ReturnOrder::class)
            ->where('source_id', $returnOrder->id)
            ->exists();
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function customerReturnGovernanceWarnings(ReturnOrder $returnOrder): array
    {
        $returnOrder->loadMissing('items');
        $warnings = [];

        if ($returnOrder->status === ReturnOrderStatus::Completed) {
            foreach ([
                'settlement_resolved' => 'Settlement belum sinkron.',
                'approval_completed' => 'Approval belum final.',
                'inspection_completed' => 'Inspection belum final.',
                'inventory_posted' => 'Inventory posting belum final.',
                'document_final' => 'Dokumen final inspection belum tercatat di DMS.',
            ] as $key => $message) {
                $method = match ($key) {
                    'settlement_resolved' => 'customerReturnSettlementResolved',
                    'approval_completed' => 'customerReturnApprovalCompleted',
                    'inspection_completed' => 'customerReturnInspectionCompleted',
                    'inventory_posted' => 'customerReturnInventoryPosted',
                    default => 'customerReturnFinalDocumentExists',
                };

                if (! $this->{$method}($returnOrder)) {
                    $warnings[] = ['code' => $key, 'severity' => 'warning', 'message' => $message];
                }
            }
        }

        if ($returnOrder->inspection_started_at !== null && $returnOrder->approved_at === null) {
            $warnings[] = ['code' => 'inspection_before_approval', 'severity' => 'warning', 'message' => 'Inspection tercatat sebelum approval selesai.'];
        }

        if ($returnOrder->inventory_posted_at !== null && $returnOrder->inspection_status !== self::INSPECTION_COMPLETED) {
            $warnings[] = ['code' => 'inventory_before_inspection_completed', 'severity' => 'warning', 'message' => 'Inventory posting tercatat sebelum inspection completed.'];
        }

        if ($returnOrder->status === ReturnOrderStatus::Rejected && ($returnOrder->inspection_started_at !== null || $returnOrder->inventory_posted_at !== null)) {
            $warnings[] = ['code' => 'rejected_with_lifecycle_activity', 'severity' => 'warning', 'message' => 'Rejected Customer Return masih memiliki aktivitas inspection/inventory.'];
        }

        return $warnings;
    }

    /**
     * @param  array<string, mixed>  $after
     */
    private function failCustomerReturnGovernance(ReturnOrder $returnOrder, string $event, string $action, ?User $actor, string $field, string $message, array $after = []): never
    {
        $this->audit($returnOrder, $event, $action, $actor, null, [
            'reason' => $field,
            'message' => $message,
            ...$after,
        ], $message);

        if ($event !== self::GOVERNANCE_VALIDATION_FAILED) {
            $this->audit($returnOrder, self::GOVERNANCE_VALIDATION_FAILED, 'governance_validation_failed', $actor, null, [
                'source_event' => $event,
                'source_action' => $action,
                'reason' => $field,
                'message' => $message,
                ...$after,
            ], 'Customer Return governance validation failed.');
        }

        throw ValidationException::withMessages([$field => $message]);
    }

    private function registerInspectionDocument(ReturnOrder $returnOrder, User $actor): DocumentRegistry
    {
        return $this->documentRegistryService->ensureFromPrintDocument([
            'type' => 'returns.customer-return-inspection',
            'type_label' => 'Customer Return Inspection',
            'number' => $returnOrder->return_number.'-INSPECTION',
            'title' => 'Customer Return Inspection '.$returnOrder->return_number,
            'auditable' => $returnOrder,
            'template' => [
                'key' => 'customer-return-inspection',
                'label' => 'Customer Return Inspection',
                'paper_size' => 'A4',
            ],
            'meta' => [
                'return_number' => $returnOrder->return_number,
                'inspection_status' => $returnOrder->inspection_status,
                'inspection_notes' => $returnOrder->inspection_notes,
                'disposition_summary' => $returnOrder->disposition_summary,
                'attachment_count' => count($returnOrder->inspection_attachments ?? []),
            ],
            'items' => $returnOrder->items->map(fn (ReturnOrderItem $item): array => [
                'medicine_name' => $item->medicine?->name,
                'batch_number' => $item->stock?->batch_number,
                'expired_at' => $item->stock?->expired_at?->toDateString(),
                'quantity' => (float) $item->quantity,
                'inspection_result' => $item->inspection_result,
                'disposition' => $item->disposition,
                'inspection_note' => $item->inspection_note,
                'warehouse' => $item->dispositionWarehouse?->name,
            ])->values()->all(),
            'totals' => $returnOrder->disposition_summary ?? [],
        ], $actor);
    }

    private function customerReturnSale(mixed $saleId, User $actor): Sale
    {
        if ($saleId === null || $saleId === '') {
            $this->recordCustomerReturnEligibilityFailure(
                'return.customer_invoice_validation_failed',
                $actor,
                null,
                ['sale_id' => $saleId, 'reason' => 'invoice_missing'],
                'Invoice tidak ditemukan.'
            );

            throw ValidationException::withMessages(['sale_id' => 'Invoice tidak ditemukan.']);
        }

        $sale = $this->saleService->customerReturnInvoice($saleId);

        if (! $sale instanceof Sale) {
            $this->recordCustomerReturnEligibilityFailure(
                'return.customer_invoice_validation_failed',
                $actor,
                null,
                ['sale_id' => $saleId, 'reason' => 'invoice_not_found'],
                'Invoice tidak ditemukan.'
            );

            throw ValidationException::withMessages(['sale_id' => 'Invoice tidak ditemukan.']);
        }

        if (! $actor->canAccessBranch($sale->branch_id)) {
            $this->recordCustomerReturnEligibilityFailure(
                'return.customer_invoice_validation_failed',
                $actor,
                null,
                ['sale_id' => $saleId, 'reason' => 'invoice_not_found'],
                'Invoice tidak ditemukan.'
            );

            throw ValidationException::withMessages(['sale_id' => 'Invoice tidak ditemukan.']);
        }

        $invoiceFailureMessage = $this->saleService->customerReturnInvoiceFailureMessage($sale);
        if ($invoiceFailureMessage !== null) {
            $this->recordCustomerReturnEligibilityFailure(
                'return.customer_invoice_validation_failed',
                $actor,
                $sale,
                [
                    'sale_id' => $sale->id,
                    'sale_number' => $sale->sale_number,
                    'status' => $sale->status?->value,
                    'reason' => $sale->status === SaleStatus::Voided || $sale->voided_at !== null ? 'invoice_voided' : 'invoice_unpaid',
                ],
                $invoiceFailureMessage
            );

            throw ValidationException::withMessages(['sale_id' => $invoiceFailureMessage]);
        }

        return $sale;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function customerReturnChecklist(array $input, User $actor, Sale $sale): array
    {
        $required = $this->policyEngine->customerReturnRequiredChecklist();
        $checklist = [];
        $missing = [];

        foreach (self::CUSTOMER_RETURN_CHECKLIST_LABELS as $key => $label) {
            $checked = filter_var($input[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
            $checklist[$key] = $checked;

            if (($required[$key] ?? true) && ! $checked) {
                $missing[] = $label;
            }
        }

        if ($missing !== []) {
            $message = 'Dokumen belum lengkap: '.implode(', ', $missing).'.';
            $this->recordCustomerReturnEligibilityFailure(
                'return.customer_eligibility_failed',
                $actor,
                $sale,
                [
                    'sale_id' => $sale->id,
                    'sale_number' => $sale->sale_number,
                    'reason' => 'checklist_incomplete',
                    'missing_checklist' => $missing,
                ],
                $message
            );

            throw ValidationException::withMessages(['customer_checklist' => $message]);
        }

        return array_merge($checklist, [
            'required' => $required,
            'completed' => true,
            'completed_at' => now()->toISOString(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $checklist
     * @return array<string, mixed>
     */
    private function customerReturnEligibility(Sale $sale, array $data, User $actor, array $checklist): array
    {
        $this->validateCustomerReturnReasons($data['items'] ?? [], $actor, $sale);

        $saleDate = Carbon::parse($sale->sale_date)->startOfDay();
        $returnDate = Carbon::parse($data['return_date'])->startOfDay();
        $elapsedDays = (int) $saleDate->diffInDays($returnDate, false);

        if ($elapsedDays < 0) {
            $message = 'Tanggal retur tidak boleh sebelum tanggal penjualan.';
            $this->recordCustomerReturnEligibilityFailure(
                'return.customer_same_day_validation_failed',
                $actor,
                $sale,
                [
                    'sale_id' => $sale->id,
                    'sale_number' => $sale->sale_number,
                    'sale_date' => $saleDate->toDateString(),
                    'return_date' => $returnDate->toDateString(),
                    'reason' => 'return_before_sale',
                ],
                $message
            );

            throw ValidationException::withMessages(['return_date' => $message]);
        }

        $windowDays = $this->policyEngine->customerReturnWindowDays();
        if ($elapsedDays >= $windowDays) {
            $message = $windowDays === 1
                ? 'Return hanya dapat dilakukan pada hari yang sama.'
                : 'Return hanya dapat dilakukan maksimal '.$windowDays.' hari dari tanggal penjualan.';

            $this->recordCustomerReturnEligibilityFailure(
                'return.customer_same_day_validation_failed',
                $actor,
                $sale,
                [
                    'sale_id' => $sale->id,
                    'sale_number' => $sale->sale_number,
                    'sale_date' => $saleDate->toDateString(),
                    'return_date' => $returnDate->toDateString(),
                    'window_days' => $windowDays,
                    'elapsed_days' => $elapsedDays,
                    'reason' => 'return_window_exceeded',
                ],
                $message
            );

            throw ValidationException::withMessages(['return_date' => $message]);
        }

        return [
            'invoice_status' => 'valid',
            'paid_status' => true,
            'same_day_status' => $elapsedDays === 0,
            'checklist_status' => (bool) ($checklist['completed'] ?? false),
            'within_return_window' => true,
            'same_day_only' => $this->policyEngine->customerReturnSameDayOnly(),
            'window_days' => $windowDays,
            'elapsed_days' => $elapsedDays,
            'sale_id' => $sale->id,
            'sale_number' => $sale->sale_number,
            'sale_date' => $sale->sale_date?->toDateString(),
            'return_date' => $returnDate->toDateString(),
            'customer' => $sale->patient?->name ?? 'Umum',
            'cashier' => $sale->cashier?->name,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function validateCustomerReturnReasons(array $items, User $actor, Sale $sale): void
    {
        $codes = [];

        foreach ($items as $item) {
            $code = $this->normalizeReasonCode($item['reason_code'] ?? null);
            if ($code === null) {
                $message = 'Customer return wajib memiliki alasan retur.';
                $this->recordCustomerReturnEligibilityFailure(
                    'return.customer_eligibility_failed',
                    $actor,
                    $sale,
                    [
                        'sale_id' => $sale->id,
                        'sale_number' => $sale->sale_number,
                        'reason' => 'missing_return_reason',
                    ],
                    $message
                );

                throw ValidationException::withMessages(['items' => $message]);
            }

            $codes[] = $code;
        }

        $activeCodes = ReturnReason::query()
            ->whereIn('code', array_unique($codes))
            ->where('is_active', true)
            ->pluck('code')
            ->all();

        if (count(array_diff(array_unique($codes), $activeCodes)) > 0) {
            $message = 'Alasan retur tidak ditemukan atau tidak aktif.';
            $this->recordCustomerReturnEligibilityFailure(
                'return.customer_eligibility_failed',
                $actor,
                $sale,
                [
                    'sale_id' => $sale->id,
                    'sale_number' => $sale->sale_number,
                    'reason' => 'invalid_return_reason',
                    'reason_codes' => $codes,
                ],
                $message
            );

            throw ValidationException::withMessages(['items' => $message]);
        }
    }

    /**
     * @param  array<string, mixed>  $after
     */
    private function recordCustomerReturnEligibilityFailure(string $event, User $actor, ?Sale $sale, array $after, string $description): void
    {
        $this->auditTrailService->record(
            $event,
            'failed',
            $actor->id,
            'returns',
            $sale,
            null,
            $after,
            $description
        );

        if ($event !== 'return.customer_eligibility_failed') {
            $this->auditTrailService->record(
                'return.customer_eligibility_failed',
                'failed',
                $actor->id,
                'returns',
                $sale,
                null,
                $after,
                $description
            );
        }
    }

    /**
     * Persist governance evidence only after the failed business transaction has rolled back.
     *
     * @param  array<string, mixed>  $data
     */
    private function persistCustomerReturnCreateFailure(array $data, User $actor, ValidationException $exception): void
    {
        $errors = $exception->errors();
        $field = array_key_first($errors);
        $event = match ($field) {
            'sale_id' => 'return.customer_invoice_validation_failed',
            'return_date' => 'return.customer_same_day_validation_failed',
            'customer_checklist', 'items' => 'return.customer_eligibility_failed',
            default => null,
        };

        if ($event === null) {
            return;
        }

        $sale = filled($data['sale_id'] ?? null)
            ? Sale::query()->find($data['sale_id'])
            : null;
        if ($sale instanceof Sale && ! $actor->canAccessBranch($sale->branch_id)) {
            $sale = null;
        }

        $message = (string) data_get($errors, $field.'.0', 'Customer Return tidak memenuhi ketentuan.');
        $after = [
            'sale_id' => $data['sale_id'] ?? null,
            'return_date' => $data['return_date'] ?? null,
            'validation_field' => $field,
            'reason' => 'validation_rejected',
        ];

        if ($sale instanceof Sale) {
            $after['sale_number'] = $sale->sale_number;
            $after['sale_date'] = $sale->sale_date?->toDateString();
            $after['status'] = $sale->status?->value;
        }

        $this->recordCustomerReturnEligibilityFailure($event, $actor, $sale, $after, $message);
    }

    private function exchangeSale(Sale $sourceSale, mixed $exchangeSaleId): Sale
    {
        if ($exchangeSaleId === null || $exchangeSaleId === '') {
            throw ValidationException::withMessages([
                'exchange_sale_id' => 'Retur penjualan wajib memilih transaksi exchange pengganti.',
            ]);
        }

        $exchangeSale = $this->saleService->customerReturnInvoice($exchangeSaleId);

        if (! $exchangeSale instanceof Sale) {
            throw ValidationException::withMessages([
                'exchange_sale_id' => 'Transaksi exchange tidak ditemukan.',
            ]);
        }

        $invoiceFailureMessage = $this->saleService->customerReturnInvoiceFailureMessage($exchangeSale);
        if ($invoiceFailureMessage !== null) {
            throw ValidationException::withMessages([
                'exchange_sale_id' => str($invoiceFailureMessage)->replace('Invoice', 'Transaksi exchange')->toString(),
            ]);
        }

        if ((int) $exchangeSale->branch_id !== (int) $sourceSale->branch_id) {
            throw ValidationException::withMessages([
                'exchange_sale_id' => 'Transaksi exchange harus berada di cabang yang sama.',
            ]);
        }

        if ($sourceSale->patient_id !== null && (int) $exchangeSale->patient_id !== (int) $sourceSale->patient_id) {
            throw ValidationException::withMessages([
                'exchange_sale_id' => 'Transaksi exchange harus untuk pasien yang sama.',
            ]);
        }

        return $exchangeSale;
    }

    /**
     * @return array<string, mixed>
     */
    private function exchangeSettlement(ReturnOrder $returnOrder, Sale $sourceSale, Sale $exchangeSale, float $returnAmount, ?string $notes): array
    {
        $calculatedAt = now();
        $exchangeSale->loadMissing(['items.medicine:id,name', 'items.unit:id,symbol']);
        $returnOrder->loadMissing(['items.medicine:id,name', 'items.unit:id,symbol']);

        $returnAmount = round($returnAmount, 2);
        $exchangeAmount = round((float) $exchangeSale->grand_total, 2);
        $difference = round($exchangeAmount - $returnAmount, 2);

        if ($difference > 0) {
            $differenceType = 'MORE_EXPENSIVE';
            $settlementStatus = 'additional_payment_required';
        } elseif ($difference < 0) {
            $differenceType = 'CHEAPER';
            $settlementStatus = 'refund_difference';
        } else {
            $differenceType = 'EQUAL';
            $settlementStatus = 'balanced';
        }

        $settledAt = $settlementStatus === 'balanced' ? $calculatedAt : null;

        return [
            'return_amount' => $returnAmount,
            'exchange_amount' => $exchangeAmount,
            'difference_amount' => $difference,
            'difference_type' => $differenceType,
            'settlement_status' => $settlementStatus,
            'settled_at' => $settledAt,
            'settlement_notes' => $notes,
            'settlement_snapshot' => [
                'source_sale' => [
                    'id' => $sourceSale->id,
                    'sale_number' => $sourceSale->sale_number,
                    'sale_date' => $sourceSale->sale_date?->toDateString(),
                    'branch_id' => $sourceSale->branch_id,
                    'patient_id' => $sourceSale->patient_id,
                ],
                'exchange_sale' => [
                    'id' => $exchangeSale->id,
                    'sale_number' => $exchangeSale->sale_number,
                    'sale_date' => $exchangeSale->sale_date?->toDateString(),
                    'branch_id' => $exchangeSale->branch_id,
                    'patient_id' => $exchangeSale->patient_id,
                    'grand_total' => $exchangeAmount,
                ],
                'returned_items' => $returnOrder->items->map(fn (ReturnOrderItem $item): array => [
                    'medicine_id' => $item->medicine_id,
                    'medicine_name' => $item->medicine?->name,
                    'quantity' => round((float) $item->quantity, 2),
                    'unit' => $item->unit?->symbol ?? 'Unit',
                    'unit_price' => round((float) $item->unit_price, 2),
                    'line_total' => round((float) $item->line_total, 2),
                    'reason_code' => $item->reason_code,
                ])->values()->all(),
                'exchange_items' => $exchangeSale->items->map(fn (SaleItem $item): array => [
                    'medicine_id' => $item->medicine_id,
                    'medicine_name' => $item->medicine?->name,
                    'quantity' => round((float) $item->quantity, 2),
                    'unit' => $item->unit?->symbol ?? 'Unit',
                    'unit_price' => round((float) $item->unit_price, 2),
                    'line_total' => round((float) $item->line_total, 2),
                ])->values()->all(),
                'return_amount' => $returnAmount,
                'exchange_amount' => $exchangeAmount,
                'difference_amount' => $difference,
                'difference_type' => $differenceType,
                'difference_type_label' => self::EXCHANGE_DIFFERENCE_TYPE_LABELS[$differenceType] ?? $differenceType,
                'settlement_status' => $settlementStatus,
                'settlement_status_label' => self::EXCHANGE_SETTLEMENT_STATUS_LABELS[$settlementStatus] ?? $settlementStatus,
                'settlement_date' => $calculatedAt->toISOString(),
                'settled_at' => $settledAt?->toISOString(),
                'notes' => $notes,
            ],
        ];
    }

    private function goodsReceiptForPurchase(PurchaseOrder $purchase, mixed $goodsReceiptId): ?GoodsReceipt
    {
        if ($goodsReceiptId === null || $goodsReceiptId === '') {
            return null;
        }

        $goodsReceipt = GoodsReceipt::query()->findOrFail($goodsReceiptId);

        if ((int) $goodsReceipt->purchase_order_id !== (int) $purchase->id) {
            throw ValidationException::withMessages([
                'goods_receipt_id' => 'Goods receipt tidak sesuai dengan purchase yang dipilih.',
            ]);
        }

        if ((int) $goodsReceipt->supplier_id !== (int) $purchase->supplier_id) {
            throw ValidationException::withMessages([
                'goods_receipt_id' => 'Supplier goods receipt tidak sesuai dengan purchase.',
            ]);
        }

        return $goodsReceipt;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function lockReturnSources(ReturnOrderType $type, array $items): void
    {
        $sourceColumn = $type === ReturnOrderType::Sale ? 'sale_item_id' : 'goods_receipt_item_id';
        $ids = collect($items)
            ->pluck($sourceColumn)
            ->filter(fn (mixed $id): bool => is_numeric($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->sort()
            ->values();

        if ($ids->isEmpty()) {
            return;
        }

        $query = $type === ReturnOrderType::Sale
            ? SaleItem::query()
            : GoodsReceiptItem::query();

        $query->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function saleReturnSource(Sale $sale, array $item): array
    {
        $source = SaleItem::query()
            ->with(['medicine:id,name', 'stock:id,expired_at'])
            ->findOrFail($item['sale_item_id']);

        if ((int) $source->sale_id !== (int) $sale->id) {
            throw ValidationException::withMessages(['items' => 'Item retur penjualan tidak sesuai dengan nomor penjualan.']);
        }

        return [
            'source_column' => 'sale_item_id',
            'source_id' => $source->id,
            'sale_item_id' => $source->id,
            'purchase_order_item_id' => null,
            'goods_receipt_item_id' => null,
            'medicine_id' => $source->medicine_id,
            'unit_id' => $source->unit_id,
            'medicine_stock_id' => $source->medicine_stock_id,
            'source_quantity' => (float) $source->quantity,
            'unit_price' => (float) $source->unit_price,
            'conversion_factor' => (float) ($source->conversion_factor ?? 1),
            'discount_amount' => (float) ($source->discount_amount ?? 0),
            'tax_base' => (float) ($source->tax_base ?? max(((float) $source->line_total) - ((float) ($source->tax_amount ?? 0)), 0)),
            'tax_percent' => (float) ($source->tax_percent ?? 0),
            'tax_mode' => (string) ($source->tax_mode ?? 'none'),
            'tax_amount' => (float) ($source->tax_amount ?? 0),
            'line_total' => (float) $source->line_total,
            'expired_at' => $source->expired_at ?? $source->stock?->expired_at,
            'receipt_date' => null,
            'goods_receipt_number' => null,
            'medicine_name' => $source->medicine?->name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function purchaseReturnSource(PurchaseOrder $purchase, ?GoodsReceipt $goodsReceipt, array $item): array
    {
        if (empty($item['goods_receipt_item_id'])) {
            throw ValidationException::withMessages([
                'items' => 'Supplier return wajib memilih item dari goods receipt.',
            ]);
        }

        $source = GoodsReceiptItem::query()
            ->with(['receipt', 'purchaseOrderItem', 'stock', 'medicine:id,name'])
            ->findOrFail($item['goods_receipt_item_id']);

        if ((int) $source->purchase_order_id !== (int) $purchase->id) {
            throw ValidationException::withMessages(['items' => 'Item goods receipt tidak sesuai dengan purchase yang dipilih.']);
        }

        if ($goodsReceipt !== null && (int) $source->goods_receipt_id !== (int) $goodsReceipt->id) {
            throw ValidationException::withMessages(['items' => 'Item tidak sesuai dengan goods receipt yang dipilih.']);
        }

        if ($source->stock === null) {
            throw ValidationException::withMessages(['items' => 'Batch stok untuk item goods receipt tidak ditemukan.']);
        }

        $purchaseItem = $source->purchaseOrderItem;

        return [
            'source_column' => 'goods_receipt_item_id',
            'source_id' => $source->id,
            'sale_item_id' => null,
            'purchase_order_item_id' => $source->purchase_order_item_id,
            'goods_receipt_item_id' => $source->id,
            'medicine_id' => $source->medicine_id,
            'unit_id' => $source->unit_id,
            'medicine_stock_id' => $source->medicine_stock_id,
            'source_quantity' => (float) $source->received_quantity,
            'unit_price' => (float) ($purchaseItem?->unit_price ?? 0),
            'conversion_factor' => (float) ($source->conversion_factor ?? $purchaseItem?->conversion_factor ?? 1),
            'discount_amount' => (float) ($purchaseItem?->discount_amount ?? 0),
            'tax_base' => (float) ($purchaseItem?->tax_base ?? max(((float) ($purchaseItem?->line_total ?? 0)) - ((float) ($purchaseItem?->tax_amount ?? 0)), 0)),
            'tax_percent' => (float) ($purchaseItem?->tax_percent ?? 0),
            'tax_mode' => (string) ($purchaseItem?->tax_mode ?? 'none'),
            'tax_amount' => (float) ($purchaseItem?->tax_amount ?? 0),
            'line_total' => (float) ($purchaseItem?->line_total ?? 0),
            'expired_at' => $source->expired_at ?? $source->stock?->expired_at,
            'receipt_date' => $source->receipt?->receipt_date,
            'goods_receipt_number' => $source->receipt?->receipt_number,
            'medicine_name' => $source->medicine?->name,
        ];
    }

    private function returnedQuantityForSource(string $sourceColumn, int $sourceId): float
    {
        return (float) ReturnOrderItem::query()
            ->where($sourceColumn, $sourceId)
            ->whereHas('returnOrder', fn ($query) => $query->whereIn('status', [
                ReturnOrderStatus::Draft->value,
                ReturnOrderStatus::WaitingApproval->value,
                ReturnOrderStatus::Submitted->value,
                ReturnOrderStatus::WaitingPharmacistApproval->value,
                ReturnOrderStatus::WaitingOwnerApproval->value,
                ReturnOrderStatus::Pending->value,
                ReturnOrderStatus::Approved->value,
                ReturnOrderStatus::WaitingPickup->value,
                ReturnOrderStatus::Shipping->value,
                ReturnOrderStatus::SentToSupplier->value,
                ReturnOrderStatus::ReceivedBySupplier->value,
                ReturnOrderStatus::WaitingCreditNote->value,
                ReturnOrderStatus::Completed->value,
            ]))
            ->sum('quantity');
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, string>>
     */
    private function supplierReturnPolicyWarnings(ReturnOrder $returnOrder, Carbon $returnDate, array $items, int $attachmentCount): array
    {
        if (! $this->policyEngine->supplierReturnPolicyWarningEnabled()) {
            return [];
        }

        $returnOrder->loadMissing('supplier');
        $supplier = $returnOrder->supplier;
        if ($supplier === null) {
            return [];
        }

        $warnings = [];
        $requiredDocuments = collect($supplier->required_return_documents ?? [])->filter()->values();
        if ($requiredDocuments->isNotEmpty() && $attachmentCount === 0) {
            $warnings[] = [
                'code' => 'required_documents_missing',
                'severity' => 'warning',
                'message' => 'Supplier mensyaratkan dokumen: '.$requiredDocuments->implode(', ').'.',
            ];
        }

        if ($supplier->special_return_note) {
            $warnings[] = [
                'code' => 'supplier_special_note',
                'severity' => 'info',
                'message' => 'Catatan retur supplier: '.$supplier->special_return_note,
            ];
        }

        foreach ($items as $item) {
            $reason = (string) ($item['reason_code'] ?? '');
            $product = (string) ($item['medicine_name'] ?? 'Produk');
            $expiredAt = $item['expired_at'] ? Carbon::parse($item['expired_at']) : null;
            $receiptDate = $item['receipt_date'] ? Carbon::parse($item['receipt_date']) : null;

            if (in_array($reason, ['expired', 'near_expired'], true)
                && ! (bool) $supplier->return_expired_allowed) {
                $warnings[] = [
                    'code' => 'expired_return_not_allowed',
                    'severity' => 'warning',
                    'message' => "{$product}: supplier belum mengizinkan retur expired/near expired.",
                ];
            }

            if ($expiredAt !== null && (int) $supplier->minimal_remaining_ed_days > 0) {
                $remainingDays = $returnDate->diffInDays($expiredAt, false);
                if ($remainingDays < (int) $supplier->minimal_remaining_ed_days) {
                    $warnings[] = [
                        'code' => 'minimal_remaining_ed_not_met',
                        'severity' => 'warning',
                        'message' => "{$product}: sisa ED {$remainingDays} hari, di bawah minimal supplier {$supplier->minimal_remaining_ed_days} hari.",
                    ];
                }
            }

            $limitDays = max((int) $supplier->return_window_days, (int) $supplier->maximum_return_days);
            if ($receiptDate !== null && $limitDays > 0) {
                $ageDays = $receiptDate->diffInDays($returnDate, false);
                if ($ageDays > $limitDays) {
                    $warnings[] = [
                        'code' => 'return_window_exceeded',
                        'severity' => 'warning',
                        'message' => "{$product}: umur barang {$ageDays} hari sejak receipt, melewati batas retur supplier {$limitDays} hari.",
                    ];
                }
            }
        }

        return collect($warnings)
            ->unique(fn (array $warning): string => $warning['code'].'|'.$warning['message'])
            ->values()
            ->all();
    }

    private function normalizeReasonCode(?string $reason): ?string
    {
        if ($reason === null || $reason === '') {
            return null;
        }

        $reason = trim($reason);

        return ReturnReason::query()
            ->where('code', $reason)
            ->exists()
                ? $reason
                : null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $history
     * @param  array<string, mixed>  $meta
     * @return array<int, array<string, mixed>>
     */
    private function appendHistory(array $history, string $event, User $actor, array $meta = []): array
    {
        $history[] = [
            'event' => $event,
            'event_label' => $this->historyLabel($event),
            'user_id' => $actor->id,
            'user_name' => $actor->name,
            'at' => now()->toDateTimeString(),
            'meta' => $meta,
        ];

        return array_values($history);
    }

    private function historyLabel(string $event): string
    {
        return match ($event) {
            'shipping' => 'Shipping',
            'received_by_supplier' => 'Supplier Receive',
            'waiting_credit_note' => 'Waiting Credit Note',
            'credit_note_created' => 'Credit Note Reference',
            'completed' => 'Completed',
            default => str($event)->replace('_', ' ')->title()->toString(),
        };
    }

    private function applyInventory(ReturnOrder $returnOrder, User $actor): void
    {
        foreach ($returnOrder->items as $item) {
            $stock = $item->medicine_stock_id
                ? MedicineStock::query()->lockForUpdate()->findOrFail($item->medicine_stock_id)
                : null;

            if ($stock === null) {
                throw ValidationException::withMessages(['items' => 'Stok sumber retur tidak ditemukan.']);
            }

            $baseQuantity = (float) ($item->base_quantity ?? $item->quantity);
            $change = $returnOrder->type === ReturnOrderType::Sale ? $baseQuantity : -$baseQuantity;

            $this->inventoryEngine->applyToStock(
                $stock,
                $returnOrder->type === ReturnOrderType::Sale ? StockMovementType::SaleReturn : StockMovementType::PurchaseReturn,
                $change,
                $actor,
                [
                    'reference_number' => $returnOrder->return_number,
                    'notes' => $item->reason,
                    'unit_id' => $item->unit_id,
                    'unit_quantity' => (float) $item->quantity,
                    'conversion_factor' => (float) ($item->conversion_factor ?? 1),
                ]
            );
        }
    }

    /**
     * @param  array<int, mixed>  $attachments
     * @return array<int, array<string, mixed>>
     */
    private function storeAttachments(array $attachments, string $returnNumber, array &$pendingFiles): array
    {
        if (count($attachments) > 5) {
            throw ValidationException::withMessages(['attachments' => 'Maksimal 5 lampiran retur dapat diunggah.']);
        }

        $stored = [];

        foreach ($attachments as $attachment) {
            if (! $attachment instanceof UploadedFile) {
                continue;
            }

            $this->validateReturnAttachment($attachment);
            $pending = $this->attachmentLifecycleService->stage(
                $attachment,
                'supplier-returns/'.$returnNumber,
                'local',
                'attachments'
            );
            $pendingFiles[] = $pending;
            $stored[] = [
                'path' => $pending['temporary_path'],
                'url' => null,
                'original_name' => $attachment->getClientOriginalName(),
                'mime_type' => $attachment->getClientMimeType(),
                'size' => $attachment->getSize(),
            ];
        }

        return $stored;
    }

    /**
     * @param  array<int, mixed>  $attachments
     * @return array<int, array<string, mixed>>
     */
    private function storeInspectionAttachments(array $attachments, string $returnNumber, array &$pendingFiles): array
    {
        if (count($attachments) > 5) {
            throw ValidationException::withMessages(['inspection_attachments' => 'Maksimal 5 lampiran inspeksi dapat diunggah.']);
        }

        $stored = [];

        foreach ($attachments as $attachment) {
            if (! $attachment instanceof UploadedFile) {
                continue;
            }

            $this->validateReturnAttachment($attachment);
            $pending = $this->attachmentLifecycleService->stage(
                $attachment,
                'customer-return-inspections/'.$returnNumber,
                'local',
                'inspection_attachments'
            );
            $pendingFiles[] = $pending;
            $stored[] = [
                'path' => $pending['temporary_path'],
                'url' => null,
                'original_name' => $attachment->getClientOriginalName(),
                'mime_type' => $attachment->getClientMimeType(),
                'size' => $attachment->getSize(),
            ];
        }

        return $stored;
    }

    private function validateReturnAttachment(UploadedFile $attachment): void
    {
        $extension = strtolower($attachment->getClientOriginalExtension());
        if (! $attachment->isValid()
            || ! in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'mp4', 'mov', 'webm'], true)
            || $attachment->getSize() > 20 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'attachments' => 'Lampiran retur harus berupa gambar, PDF, atau video yang didukung maksimal 20 MB.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(ReturnOrder $returnOrder, string $event, string $action, ?User $actor, ?array $before, ?array $after, string $description): void
    {
        $this->auditTrailService->record(
            $event,
            $action,
            $actor?->id,
            'returns',
            $returnOrder,
            $before,
            $after,
            $description
        );
    }

    private function loadReturn(ReturnOrder $returnOrder): ReturnOrder
    {
        return $returnOrder->refresh()->load([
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
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function timeline(ReturnOrder $returnOrder): array
    {
        $returnOrder->loadMissing(['creator:id,name', 'submitter:id,name', 'approver:id,name', 'pharmacistApprover:id,name', 'ownerApprover:id,name', 'inspector:id,name', 'inventoryPoster:id,name', 'sender:id,name', 'supplierReceiver:id,name', 'creditNoteCreator:id,name', 'completer:id,name']);

        $events = [
            ['event' => 'created', 'label' => 'Return Created', 'at' => $returnOrder->created_at, 'user' => $returnOrder->creator?->name, 'status' => ReturnOrderStatus::Draft->value],
            ['event' => 'waiting_approval', 'label' => 'Waiting Approval', 'at' => $returnOrder->type === ReturnOrderType::Purchase ? $returnOrder->submitted_at : null, 'user' => $returnOrder->submitter?->name, 'status' => ReturnOrderStatus::WaitingApproval->value],
            ['event' => 'waiting_pharmacist_approval', 'label' => 'Waiting Pharmacist Approval', 'at' => $returnOrder->type === ReturnOrderType::Sale ? $returnOrder->submitted_at : null, 'user' => $returnOrder->submitter?->name, 'status' => ReturnOrderStatus::WaitingPharmacistApproval->value],
            ['event' => 'pharmacist_approved', 'label' => 'Pharmacist Approved', 'at' => $returnOrder->type === ReturnOrderType::Sale ? $returnOrder->pharmacist_approved_at : null, 'user' => $returnOrder->pharmacistApprover?->name, 'status' => ReturnOrderStatus::WaitingOwnerApproval->value],
            ['event' => 'owner_approved', 'label' => 'Owner Approved', 'at' => $returnOrder->type === ReturnOrderType::Sale ? $returnOrder->owner_approved_at : null, 'user' => $returnOrder->ownerApprover?->name, 'status' => ReturnOrderStatus::Approved->value],
            ['event' => 'customer_approved', 'label' => 'Customer Return Approved', 'at' => $returnOrder->type === ReturnOrderType::Sale ? $returnOrder->approved_at : null, 'user' => $returnOrder->approver?->name, 'status' => ReturnOrderStatus::Approved->value],
            ['event' => 'inspection_started', 'label' => 'Inspection Started', 'at' => $returnOrder->type === ReturnOrderType::Sale ? $returnOrder->inspection_started_at : null, 'user' => $returnOrder->inspector?->name, 'status' => $returnOrder->inspection_status ?? self::INSPECTION_IN_PROGRESS],
            ['event' => 'inspection_completed', 'label' => 'Inspection Completed', 'at' => $returnOrder->type === ReturnOrderType::Sale ? $returnOrder->inspection_completed_at : null, 'user' => $returnOrder->inspector?->name, 'status' => self::INSPECTION_COMPLETED],
            ['event' => 'inventory_posting', 'label' => 'Inventory Posting', 'at' => $returnOrder->type === ReturnOrderType::Sale ? $returnOrder->inventory_posted_at : null, 'user' => $returnOrder->inventoryPoster?->name, 'status' => ReturnOrderStatus::Completed->value],
            ['event' => 'waiting_pickup', 'label' => 'Waiting Pickup', 'at' => $returnOrder->type === ReturnOrderType::Purchase ? $returnOrder->approved_at : null, 'user' => $returnOrder->approver?->name, 'status' => ReturnOrderStatus::WaitingPickup->value],
            ['event' => 'shipping', 'label' => 'Shipping', 'at' => $returnOrder->sent_at, 'user' => $returnOrder->sender?->name, 'status' => ReturnOrderStatus::Shipping->value],
            ['event' => 'supplier_receive', 'label' => 'Supplier Receive', 'at' => $returnOrder->supplier_received_at, 'user' => $returnOrder->supplierReceiver?->name, 'status' => ReturnOrderStatus::ReceivedBySupplier->value],
            ['event' => 'waiting_credit_note', 'label' => 'Waiting Credit Note', 'at' => $returnOrder->waiting_credit_note_at, 'user' => $returnOrder->supplierReceiver?->name, 'status' => ReturnOrderStatus::WaitingCreditNote->value],
            ['event' => 'credit_note_reference', 'label' => 'Credit Note Reference', 'at' => $returnOrder->credit_note_created_at, 'user' => $returnOrder->creditNoteCreator?->name, 'status' => ReturnOrderStatus::WaitingCreditNote->value],
            ['event' => 'completed', 'label' => 'Completed', 'at' => $returnOrder->completed_at, 'user' => $returnOrder->completer?->name, 'status' => ReturnOrderStatus::Completed->value],
        ];
        $governance = $this->governance($returnOrder);

        if (($governance['status'] ?? self::GOVERNANCE_VALID) === self::GOVERNANCE_WARNING) {
            $events[] = [
                'event' => 'governance_warning',
                'label' => 'Governance Warning',
                'at' => $returnOrder->updated_at ?? now(),
                'user' => 'System',
                'status' => self::GOVERNANCE_WARNING,
                'warning' => true,
                'message' => collect($governance['warnings'] ?? [])->pluck('message')->implode(' '),
            ];
        }

        return collect($events)
            ->filter(fn (array $event): bool => $event['at'] !== null)
            ->map(fn (array $event): array => [
                'event' => $event['event'],
                'label' => $event['label'],
                'status' => $event['status'],
                'at' => datetime_id($event['at']),
                'user' => $event['user'] ?? 'System',
                'warning' => (bool) ($event['warning'] ?? false),
                'message' => $event['message'] ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(?string $branchId = null): array
    {
        $base = ReturnOrder::query()
            ->where('type', ReturnOrderType::Purchase->value)
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId));
        $customerBase = ReturnOrder::query()
            ->where('type', ReturnOrderType::Sale->value)
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId));

        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();

        $completed = (clone $base)
            ->where('status', ReturnOrderStatus::Completed->value)
            ->whereNotNull('completed_at')
            ->get(['created_at', 'completed_at']);

        $averageCompletionHours = $completed->avg(fn (ReturnOrder $returnOrder): float => $returnOrder->created_at->diffInHours($returnOrder->completed_at));
        $reasonLabels = ReturnReason::query()->pluck('name', 'code');

        return [
            'cards' => [
                'waiting_pickup' => (clone $base)->whereIn('status', [ReturnOrderStatus::WaitingPickup->value, ReturnOrderStatus::Approved->value])->count(),
                'shipping' => (clone $base)->whereIn('status', [ReturnOrderStatus::Shipping->value, ReturnOrderStatus::SentToSupplier->value])->count(),
                'waiting_credit_note' => (clone $base)->whereIn('status', [ReturnOrderStatus::WaitingCreditNote->value, ReturnOrderStatus::ReceivedBySupplier->value])->count(),
                'completed' => (clone $base)->where('status', ReturnOrderStatus::Completed->value)->count(),
                'rejected' => (clone $base)->where('status', ReturnOrderStatus::Rejected->value)->count(),
                'monthly_return_value' => round((float) (clone $base)->whereBetween('return_date', [$monthStart, $monthEnd])->sum('subtotal'), 2),
                'average_completion_hours' => round((float) ($averageCompletionHours ?? 0), 2),
                'waiting_pharmacist_approval' => (clone $customerBase)->where('status', ReturnOrderStatus::WaitingPharmacistApproval->value)->count(),
                'waiting_owner_approval' => (clone $customerBase)->where('status', ReturnOrderStatus::WaitingOwnerApproval->value)->count(),
                'approved_today' => (clone $customerBase)->where('status', ReturnOrderStatus::Approved->value)->whereDate('approved_at', now()->toDateString())->count(),
                'rejected_today' => (clone $customerBase)->where('status', ReturnOrderStatus::Rejected->value)->whereDate('approved_at', now()->toDateString())->count(),
            ],
            'supplier_ranking' => (clone $base)
                ->join('suppliers', 'suppliers.id', '=', 'return_orders.supplier_id')
                ->selectRaw('suppliers.name, COUNT(*) as total_returns, COALESCE(SUM(return_orders.subtotal), 0) as total_value')
                ->groupBy('suppliers.id', 'suppliers.name')
                ->orderByDesc('total_value')
                ->limit(5)
                ->get(),
            'top_reasons' => ReturnOrderItem::query()
                ->join('return_orders', 'return_orders.id', '=', 'return_order_items.return_order_id')
                ->where('return_orders.type', ReturnOrderType::Purchase->value)
                ->when($branchId !== null && $branchId !== '', fn ($query) => $query->where('return_orders.branch_id', $branchId))
                ->whereNotNull('return_order_items.reason_code')
                ->selectRaw('return_order_items.reason_code, COUNT(*) as total')
                ->groupBy('return_order_items.reason_code')
                ->orderByDesc('total')
                ->limit(5)
                ->get()
                ->map(fn ($row): array => [
                    'reason_code' => $row->reason_code,
                    'reason_label' => $reasonLabels[$row->reason_code] ?? str((string) $row->reason_code)->replace('_', ' ')->title()->toString(),
                    'total' => (int) $row->total,
                ]),
        ];
    }
}
