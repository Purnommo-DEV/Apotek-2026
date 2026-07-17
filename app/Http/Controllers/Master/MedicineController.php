<?php

namespace App\Http\Controllers\Master;

use App\Enums\MedicineStatus;
use App\Enums\ProductType;
use App\Enums\PurchaseStatus;
use App\Enums\TaxClass;
use App\Http\Controllers\Controller;
use App\Http\Requests\Medicine\SimulateMedicinePricingRequest;
use App\Http\Requests\Medicine\StoreMedicineRequest;
use App\Http\Requests\Medicine\UpdateMedicineRequest;
use App\Models\DosageForm;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineUnit;
use App\Models\ProductPriceHistory;
use App\Models\PurchaseOrderItem;
use App\Services\Foundation\CostReferenceEngine;
use App\Services\Foundation\PolicyEngine;
use App\Services\Foundation\PricingEngine;
use App\Services\Master\MedicineService;
use App\Services\Master\MedicineSupportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class MedicineController extends Controller
{
    public function __construct(
        private readonly CostReferenceEngine $costReferenceEngine,
        private readonly PricingEngine $pricingEngine,
        private readonly PolicyEngine $policyEngine
    ) {}

    public function index(MedicineSupportService $medicineSupportService): View
    {
        Gate::authorize('viewAny', Medicine::class);

        return view('master.medicines.index', [
            'statuses' => MedicineStatus::cases(),
            'productTypes' => ProductType::cases(),
            'taxClasses' => TaxClass::cases(),
            'classifications' => config('pharmacy.product_classifications', []),
            'supportDefinitions' => $medicineSupportService->definitions(),
            'categories' => $this->activeOptions(MedicineCategory::class),
            'groups' => $this->activeOptions(MedicineGroup::class),
            'dosageForms' => $this->activeOptions(DosageForm::class),
            'units' => $this->activeOptions(MedicineUnit::class),
            'manufacturers' => $this->activeOptions(MedicineManufacturer::class),
            'pricingConfig' => $this->pricingConfig(),
        ]);
    }

    public function datatable(Request $request, MedicineService $medicineService): JsonResponse
    {
        Gate::authorize('viewAny', Medicine::class);

        return DataTables::eloquent($medicineService->query(
            $request->string('status')->toString(),
            $request->string('category_id')->toString(),
            $request->string('group_id')->toString()
        ))
            ->addColumn('status_label', fn (Medicine $medicine): string => $medicine->status->label())
            ->addColumn('product_type_label', fn (Medicine $medicine): string => $medicine->product_type?->label() ?? ProductType::Medicine->label())
            ->addColumn('classification_label', fn (Medicine $medicine): string => config('pharmacy.product_classifications.'.$medicine->classification, $medicine->classification ?: '-'))
            ->addColumn('category_name', fn (Medicine $medicine): string => $medicine->category?->name ?? '-')
            ->addColumn('group_name', fn (Medicine $medicine): string => $medicine->group?->name ?? '-')
            ->addColumn('dosage_form_name', fn (Medicine $medicine): string => $medicine->dosageForm?->name ?? '-')
            ->addColumn('unit_name', fn (Medicine $medicine): string => $medicine->unit?->name ?? '-')
            ->addColumn('manufacturer_name', fn (Medicine $medicine): string => $medicine->manufacturer?->name ?? '-')
            ->addColumn('cost_reference_label', fn (Medicine $medicine): string => $this->costReferenceColumn($medicine))
            ->addColumn('purchase_price_label', fn (Medicine $medicine): string => $this->lastPurchaseColumn($medicine))
            ->addColumn('last_purchase_price_label', fn (Medicine $medicine): string => currency($this->latestPurchaseHistory($medicine)?->new_purchase_price ?? 0))
            ->addColumn('selling_price_label', fn (Medicine $medicine): string => currency($medicine->selling_price))
            ->addColumn('requires_prescription', fn (Medicine $medicine): bool => ($medicine->product_type ?? ProductType::Medicine) === ProductType::Medicine
                && ((bool) $medicine->requires_prescription || (bool) $medicine->group?->requires_prescription))
            ->addColumn('can_edit', fn (Medicine $medicine): bool => $request->user()->can('update', $medicine))
            ->addColumn('can_delete', fn (Medicine $medicine): bool => $request->user()->can('delete', $medicine))
            ->rawColumns(['cost_reference_label', 'purchase_price_label'])
            ->toJson();
    }

    public function store(StoreMedicineRequest $request, MedicineService $medicineService): JsonResponse
    {
        $medicine = $medicineService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Produk berhasil ditambahkan.',
            'data' => $this->payload($medicine),
        ], 201);
    }

    public function show(Medicine $medicine): JsonResponse
    {
        Gate::authorize('view', $medicine);

        return response()->json([
            'data' => $this->payload($medicine->load(['category', 'group', 'dosageForm', 'unit', 'baseUnit', 'purchaseUnit', 'sellingUnit', 'manufacturer', 'unitConversions.unit'])),
        ]);
    }

    public function purchaseHistory(Medicine $medicine): JsonResponse
    {
        Gate::authorize('view', $medicine);

        $history = $this->purchaseHistoryQuery($medicine)
            ->limit(50)
            ->get()
            ->map(fn (PurchaseOrderItem $item): array => $this->purchaseHistoryPayload($item))
            ->values();

        return response()->json([
            'data' => [
                'latest' => $history->first(),
                'history' => $history,
            ],
        ]);
    }

    public function simulatePricing(SimulateMedicinePricingRequest $request): JsonResponse
    {
        $data = $request->validated();
        $medicine = isset($data['medicine_id'])
            ? Medicine::query()->findOrFail((int) $data['medicine_id'])
            : new Medicine;

        $classification = (string) ($data['classification'] ?? $medicine->classification ?? 'produk_lainnya');
        $existingTaxClass = $medicine->tax_class instanceof TaxClass
            ? $medicine->tax_class->value
            : (is_string($medicine->tax_class) ? $medicine->tax_class : TaxClass::Taxable->value);
        $taxClass = TaxClass::tryFrom((string) ($data['tax_class'] ?? $existingTaxClass))
            ?? TaxClass::Taxable;
        $marginMode = $this->marginMode((string) ($data['margin_mode'] ?? $medicine->margin_mode ?? 'auto'));

        $medicine->forceFill([
            'classification' => $classification,
            'tax_class' => $taxClass,
            'manual_cost_reference' => $data['manual_cost_reference'] ?? $medicine->manual_cost_reference,
            'margin_percent' => $data['margin_percent'] ?? $medicine->margin_percent ?? 0,
            'margin_mode' => $marginMode,
        ]);

        $costReference = $this->simulationCostReference($medicine, $data);
        $marginValue = $marginMode === 'override'
            ? (float) ($data['margin_percent'] ?? $medicine->margin_percent ?? 0)
            : null;

        return response()->json([
            'data' => $this->formatPricingSimulation(
                $this->pricingEngine->simulate($medicine, $costReference, $marginValue),
                $marginMode
            ) + [
                'pricing_config' => $this->pricingConfig(),
            ],
        ]);
    }

    public function update(UpdateMedicineRequest $request, Medicine $medicine, MedicineService $medicineService): JsonResponse
    {
        $medicine = $medicineService->update($medicine, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Produk berhasil diperbarui.',
            'data' => $this->payload($medicine),
        ]);
    }

    public function destroy(Medicine $medicine, MedicineService $medicineService): JsonResponse
    {
        Gate::authorize('delete', $medicine);

        $medicineService->delete($medicine, request()->user());

        return response()->json([
            'message' => 'Produk berhasil dihapus.',
        ]);
    }

    /**
     * @param  class-string  $model
     */
    private function activeOptions(string $model)
    {
        return $model::query()
            ->where('status', MedicineStatus::Active)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Medicine $medicine): array
    {
        $latestPurchase = $this->latestPurchaseHistory($medicine);
        $latestPurchasePrice = $latestPurchase?->new_purchase_price;
        $costReference = $this->costReferencePayload($medicine);
        $pricingSimulation = $this->pricingSimulationPayload($medicine, $costReference['value']);

        return [
            'id' => $medicine->id,
            'code' => $medicine->code,
            'barcode' => $medicine->barcode,
            'internal_barcode' => $medicine->internal_barcode,
            'manufacturer_barcode' => $medicine->manufacturer_barcode,
            'product_type' => $medicine->product_type?->value ?? ProductType::Medicine->value,
            'product_type_label' => $medicine->product_type?->label() ?? ProductType::Medicine->label(),
            'classification' => $medicine->classification,
            'classification_label' => config('pharmacy.product_classifications.'.$medicine->classification, $medicine->classification ?: '-'),
            'name' => $medicine->name,
            'generic_name' => $medicine->generic_name,
            'brand' => $medicine->brand,
            'sub_category' => $medicine->sub_category,
            'medicine_category_id' => $medicine->medicine_category_id,
            'medicine_group_id' => $medicine->medicine_group_id,
            'dosage_form_id' => $medicine->dosage_form_id,
            'medicine_unit_id' => $medicine->medicine_unit_id,
            'base_unit_id' => $medicine->base_unit_id,
            'purchase_unit_id' => $medicine->purchase_unit_id,
            'selling_unit_id' => $medicine->selling_unit_id,
            'allow_fraction_sale' => $medicine->allow_fraction_sale,
            'medicine_manufacturer_id' => $medicine->medicine_manufacturer_id,
            'cost_reference_value' => $this->nullableDecimalValue($costReference['value']),
            'cost_reference_label' => $costReference['value_label'],
            'cost_reference' => $costReference,
            'pricing_simulation' => $pricingSimulation,
            'pricing_timeline' => $this->pricingTimelinePayload($medicine),
            'purchase_price' => $this->decimalValue($latestPurchasePrice),
            'last_purchase_price' => $this->decimalValue($latestPurchasePrice),
            'last_purchase_price_label' => currency($latestPurchasePrice ?? 0),
            'last_purchase_price_source' => $latestPurchase !== null ? [
                'product_price_history_id' => $latestPurchase->id,
                'purchase_order_id' => $latestPurchase->purchase_order_id,
                'purchase_order_item_id' => $latestPurchase->purchase_order_item_id,
                'supplier_id' => $latestPurchase->supplier_id,
                'supplier_name' => $latestPurchase->supplier?->name,
                'effective_date' => $latestPurchase->effective_date?->toDateString(),
            ] : null,
            'manual_cost_reference' => $this->nullableDecimalValue($medicine->manual_cost_reference),
            'manual_cost_reference_notes' => $medicine->manual_cost_reference_notes,
            'selling_price' => $this->decimalValue($medicine->selling_price),
            'margin_percent' => $this->decimalValue($medicine->margin_percent),
            'margin_mode' => $this->marginMode((string) ($medicine->margin_mode ?? 'override')),
            'margin_mode_label' => $this->marginModeLabel((string) ($medicine->margin_mode ?? 'override')),
            'tax_percent' => $this->decimalValue($medicine->tax_percent),
            'tax_class' => $medicine->tax_class?->value ?? TaxClass::Taxable->value,
            'tax_class_label' => $medicine->tax_class?->label() ?? TaxClass::Taxable->label(),
            'rack' => $medicine->rack,
            'minimum_stock' => $medicine->minimum_stock,
            'maximum_stock' => $medicine->maximum_stock,
            'uses_batch' => $medicine->uses_batch,
            'uses_expiry' => $medicine->uses_expiry,
            'requires_prescription' => ($medicine->product_type ?? ProductType::Medicine) === ProductType::Medicine && (bool) $medicine->requires_prescription,
            'status' => $medicine->status->value,
            'status_label' => $medicine->status->label(),
            'notes' => $medicine->notes,
            'category' => $medicine->category?->name,
            'group' => $medicine->group?->name,
            'group_requires_prescription' => ($medicine->product_type ?? ProductType::Medicine) === ProductType::Medicine && (bool) $medicine->group?->requires_prescription,
            'dosage_form' => $medicine->dosageForm?->name,
            'unit' => $medicine->unit?->name,
            'base_unit' => $medicine->baseUnit?->name,
            'purchase_unit' => $medicine->purchaseUnit?->name,
            'selling_unit' => $medicine->sellingUnit?->name,
            'manufacturer' => $medicine->manufacturer?->name,
            'unit_conversions' => $medicine->unitConversions->map(fn ($conversion): array => [
                'id' => $conversion->id,
                'unit_id' => $conversion->unit_id,
                'unit_name' => $conversion->unit?->name,
                'unit_symbol' => $conversion->unit?->symbol,
                'conversion_factor' => $conversion->conversion_factor,
                'is_base' => $conversion->is_base,
                'is_purchase_unit' => $conversion->is_purchase_unit,
                'is_selling_unit' => $conversion->is_selling_unit,
                'status' => $conversion->status?->value,
                'notes' => $conversion->notes,
            ])->values(),
        ];
    }

    private function lastPurchaseColumn(Medicine $medicine): string
    {
        $latestHistory = $this->latestPurchaseHistory($medicine);

        if ($latestHistory === null) {
            return '<span class="font-semibold text-slate-500">-</span><div class="mt-1 text-xs text-gray-500">Belum ada histori pembelian.</div>';
        }

        $source = trim(($latestHistory->supplier?->name ?? '-').' / '.($latestHistory->purchaseOrder?->purchase_number ?? '-'), ' /');

        return e(currency($latestHistory->new_purchase_price))
            .'<div class="mt-1 text-xs text-gray-500">'
            .e(date_id($latestHistory->effective_date)).' - '.e($source)
            .'</div>';
    }

    private function costReferenceColumn(Medicine $medicine): string
    {
        $reference = $this->costReferencePayload($medicine);

        if ($reference['value'] === null) {
            return '<span class="font-semibold text-slate-500">-</span><div class="mt-1 text-xs text-gray-500">Belum ada cost reference.</div>';
        }

        return e($reference['value_label'])
            .'<div class="mt-1 flex flex-wrap items-center gap-1 text-xs text-gray-500">'
            .'<span class="'.e($reference['badge_class']).'">'.e($reference['source_label']).'</span>'
            .'<span>'.e($reference['date_label']).'</span>'
            .'</div>';
    }

    /**
     * @return array<string, mixed>
     */
    private function costReferencePayload(Medicine $medicine): array
    {
        $reference = $this->costReferenceEngine->forMedicine($medicine);
        $detail = $reference['detail'] ?? [];

        $moneyFields = ['discount_amount', 'tax_amount', 'line_total', 'inventory_value'];
        foreach ($moneyFields as $field) {
            if (array_key_exists($field, $detail)) {
                $detail[$field.'_label'] = $detail[$field] !== null ? currency($detail[$field]) : '-';
            }
        }

        foreach (['quantity', 'base_quantity'] as $field) {
            if (array_key_exists($field, $detail)) {
                $detail[$field.'_label'] = $detail[$field] !== null ? number($detail[$field], 2) : '-';
            }
        }

        foreach (['expired_at'] as $field) {
            if (array_key_exists($field, $detail)) {
                $detail[$field.'_label'] = date_id($detail[$field]);
            }
        }

        $reference['value_label'] = $reference['value'] !== null ? currency($reference['value']) : '-';
        $reference['date_label'] = date_id($reference['date']);
        $reference['badge_class'] = $this->costReferenceBadgeClass($reference['source']);
        $reference['action_label'] = $this->costReferenceActionLabel((string) $reference['source']);
        $reference['detail'] = $detail;

        return $reference;
    }

    /**
     * @return array<string, mixed>
     */
    private function pricingSimulationPayload(Medicine $medicine, mixed $costReference): array
    {
        $marginMode = $this->marginMode((string) ($medicine->margin_mode ?? 'override'));

        return $this->formatPricingSimulation($this->pricingEngine->simulate(
            $medicine,
            $costReference === null ? null : (float) $costReference,
            $marginMode === 'override' && $medicine->margin_percent !== null ? (float) $medicine->margin_percent : null
        ), $marginMode);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPricingSimulation(array $simulation, string $marginMode): array
    {
        foreach (['cost_reference', 'tax_base', 'tax_amount', 'cost_with_tax', 'margin_amount', 'raw_price', 'rounded_price'] as $field) {
            $simulation[$field.'_label'] = currency($simulation[$field] ?? 0);
        }

        $simulation['tax_percent_label'] = percentage($simulation['tax_percent'] ?? 0);
        $simulation['margin_percent_label'] = $simulation['margin_percent'] === null ? '-' : percentage($simulation['margin_percent']);
        $simulation['rounding_label'] = $this->roundingLabel((string) $simulation['rounding_policy'], (string) $simulation['rounding_method']);
        $simulation['margin_mode'] = $this->marginMode($marginMode);
        $simulation['margin_mode_label'] = $this->marginModeLabel($marginMode);
        $simulation['pricing_policy_label'] = 'Policy: '.((string) ($simulation['pricing_policy'] ?? 'recommendation'));

        return $simulation;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function simulationCostReference(Medicine $medicine, array $data): ?float
    {
        $costReference = $data['cost_reference_value'] ?? null;

        if ($costReference !== null && (float) $costReference > 0) {
            return (float) $costReference;
        }

        $manualCost = $data['manual_cost_reference'] ?? $medicine->manual_cost_reference;

        if ($manualCost !== null && (float) $manualCost > 0) {
            return (float) $manualCost;
        }

        return $medicine->exists ? $this->costReferenceEngine->costFor($medicine) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pricingTimelinePayload(Medicine $medicine): array
    {
        return collect($this->costReferenceEngine->timelineForMedicine($medicine))
            ->map(function (array $item): array {
                $item['value_label'] = currency($item['value'] ?? 0);
                $item['date_label'] = date_id($item['date'] ?? null);
                $item['badge_class'] = $this->costReferenceBadgeClass((string) ($item['source'] ?? ''));

                return $item;
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function pricingConfig(): array
    {
        return [
            'policy' => $this->policyEngine->pricingPolicy(),
            'defaultMarkupType' => $this->policyEngine->defaultMarkupType(),
            'defaultMarkupValue' => $this->policyEngine->defaultMarkupValue(),
            'marginByClassification' => collect(array_keys(config('pharmacy.product_classifications', [])))
                ->mapWithKeys(fn (string $classification): array => [
                    $classification => $this->policyEngine->defaultMarginForClassification($classification),
                ])
                ->all(),
            'salesTaxEnabled' => $this->policyEngine->salesTaxEnabled(),
            'salesTaxPolicy' => $this->policyEngine->salesTaxPolicy(),
            'salesTaxPercent' => $this->policyEngine->defaultSalesTaxPercent(),
            'taxRoundingMethod' => $this->policyEngine->taxRoundingMethod(),
            'taxDecimalPrecision' => $this->policyEngine->taxDecimalPrecision(),
            'roundingPolicy' => $this->policyEngine->roundingPolicy(),
            'roundingMethod' => $this->policyEngine->roundingMethod(),
        ];
    }

    private function costReferenceBadgeClass(string $source): string
    {
        return match ($source) {
            'purchase_history' => 'inline-flex rounded border border-emerald-200 bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-700',
            'opening_stock' => 'inline-flex rounded border border-amber-200 bg-amber-50 px-2 py-0.5 font-semibold text-amber-700',
            'manual' => 'inline-flex rounded border border-blue-200 bg-blue-50 px-2 py-0.5 font-semibold text-blue-700',
            default => 'inline-flex rounded border border-slate-200 bg-slate-50 px-2 py-0.5 font-semibold text-slate-600',
        };
    }

    private function costReferenceActionLabel(string $source): string
    {
        return match ($source) {
            'purchase_history' => 'Lihat Faktur',
            'opening_stock' => 'Buka Saldo Awal Stok',
            'manual' => 'Lihat Riwayat Manual',
            default => 'Lihat Detail',
        };
    }

    private function marginMode(string $mode): string
    {
        return $mode === 'auto' ? 'auto' : 'override';
    }

    private function marginModeLabel(string $mode): string
    {
        return $this->marginMode($mode) === 'auto' ? 'Auto' : 'Override';
    }

    private function roundingLabel(string $policy, string $method): string
    {
        $step = match ($policy) {
            'nearest_50' => '50',
            'nearest_100' => '100',
            'nearest_500' => '500',
            'nearest_1000' => '1.000',
            default => 'Tanpa pembulatan',
        };

        return $step === 'Tanpa pembulatan' ? $step : $step.' / '.$method;
    }

    private function latestPurchaseHistory(Medicine $medicine): ?ProductPriceHistory
    {
        return $this->costReferenceEngine->latestPurchaseHistory((int) $medicine->id);
    }

    private function latestPurchaseItem(Medicine $medicine): ?PurchaseOrderItem
    {
        return $this->purchaseHistoryQuery($medicine)->first();
    }

    /**
     * @return Builder<PurchaseOrderItem>
     */
    private function purchaseHistoryQuery(Medicine $medicine)
    {
        return PurchaseOrderItem::query()
            ->with([
                'unit:id,name,symbol',
                'purchaseOrder:id,purchase_number,supplier_invoice_number,purchase_date,invoice_date,received_date,received_at,supplier_id,grand_total,status',
                'purchaseOrder.supplier:id,code,name',
            ])
            ->join('purchase_orders', 'purchase_order_items.purchase_order_id', '=', 'purchase_orders.id')
            ->where('purchase_order_items.medicine_id', $medicine->id)
            ->whereNull('purchase_orders.deleted_at')
            ->whereIn('purchase_orders.status', PurchaseStatus::receivedValues())
            ->orderByDesc('purchase_orders.received_at')
            ->orderByDesc('purchase_orders.received_date')
            ->orderByDesc('purchase_orders.invoice_date')
            ->orderByDesc('purchase_orders.purchase_date')
            ->orderByDesc('purchase_order_items.id')
            ->select('purchase_order_items.*');
    }

    /**
     * @return array<string, mixed>
     */
    private function purchaseHistoryPayload(PurchaseOrderItem $item): array
    {
        $purchase = $item->purchaseOrder;
        $supplier = $purchase?->supplier;
        $quantity = (float) ($item->quantity ?? 0);

        return [
            'purchase_order_id' => $item->purchase_order_id,
            'purchase_order_item_id' => $item->id,
            'purchase_number' => $purchase?->purchase_number,
            'supplier_invoice_number' => $purchase?->supplier_invoice_number,
            'invoice_number' => $purchase?->supplier_invoice_number ?: $purchase?->purchase_number,
            'supplier_id' => $purchase?->supplier_id,
            'supplier_name' => $supplier?->name,
            'supplier_code' => $supplier?->code,
            'purchase_date' => $purchase?->invoice_date?->toDateString() ?? $purchase?->purchase_date?->toDateString(),
            'purchase_date_label' => date_id($purchase?->invoice_date ?? $purchase?->purchase_date),
            'received_date' => $purchase?->received_date?->toDateString() ?? $purchase?->received_at?->toDateString(),
            'received_date_label' => date_id($purchase?->received_date ?? $purchase?->received_at),
            'quantity' => $item->quantity,
            'quantity_label' => number($quantity, 2),
            'unit_id' => $item->unit_id,
            'unit_symbol' => $item->unit?->symbol,
            'unit_price' => $item->unit_price,
            'unit_price_label' => currency($item->unit_price),
            'discount_percent' => $item->discount_percent,
            'discount_amount' => $item->discount_amount,
            'discount_amount_label' => currency($item->discount_amount),
            'tax_base' => $item->tax_base,
            'tax_base_label' => currency($item->tax_base),
            'tax_percent' => $item->tax_percent,
            'tax_mode' => $item->tax_mode,
            'tax_amount' => $item->tax_amount,
            'tax_amount_label' => currency($item->tax_amount),
            'batch_number' => $item->batch_number,
            'expired_at' => $item->expired_at?->toDateString(),
            'expired_at_label' => date_id($item->expired_at),
            'line_total' => $item->line_total,
            'line_total_label' => currency($item->line_total),
            'grand_total' => $purchase?->grand_total,
            'grand_total_label' => currency($purchase?->grand_total),
        ];
    }

    private function decimalValue(mixed $value): float
    {
        return round((float) ($value ?? 0), 2);
    }

    private function nullableDecimalValue(mixed $value): ?float
    {
        return $value === null ? null : round((float) $value, 2);
    }
}
