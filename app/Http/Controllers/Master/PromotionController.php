<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\MedicineStatus;
use App\Enums\PromotionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Promotion\StorePromotionRequest;
use App\Http\Requests\Promotion\UpdatePromotionRequest;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Promotion;
use App\Models\Supplier;
use App\Services\Master\PromotionService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class PromotionController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Promotion::class);

        return view('master.promotions.index', [
            'types' => PromotionType::cases(),
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'categories' => MedicineCategory::query()->orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'code', 'name']),
            'medicines' => Medicine::query()
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'barcode', 'name']),
        ]);
    }

    public function datatable(Request $request, PromotionService $promotionService): JsonResponse
    {
        Gate::authorize('viewAny', Promotion::class);

        return DataTables::eloquent($promotionService->query(
            $request->string('type')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('active')->toString()
        ))
            ->addColumn('type_label', fn (Promotion $promotion): string => $promotion->type->label())
            ->addColumn('branch_name', fn (Promotion $promotion): string => $promotion->branch?->name ?? 'Semua Cabang')
            ->addColumn('category_name', fn (Promotion $promotion): string => $promotion->category?->name ?? '-')
            ->addColumn('supplier_name', fn (Promotion $promotion): string => $promotion->supplier?->name ?? '-')
            ->addColumn('period_label', fn (Promotion $promotion): string => $this->dateTimeValue($promotion->starts_at).' - '.$this->dateTimeValue($promotion->ends_at))
            ->addColumn('discount_label', fn (Promotion $promotion): string => $this->discountLabel($promotion))
            ->addColumn('usage_label', fn (Promotion $promotion): string => $promotion->usage_count.'/'.($promotion->usage_limit ?? 'Tanpa batas'))
            ->addColumn('active_label', fn (Promotion $promotion): string => $promotion->is_active ? 'Aktif' : 'Tidak Aktif')
            ->addColumn('can_edit', fn (Promotion $promotion): bool => $request->user()->can('update', $promotion))
            ->addColumn('can_delete', fn (Promotion $promotion): bool => $request->user()->can('delete', $promotion))
            ->toJson();
    }

    public function store(StorePromotionRequest $request, PromotionService $promotionService): JsonResponse
    {
        $promotion = $promotionService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Promo berhasil ditambahkan.',
            'data' => $this->payload($promotion),
        ], 201);
    }

    public function show(Promotion $promotion): JsonResponse
    {
        Gate::authorize('view', $promotion);

        return response()->json(['data' => $this->payload($promotion)]);
    }

    public function update(UpdatePromotionRequest $request, Promotion $promotion, PromotionService $promotionService): JsonResponse
    {
        $promotion = $promotionService->update($promotion, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Promo berhasil diperbarui.',
            'data' => $this->payload($promotion),
        ]);
    }

    public function destroy(Promotion $promotion, PromotionService $promotionService): JsonResponse
    {
        Gate::authorize('delete', $promotion);

        $promotionService->delete($promotion, request()->user());

        return response()->json(['message' => 'Promo berhasil dihapus.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Promotion $promotion): array
    {
        return [
            'id' => $promotion->id,
            'branch_id' => $promotion->branch_id,
            'medicine_category_id' => $promotion->medicine_category_id,
            'supplier_id' => $promotion->supplier_id,
            'buy_medicine_id' => $promotion->buy_medicine_id,
            'get_medicine_id' => $promotion->get_medicine_id,
            'code' => $promotion->code,
            'name' => $promotion->name,
            'type' => $promotion->type->value,
            'discount_percent' => $promotion->discount_percent,
            'discount_amount' => $promotion->discount_amount,
            'minimum_purchase' => $promotion->minimum_purchase,
            'buy_quantity' => $promotion->buy_quantity,
            'get_quantity' => $promotion->get_quantity,
            'starts_at' => $promotion->starts_at?->format('Y-m-d\TH:i'),
            'ends_at' => $promotion->ends_at?->format('Y-m-d\TH:i'),
            'usage_limit' => $promotion->usage_limit,
            'usage_count' => $promotion->usage_count,
            'is_active' => $promotion->is_active,
            'notes' => $promotion->notes,
        ];
    }

    private function discountLabel(Promotion $promotion): string
    {
        return match ($promotion->type) {
            PromotionType::Percent => percentage($promotion->discount_percent, 2),
            PromotionType::Nominal => $this->money($promotion->discount_amount),
            PromotionType::BuyXGetY => "Beli {$promotion->buy_quantity} Gratis {$promotion->get_quantity}",
        };
    }

    private function money(mixed $value): string
    {
        return currency($value);
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return datetime_id($value);
        }

        return '-';
    }
}
