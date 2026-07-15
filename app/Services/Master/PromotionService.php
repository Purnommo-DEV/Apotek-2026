<?php

namespace App\Services\Master;

use App\Enums\PromotionType;
use App\Models\Promotion;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Foundation\CodeGeneratorService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PromotionService
{
    public function __construct(private readonly CodeGeneratorService $codeGenerator) {}

    /**
     * @return Builder<Promotion>
     */
    public function query(?string $type = null, ?string $branchId = null, ?string $active = null): Builder
    {
        return Promotion::query()
            ->with([
                'branch:id,code,name',
                'category:id,name',
                'supplier:id,code,name',
                'buyMedicine:id,name',
                'getMedicine:id,name',
            ])
            ->when($type !== null && $type !== '', fn (Builder $query) => $query->where('type', $type))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($active === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($active === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Promotion
    {
        $this->authorizeMutation($actor, $data['branch_id'] ?? null, 'promotions.create');

        return Promotion::query()->create($this->attributes($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Promotion $promotion, array $data, User $actor): Promotion
    {
        $this->authorizeMutation($actor, $promotion->branch_id, 'promotions.edit');
        $actor->authorizeBranch($data['branch_id'] ?? $promotion->branch_id);

        $promotion->fill($this->attributes($data, $promotion))->save();

        return $promotion->refresh();
    }

    public function delete(Promotion $promotion, User $actor): void
    {
        $this->authorizeMutation($actor, $promotion->branch_id, 'promotions.delete');
        $promotion->delete();
    }

    /**
     * @param  Collection<int, SaleItem>  $items
     * @return array{promotion: Promotion|null, discount: float}
     */
    public function discountForSaleItems(mixed $promotionId, int $branchId, Collection $items, float $currentTotal): array
    {
        if ($promotionId === null || $promotionId === '') {
            return ['promotion' => null, 'discount' => 0.0];
        }

        $promotion = Promotion::query()
            ->with(['category', 'buyMedicine', 'getMedicine'])
            ->lockForUpdate()
            ->findOrFail($promotionId);

        $this->ensureUsable($promotion, $branchId, $currentTotal);

        $baseAmount = $this->baseAmount($promotion, $items, $currentTotal);
        $discount = match ($promotion->type) {
            PromotionType::Percent => round($baseAmount * (float) $promotion->discount_percent / 100, 2),
            PromotionType::Nominal => min(round((float) $promotion->discount_amount, 2), $baseAmount),
            PromotionType::BuyXGetY => $this->buyXGetYDiscount($promotion, $items, $baseAmount),
        };

        return [
            'promotion' => $promotion,
            'discount' => min(max(round($discount, 2), 0), $currentTotal),
        ];
    }

    public function markUsed(Promotion $promotion): void
    {
        Promotion::query()
            ->whereKey($promotion->id)
            ->update(['usage_count' => DB::raw('usage_count + 1')]);
    }

    private function ensureUsable(Promotion $promotion, int $branchId, float $currentTotal): void
    {
        if (! $promotion->is_active) {
            throw ValidationException::withMessages([
                'promotion_id' => 'Promo tidak aktif.',
            ]);
        }

        if ($promotion->branch_id !== null && (int) $promotion->branch_id !== $branchId) {
            throw ValidationException::withMessages([
                'promotion_id' => 'Promo tidak berlaku untuk cabang penjualan ini.',
            ]);
        }

        if (now()->lt($promotion->starts_at) || now()->gt($promotion->ends_at)) {
            throw ValidationException::withMessages([
                'promotion_id' => 'Promo berada di luar periode berlaku.',
            ]);
        }

        if ($promotion->usage_limit !== null && $promotion->usage_count >= $promotion->usage_limit) {
            throw ValidationException::withMessages([
                'promotion_id' => 'Kuota penggunaan promo sudah habis.',
            ]);
        }

        if ((float) $promotion->minimum_purchase > $currentTotal) {
            throw ValidationException::withMessages([
                'promotion_id' => 'Total penjualan belum memenuhi minimal pembelian promo.',
            ]);
        }
    }

    /**
     * @param  Collection<int, SaleItem>  $items
     */
    private function baseAmount(Promotion $promotion, Collection $items, float $currentTotal): float
    {
        if ($promotion->medicine_category_id === null) {
            return $currentTotal;
        }

        return round((float) $items
            ->filter(fn (SaleItem $item): bool => (int) ($item->medicine?->medicine_category_id ?? 0) === (int) $promotion->medicine_category_id)
            ->sum(fn (SaleItem $item): float => (float) $item->line_total), 2);
    }

    /**
     * @param  Collection<int, SaleItem>  $items
     */
    private function buyXGetYDiscount(Promotion $promotion, Collection $items, float $baseAmount): float
    {
        if ($promotion->buy_medicine_id === null || $promotion->buy_quantity < 1 || $promotion->get_quantity < 1) {
            throw ValidationException::withMessages([
                'promotion_id' => 'Aturan Buy X Get Y belum lengkap.',
            ]);
        }

        $buyItems = $items->filter(fn (SaleItem $item): bool => (int) $item->medicine_id === (int) $promotion->buy_medicine_id);
        $quantity = (int) floor((float) $buyItems->sum(fn (SaleItem $item): float => (float) $item->quantity));

        if ($quantity < $promotion->buy_quantity) {
            throw ValidationException::withMessages([
                'promotion_id' => 'Jumlah item belum memenuhi syarat Buy X Get Y.',
            ]);
        }

        $freeQuantity = intdiv($quantity, $promotion->buy_quantity) * $promotion->get_quantity;
        $getItem = $items->first(fn (SaleItem $item): bool => (int) $item->medicine_id === (int) ($promotion->get_medicine_id ?? $promotion->buy_medicine_id));
        $buyItem = $buyItems->first();
        $unitPrice = (float) ($getItem?->unit_price ?? $buyItem?->unit_price ?? 0);

        return min(round($freeQuantity * $unitPrice, 2), $baseAmount);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?Promotion $promotion = null): array
    {
        return [
            'branch_id' => $data['branch_id'] ?? null,
            'medicine_category_id' => $data['medicine_category_id'] ?? null,
            'supplier_id' => $data['supplier_id'] ?? null,
            'buy_medicine_id' => $data['buy_medicine_id'] ?? null,
            'get_medicine_id' => $data['get_medicine_id'] ?? null,
            'code' => $this->codeGenerator->resolve('promotion', $data['code'] ?? null, 'promotions', 'code', $promotion?->id),
            'name' => $data['name'],
            'type' => $data['type'],
            'discount_percent' => $data['discount_percent'] ?? 0,
            'discount_amount' => $data['discount_amount'] ?? 0,
            'minimum_purchase' => $data['minimum_purchase'] ?? 0,
            'buy_quantity' => $data['buy_quantity'] ?? 0,
            'get_quantity' => $data['get_quantity'] ?? 0,
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'usage_limit' => $data['usage_limit'] ?? null,
            'is_active' => $data['is_active'] ?? true,
            'notes' => $data['notes'] ?? null,
        ];
    }

    private function authorizeMutation(User $actor, mixed $branchId, string $permission): void
    {
        $actor->authorizeBranch($branchId);

        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola promosi.');
        }
    }
}
