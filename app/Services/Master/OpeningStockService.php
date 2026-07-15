<?php

namespace App\Services\Master;

use App\Enums\OpeningStockSource;
use App\Enums\StockMovementType;
use App\Models\Medicine;
use App\Models\OpeningStock;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\PricingEngine;
use App\Services\Foundation\ProductUnitConversionService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpeningStockService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly ProductUnitConversionService $unitConversionService,
        private readonly InventoryEngine $inventoryEngine,
        private readonly PricingEngine $pricingEngine
    ) {}

    /**
     * @return Builder<OpeningStock>
     */
    public function query(?string $branchId = null, ?string $medicineId = null, ?string $source = null): Builder
    {
        return OpeningStock::query()
            ->with([
                'branch:id,code,name',
                'warehouse:id,code,name',
                'medicine:id,barcode,name,medicine_unit_id',
                'medicine.unit:id,name,symbol',
                'unit:id,name,symbol',
                'creator:id,name,email',
                'stock:id,quantity',
            ])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($medicineId !== null && $medicineId !== '', fn (Builder $query) => $query->where('medicine_id', $medicineId))
            ->when($source !== null && $source !== '', fn (Builder $query) => $query->where('source', $source))
            ->latest('opening_date')
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): OpeningStock
    {
        $actor->authorizeBranch($data['branch_id'] ?? null);

        return DB::transaction(function () use ($data, $actor): OpeningStock {
            $medicine = Medicine::query()->with('unitConversions')->findOrFail($data['medicine_id']);
            $warehouseId = $data['warehouse_id'] ?? null;

            if ($warehouseId !== null) {
                $warehouse = Warehouse::query()->findOrFail($warehouseId);
                if ((int) $warehouse->branch_id !== (int) $data['branch_id']) {
                    throw ValidationException::withMessages([
                        'warehouse_id' => 'Gudang harus berada pada cabang yang dipilih.',
                    ]);
                }
            }

            $unit = $this->unitConversionService->toBase($medicine, $data['quantity'], $data['unit_id'] ?? null, 'stock');
            $baseQuantity = round((float) $unit['base_quantity'], 2);
            $acquisitionCost = round((float) ($data['acquisition_cost'] ?? 0), 2);
            $openingDate = Carbon::parse($data['opening_date']);

            $opening = OpeningStock::query()->create([
                'branch_id' => $data['branch_id'],
                'warehouse_id' => $warehouseId,
                'medicine_id' => $medicine->id,
                'unit_id' => $unit['unit_id'],
                'created_by' => $actor->id,
                'opening_number' => $this->documentNumberService->resolve(
                    'opening-stock',
                    $data['opening_number'] ?? null,
                    'opening_stocks',
                    'opening_number',
                    null,
                    $openingDate
                ),
                'opening_date' => $openingDate->toDateString(),
                'source' => OpeningStockSource::from($data['source']),
                'batch_number' => $data['batch_number'],
                'expired_at' => $data['expired_at'],
                'quantity' => round((float) $data['quantity'], 2),
                'conversion_factor' => $unit['conversion_factor'],
                'base_quantity' => $baseQuantity,
                'acquisition_cost' => $acquisitionCost,
                'inventory_value' => round($baseQuantity * $acquisitionCost, 2),
                'notes' => $data['notes'] ?? null,
            ]);

            $stock = $this->inventoryEngine->increase([
                'branch_id' => $opening->branch_id,
                'warehouse_id' => $opening->warehouse_id,
                'medicine_id' => $opening->medicine_id,
                'unit_id' => $opening->unit_id,
                'batch_number' => $opening->batch_number,
                'expired_at' => $opening->expired_at,
                'received_at' => $opening->opening_date,
                'quantity' => $baseQuantity,
                'reference_number' => $opening->opening_number,
                'unit_quantity' => (float) $opening->quantity,
                'conversion_factor' => (float) $opening->conversion_factor,
                'notes' => $opening->notes ?: $opening->source->label(),
            ], StockMovementType::OpeningStock, $actor);

            $opening->fill(['medicine_stock_id' => $stock->id])->save();
            $this->pricingEngine->syncSellingPriceFromCostReference($medicine->refresh());

            return $opening->refresh()->load([
                'branch',
                'warehouse',
                'medicine.unit',
                'unit',
                'creator',
                'stock',
            ]);
        });
    }
}
