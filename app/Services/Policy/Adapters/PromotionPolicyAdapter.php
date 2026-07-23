<?php

namespace App\Services\Policy\Adapters;

use App\Models\Medicine;
use App\Models\SaleItem;
use App\Services\Master\PromotionService;
use App\Services\Policy\Contracts\ReadOnlyPolicyAdapter;
use App\Services\Policy\Support\PolicyFactCache;
use Illuminate\Support\Collection;

final readonly class PromotionPolicyAdapter implements ReadOnlyPolicyAdapter
{
    public function __construct(
        private PromotionService $promotionService,
        private PolicyFactCache $factCache
    ) {}

    public function name(): string
    {
        return 'promotion';
    }

    /**
     * @param  list<array<string, mixed>>  $pricedLines
     * @return array<string, mixed>
     */
    public function discount(mixed $promotionId, int $branchId, array $pricedLines, float $currentTotal): array
    {
        if ($promotionId === null || $promotionId === '') {
            return [
                'promotion_id' => null,
                'promotion_code' => null,
                'promotion_type' => null,
                'discount' => 0.0,
            ];
        }

        $medicineIds = collect($pricedLines)
            ->pluck('medicine_id')
            ->filter()
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();
        $medicineKey = 'promotion-medicines:'.$medicineIds->sort()->implode(',');
        $medicines = $this->factCache->remember(
            $medicineKey,
            fn () => Medicine::query()
                ->whereIn('id', $medicineIds)
                ->get()
                ->keyBy('id')
        );

        /** @var Collection<int, SaleItem> $items */
        $items = collect($pricedLines)->map(function (array $line) use ($medicines): SaleItem {
            $item = new SaleItem([
                'medicine_id' => $line['medicine_id'] ?? null,
                'quantity' => $line['quantity'] ?? 0,
                'unit_price' => $line['unit_price'] ?? 0,
                'line_total' => $line['line_total'] ?? 0,
            ]);
            $item->setRelation('medicine', $medicines->get((int) ($line['medicine_id'] ?? 0)));

            return $item;
        });

        $result = $this->promotionService->discountForSaleItems(
            $promotionId,
            $branchId,
            $items,
            $currentTotal
        );

        return [
            'promotion_id' => $result['promotion']?->id,
            'promotion_code' => $result['promotion']?->code,
            'promotion_type' => $result['promotion']?->type?->value,
            'discount' => round((float) $result['discount'], 2),
        ];
    }
}
