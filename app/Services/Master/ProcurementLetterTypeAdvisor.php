<?php

namespace App\Services\Master;

use App\Enums\ProcurementLetterType;
use App\Enums\ProductType;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;

final class ProcurementLetterTypeAdvisor
{
    public function warning(PurchaseOrder $purchaseOrder): ?string
    {
        $letterType = $purchaseOrder->procurement_letter_type;
        if (! $letterType instanceof ProcurementLetterType) {
            return null;
        }

        $purchaseOrder->loadMissing('items.medicine');
        $totals = [];
        foreach ($purchaseOrder->items as $item) {
            if (! $item instanceof PurchaseOrderItem) {
                continue;
            }
            $productType = $item->medicine?->product_type;
            if (! $productType instanceof ProductType) {
                $productType = ProductType::tryFrom((string) $productType);
            }
            if (! $productType instanceof ProductType) {
                continue;
            }

            $totals[$productType->value] = ($totals[$productType->value] ?? 0)
                + max((float) $item->quantity, 0.01);
        }

        if ($totals === []) {
            return null;
        }

        arsort($totals, SORT_NUMERIC);
        $dominantType = ProductType::tryFrom((string) array_key_first($totals));
        if (! $dominantType instanceof ProductType || $letterType->accepts($dominantType)) {
            return null;
        }

        return 'Produk pada Purchase Order didominasi kategori '.$dominantType->label()
            .'. Pastikan Jenis Surat Pesanan yang dipilih sudah benar.';
    }
}
