<?php

namespace App\Services\Policy\Batch;

use App\Enums\MedicineStatus;
use App\Enums\StockMovementType;
use App\Enums\SupplierStatus;
use App\Enums\WarehouseStatus;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\MedicineStock;
use App\Models\OpeningStock;
use App\Models\ReturnOrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use Carbon\CarbonImmutable;

final readonly class BatchEvidenceProjector
{
    public function __construct(private BatchTraceabilityService $traceability) {}

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function project(
        MedicineStock $stock,
        ?StockMovement $movement = null,
        array $context = []
    ): array {
        $stock = MedicineStock::query()
            ->withoutGlobalScopes()
            ->with(['medicine', 'warehouse'])
            ->findOrFail($stock->id);
        $movements = StockMovement::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->orderBy('movement_at')
            ->orderBy('id')
            ->get([
                'id',
                'medicine_stock_id',
                'movement_type',
                'quantity_change',
                'quantity_after',
                'movement_at',
            ]);
        $firstMovement = $movements->first();
        $reserved = round((float) StockReservation::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->where('status', 'reserved')
            ->where(fn ($query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>', now()))
            ->sum('reserved_quantity'), 2);
        $sold = abs(round((float) $movements
            ->where('movement_type', StockMovementType::Sale)
            ->sum('quantity_change'), 2));
        $returned = round((float) $movements
            ->whereIn('movement_type', [StockMovementType::SaleReturn, StockMovementType::SaleVoid])
            ->sum('quantity_change'), 2)
            + abs(round((float) $movements
                ->where('movement_type', StockMovementType::PurchaseReturn)
                ->sum('quantity_change'), 2));
        $returnItems = ReturnOrderItem::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->get();
        $destroyed = round((float) $returnItems
            ->where('disposition', 'destroyed')
            ->sum(fn (ReturnOrderItem $item): float => (float) ($item->base_quantity ?? $item->quantity)), 2);
        $quarantineWarehouse = $stock->warehouse_id !== null
            && ReturnOrderItem::query()
                ->withoutGlobalScopes()
                ->where('disposition', 'quarantined')
                ->where('disposition_warehouse_id', $stock->warehouse_id)
                ->exists();
        $hasDamagedReturn = $returnItems->contains(
            fn (ReturnOrderItem $item): bool => str_contains(strtolower((string) $item->reason_code), 'damag')
                || str_contains(strtolower((string) $item->reason), 'rusak')
        );
        $stockExhausted = (float) $stock->quantity <= 0;
        $returnedEvent = in_array($movement?->movement_type, [
            StockMovementType::SaleReturn,
            StockMovementType::SaleVoid,
            StockMovementType::PurchaseReturn,
        ], true) || (bool) ($context['returned'] ?? false);
        $receiptItem = GoodsReceiptItem::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->with('receipt.purchaseOrder.supplier')
            ->oldest('id')
            ->first();
        $receipt = $receiptItem?->receipt;
        if ($receipt === null && $movement?->movement_type === StockMovementType::Purchase) {
            $receipt = GoodsReceipt::query()
                ->withoutGlobalScopes()
                ->with('purchaseOrder.supplier')
                ->where('receipt_number', $movement->reference_number)
                ->first();
        }
        $purchase = $receipt?->purchaseOrder;
        $supplier = $purchase?->supplier;
        $invoice = SupplierInvoice::query()
            ->withoutGlobalScopes()
            ->whereHas('items.goodsReceiptItem', fn ($query) => $query->where('medicine_stock_id', $stock->id))
            ->latest('id')
            ->first();
        $paymentReferences = $invoice === null
            ? []
            : SupplierPayment::query()
                ->withoutGlobalScopes()
                ->where('supplier_invoice_id', $invoice->id)
                ->whereNotNull('payment_number')
                ->pluck('payment_number')
                ->map(static fn (mixed $value): string => (string) $value)
                ->values()
                ->all();
        $receivedAt = $stock->received_at !== null
            ? CarbonImmutable::parse($stock->received_at)
            : null;
        $price = $this->priceContext($stock, $movement);
        $traceability = (bool) ($context['include_traceability_graph'] ?? false)
            ? $this->traceability->trace($stock)->toArray()
            : $this->traceability->checkpoint(
                $stock,
                $movement,
                is_array($context['traceability_reference'] ?? null)
                    ? $context['traceability_reference']
                    : null
            );

        return [
            'medicine_stock_id' => (int) $stock->id,
            'stock_identity' => (string) $stock->stock_identity,
            'batch_number' => (string) $stock->batch_number,
            'lot_number' => (string) $stock->batch_number,
            'medicine_id' => (int) $stock->medicine_id,
            'supplier_id' => $supplier?->id,
            'supplier_active' => $supplier === null || $supplier->status === SupplierStatus::Active,
            'purchase_reference' => $purchase?->purchase_number,
            'receiving_reference' => $receipt?->receipt_number,
            'supplier_invoice_reference' => $invoice?->invoice_number,
            'supplier_payment_references' => $paymentReferences,
            'warehouse_id' => $stock->warehouse_id !== null ? (int) $stock->warehouse_id : null,
            'rack_reference' => null,
            'manufactured_at' => null,
            'expired_at' => $stock->expired_at?->toDateString(),
            'received_at' => $stock->received_at?->toDateString(),
            'days_in_stock' => $receivedAt?->diffInDays(now()) ?? 0,
            'initial_quantity' => round((float) ($firstMovement?->quantity_after ?? $stock->quantity), 2),
            'current_quantity' => round((float) $stock->quantity, 2),
            'reserved_quantity' => $reserved,
            'available_quantity' => max(round((float) $stock->quantity - $reserved, 2), 0),
            'sold_quantity' => $sold,
            'returned_quantity' => max($returned, 0),
            'destroyed_quantity' => $destroyed,
            'minimum_stock' => round((float) ($stock->medicine?->minimum_stock ?? 0), 2),
            'maximum_stock' => round((float) ($stock->medicine?->maximum_stock ?? 0), 2),
            'product_active' => $stock->medicine?->status === MedicineStatus::Active,
            'warehouse_active' => $stock->warehouse === null || $stock->warehouse->status === WarehouseStatus::Active,
            'quarantined' => $quarantineWarehouse || (bool) ($context['quarantined'] ?? false),
            'damaged' => ($hasDamagedReturn && $stockExhausted)
                || (bool) ($context['damaged'] ?? false),
            'destroyed' => ($destroyed > 0 && $stockExhausted)
                || (bool) ($context['destroyed'] ?? false),
            'returned' => $returnedEvent,
            'blocked' => (bool) ($context['blocked'] ?? false),
            'movement_type' => $movement?->movement_type->value,
            'movement_id' => $movement?->id,
            'price' => $price,
            'traceability' => $traceability,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function priceContext(MedicineStock $stock, ?StockMovement $movement): array
    {
        if ($movement?->movement_type === StockMovementType::Sale) {
            $sale = Sale::query()
                ->withoutGlobalScopes()
                ->where('sale_number', $movement->reference_number)
                ->first();
            $item = $sale === null
                ? null
                : SaleItem::query()
                    ->withoutGlobalScopes()
                    ->where('sale_id', $sale->id)
                    ->where('medicine_stock_id', $stock->id)
                    ->latest('id')
                    ->first();
            if ($item !== null) {
                return [
                    'unit_price' => round((float) $item->unit_price, 2),
                    'discount_percent' => round((float) $item->discount_percent, 2),
                    'discount_amount' => round((float) $item->discount_amount, 2),
                    'tax_amount' => round((float) $item->tax_amount, 2),
                    'line_total' => round((float) $item->line_total, 2),
                    'currency' => 'IDR',
                    'source' => 'sale_item_snapshot',
                    'source_id' => (int) $item->id,
                ];
            }
        }

        if ($movement?->movement_type === StockMovementType::Purchase) {
            $receipt = GoodsReceipt::query()
                ->withoutGlobalScopes()
                ->with('purchaseOrder.items')
                ->where('receipt_number', $movement->reference_number)
                ->first();
            $item = $receipt?->purchaseOrder?->items
                ->firstWhere('medicine_id', $stock->medicine_id);
            if ($item !== null) {
                return [
                    'unit_price' => round((float) $item->unit_price, 2),
                    'currency' => 'IDR',
                    'source' => 'purchase_order_item_snapshot',
                    'source_id' => (int) $item->id,
                ];
            }
        }

        if ($movement?->movement_type === StockMovementType::OpeningStock) {
            $opening = OpeningStock::query()
                ->withoutGlobalScopes()
                ->where('opening_number', $movement->reference_number)
                ->first();
            if ($opening !== null) {
                return [
                    'unit_price' => round((float) $opening->acquisition_cost, 2),
                    'currency' => 'IDR',
                    'source' => 'opening_stock_cost_snapshot',
                    'source_id' => (int) $opening->id,
                ];
            }
        }

        return [
            'unit_price' => round((float) ($stock->medicine?->selling_price ?? 0), 2),
            'currency' => 'IDR',
            'source' => 'medicine_current_reference',
            'source_id' => (int) $stock->medicine_id,
        ];
    }
}
