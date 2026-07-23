<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\CashSessionStatus;
use App\Enums\MedicineStatus;
use App\Enums\PatientStatus;
use App\Enums\PrescriptionStatus;
use App\Enums\ProductType;
use App\Enums\SalePaymentMethod;
use App\Enums\SaleStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sale\StoreSaleRequest;
use App\Http\Requests\Sale\VoidSaleRequest;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\CustomerType;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineUnit;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\Promotion;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\PolicyEngine;
use App\Services\Foundation\PricingEngine;
use App\Services\Foundation\TaxEngine;
use App\Services\Master\SaleService;
use App\Services\Policy\Pricing\PricingConfiguration;
use App\Services\Printing\ReceiptService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class SaleController extends Controller
{
    public function __construct(
        private readonly TaxEngine $taxEngine,
        private readonly InventoryEngine $inventoryEngine
    ) {}

    public function index(
        ReceiptService $receiptService,
        PricingEngine $pricingEngine,
        PolicyEngine $policyEngine,
        PricingConfiguration $pricingConfiguration
    ): View
    {
        Gate::authorize('viewAny', Sale::class);

        $customerTypes = CustomerType::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'default_discount_percent']);
        $quarantineWarehouseIds = $this->inventoryEngine->quarantineWarehouseIds();
        $medicines = Medicine::query()
            ->with([
                'category:id,code,name',
                'group:id,name,requires_prescription',
                'unit:id,name,symbol',
                'baseUnit:id,name,symbol',
                'sellingUnit:id,name,symbol',
                'unitConversions' => fn ($query) => $query
                    ->where('status', MedicineStatus::Active->value)
                    ->select(['id', 'medicine_id', 'unit_id', 'base_unit_id', 'conversion_factor', 'status']),
                'prices:id,medicine_id,customer_type_id,price,discount_percent,is_active',
                'stocks' => fn ($query) => $query
                    ->where('quantity', '>', 0)
                    ->when($quarantineWarehouseIds !== [], function ($query) use ($quarantineWarehouseIds): void {
                        $query->where(function ($scope) use ($quarantineWarehouseIds): void {
                            $scope->whereNull('warehouse_id')->orWhereNotIn('warehouse_id', $quarantineWarehouseIds);
                        });
                    })
                    ->orderByRaw('expired_at is null')
                    ->orderBy('expired_at')
                    ->orderBy('id'),
            ])
            ->where('status', MedicineStatus::Active)
            ->orderBy('name')
            ->get([
                'id',
                'barcode',
                'internal_barcode',
                'manufacturer_barcode',
                'code',
                'name',
                'product_type',
                'brand',
                'classification',
                'medicine_category_id',
                'medicine_group_id',
                'medicine_unit_id',
                'base_unit_id',
                'selling_unit_id',
                'selling_price',
                'tax_class',
                'minimum_stock',
                'allow_fraction_sale',
                'requires_prescription',
            ]);
        $topSellerIds = SaleItem::query()
            ->selectRaw('medicine_id, SUM(quantity) as sold_quantity')
            ->whereNotNull('medicine_id')
            ->groupBy('medicine_id')
            ->orderByDesc('sold_quantity')
            ->limit(30)
            ->pluck('medicine_id')
            ->map(fn ($id): int => (int) $id);
        $latestIds = $medicines->sortByDesc('id')->take(30)->pluck('id')->map(fn ($id): int => (int) $id);
        $fallbackFavoriteIds = $medicines->take(12)->pluck('id')->map(fn ($id): int => (int) $id);
        $favoriteIds = $topSellerIds->isNotEmpty() ? $topSellerIds : $fallbackFavoriteIds;

        return view('master.sales.index', [
            'statuses' => SaleStatus::cases(),
            'paymentMethods' => SalePaymentMethod::cases(),
            'productTypes' => ProductType::cases(),
            'customerTypes' => $customerTypes,
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'patients' => Patient::query()
                ->where('status', PatientStatus::Active)
                ->orderBy('name')
                ->get(['id', 'patient_number', 'name', 'phone']),
            'prescriptions' => Prescription::query()
                ->with('patient:id,patient_number,name')
                ->where('status', PrescriptionStatus::Verified)
                ->latest('prescription_date')
                ->limit(200)
                ->get(['id', 'branch_id', 'patient_id', 'prescription_number', 'prescription_date']),
            'cashSessions' => CashSession::query()
                ->with(['branch:id,code,name', 'shiftSession.shift:id,name,code'])
                ->where('status', CashSessionStatus::Open)
                ->latest('id')
                ->get(['id', 'branch_id', 'shift_session_id', 'cash_date', 'status']),
            'promotions' => Promotion::query()
                ->where('is_active', true)
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>=', now())
                ->orderBy('name')
                ->get(['id', 'branch_id', 'code', 'name', 'type', 'discount_percent', 'discount_amount']),
            'categories' => MedicineCategory::query()
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'medicines' => $medicines,
            'productCards' => $this->productCards($medicines, $favoriteIds, $latestIds, $topSellerIds, $customerTypes, $pricingEngine),
            'units' => MedicineUnit::query()
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'symbol']),
            'printConfig' => $receiptService->clientConfig(),
            'stockMinusPolicy' => $policyEngine->stockMinusPolicy(),
            'prescriptionPolicy' => $policyEngine->prescriptionPolicy(),
            'salesDiscountEnabled' => $policyEngine->bool('enable_sales_discount', true),
            'pricingPolicyStatus' => [
                'enabled' => $pricingConfiguration->version(now()->toImmutable())->enabled,
                'approval_thresholds_configured' => $pricingConfiguration->approvalThresholds() !== [],
                'maximum_discount_percent' => $pricingConfiguration->maximumDiscountPercent(),
                'near_expiry_tiers_configured' => $pricingConfiguration->nearExpiryTiers() !== [],
            ],
        ]);
    }

    public function datatable(Request $request, SaleService $saleService): JsonResponse
    {
        Gate::authorize('viewAny', Sale::class);

        return DataTables::eloquent($saleService->query(
            $request->string('status')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('payment_method')->toString()
        ))
            ->addColumn('sale_date_label', fn (Sale $sale): string => $this->dateTimeValue($sale->sale_date))
            ->addColumn('branch_name', fn (Sale $sale): string => $sale->branch?->name ?? '-')
            ->addColumn('patient_name', fn (Sale $sale): string => $sale->patient?->name ?? '-')
            ->addColumn('prescription_number', fn (Sale $sale): string => $sale->prescription?->prescription_number ?? '-')
            ->addColumn('cashier_name', fn (Sale $sale): string => $sale->cashier?->name ?? '-')
            ->addColumn('payment_method_label', fn (Sale $sale): string => $sale->payment_method->label())
            ->addColumn('subtotal_label', fn (Sale $sale): string => $this->money($sale->subtotal))
            ->addColumn('discount_total_label', fn (Sale $sale): string => $this->money($sale->discount_total))
            ->addColumn('tax_total_label', fn (Sale $sale): string => $this->money($sale->tax_total))
            ->addColumn('grand_total_label', fn (Sale $sale): string => $this->money($sale->grand_total))
            ->addColumn('paid_amount_label', fn (Sale $sale): string => $this->money($sale->paid_amount))
            ->addColumn('change_amount_label', fn (Sale $sale): string => $this->money($sale->change_amount))
            ->addColumn('status_label', fn (Sale $sale): string => $sale->status->label())
            ->addColumn('can_void', fn (Sale $sale): bool => $sale->isPaid() && $request->user()->can('delete', $sale))
            ->toJson();
    }

    public function taxPreview(Request $request, PolicyEngine $policyEngine): JsonResponse
    {
        Gate::authorize('viewAny', Sale::class);

        $validated = $request->validate([
            'promotion_id' => ['nullable', 'integer', 'exists:promotions,id'],
            'items' => ['nullable', 'array'],
            'items.*.row_index' => ['required_with:items', 'integer', 'min:0'],
            'items.*.medicine_id' => ['nullable', 'integer', Rule::exists('medicines', 'id')->where('status', MedicineStatus::Active->value)->whereNull('deleted_at')],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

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
            $tax = $medicine instanceof Medicine
                ? $this->taxEngine->saleLine($medicine, $amountAfterDiscount)
                : $this->taxEngine->calculate($amountAfterDiscount, 0, TaxEngine::MODE_NONE);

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
                'tax_info' => $tax['tax_mode'] === TaxEngine::MODE_NONE ? 'Tidak Dikenakan Pajak' : 'PPN '.number($tax['tax_percent'], 2).'% - '.$this->taxModeLabel($tax['tax_mode']),
            ];
        }

        $promotion = filled($validated['promotion_id'] ?? null)
            ? Promotion::query()->find((int) $validated['promotion_id'])
            : null;
        $promoDiscount = $this->promotionDiscount($promotion, $totals['item_total']);
        $rawGrandTotal = max(round($totals['item_total'] - $promoDiscount, 2), 0);
        $grandTotal = $this->roundTransactionTotal($rawGrandTotal, $policyEngine);
        $roundingAmount = round($grandTotal - $rawGrandTotal, 2);
        $discountTotal = round($totals['discount_total'] + $promoDiscount, 2);

        return response()->json([
            'data' => [
                'items' => $lines,
                'item_count' => count($lines),
                'total_qty' => round($totals['total_qty'], 2),
                'total_qty_label' => number($totals['total_qty'], 2),
                'subtotal' => round($totals['subtotal'], 2),
                'subtotal_label' => $this->money($totals['subtotal']),
                'line_discount_total' => round($totals['discount_total'], 2),
                'line_discount_total_label' => $this->money($totals['discount_total']),
                'promo_discount_amount' => $promoDiscount,
                'promo_discount_amount_label' => $this->money($promoDiscount),
                'discount_total' => $discountTotal,
                'discount_total_label' => $this->money($discountTotal),
                'tax_base_total' => round($totals['tax_base_total'], 4),
                'tax_base_total_label' => $this->money($totals['tax_base_total']),
                'tax_total' => round($totals['tax_total'], 4),
                'tax_total_label' => $this->money($totals['tax_total']),
                'item_total' => round($totals['item_total'], 2),
                'item_total_label' => $this->money($totals['item_total']),
                'raw_grand_total' => $rawGrandTotal,
                'raw_grand_total_label' => $this->money($rawGrandTotal),
                'rounding_amount' => $roundingAmount,
                'rounding_amount_label' => $this->money($roundingAmount),
                'rounding_policy' => $policyEngine->transactionRoundingPolicy(),
                'grand_total' => $grandTotal,
                'grand_total_label' => $this->money($grandTotal),
            ],
        ]);
    }

    public function store(StoreSaleRequest $request, SaleService $saleService): JsonResponse
    {
        $approval = $saleService->requestApprovalIfNeeded($request->validated(), $request->user());

        if ($approval !== null) {
            return response()->json([
                'message' => 'Penjualan menunggu approval.',
                'approval_status' => 'pending',
                'data' => $this->approvalPayload($approval),
            ], 202);
        }

        $sale = $saleService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Penjualan berhasil disimpan.',
            'data' => $this->payload($sale),
        ], 201);
    }

    public function approvePendingSale(Request $request, ApprovalRequest $approvalRequest, SaleService $saleService): JsonResponse
    {
        Gate::authorize('permission', $approvalRequest->module === 'inventory' ? 'stocks.approve' : 'sales.approve');

        $validated = $request->validate([
            'approval_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $sale = $saleService->approveSaleRequest($approvalRequest, $request->user(), $validated['approval_notes'] ?? null);

        return response()->json([
            'message' => 'Approval penjualan berhasil diproses.',
            'data' => $this->payload($sale),
        ]);
    }

    public function show(Sale $sale): JsonResponse
    {
        Gate::authorize('view', $sale);

        return response()->json([
            'data' => $this->payload($sale->load(['branch', 'patient', 'customerType', 'prescription', 'promotion', 'cashSession', 'cashier', 'voider', 'payments', 'items.medicine.unit', 'items.unit', 'items.stock'])),
        ]);
    }

    public function destroy(VoidSaleRequest $request, Sale $sale, SaleService $saleService): JsonResponse
    {
        $sale = $saleService->void($sale, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Penjualan berhasil dibatalkan dan stok dikembalikan.',
            'data' => $this->payload($sale),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Sale $sale): array
    {
        return [
            'id' => $sale->id,
            'branch_id' => $sale->branch_id,
            'branch_name' => $sale->branch?->name,
            'branch_code' => $sale->branch?->code,
            'patient_id' => $sale->patient_id,
            'patient_number' => $sale->patient?->patient_number,
            'patient_name' => $sale->patient?->name,
            'patient_phone' => $sale->patient?->phone,
            'customer_type_id' => $sale->customer_type_id,
            'customer_type_name' => $sale->customerType?->name,
            'prescription_id' => $sale->prescription_id,
            'prescription_number' => $sale->prescription?->prescription_number,
            'promotion_id' => $sale->promotion_id,
            'promotion_code' => $sale->promotion?->code,
            'promotion_name' => $sale->promotion?->name,
            'cash_session_id' => $sale->cash_session_id,
            'cashier_name' => $sale->cashier?->name,
            'voided_by_name' => $sale->voider?->name,
            'sale_number' => $sale->sale_number,
            'sale_date' => $sale->sale_date?->format('Y-m-d\TH:i'),
            'sale_date_label' => $this->dateTimeValue($sale->sale_date),
            'payment_method' => $sale->payment_method->value,
            'payment_method_label' => $sale->payment_method->label(),
            'payment_breakdown' => $sale->payments->isNotEmpty()
                ? $sale->payments->map(fn ($payment): string => $payment->payment_method->label().' '.$this->money($payment->amount))->implode(', ')
                : $sale->payment_method->label(),
            'subtotal' => $sale->subtotal,
            'subtotal_label' => $this->money($sale->subtotal),
            'discount_total' => $sale->discount_total,
            'discount_total_label' => $this->money($sale->discount_total),
            'promo_discount_amount' => $sale->promo_discount_amount,
            'promo_discount_amount_label' => $this->money($sale->promo_discount_amount),
            'discount_breakdown' => $this->discountBreakdown($sale),
            'tax_total' => $sale->tax_total,
            'tax_total_label' => $this->money($sale->tax_total),
            'rounding_amount' => $this->saleRoundingAmount($sale),
            'rounding_amount_label' => $this->money($this->saleRoundingAmount($sale)),
            'grand_total' => $sale->grand_total,
            'grand_total_label' => $this->money($sale->grand_total),
            'paid_amount' => $sale->paid_amount,
            'paid_amount_label' => $this->money($sale->paid_amount),
            'change_amount' => $sale->change_amount,
            'change_amount_label' => $this->money($sale->change_amount),
            'status' => $sale->status->value,
            'status_label' => $sale->status->label(),
            'voided_at' => $this->dateTimeValue($sale->voided_at),
            'notes' => $sale->notes,
            'void_notes' => $sale->void_notes,
            'payments' => $sale->payments->map(fn ($payment): array => [
                'id' => $payment->id,
                'payment_method' => $payment->payment_method->value,
                'payment_method_label' => $payment->payment_method->label(),
                'amount' => $payment->amount,
                'amount_label' => $this->money($payment->amount),
                'reference_number' => $payment->reference_number,
                'notes' => $payment->notes,
            ])->values(),
            'items' => $sale->items->map(fn (SaleItem $item): array => [
                'id' => $item->id,
                'medicine_id' => $item->medicine_id,
                'medicine_name' => $item->medicine?->name,
                'medicine_barcode' => $item->medicine?->barcode,
                'unit_id' => $item->unit_id,
                'unit_symbol' => $item->unit?->symbol ?? $item->medicine?->unit?->symbol,
                'conversion_factor' => $item->conversion_factor,
                'base_quantity' => $item->base_quantity,
                'medicine_stock_id' => $item->medicine_stock_id,
                'batch_number' => $item->batch_number,
                'expired_at' => $item->expired_at?->toDateString(),
                'expired_at_label' => date_id($item->expired_at),
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'unit_price_label' => $this->money($item->unit_price),
                'discount_percent' => $item->discount_percent,
                'discount_amount' => $item->discount_amount,
                'discount_amount_label' => $this->money($item->discount_amount),
                'tax_base' => $item->tax_base,
                'tax_base_label' => $this->money($item->tax_base),
                'tax_percent' => $item->tax_percent,
                'tax_mode' => $item->tax_mode,
                'tax_amount_label' => $this->money($item->tax_amount),
                'line_total' => $item->line_total,
                'line_total_label' => $this->money($item->line_total),
                'notes' => $item->notes,
            ])->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function approvalPayload(ApprovalRequest $approval): array
    {
        return [
            'id' => $approval->id,
            'module' => $approval->module,
            'action' => $approval->action,
            'status' => $approval->status,
            'reason' => $approval->reason,
        ];
    }

    private function money(mixed $value): string
    {
        return currency($value);
    }

    /**
     * @return list<array{type: string, label: string, amount: float, amount_label: string}>
     */
    private function discountBreakdown(Sale $sale): array
    {
        $breakdown = [];
        $manualDiscount = round((float) $sale->items->sum(fn (SaleItem $item): float => (float) $item->discount_amount), 2);

        if ($manualDiscount > 0) {
            $breakdown[] = [
                'type' => 'manual',
                'label' => 'Diskon Manual Item',
                'amount' => $manualDiscount,
                'amount_label' => $this->money($manualDiscount),
            ];
        }

        $customerTypeDiscount = round($sale->items->sum(function (SaleItem $item): float {
            $regularPrice = (float) ($item->medicine?->selling_price ?? 0);
            $unitPrice = (float) $item->unit_price;

            if ($regularPrice <= 0 || $unitPrice >= $regularPrice) {
                return 0.0;
            }

            return ($regularPrice - $unitPrice) * (float) $item->quantity;
        }), 2);

        if ($customerTypeDiscount > 0) {
            $breakdown[] = [
                'type' => 'customer_type',
                'label' => 'Diskon Customer Type'.($sale->customerType?->name ? ' - '.$sale->customerType->name : ''),
                'amount' => $customerTypeDiscount,
                'amount_label' => $this->money($customerTypeDiscount),
            ];
        }

        $promoDiscount = round((float) $sale->promo_discount_amount, 2);
        if ($promoDiscount > 0) {
            $breakdown[] = [
                'type' => 'promo',
                'label' => 'Promo'.($sale->promotion?->name ? ' - '.$sale->promotion->name : ''),
                'amount' => $promoDiscount,
                'amount_label' => $this->money($promoDiscount),
            ];
        }

        return $breakdown;
    }

    private function saleRoundingAmount(Sale $sale): float
    {
        $beforeRounding = max(round((float) $sale->subtotal + (float) $sale->tax_total - (float) $sale->discount_total, 2), 0);

        return round((float) $sale->grand_total - $beforeRounding, 2);
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return datetime_id($value);
        }

        return '-';
    }

    private function promotionDiscount(?Promotion $promotion, float $total): float
    {
        if (! $promotion instanceof Promotion || ! $promotion->is_active) {
            return 0.0;
        }

        return match ($promotion->type->value) {
            'percent' => round($total * ((float) $promotion->discount_percent / 100), 2),
            'nominal' => min(round((float) $promotion->discount_amount, 2), round($total, 2)),
            default => 0.0,
        };
    }

    private function roundTransactionTotal(float $amount, PolicyEngine $policyEngine): float
    {
        $policy = $policyEngine->transactionRoundingPolicy();
        if ($policy === 'none') {
            return round($amount, 2);
        }

        $block = (float) str_replace('nearest_', '', $policy);
        if ($block <= 0) {
            return round($amount, 2);
        }

        return round(round($amount / $block) * $block, 2);
    }

    private function taxModeLabel(?string $mode): string
    {
        return match ($mode) {
            TaxEngine::MODE_INCLUDE => 'Include Tax',
            TaxEngine::MODE_EXCLUDE => 'Exclude Tax',
            default => 'Non Tax',
        };
    }

    private function productCards($medicines, $favoriteIds, $latestIds, $topSellerIds, $customerTypes, PricingEngine $pricingEngine)
    {
        return $medicines->map(function (Medicine $medicine) use ($favoriteIds, $latestIds, $topSellerIds, $customerTypes, $pricingEngine): array {
            $usableStocks = $medicine->stocks->filter(fn ($stock): bool => ! $stock->isExpired());
            $expiredStocks = $medicine->stocks->filter(fn ($stock): bool => $stock->isExpired());
            $activeBatch = $usableStocks->first();
            $stockTotalBase = round((float) $usableStocks->sum(fn ($stock): float => (float) $stock->quantity), 2);
            $expiredTotalBase = round((float) $expiredStocks->sum(fn ($stock): float => (float) $stock->quantity), 2);
            $sellingUnitId = (int) ($medicine->selling_unit_id ?: $medicine->medicine_unit_id);
            $baseUnitId = (int) ($medicine->base_unit_id ?: $medicine->medicine_unit_id);
            $sellingConversion = $sellingUnitId !== $baseUnitId
                ? $medicine->unitConversions->firstWhere('unit_id', $sellingUnitId)
                : null;
            $sellingFactor = max((float) ($sellingConversion?->conversion_factor ?? 1), 0.000001);
            $stockTotal = round($stockTotalBase / $sellingFactor, 2);
            $expiredTotal = round($expiredTotalBase / $sellingFactor, 2);
            $productType = $medicine->product_type ?? ProductType::Medicine;
            $prescriptionRequired = $productType === ProductType::Medicine
                && ((bool) $medicine->group?->requires_prescription || (bool) $medicine->requires_prescription);
            $customerPriceRules = $customerTypes
                ->mapWithKeys(fn (CustomerType $type): array => [
                    (string) $type->id => $this->customerPriceRule($medicine, $type, $pricingEngine),
                ])
                ->all();
            $customerPrices = collect($customerPriceRules)
                ->mapWithKeys(fn (array $rule, string|int $id): array => [(string) $id => $rule['final_price']])
                ->all();

            return [
                'id' => $medicine->id,
                'code' => $medicine->code,
                'barcode' => $medicine->barcode,
                'internal_barcode' => $medicine->internal_barcode,
                'manufacturer_barcode' => $medicine->manufacturer_barcode,
                'name' => $medicine->name,
                'brand' => $medicine->brand,
                'product_type' => $productType->value,
                'product_type_label' => $productType->label(),
                'category_id' => $medicine->medicine_category_id,
                'category_name' => $medicine->category?->name,
                'classification' => $medicine->classification,
                'classification_label' => config('pharmacy.product_classifications.'.$medicine->classification, $medicine->classification ?: '-'),
                'requires_prescription' => $prescriptionRequired,
                'group_requires_prescription' => $prescriptionRequired,
                'allow_fraction_sale' => (bool) $medicine->allow_fraction_sale,
                'unit_id' => $medicine->selling_unit_id ?: $medicine->medicine_unit_id,
                'unit_name' => $medicine->sellingUnit?->name ?? $medicine->unit?->name,
                'unit_symbol' => $medicine->sellingUnit?->symbol ?? $medicine->unit?->symbol,
                'price' => (float) $medicine->selling_price,
                'customer_prices' => $customerPrices,
                'customer_price_rules' => $customerPriceRules,
                'tax_percent' => $this->taxEngine->salesTaxPercentFor($medicine),
                'tax_mode' => $this->taxEngine->salesTaxModeFor($medicine),
                'tax_class' => $medicine->tax_class?->value,
                'tax_class_label' => $medicine->tax_class?->label(),
                'stock_total' => $stockTotal,
                'stock_label' => number($stockTotal, 2),
                'stock_total_base' => $stockTotalBase,
                'stock_conversion_factor' => $sellingFactor,
                'expired_stock_total' => $expiredTotal,
                'batch_number' => $activeBatch?->batch_number,
                'expired_at' => $activeBatch?->expired_at?->toDateString(),
                'expired_at_label' => $activeBatch?->expired_at ? date_id($activeBatch->expired_at) : null,
                'is_favorite' => $favoriteIds->contains((int) $medicine->id),
                'is_latest' => $latestIds->contains((int) $medicine->id),
                'is_top_seller' => $topSellerIds->contains((int) $medicine->id),
                'is_free_medicine' => $productType === ProductType::Medicine && ! $prescriptionRequired,
                'warnings' => [
                    'out_of_stock' => $stockTotal <= 0,
                    'expired_only' => $stockTotal <= 0 && $expiredTotal > 0,
                    'missing_price' => (float) $medicine->selling_price <= 0,
                ],
            ];
        })->values();
    }

    private function customerPriceRule(Medicine $medicine, CustomerType $customerType, PricingEngine $pricingEngine): array
    {
        $basePrice = (float) $medicine->selling_price;
        $finalPrice = $pricingEngine->sellingPriceFor($medicine, $customerType);
        $activePrice = $medicine->prices
            ->where('customer_type_id', $customerType->id)
            ->where('is_active', true)
            ->first();
        $discountAmount = max(round($basePrice - $finalPrice, 2), 0);
        $discountPercent = $basePrice > 0 ? round(($discountAmount / $basePrice) * 100, 2) : 0.0;

        return [
            'customer_type_id' => $customerType->id,
            'customer_type_name' => $customerType->name,
            'base_price' => $basePrice,
            'final_price' => $finalPrice,
            'discount_percent' => $activePrice?->price !== null ? $discountPercent : (float) ($activePrice?->discount_percent ?? $customerType->default_discount_percent ?? $discountPercent),
            'discount_amount' => $discountAmount,
            'source' => $activePrice?->price !== null ? 'Harga khusus customer type' : 'Diskon default customer type',
        ];
    }
}
