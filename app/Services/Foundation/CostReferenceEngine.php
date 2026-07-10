<?php

namespace App\Services\Foundation;

use App\Enums\CostReferenceSource;
use App\Enums\PurchaseStatus;
use App\Models\Medicine;
use App\Models\OpeningStock;
use App\Models\ProductPriceHistory;

class CostReferenceEngine
{
    /**
     * @return array<string, mixed>
     */
    public function forMedicine(Medicine|int $medicine): array
    {
        $medicine = $medicine instanceof Medicine
            ? $medicine
            : Medicine::query()->findOrFail($medicine);

        $purchaseHistory = $this->latestPurchaseHistory((int) $medicine->id);
        if ($purchaseHistory !== null) {
            return $this->fromPurchaseHistory($purchaseHistory);
        }

        $openingStock = $this->latestOpeningStock((int) $medicine->id);
        if ($openingStock !== null) {
            return $this->fromOpeningStock($openingStock);
        }

        $manualCost = $medicine->manual_cost_reference;
        if ($manualCost !== null && (float) $manualCost > 0) {
            return $this->fromManualCost($medicine);
        }

        return $this->none();
    }

    public function costFor(Medicine|int $medicine): ?float
    {
        $reference = $this->forMedicine($medicine);

        return $reference['value'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function timelineForMedicine(Medicine|int $medicine): array
    {
        $medicine = $medicine instanceof Medicine
            ? $medicine
            : Medicine::query()->findOrFail($medicine);
        $active = $this->forMedicine($medicine);
        $items = [];

        if ($medicine->manual_cost_reference !== null && (float) $medicine->manual_cost_reference > 0) {
            $items[] = [
                'source' => CostReferenceSource::Manual->value,
                'source_label' => CostReferenceSource::Manual->label(),
                'date' => $medicine->updated_at?->toDateString(),
                'reference' => 'Manual Cost Reference',
                'value' => round((float) $medicine->manual_cost_reference, 2),
                'description' => $medicine->manual_cost_reference_notes,
                'reference_type' => Medicine::class,
                'reference_id' => $medicine->id,
            ];
        }

        OpeningStock::query()
            ->with(['branch:id,code,name', 'warehouse:id,code,name'])
            ->where('medicine_id', $medicine->id)
            ->where('acquisition_cost', '>', 0)
            ->orderBy('opening_date')
            ->orderBy('id')
            ->get()
            ->each(function (OpeningStock $openingStock) use (&$items): void {
                $items[] = [
                    'source' => CostReferenceSource::OpeningStock->value,
                    'source_label' => CostReferenceSource::OpeningStock->label(),
                    'date' => $openingStock->opening_date?->toDateString(),
                    'reference' => $openingStock->opening_number,
                    'value' => round((float) $openingStock->acquisition_cost, 2),
                    'description' => trim(($openingStock->branch?->name ?? '').' '.$openingStock->batch_number),
                    'reference_type' => OpeningStock::class,
                    'reference_id' => $openingStock->id,
                ];
            });

        ProductPriceHistory::query()
            ->with(['supplier:id,code,name', 'purchaseOrder:id,purchase_number,supplier_invoice_number,status'])
            ->where('medicine_id', $medicine->id)
            ->whereNotNull('purchase_order_id')
            ->whereNotNull('purchase_order_item_id')
            ->whereHas('purchaseOrder', fn ($query) => $query->whereIn('status', PurchaseStatus::receivedValues()))
            ->orderBy('effective_date')
            ->orderBy('id')
            ->get()
            ->each(function (ProductPriceHistory $history) use (&$items): void {
                $items[] = [
                    'source' => CostReferenceSource::PurchaseHistory->value,
                    'source_label' => CostReferenceSource::PurchaseHistory->label(),
                    'date' => $history->effective_date?->toDateString(),
                    'reference' => $history->purchaseOrder?->supplier_invoice_number ?: $history->purchaseOrder?->purchase_number,
                    'value' => round((float) $history->new_purchase_price, 2),
                    'description' => $history->supplier?->name,
                    'reference_type' => ProductPriceHistory::class,
                    'reference_id' => $history->id,
                ];
            });

        return collect($items)
            ->sortBy([
                ['date', 'asc'],
                ['reference_id', 'asc'],
            ])
            ->values()
            ->map(function (array $item) use ($active): array {
                $item['is_current'] = $item['source'] === $active['source']
                    && (int) ($item['reference_id'] ?? 0) === (int) ($active['reference_id'] ?? 0);

                return $item;
            })
            ->all();
    }

    public function latestPurchaseHistory(int $medicineId): ?ProductPriceHistory
    {
        return ProductPriceHistory::query()
            ->with([
                'supplier:id,code,name',
                'purchaseOrder:id,purchase_number,supplier_invoice_number,purchase_date,invoice_date,received_date,received_at,supplier_id,status',
                'purchaseOrder.supplier:id,code,name',
                'purchaseOrderItem:id,purchase_order_id,medicine_id,unit_id,batch_number,expired_at,quantity,base_quantity,unit_price,discount_percent,discount_amount,tax_percent,tax_mode,tax_amount,line_total',
                'purchaseOrderItem.unit:id,name,symbol',
            ])
            ->where('medicine_id', $medicineId)
            ->whereNotNull('purchase_order_id')
            ->whereNotNull('purchase_order_item_id')
            ->whereHas('purchaseOrder', fn ($query) => $query->whereIn('status', PurchaseStatus::receivedValues()))
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function fromPurchaseHistory(ProductPriceHistory $history): array
    {
        $history->loadMissing([
            'supplier:id,code,name',
            'purchaseOrder:id,purchase_number,supplier_invoice_number,purchase_date,invoice_date,received_date,received_at,supplier_id,status',
            'purchaseOrder.supplier:id,code,name',
            'purchaseOrderItem:id,purchase_order_id,medicine_id,unit_id,batch_number,expired_at,quantity,base_quantity,unit_price,discount_percent,discount_amount,tax_percent,tax_mode,tax_amount,line_total',
            'purchaseOrderItem.unit:id,name,symbol',
        ]);

        $purchase = $history->purchaseOrder;
        $item = $history->purchaseOrderItem;
        $supplier = $history->supplier ?? $purchase?->supplier;

        return [
            'source' => CostReferenceSource::PurchaseHistory->value,
            'source_label' => CostReferenceSource::PurchaseHistory->label(),
            'value' => round((float) $history->new_purchase_price, 2),
            'date' => $history->effective_date?->toDateString(),
            'reference' => $purchase?->purchase_number,
            'reference_type' => ProductPriceHistory::class,
            'reference_id' => $history->id,
            'detail' => [
                'product_price_history_id' => $history->id,
                'purchase_order_id' => $history->purchase_order_id,
                'purchase_order_item_id' => $history->purchase_order_item_id,
                'purchase_number' => $purchase?->purchase_number,
                'supplier_invoice_number' => $purchase?->supplier_invoice_number,
                'supplier_id' => $history->supplier_id,
                'supplier_code' => $supplier?->code,
                'supplier_name' => $supplier?->name,
                'quantity' => $item?->quantity,
                'base_quantity' => $item?->base_quantity,
                'unit_symbol' => $item?->unit?->symbol,
                'batch_number' => $item?->batch_number,
                'expired_at' => $item?->expired_at?->toDateString(),
                'discount_percent' => $item?->discount_percent,
                'discount_amount' => $item?->discount_amount,
                'tax_percent' => $item?->tax_percent,
                'tax_mode' => $item?->tax_mode,
                'tax_amount' => $item?->tax_amount,
                'line_total' => $item?->line_total,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fromOpeningStock(OpeningStock $openingStock): array
    {
        $openingStock->loadMissing([
            'branch:id,code,name',
            'warehouse:id,code,name',
            'unit:id,name,symbol',
        ]);

        return [
            'source' => CostReferenceSource::OpeningStock->value,
            'source_label' => CostReferenceSource::OpeningStock->label(),
            'value' => round((float) $openingStock->acquisition_cost, 2),
            'date' => $openingStock->opening_date?->toDateString(),
            'reference' => $openingStock->opening_number,
            'reference_type' => OpeningStock::class,
            'reference_id' => $openingStock->id,
            'detail' => [
                'opening_stock_id' => $openingStock->id,
                'opening_number' => $openingStock->opening_number,
                'opening_source' => $openingStock->source?->label(),
                'branch' => $openingStock->branch?->name,
                'warehouse' => $openingStock->warehouse?->name,
                'quantity' => $openingStock->quantity,
                'base_quantity' => $openingStock->base_quantity,
                'unit_symbol' => $openingStock->unit?->symbol,
                'batch_number' => $openingStock->batch_number,
                'expired_at' => $openingStock->expired_at?->toDateString(),
                'inventory_value' => $openingStock->inventory_value,
                'notes' => $openingStock->notes,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fromManualCost(Medicine $medicine): array
    {
        return [
            'source' => CostReferenceSource::Manual->value,
            'source_label' => CostReferenceSource::Manual->label(),
            'value' => round((float) $medicine->manual_cost_reference, 2),
            'date' => $medicine->updated_at?->toDateString(),
            'reference' => 'Manual Cost Reference',
            'reference_type' => Medicine::class,
            'reference_id' => $medicine->id,
            'detail' => [
                'medicine_id' => $medicine->id,
                'notes' => $medicine->manual_cost_reference_notes,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function none(): array
    {
        return [
            'source' => CostReferenceSource::None->value,
            'source_label' => CostReferenceSource::None->label(),
            'value' => null,
            'date' => null,
            'reference' => null,
            'reference_type' => null,
            'reference_id' => null,
            'detail' => [],
        ];
    }

    private function latestOpeningStock(int $medicineId): ?OpeningStock
    {
        return OpeningStock::query()
            ->with([
                'branch:id,code,name',
                'warehouse:id,code,name',
                'unit:id,name,symbol',
            ])
            ->where('medicine_id', $medicineId)
            ->where('acquisition_cost', '>', 0)
            ->orderByDesc('opening_date')
            ->orderByDesc('id')
            ->first();
    }
}
