<?php

namespace App\Services\Master;

use App\Enums\CashSessionStatus;
use App\Enums\MedicineStatus;
use App\Enums\PolicyDecisionState;
use App\Enums\PolicyEvaluationMode;
use App\Enums\PolicyEvaluationResult;
use App\Enums\PrescriptionStatus;
use App\Enums\ProductType;
use App\Enums\ReturnOrderStatus;
use App\Enums\SalePaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Models\ApprovalRequest;
use App\Models\CashSession;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\PatientReceivable;
use App\Models\Prescription;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Services\Foundation\ApprovalEngine;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\FinancialRecordingService;
use App\Services\Foundation\IdempotencyService;
use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\PolicyEngine;
use App\Services\Foundation\ProductUnitConversionService;
use App\Services\Foundation\TaxEngine;
use App\Services\Policy\Contracts\PolicyDecision;
use App\Services\Policy\PolicyDecisionGateway;
use App\Services\Policy\PolicyEvaluationRequestFactory;
use App\Services\Policy\Pricing\PricingSnapshotStore;
use App\Support\Audit\EnterpriseActorContext;
use App\Support\TransactionRetry;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly ProductUnitConversionService $unitConversionService,
        private readonly InventoryEngine $inventoryEngine,
        private readonly PolicyEngine $policyEngine,
        private readonly TaxEngine $taxEngine,
        private readonly ApprovalEngine $approvalEngine,
        private readonly FinancialRecordingService $financialRecordingService,
        private readonly IdempotencyService $idempotencyService,
        private readonly TransactionRetry $transactionRetry,
        private readonly PolicyEvaluationRequestFactory $policyRequestFactory,
        private readonly PolicyDecisionGateway $policyDecisionGateway,
        private readonly PricingSnapshotStore $pricingSnapshotStore,
        private readonly EnterpriseActorContext $actorContext
    ) {}

    /**
     * @return Builder<Sale>
     */
    public function query(?string $status = null, ?string $branchId = null, ?string $paymentMethod = null): Builder
    {
        return Sale::query()
            ->with([
                'branch:id,code,name',
                'patient:id,patient_number,name,phone',
                'customerType:id,code,name',
                'prescription:id,prescription_number',
                'promotion:id,code,name',
                'cashSession:id,cash_date,status',
                'cashier:id,name,email',
                'voider:id,name,email',
            ])
            ->withCount('items')
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($paymentMethod !== null && $paymentMethod !== '', fn (Builder $query) => $query->where('payment_method', $paymentMethod))
            ->latest('id');
    }

    public function customerReturnInvoice(mixed $saleId): ?Sale
    {
        if ($saleId === null || $saleId === '') {
            return null;
        }

        return Sale::query()->with(['patient', 'cashier'])->find($saleId);
    }

    public function customerReturnInvoiceFailureMessage(Sale $sale): ?string
    {
        if ($sale->status === SaleStatus::Voided || $sale->voided_at !== null) {
            return 'Invoice telah dibatalkan.';
        }

        if ($sale->status !== SaleStatus::Paid) {
            return 'Invoice belum dibayar.';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Sale
    {
        return $this->actorContext->runAsUser(
            $actor,
            fn (): Sale => $this->createWithinActorContext($data, $actor)
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createWithinActorContext(array $data, User $actor): Sale
    {
        $approvalContext = (bool) ($data['_approval_context'] ?? false);
        $this->authorizeSaleMutation($actor, $data['branch_id'] ?? null, $approvalContext);

        /** @var Sale $sale */
        $sale = $this->idempotencyService->execute(
            'sale:create',
            $data['idempotency_key'] ?? null,
            $actor,
            $data,
            function () use ($data, $actor): Sale {
                $this->validateTransactionType($data);
                $approvalContext = (bool) ($data['_approval_context'] ?? false);

                $branchId = (int) $data['branch_id'];
                $cashSession = $this->cashSession($data['cash_session_id'] ?? null, $branchId);
                $prescription = $this->prescription($data['prescription_id'] ?? null, $branchId, $data['patient_id'] ?? null);
                $patientId = $data['patient_id'] ?? $prescription?->patient_id;
                $customerTypeId = $data['customer_type_id'] ?? null;
                $policyPayload = $data;
                $policyPayload['patient_id'] = $patientId;
                $policyDecision = $this->evaluateSalePolicy(
                    $policyPayload,
                    $actor,
                    PolicyEvaluationMode::Commit
                );
                $this->assertPolicyDecisionExecutable($policyDecision);

                $saleNumber = $this->documentNumberService->resolve(
                    'sale',
                    $data['sale_number'] ?? null,
                    'sales',
                    'sale_number',
                    null,
                    Carbon::parse($data['sale_date'])
                );

                $sale = Sale::query()->create([
                    'branch_id' => $branchId,
                    'patient_id' => $patientId,
                    'customer_type_id' => $customerTypeId,
                    'prescription_id' => $prescription?->id,
                    'promotion_id' => null,
                    'cash_session_id' => $cashSession?->id,
                    'cashier_id' => $actor->id,
                    'sale_number' => $saleNumber,
                    'sale_date' => $data['sale_date'],
                    'payment_method' => $data['payment_method'],
                    'subtotal' => 0,
                    'discount_total' => 0,
                    'promo_discount_amount' => 0,
                    'tax_total' => 0,
                    'grand_total' => 0,
                    'paid_amount' => $data['paid_amount'],
                    'change_amount' => 0,
                    'status' => SaleStatus::Paid,
                    'notes' => $data['notes'] ?? null,
                ]);

                $totals = $this->createItems(
                    $sale,
                    $branchId,
                    $data['items'],
                    $actor,
                    $approvalContext,
                    $policyDecision
                );
                $promotionResult = app(PromotionService::class)->discountForSaleItems(
                    $data['promotion_id'] ?? null,
                    $branchId,
                    $sale->items()->with('medicine:id,medicine_category_id,name')->get(),
                    $totals['grand_total']
                );
                $promoDiscount = $promotionResult['discount'];
                $this->assertPromotionDecisionMatches($policyDecision, $promoDiscount);
                $totals['discount_total'] = round($totals['discount_total'] + $promoDiscount, 2);
                $rawGrandTotal = max(round($totals['grand_total'] - $promoDiscount, 2), 0);
                $totals['grand_total'] = $this->roundTransactionTotal($rawGrandTotal);
                $paidAmount = round((float) $data['paid_amount'], 2);
                $paymentMethod = SalePaymentMethod::from($data['payment_method']);
                $paymentRows = $this->paymentRows($paymentMethod, $data['payments'] ?? [], $paidAmount);
                if ($paymentMethod === SalePaymentMethod::Mixed) {
                    $paidAmount = round(array_sum(array_column($paymentRows, 'amount')), 2);
                }
                $creditAmount = max(round($totals['grand_total'] - $paidAmount, 2), 0);

                if ($paymentMethod !== SalePaymentMethod::Credit && $paidAmount < $totals['grand_total']) {
                    throw ValidationException::withMessages([
                        'paid_amount' => 'Nominal bayar tidak boleh lebih kecil dari total penjualan.',
                    ]);
                }

                if ($paymentMethod === SalePaymentMethod::Credit && $patientId === null) {
                    throw ValidationException::withMessages([
                        'patient_id' => 'Penjualan kredit wajib memilih pasien.',
                    ]);
                }

                if ($paymentMethod === SalePaymentMethod::Credit && $paidAmount > $totals['grand_total']) {
                    throw ValidationException::withMessages([
                        'paid_amount' => 'Uang muka penjualan kredit tidak boleh lebih besar dari total penjualan.',
                    ]);
                }

                $sale->fill([
                    'promotion_id' => $promotionResult['promotion']?->id,
                    'subtotal' => $totals['subtotal'],
                    'discount_total' => $totals['discount_total'],
                    'promo_discount_amount' => $promoDiscount,
                    'tax_total' => $totals['tax_total'],
                    'grand_total' => $totals['grand_total'],
                    'paid_amount' => $paidAmount,
                    'change_amount' => max(round($paidAmount - $totals['grand_total'], 2), 0),
                ])->save();

                $this->replacePayments($sale, $paymentRows);

                if ($promotionResult['promotion'] !== null) {
                    app(PromotionService::class)->markUsed($promotionResult['promotion']);
                }

                if ($paymentMethod === SalePaymentMethod::Credit && $creditAmount > 0) {
                    app(PatientReceivableService::class)->createFromSale(
                        $sale->refresh(),
                        $actor,
                        $creditAmount,
                        (int) ($data['credit_term_days'] ?? 14),
                        $data['credit_due_date'] ?? null
                    );
                }

                $this->increaseExpectedCash($cashSession, $this->cashExpectedAmount($paymentMethod, $paymentRows, $totals['grand_total'], $paidAmount));
                app(LoyaltyPointService::class)->earnFromSale($sale->refresh(), $actor);
                $this->financialRecordingService->recordSalePaid($sale->refresh(), $actor);
                $this->assertFinancialDecisionMatches($policyDecision, $sale->refresh());
                $this->pricingSnapshotStore->commit($sale->refresh(), $policyDecision, $actor);

                return $sale->load(['branch', 'patient', 'customerType', 'prescription', 'promotion', 'cashSession', 'cashier', 'voider', 'payments', 'items.medicine.unit', 'items.unit', 'items.stock']);
            },
            'sale_number'
        );

        return $sale->load(['branch', 'patient', 'customerType', 'prescription', 'promotion', 'cashSession', 'cashier', 'voider', 'payments', 'items.medicine.unit', 'items.unit', 'items.stock']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function requestApprovalIfNeeded(array $data, User $actor): ?ApprovalRequest
    {
        return $this->actorContext->runAsUser(
            $actor,
            fn (): ?ApprovalRequest => $this->requestApprovalWithinActorContext($data, $actor)
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requestApprovalWithinActorContext(array $data, User $actor): ?ApprovalRequest
    {
        $this->authorizeSaleMutation($actor, $data['branch_id'] ?? null);
        $this->validateTransactionType($data);

        if ((bool) ($data['_approval_context'] ?? false)) {
            return null;
        }

        foreach ($data['items'] as $index => $item) {
            $medicine = Medicine::query()->findOrFail($item['medicine_id']);
            $requestedQuantity = round((float) $item['quantity'], 2);
            $discountPercent = round((float) ($item['discount_percent'] ?? 0), 2);

            $this->validateSaleQuantityPolicy($medicine, $requestedQuantity, $index);
            $this->validateManualDiscountPolicy($discountPercent, $index);

            if ($this->requiresPrescriptionApproval($medicine, $data)) {
                return $this->approvalEngine->request(
                    'sales',
                    'prescription-product',
                    $actor,
                    null,
                    $data,
                    'Item ke-'.($index + 1).' membutuhkan approval produk wajib resep.'
                );
            }

            $unit = $this->unitConversionService->toBase($medicine, $requestedQuantity, $item['unit_id'] ?? null, 'sale');
            $shortage = $this->inventoryEngine->shortage((int) $data['branch_id'], $medicine, (float) $unit['base_quantity']);

            if ($this->requiresStockMinusApproval($shortage['shortage'])) {
                return $this->approvalEngine->request(
                    'inventory',
                    'stock-minus',
                    $actor,
                    null,
                    $data,
                    'Item ke-'.($index + 1).' membutuhkan approval stock minus.'
                );
            }
        }

        $decision = $this->evaluateSalePolicy($data, $actor, PolicyEvaluationMode::Preview);
        if ($decision->outcome === PolicyEvaluationResult::Denied && $this->hasPricingDenial($decision)) {
            $this->throwPricingDecisionFailure($decision);
        }

        if ($decision->outcome === PolicyEvaluationResult::RequiresApproval) {
            $module = (string) ($decision->approvalDecision['module'] ?? 'sales');
            $action = (string) ($decision->approvalDecision['action'] ?? 'large-discount');

            return $this->approvalEngine->request(
                $module,
                $action,
                $actor,
                null,
                $data,
                'Transaksi membutuhkan approval Dynamic Pricing: '.
                    implode(', ', $decision->explanation['reason_codes'] ?? [])
            );
        }

        return null;
    }

    public function approveSaleRequest(ApprovalRequest $approvalRequest, User $actor, ?string $notes = null): Sale
    {
        return $this->actorContext->runAsUser(
            $actor,
            fn (): Sale => $this->approveSaleRequestWithinActorContext($approvalRequest, $actor, $notes)
        );
    }

    private function approveSaleRequestWithinActorContext(ApprovalRequest $approvalRequest, User $actor, ?string $notes): Sale
    {
        if (! $approvalRequest->isAccessibleTo($actor)) {
            throw new AuthorizationException('Approval penjualan berada di luar cabang yang dapat diakses.');
        }

        if (! in_array([$approvalRequest->module, $approvalRequest->action], [
            ['sales', 'prescription-product'],
            ['sales', 'large-discount'],
            ['inventory', 'stock-minus'],
        ], true)) {
            throw ValidationException::withMessages([
                'approval_request' => 'Approval request bukan untuk transaksi penjualan.',
            ]);
        }

        if ($approvalRequest->status !== 'pending') {
            throw ValidationException::withMessages([
                'approval_request' => 'Approval request sudah diproses.',
            ]);
        }

        $canApprove = match ([$approvalRequest->module, $approvalRequest->action]) {
            ['sales', 'large-discount'] => $this->canApproveDynamicPricing($actor),
            ['sales', 'prescription-product'] => $this->canApprovePrescriptionProduct($actor),
            default => $this->canApproveStockMinus($actor),
        };

        if (! $canApprove) {
            throw ValidationException::withMessages([
                'approval_request' => 'User tidak memiliki hak approval transaksi ini.',
            ]);
        }

        return $this->transactionRetry->run(function () use ($approvalRequest, $actor, $notes): Sale {
            $approvalRequest = ApprovalRequest::query()->lockForUpdate()->findOrFail($approvalRequest->id);
            if ($approvalRequest->status !== 'pending') {
                throw ValidationException::withMessages([
                    'approval_request' => 'Approval request sudah diproses.',
                ]);
            }

            $payload = (array) $approvalRequest->payload;
            $payload['_approval_context'] = true;
            $payload['_approval_module'] = $approvalRequest->module;
            $payload['_approval_action'] = $approvalRequest->action;

            $sale = $this->create($payload, $actor);

            $approvalRequest->fill([
                'status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_notes' => $notes,
            ])->save();

            return $sale;
        }, 'approval_request');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function void(Sale $sale, array $data, User $actor): Sale
    {
        return $this->actorContext->runAsUser(
            $actor,
            fn (): Sale => $this->voidWithinActorContext($sale, $data, $actor)
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function voidWithinActorContext(Sale $sale, array $data, User $actor): Sale
    {
        $actor->authorizeBranch($sale->branch_id);

        if (! $actor->hasPermission('sales.delete')) {
            throw new AuthorizationException('User tidak memiliki izin untuk membatalkan penjualan.');
        }

        if (! $sale->isPaid()) {
            throw ValidationException::withMessages([
                'void_notes' => 'Hanya penjualan lunas yang bisa dibatalkan.',
            ]);
        }

        $this->ensureSaleHasNoActiveReturn($sale);

        return DB::transaction(function () use ($sale, $data, $actor): Sale {
            $sale = Sale::query()
                ->with(['items'])
                ->lockForUpdate()
                ->findOrFail($sale->id);

            if (! $sale->isPaid()) {
                throw ValidationException::withMessages([
                    'void_notes' => 'Hanya penjualan lunas yang bisa dibatalkan.',
                ]);
            }

            $this->ensureSaleHasNoActiveReturn($sale);
            $this->removeUnpaidSaleReceivablesForVoid($sale);

            foreach ($sale->items as $item) {
                if ($item->medicine_stock_id === null) {
                    continue;
                }

                $stock = MedicineStock::query()
                    ->lockForUpdate()
                    ->findOrFail($item->medicine_stock_id);

                $this->inventoryEngine->applyToStock($stock, StockMovementType::SaleVoid, (float) ($item->base_quantity ?? $item->quantity), $actor, [
                    'reference_number' => $sale->sale_number,
                    'notes' => $data['void_notes'] ?? null,
                    'unit_id' => $item->unit_id,
                    'unit_quantity' => (float) $item->quantity,
                    'conversion_factor' => (float) ($item->conversion_factor ?? 1),
                ]);
            }

            $cashSession = $sale->cash_session_id
                ? CashSession::query()->lockForUpdate()->find($sale->cash_session_id)
                : null;

            $this->decreaseExpectedCash($cashSession, $this->cashExpectedAmountForSale($sale));
            app(LoyaltyPointService::class)->reverseSaleEarn($sale, $actor);

            $sale->fill([
                'status' => SaleStatus::Voided,
                'voided_by' => $actor->id,
                'voided_at' => now(),
                'void_notes' => $data['void_notes'] ?? null,
            ])->save();

            $this->financialRecordingService->recordSaleVoid($sale->refresh(), $actor);

            return $sale->load(['branch', 'patient', 'customerType', 'prescription', 'promotion', 'cashSession', 'cashier', 'voider', 'payments', 'items.medicine.unit', 'items.unit', 'items.stock']);
        });
    }

    private function ensureSaleHasNoActiveReturn(Sale $sale): void
    {
        $hasActiveReturn = $sale->returnOrders()
            ->whereNotIn('status', [
                ReturnOrderStatus::Rejected->value,
                ReturnOrderStatus::Cancelled->value,
            ])
            ->exists();

        if ($hasActiveReturn) {
            throw ValidationException::withMessages([
                'void_notes' => 'Penjualan yang sudah memiliki Customer Return aktif atau selesai tidak dapat dibatalkan karena stok retur telah diproses terpisah.',
            ]);
        }
    }

    private function removeUnpaidSaleReceivablesForVoid(Sale $sale): void
    {
        $receivables = PatientReceivable::query()
            ->where('sale_id', $sale->id)
            ->lockForUpdate()
            ->get();

        foreach ($receivables as $receivable) {
            if ($receivable->payments()->exists()) {
                throw ValidationException::withMessages([
                    'void_notes' => 'Penjualan kredit yang piutangnya sudah menerima pembayaran tidak dapat dibatalkan tanpa proses refund atau reversal pembayaran.',
                ]);
            }

            $receivable->delete();
        }
    }

    private function cashSession(mixed $cashSessionId, int $branchId): ?CashSession
    {
        if ($cashSessionId === null || $cashSessionId === '') {
            return null;
        }

        $cashSession = CashSession::query()
            ->lockForUpdate()
            ->findOrFail($cashSessionId);

        if ((int) $cashSession->branch_id !== $branchId) {
            throw ValidationException::withMessages([
                'cash_session_id' => 'Kas aktif harus berada di cabang yang sama dengan penjualan.',
            ]);
        }

        if ($cashSession->status !== CashSessionStatus::Open) {
            throw ValidationException::withMessages([
                'cash_session_id' => 'Kas harus dalam status aktif untuk mencatat penjualan.',
            ]);
        }

        return $cashSession;
    }

    private function prescription(mixed $prescriptionId, int $branchId, mixed $patientId): ?Prescription
    {
        if ($prescriptionId === null || $prescriptionId === '') {
            return null;
        }

        $prescription = Prescription::query()
            ->with('items')
            ->findOrFail($prescriptionId);

        if ($prescription->status !== PrescriptionStatus::Verified) {
            throw ValidationException::withMessages([
                'prescription_id' => 'Penjualan berbasis resep hanya bisa memakai resep yang sudah diverifikasi.',
            ]);
        }

        if ((int) $prescription->branch_id !== $branchId) {
            throw ValidationException::withMessages([
                'prescription_id' => 'Cabang penjualan harus sama dengan cabang resep.',
            ]);
        }

        if ($patientId !== null && $patientId !== '' && (int) $prescription->patient_id !== (int) $patientId) {
            throw ValidationException::withMessages([
                'patient_id' => 'Pasien penjualan harus sama dengan pasien resep.',
            ]);
        }

        return $prescription;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{subtotal: float, discount_total: float, tax_total: float, grand_total: float}
     */
    private function createItems(
        Sale $sale,
        int $branchId,
        array $items,
        User $actor,
        bool $approvalContext,
        PolicyDecision $policyDecision
    ): array {
        $totals = [
            'subtotal' => 0.0,
            'discount_total' => 0.0,
            'tax_total' => 0.0,
            'grand_total' => 0.0,
        ];
        $pricingQueues = $this->pricingQueues($policyDecision);

        foreach ($items as $index => $item) {
            $medicine = Medicine::query()->findOrFail($item['medicine_id']);
            if ($medicine->status !== MedicineStatus::Active) {
                throw ValidationException::withMessages([
                    "items.{$index}.medicine_id" => 'Produk nonaktif tidak dapat digunakan pada transaksi POS baru.',
                ]);
            }

            $requestedQuantity = round((float) $item['quantity'], 2);
            $this->validateSaleQuantityPolicy($medicine, $requestedQuantity, $index);

            $unit = $this->unitConversionService->toBase($medicine, $requestedQuantity, $item['unit_id'] ?? null, 'sale');
            $remaining = $unit['base_quantity'];
            $requestedDiscountPercent = round((float) ($item['discount_percent'] ?? 0), 2);
            $this->validateManualDiscountPolicy($requestedDiscountPercent, $index);

            $sellingUnitId = $medicine->selling_unit_id ?? $medicine->base_unit_id ?? $medicine->medicine_unit_id;
            if (! $medicine->allow_fraction_sale && (int) ($unit['unit_id'] ?? 0) !== (int) $sellingUnitId) {
                throw ValidationException::withMessages([
                    "items.{$index}.unit_id" => "{$medicine->name} hanya boleh dijual menggunakan unit penjualan.",
                ]);
            }

            $this->validatePrescriptionPolicy($medicine, $sale, $actor, $approvalContext, $index);
            $this->validateStockPolicy($branchId, $medicine, (float) $unit['base_quantity'], (float) $unit['conversion_factor'], $actor, $approvalContext, $index);

            $stocks = $this->inventoryEngine
                ->sellableStockQuery($branchId, $medicine)
                ->orderBy('expired_at')
                ->orderByRaw('received_at is null')
                ->orderBy('received_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($stocks as $stock) {
                if ($remaining <= 0) {
                    break;
                }

                $available = (float) $stock->quantity;
                $taken = min($available, $remaining);
                $takenUnitQuantity = round($taken / max($unit['conversion_factor'], 0.000001), 2);
                $pricingLine = $this->takePricingLine(
                    $pricingQueues,
                    'sale-line-'.$index,
                    (int) $stock->id,
                    (string) $stock->batch_number,
                    $taken
                );
                $unitPrice = round((float) $pricingLine['unit_price'], 2);
                $discountPercent = round((float) $pricingLine['discount_percent'], 2);
                $line = $this->lineTotals($medicine, $takenUnitQuantity, $unitPrice, $discountPercent);
                $this->assertPricingLineMatches($pricingLine, $line);
                $sale->items()->create([
                    'medicine_id' => $medicine->id,
                    'unit_id' => $unit['unit_id'],
                    'medicine_stock_id' => $stock->id,
                    'prescription_item_id' => $item['prescription_item_id'] ?? null,
                    'batch_number' => $stock->batch_number,
                    'expired_at' => $stock->expired_at,
                    'quantity' => $takenUnitQuantity,
                    'conversion_factor' => $unit['conversion_factor'],
                    'base_quantity' => $taken,
                    'unit_price' => $unitPrice,
                    'discount_percent' => $discountPercent,
                    'discount_amount' => $line['discount_amount'],
                    'tax_base' => $line['tax_base'],
                    'tax_percent' => $line['tax_percent'],
                    'tax_mode' => $line['tax_mode'],
                    'tax_amount' => $line['tax_amount'],
                    'line_total' => $line['line_total'],
                    'notes' => $item['notes'] ?? null,
                ]);

                $this->inventoryEngine->applyToStock($stock, StockMovementType::Sale, -$taken, $actor, [
                    'reference_number' => $sale->sale_number,
                    'notes' => $item['notes'] ?? null,
                    'unit_id' => $unit['unit_id'],
                    'unit_quantity' => -$takenUnitQuantity,
                    'conversion_factor' => $unit['conversion_factor'],
                ]);

                $totals['subtotal'] += $line['subtotal'];
                $totals['discount_total'] += $line['discount_amount'];
                $totals['tax_total'] += $line['tax_amount'];
                $totals['grand_total'] += $line['line_total'];

                $remaining = round($remaining - $taken, 2);
            }

            if ($remaining > 0) {
                if (! $this->canConsumeStockMinus($actor, $approvalContext)) {
                    $this->throwStockShortage($medicine, (float) $unit['base_quantity'], (float) $unit['conversion_factor'], $index);
                }

                $pricingLine = $this->takePricingLine(
                    $pricingQueues,
                    'sale-line-'.$index,
                    null,
                    $this->inventoryEngine->stockMinusBatchNumber(),
                    (float) $remaining
                );
                $line = $this->consumeStockMinus(
                    $sale,
                    $branchId,
                    $medicine,
                    $item,
                    $actor,
                    (float) $remaining,
                    (float) $unit['conversion_factor'],
                    $unit['unit_id'],
                    round((float) $pricingLine['unit_price'], 2),
                    round((float) $pricingLine['discount_percent'], 2)
                );
                $this->assertPricingLineMatches($pricingLine, $line);

                $totals['subtotal'] += $line['subtotal'];
                $totals['discount_total'] += $line['discount_amount'];
                $totals['tax_total'] += $line['tax_amount'];
                $totals['grand_total'] += $line['line_total'];
            }
        }

        if (collect($pricingQueues)->contains(fn (array $queue): bool => $queue !== [])) {
            throw ValidationException::withMessages([
                'items' => 'Keputusan harga tidak lagi sesuai dengan alokasi stok. Silakan ulangi transaksi.',
            ]);
        }

        return [
            'subtotal' => round($totals['subtotal'], 2),
            'discount_total' => round($totals['discount_total'], 2),
            'tax_total' => round($totals['tax_total'], 2),
            'grand_total' => round($totals['grand_total'], 2),
        ];
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function pricingQueues(PolicyDecision $decision): array
    {
        $queues = [];

        foreach ($decision->pricingDecision['lines'] ?? [] as $line) {
            $key = $this->pricingQueueKey(
                (string) ($line['line_id'] ?? ''),
                isset($line['medicine_stock_id']) ? (int) $line['medicine_stock_id'] : null,
                isset($line['batch_number']) ? (string) $line['batch_number'] : null
            );
            $queues[$key][] = $line;
        }

        return $queues;
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $queues
     * @return array<string, mixed>
     */
    private function takePricingLine(
        array &$queues,
        string $lineId,
        ?int $medicineStockId,
        ?string $batchNumber,
        float $baseQuantity
    ): array {
        $key = $this->pricingQueueKey($lineId, $medicineStockId, $batchNumber);
        $line = isset($queues[$key]) ? array_shift($queues[$key]) : null;

        if (! is_array($line)
            || abs((float) ($line['base_quantity'] ?? 0) - $baseQuantity) > 0.009) {
            throw ValidationException::withMessages([
                'items' => 'Keputusan harga menjadi stale karena alokasi batch berubah. Silakan ulangi transaksi.',
            ]);
        }

        return $line;
    }

    private function pricingQueueKey(string $lineId, ?int $medicineStockId, ?string $batchNumber): string
    {
        return implode('|', [
            $lineId,
            $medicineStockId ?? 'null',
            mb_strtoupper(trim((string) $batchNumber)),
        ]);
    }

    /**
     * @param  array<string, mixed>  $pricingLine
     * @param  array<string, mixed>  $executedLine
     */
    private function assertPricingLineMatches(array $pricingLine, array $executedLine): void
    {
        foreach (['subtotal', 'discount_amount', 'tax_base', 'tax_percent', 'tax_amount', 'line_total'] as $field) {
            if (abs((float) ($pricingLine[$field] ?? 0) - (float) ($executedLine[$field] ?? 0)) > 0.009) {
                throw ValidationException::withMessages([
                    'items' => "Hasil eksekusi harga berbeda pada {$field}. Transaksi dibatalkan untuk mencegah mismatch.",
                ]);
            }
        }

        if ((string) ($pricingLine['tax_mode'] ?? '') !== (string) ($executedLine['tax_mode'] ?? '')) {
            throw ValidationException::withMessages([
                'items' => 'Tax mode berubah setelah keputusan harga dibuat. Silakan ulangi transaksi.',
            ]);
        }
    }

    private function evaluateSalePolicy(
        array $data,
        User $actor,
        PolicyEvaluationMode $mode
    ): PolicyDecision {
        return $this->policyDecisionGateway->evaluate(
            $this->policyRequestFactory->fromSaleData($data, $actor, $mode)
        );
    }

    private function assertPolicyDecisionExecutable(PolicyDecision $decision): void
    {
        if ($decision->outcome === PolicyEvaluationResult::Denied) {
            if ($this->hasPricingDenial($decision)) {
                $this->throwPricingDecisionFailure($decision);
            }

            return;
        }

        if ($decision->outcome === PolicyEvaluationResult::RequiresApproval) {
            if ($this->hasPricingApproval($decision)) {
                throw ValidationException::withMessages([
                    'approval_request' => 'Transaksi memerlukan approval sebelum harga dapat dieksekusi.',
                ]);
            }

            return;
        }

        if ($decision->state !== PolicyDecisionState::Committable) {
            throw ValidationException::withMessages([
                'items' => 'Keputusan policy tidak committable. Silakan ulangi transaksi.',
            ]);
        }
    }

    private function throwPricingDecisionFailure(PolicyDecision $decision): never
    {
        $reasonCodes = $decision->explanation['reason_codes'] ?? [];
        $message = $reasonCodes === []
            ? 'Transaksi ditolak oleh Enterprise Policy.'
            : 'Transaksi ditolak oleh Enterprise Policy: '.implode(', ', $reasonCodes).'.';

        throw ValidationException::withMessages(['items' => $message]);
    }

    private function hasPricingDenial(PolicyDecision $decision): bool
    {
        return collect($decision->restrictions)
            ->contains(fn (array $restriction): bool => ($restriction['code'] ?? null) === 'PRICING.GUARDRAIL_DENIED');
    }

    private function hasPricingApproval(PolicyDecision $decision): bool
    {
        return collect($decision->restrictions)
            ->contains(fn (array $restriction): bool => ($restriction['code'] ?? null) === 'APPROVAL.PRICING_REQUIRED');
    }

    private function assertPromotionDecisionMatches(PolicyDecision $decision, float $executedDiscount): void
    {
        $decidedDiscount = round((float) ($decision->pricingDecision['promotion']['discount'] ?? 0), 2);

        if (abs($decidedDiscount - round($executedDiscount, 2)) > 0.009) {
            throw ValidationException::withMessages([
                'promotion_id' => 'Keputusan promo berubah saat transaksi dieksekusi. Silakan ulangi transaksi.',
            ]);
        }
    }

    private function assertFinancialDecisionMatches(PolicyDecision $decision, Sale $sale): void
    {
        $expected = $decision->financialDecision;
        $actual = [
            'subtotal' => (float) $sale->subtotal,
            'discount_total' => (float) $sale->discount_total,
            'tax_total' => (float) $sale->tax_total,
            'grand_total' => (float) $sale->grand_total,
        ];

        foreach ($actual as $field => $value) {
            if (abs((float) ($expected[$field] ?? 0) - $value) > 0.009) {
                throw ValidationException::withMessages([
                    'items' => "Financial basis berbeda pada {$field}. Transaksi dibatalkan.",
                ]);
            }
        }
    }

    private function roundTransactionTotal(float $amount): float
    {
        $policy = $this->policyEngine->transactionRoundingPolicy();
        if ($policy === 'none') {
            return round($amount, 2);
        }

        $block = (float) str_replace('nearest_', '', $policy);
        if ($block <= 0) {
            return round($amount, 2);
        }

        return round(round($amount / $block) * $block, 2);
    }

    private function validatePrescriptionPolicy(Medicine $medicine, Sale $sale, User $actor, bool $approvalContext, int $index): void
    {
        if ($sale->prescription_id !== null || ! $this->requiresPrescriptionPolicy($medicine)) {
            return;
        }

        $policy = $this->policyEngine->prescriptionPolicy();

        if ($policy === 'warning') {
            return;
        }

        if ($policy === 'approval' && $approvalContext && $this->canApprovePrescriptionProduct($actor)) {
            return;
        }

        $message = $policy === 'reject'
            ? "{$medicine->name} wajib memakai resep."
            : "{$medicine->name} memerlukan approval karena termasuk produk wajib resep.";

        throw ValidationException::withMessages([
            "items.{$index}.medicine_id" => $message,
        ]);
    }

    private function validateSaleQuantityPolicy(Medicine $medicine, float $quantity, int $index): void
    {
        if ($medicine->allow_fraction_sale) {
            return;
        }

        if (abs($quantity - round($quantity)) <= 0.000001) {
            return;
        }

        throw ValidationException::withMessages([
            "items.{$index}.quantity" => "{$medicine->name} tidak mendukung penjualan pecahan. Gunakan qty bilangan bulat.",
        ]);
    }

    private function validateManualDiscountPolicy(float $discountPercent, int $index): void
    {
        if ($discountPercent <= 0 || $this->policyEngine->bool('enable_sales_discount', true)) {
            return;
        }

        throw ValidationException::withMessages([
            "items.{$index}.discount_percent" => 'Diskon manual penjualan sedang dinonaktifkan di System Setting.',
        ]);
    }

    private function requiresPrescriptionPolicy(Medicine $medicine): bool
    {
        if ($medicine->product_type !== ProductType::Medicine) {
            return false;
        }

        $classification = str($medicine->classification ?? '')
            ->lower()
            ->replace([' ', '-'], '_')
            ->toString();

        return (bool) $medicine->requires_prescription
            || in_array($classification, ['antibiotik', 'oot', 'prekursor', 'psikotropika', 'narkotika'], true);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateTransactionType(array $data): void
    {
        $transactionType = $data['transaction_type'] ?? ($data['prescription_id'] ?? null ? 'prescription' : 'non_prescription');
        $hasPrescription = filled($data['prescription_id'] ?? null);

        if ($transactionType === 'prescription' && ! $hasPrescription) {
            throw ValidationException::withMessages([
                'prescription_id' => 'Transaksi resep wajib memilih resep.',
            ]);
        }

        if ($transactionType === 'non_prescription' && $hasPrescription) {
            throw ValidationException::withMessages([
                'transaction_type' => 'Transaksi non resep tidak boleh memakai resep.',
            ]);
        }

        if ($transactionType === 'non_prescription') {
            foreach (($data['items'] ?? []) as $index => $item) {
                if (filled($item['prescription_item_id'] ?? null)) {
                    throw ValidationException::withMessages([
                        "items.{$index}.prescription_item_id" => 'Item resep tidak boleh masuk transaksi non resep.',
                    ]);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requiresPrescriptionApproval(Medicine $medicine, array $data): bool
    {
        $hasPrescription = filled($data['prescription_id'] ?? null);

        return ! $hasPrescription
            && $this->requiresPrescriptionPolicy($medicine)
            && $this->policyEngine->prescriptionPolicy() === 'approval';
    }

    private function requiresStockMinusApproval(float $shortage): bool
    {
        return $shortage > 0
            && $this->policyEngine->stockMinusPolicy() === 'approval';
    }

    private function canConsumeStockMinus(User $actor, bool $approvalContext = false): bool
    {
        return $this->policyEngine->stockMinusPolicy() === 'allow'
            || ($approvalContext && $this->policyEngine->stockMinusPolicy() === 'approval'
                && $this->canApproveStockMinus($actor));
    }

    private function canApprovePrescriptionProduct(User $actor): bool
    {
        return $actor->hasPermission('sales.approve')
            || $this->approvalEngine->canApprove($actor, 'sales', 'prescription-product');
    }

    private function canApproveStockMinus(User $actor): bool
    {
        return $actor->hasPermission('stocks.approve')
            || $this->approvalEngine->canApprove($actor, 'inventory', 'stock-minus');
    }

    private function canApproveDynamicPricing(User $actor): bool
    {
        return $actor->hasPermission('sales.approve')
            || $this->approvalEngine->canApprove($actor, 'sales', 'large-discount');
    }

    private function validateStockPolicy(int $branchId, Medicine $medicine, float $requestedBaseQuantity, float $conversionFactor, User $actor, bool $approvalContext, int $index): void
    {
        $shortage = $this->inventoryEngine->shortage($branchId, $medicine, $requestedBaseQuantity);

        if ($shortage['shortage'] <= 0 || $this->canConsumeStockMinus($actor, $approvalContext)) {
            return;
        }

        $this->throwStockShortage($medicine, $requestedBaseQuantity, $conversionFactor, $index, $shortage);
    }

    /**
     * @param  array{available: float, requested: float, shortage: float}|null  $shortage
     */
    private function throwStockShortage(Medicine $medicine, float $requestedBaseQuantity, float $conversionFactor, int $index, ?array $shortage = null): never
    {
        $shortage ??= [
            'available' => 0.0,
            'requested' => round($requestedBaseQuantity, 2),
            'shortage' => round($requestedBaseQuantity, 2),
        ];

        $available = round($shortage['available'] / max($conversionFactor, 0.000001), 2);
        $requested = round($shortage['requested'] / max($conversionFactor, 0.000001), 2);
        $missing = round($shortage['shortage'] / max($conversionFactor, 0.000001), 2);
        $approvalNote = $this->policyEngine->stockMinusPolicy() === 'approval'
            ? ' Transaksi memerlukan approval sesuai Stock Minus Policy.'
            : '';

        throw ValidationException::withMessages([
            "items.{$index}.quantity" => "Stok {$medicine->name} tidak mencukupi. Tersedia {$available}, diminta {$requested}, kekurangan {$missing}.{$approvalNote}",
        ]);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{subtotal: float, discount_amount: float, tax_base: float, tax_percent: float, tax_mode: string, tax_amount: float, line_total: float}
     */
    private function consumeStockMinus(
        Sale $sale,
        int $branchId,
        Medicine $medicine,
        array $item,
        User $actor,
        float $remainingBaseQuantity,
        float $conversionFactor,
        mixed $unitId,
        float $unitPrice,
        float $discountPercent
    ): array {
        $batchNumber = $this->inventoryEngine->stockMinusBatchNumber();
        $expiredAt = $this->inventoryEngine->stockMinusExpiredAt();
        $unitQuantity = round($remainingBaseQuantity / max($conversionFactor, 0.000001), 2);
        $stock = $this->inventoryEngine->decrease([
            'branch_id' => $branchId,
            'medicine_id' => $medicine->id,
            'batch_number' => $batchNumber,
            'expired_at' => $expiredAt,
            'received_at' => now()->toDateString(),
            'quantity' => $remainingBaseQuantity,
            'reference_number' => $sale->sale_number,
            'notes' => trim(($item['notes'] ?? '').' Stock minus sesuai policy.'),
            'unit_id' => $unitId,
            'unit_quantity' => -$unitQuantity,
            'conversion_factor' => $conversionFactor,
        ], StockMovementType::Sale, $actor, true);

        $line = $this->lineTotals($medicine, $unitQuantity, $unitPrice, $discountPercent);
        $sale->items()->create([
            'medicine_id' => $medicine->id,
            'unit_id' => $unitId,
            'medicine_stock_id' => $stock->id,
            'prescription_item_id' => $item['prescription_item_id'] ?? null,
            'batch_number' => $stock->batch_number,
            'expired_at' => $stock->expired_at,
            'quantity' => $unitQuantity,
            'conversion_factor' => $conversionFactor,
            'base_quantity' => $remainingBaseQuantity,
            'unit_price' => $unitPrice,
            'discount_percent' => $discountPercent,
            'discount_amount' => $line['discount_amount'],
            'tax_base' => $line['tax_base'],
            'tax_percent' => $line['tax_percent'],
            'tax_mode' => $line['tax_mode'],
            'tax_amount' => $line['tax_amount'],
            'line_total' => $line['line_total'],
            'notes' => trim(($item['notes'] ?? '').' Stock minus sesuai policy.'),
        ]);

        return $line;
    }

    /**
     * @return array{subtotal: float, discount_amount: float, tax_base: float, tax_percent: float, tax_mode: string, tax_amount: float, line_total: float}
     */
    private function lineTotals(Medicine $medicine, float $quantity, float $unitPrice, float $discountPercent): array
    {
        $subtotal = round($quantity * $unitPrice, 2);
        $discountAmount = round($subtotal * $discountPercent / 100, 2);
        $tax = $this->taxEngine->saleLine($medicine, $subtotal - $discountAmount);

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'tax_base' => $tax['tax_base'],
            'tax_percent' => $tax['tax_percent'],
            'tax_mode' => $tax['tax_mode'],
            'tax_amount' => $tax['tax_amount'],
            'line_total' => $tax['line_total'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $payments
     * @return array<int, array{payment_method: SalePaymentMethod, amount: float, reference_number: string|null, notes: string|null}>
     */
    private function paymentRows(SalePaymentMethod $paymentMethod, array $payments, float $paidAmount): array
    {
        if ($paymentMethod !== SalePaymentMethod::Mixed) {
            if ($paymentMethod === SalePaymentMethod::Credit || $paidAmount <= 0) {
                return [];
            }

            return [[
                'payment_method' => $paymentMethod,
                'amount' => $paidAmount,
                'reference_number' => null,
                'notes' => null,
            ]];
        }

        $rows = collect($payments)
            ->map(function (array $payment): array {
                $method = SalePaymentMethod::from($payment['payment_method']);

                if (in_array($method, [SalePaymentMethod::Mixed, SalePaymentMethod::Credit], true)) {
                    throw ValidationException::withMessages([
                        'payments' => 'Pembayaran campuran hanya boleh memakai metode tunai, QRIS, transfer, debit, atau kartu kredit.',
                    ]);
                }

                return [
                    'payment_method' => $method,
                    'amount' => round((float) $payment['amount'], 2),
                    'reference_number' => $payment['reference_number'] ?? null,
                    'notes' => $payment['notes'] ?? null,
                ];
            })
            ->filter(fn (array $payment): bool => $payment['amount'] > 0)
            ->values()
            ->all();

        if (count($rows) < 2) {
            throw ValidationException::withMessages([
                'payments' => 'Pembayaran campuran wajib memiliki minimal dua metode pembayaran.',
            ]);
        }

        return $rows;
    }

    /**
     * @param  array<int, array{payment_method: SalePaymentMethod, amount: float, reference_number: string|null, notes: string|null}>  $payments
     */
    private function replacePayments(Sale $sale, array $payments): void
    {
        $sale->payments()->delete();

        foreach ($payments as $payment) {
            $sale->payments()->create([
                'payment_method' => $payment['payment_method'],
                'amount' => $payment['amount'],
                'reference_number' => $payment['reference_number'],
                'notes' => $payment['notes'],
            ]);
        }
    }

    /**
     * @param  array<int, array{payment_method: SalePaymentMethod, amount: float, reference_number: string|null, notes: string|null}>  $payments
     */
    private function cashExpectedAmount(SalePaymentMethod $paymentMethod, array $payments, float $grandTotal, float $paidAmount): float
    {
        if ($paymentMethod === SalePaymentMethod::Cash) {
            return $grandTotal;
        }

        if ($paymentMethod === SalePaymentMethod::Credit) {
            return min($paidAmount, $grandTotal);
        }

        if ($paymentMethod !== SalePaymentMethod::Mixed) {
            return 0;
        }

        $cashAmount = collect($payments)
            ->filter(fn (array $payment): bool => $payment['payment_method'] === SalePaymentMethod::Cash)
            ->sum('amount');
        $changeAmount = max(round($paidAmount - $grandTotal, 2), 0);

        return max(round((float) $cashAmount - $changeAmount, 2), 0);
    }

    private function cashExpectedAmountForSale(Sale $sale): float
    {
        if (! in_array($sale->payment_method, [SalePaymentMethod::Cash, SalePaymentMethod::Mixed, SalePaymentMethod::Credit], true)) {
            return 0;
        }

        if ($sale->payment_method === SalePaymentMethod::Cash) {
            return (float) $sale->grand_total;
        }

        if ($sale->payment_method === SalePaymentMethod::Credit) {
            return min((float) $sale->paid_amount, (float) $sale->grand_total);
        }

        /** @var Collection<int, SalePayment> $payments */
        $payments = $sale->payments()->get();

        if ($payments->isEmpty()) {
            return (float) $sale->grand_total;
        }

        $cashAmount = $payments
            ->filter(fn (SalePayment $payment): bool => $payment->payment_method === SalePaymentMethod::Cash)
            ->sum(fn (SalePayment $payment): float => (float) $payment->amount);

        return max(round($cashAmount - (float) $sale->change_amount, 2), 0);
    }

    private function increaseExpectedCash(?CashSession $cashSession, float $amount): void
    {
        if ($cashSession === null || $amount <= 0) {
            return;
        }

        $cashSession->fill([
            'expected_cash' => round((float) $cashSession->expected_cash + $amount, 2),
        ])->save();
    }

    private function decreaseExpectedCash(?CashSession $cashSession, float $amount): void
    {
        if ($cashSession === null || $cashSession->status !== CashSessionStatus::Open || $amount <= 0) {
            return;
        }

        $cashSession->fill([
            'expected_cash' => max(round((float) $cashSession->expected_cash - $amount, 2), 0),
        ])->save();
    }

    private function authorizeSaleMutation(User $actor, mixed $branchId, bool $approvalContext = false): void
    {
        $actor->authorizeBranch($branchId);

        $allowed = $approvalContext
            ? $actor->hasAnyPermission(['sales.approve', 'stocks.approve'])
            : $actor->hasPermission('sales.create');

        if (! $allowed) {
            throw new AuthorizationException('User tidak memiliki izin untuk memproses penjualan.');
        }
    }
}
