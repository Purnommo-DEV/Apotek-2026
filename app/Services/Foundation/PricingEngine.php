<?php

namespace App\Services\Foundation;

use App\Models\CustomerType;
use App\Models\Medicine;
use App\Models\ProductPrice;
use App\Models\ProductPriceHistory;
use App\Models\ProductSupplier;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class PricingEngine
{
    public function __construct(
        private readonly PolicyEngine $policyEngine,
        private readonly CostReferenceEngine $costReferenceEngine,
        private readonly TaxEngine $taxEngine
    ) {}

    public function recommendSellingPrice(float $purchasePrice, ?float $markupValue = null, ?string $markupType = null): float
    {
        $markupValue ??= $this->policyEngine->defaultMarkupValue();
        $markupType ??= $this->policyEngine->defaultMarkupType();

        $price = $markupType === 'nominal'
            ? $purchasePrice + $markupValue
            : $purchasePrice * (1 + ($markupValue / 100));

        return $this->roundPrice($price);
    }

    public function roundPrice(float $price): float
    {
        $policy = $this->policyEngine->roundingPolicy();
        $step = match ($policy) {
            'nearest_50' => 50,
            'nearest_100' => 100,
            'nearest_500' => 500,
            'nearest_1000' => 1000,
            default => 0,
        };

        if ($step <= 0) {
            return round($price, 2);
        }

        return match ($this->policyEngine->roundingMethod()) {
            'up' => ceil($price / $step) * $step,
            'down' => floor($price / $step) * $step,
            default => round($price / $step) * $step,
        };
    }

    public function sellingPriceFor(Medicine $medicine, CustomerType|int|null $customerType = null): float
    {
        $basePrice = (float) $medicine->selling_price;
        $customerTypeId = $customerType instanceof CustomerType
            ? (int) $customerType->id
            : $customerType;

        if ($customerTypeId === null || ! $this->policyEngine->bool('enable_customer_type', true)) {
            return $basePrice;
        }

        $price = $medicine->relationLoaded('prices')
            ? $medicine->prices
                ->first(fn (ProductPrice $candidate): bool => (int) $candidate->customer_type_id === $customerTypeId
                    && (bool) $candidate->is_active)
            : ProductPrice::query()
                ->where('medicine_id', $medicine->id)
                ->where('customer_type_id', $customerTypeId)
                ->where('is_active', true)
                ->first();

        if ($price?->price !== null) {
            return (float) $price->price;
        }

        $resolvedCustomerType = $customerType instanceof CustomerType
            ? $customerType
            : CustomerType::query()->whereKey($customerTypeId)->where('is_active', true)->first();
        $discount = (float) ($price?->discount_percent ?? $resolvedCustomerType?->default_discount_percent ?? 0);

        return max(round($basePrice - ($basePrice * $discount / 100), 2), 0);
    }

    public function recommendSellingPriceFromCostReference(Medicine $medicine, ?float $markupValue = null, ?string $markupType = null): ?float
    {
        $costReference = $this->costReferenceEngine->costFor($medicine);

        if ($costReference === null || $costReference <= 0) {
            return null;
        }

        return $this->simulate($medicine, $costReference, $markupValue ?? $this->marginOverrideValue($medicine), $markupType)['rounded_price'];
    }

    /**
     * @return array<string, mixed>
     */
    public function simulate(Medicine $medicine, ?float $costReference = null, ?float $marginValue = null, ?string $marginType = null): array
    {
        $costReference ??= $this->costReferenceEngine->costFor($medicine);
        $costReference = round(max((float) ($costReference ?? 0), 0), 2);
        $marginType ??= $this->policyEngine->defaultMarkupType();
        $marginValue ??= $marginType === 'percent'
            ? $this->policyEngine->defaultMarginForClassification($medicine->classification)
            : $this->policyEngine->defaultMarkupValue();

        $tax = $this->taxEngine->saleLine($medicine, $costReference);
        $costWithTax = round((float) $tax['line_total'], 2);
        $marginAmount = $marginType === 'nominal'
            ? round(max($marginValue, 0), 2)
            : round($costWithTax * (max($marginValue, 0) / 100), 2);
        $rawPrice = round($costWithTax + $marginAmount, 2);
        $roundedPrice = $this->roundPrice($rawPrice);

        return [
            'cost_reference' => $costReference,
            'tax_base' => $tax['tax_base'],
            'tax_percent' => $tax['tax_percent'],
            'tax_amount' => $tax['tax_amount'],
            'tax_mode' => $tax['tax_mode'],
            'tax_class' => $tax['tax_class'],
            'cost_with_tax' => $costWithTax,
            'margin_type' => $marginType,
            'margin_percent' => $marginType === 'percent' ? round(max($marginValue, 0), 2) : null,
            'margin_value' => round(max($marginValue, 0), 2),
            'margin_amount' => $marginAmount,
            'raw_price' => $rawPrice,
            'rounded_price' => $roundedPrice,
            'rounding_policy' => $this->policyEngine->roundingPolicy(),
            'rounding_method' => $this->policyEngine->roundingMethod(),
            'pricing_policy' => $this->policyEngine->pricingPolicy(),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $reference
     */
    public function syncSellingPriceFromCostReference(Medicine $medicine, ?array $reference = null): Medicine
    {
        if ($this->policyEngine->pricingPolicy() !== 'automatic') {
            return $medicine;
        }

        $reference ??= $this->costReferenceEngine->forMedicine($medicine);
        $costReference = $reference['value'] ?? null;

        if ($costReference === null || (float) $costReference <= 0) {
            return $medicine;
        }

        $costReference = round((float) $costReference, 2);
        $simulation = $this->simulate($medicine, $costReference, $this->marginOverrideValue($medicine));

        $medicine->forceFill([
            'selling_price' => $simulation['rounded_price'],
            'margin_percent' => $simulation['margin_percent'] ?? $this->marginPercent($costReference, $simulation['rounded_price']),
        ])->save();

        return $medicine->refresh();
    }

    public function recordPurchasePrice(PurchaseOrder $purchase, PurchaseOrderItem $item, ?User $actor = null, ?string $notes = null): ProductPriceHistory
    {
        return DB::transaction(function () use ($purchase, $item, $actor, $notes): ProductPriceHistory {
            $supplier = $purchase->supplier;
            $now = now();
            DB::table('product_suppliers')->insertOrIgnore([
                'medicine_id' => $item->medicine_id,
                'supplier_id' => $purchase->supplier_id,
                'lead_time_days' => $supplier?->lead_time_days ?? 0,
                'is_favorite' => $supplier?->is_favorite ?? false,
                'priority_score' => $supplier?->priority_score ?? 100,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $productSupplier = ProductSupplier::query()
                ->where('medicine_id', $item->medicine_id)
                ->where('supplier_id', $purchase->supplier_id)
                ->lockForUpdate()
                ->firstOrFail();
            $oldPrice = $productSupplier->last_purchase_price !== null
                ? (float) $productSupplier->last_purchase_price
                : null;
            $newPrice = round((float) $item->unit_price, 2);
            $medicine = Medicine::query()->find($item->medicine_id);
            $recommended = $medicine !== null
                ? $this->simulate($medicine, $newPrice, $this->marginOverrideValue($medicine))['rounded_price']
                : $this->recommendSellingPrice($newPrice);

            $history = ProductPriceHistory::query()->create([
                'medicine_id' => $item->medicine_id,
                'supplier_id' => $purchase->supplier_id,
                'purchase_order_id' => $purchase->id,
                'purchase_order_item_id' => $item->id,
                'changed_by' => $actor?->id,
                'old_purchase_price' => $oldPrice,
                'new_purchase_price' => $newPrice,
                'recommended_selling_price' => $recommended,
                'effective_date' => $purchase->purchase_date,
                'change_notes' => $notes,
            ]);

            $stats = ProductPriceHistory::query()
                ->where('medicine_id', $item->medicine_id)
                ->where('supplier_id', $purchase->supplier_id)
                ->selectRaw('avg(new_purchase_price) as average_price, min(new_purchase_price) as lowest_price')
                ->first();

            $productSupplier->fill([
                'last_purchase_price' => $newPrice,
                'average_purchase_price' => round((float) ($stats?->average_price ?? $newPrice), 2),
                'lowest_purchase_price' => round((float) ($stats?->lowest_price ?? $newPrice), 2),
                'last_purchase_date' => $purchase->purchase_date,
                'lead_time_days' => $supplier?->lead_time_days ?? $productSupplier->lead_time_days ?? 0,
                'is_favorite' => $supplier?->is_favorite ?? $productSupplier->is_favorite ?? false,
                'priority_score' => $supplier?->priority_score ?? $productSupplier->priority_score ?? 100,
                'status' => 'active',
            ])->save();

            if ($medicine !== null) {
                $medicine->forceFill(['purchase_price' => $newPrice])->save();
                $this->syncSellingPriceFromCostReference($medicine, $this->costReferenceEngine->fromPurchaseHistory($history));
            }

            return $history;
        });
    }

    /**
     * @return Collection<int, ProductSupplier>
     */
    public function supplierComparison(int $medicineId): Collection
    {
        return ProductSupplier::query()
            ->with('supplier:id,code,name,lead_time_days,is_favorite,priority_score,status')
            ->where('medicine_id', $medicineId)
            ->where('status', 'active')
            ->orderByDesc('is_favorite')
            ->orderBy('last_purchase_price')
            ->orderBy('lead_time_days')
            ->orderBy('priority_score')
            ->get();
    }

    private function marginPercent(float $purchasePrice, float $sellingPrice): float
    {
        if ($purchasePrice <= 0) {
            return 0;
        }

        return round((($sellingPrice - $purchasePrice) / $purchasePrice) * 100, 2);
    }

    private function marginOverrideValue(Medicine $medicine): ?float
    {
        if (($medicine->margin_mode ?? 'override') === 'auto') {
            return null;
        }

        return $medicine->margin_percent !== null ? (float) $medicine->margin_percent : null;
    }
}
