<?php

namespace App\Services\Master;

use App\Enums\StockMovementType;
use App\Enums\WarehouseStatus;
use App\Enums\WarehouseTransferStatus;
use App\Models\MedicineStock;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\ProductUnitConversionService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarehouseTransferService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly InventoryEngine $inventoryEngine,
        private readonly ProductUnitConversionService $unitConversionService
    ) {}

    /**
     * @return Builder<WarehouseTransfer>
     */
    public function query(?string $status = null, ?string $warehouseId = null): Builder
    {
        return WarehouseTransfer::query()
            ->with([
                'sourceWarehouse:id,code,name',
                'destinationWarehouse:id,code,name',
                'requester:id,name,email',
                'approver:id,name,email',
                'shipper:id,name,email',
                'receiver:id,name,email',
            ])
            ->withCount('items')
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($warehouseId !== null && $warehouseId !== '', function (Builder $query) use ($warehouseId): void {
                $query->where(function (Builder $nested) use ($warehouseId): void {
                    $nested->where('source_warehouse_id', $warehouseId)
                        ->orWhere('destination_warehouse_id', $warehouseId);
                });
            })
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): WarehouseTransfer
    {
        return DB::transaction(function () use ($data, $actor): WarehouseTransfer {
            $source = $this->warehouse((int) $data['source_warehouse_id'], 'source_warehouse_id');
            $destination = $this->warehouse((int) $data['destination_warehouse_id'], 'destination_warehouse_id');

            $actor->authorizeBranch($source->branch_id);
            $actor->authorizeBranch($destination->branch_id);

            if ($source->branch_id === null || $destination->branch_id === null) {
                throw ValidationException::withMessages([
                    'destination_warehouse_id' => 'Transfer stok membutuhkan gudang yang terhubung ke cabang.',
                ]);
            }

            $transfer = WarehouseTransfer::query()->create([
                'source_warehouse_id' => $source->id,
                'destination_warehouse_id' => $destination->id,
                'requested_by' => $actor->id,
                'transfer_number' => $this->documentNumberService->resolve(
                    'warehouse-transfer',
                    $data['transfer_number'] ?? null,
                    'warehouse_transfers',
                    'transfer_number',
                    null,
                    Carbon::parse($data['requested_at'])
                ),
                'requested_at' => $data['requested_at'],
                'status' => WarehouseTransferStatus::Requested,
                'notes' => $data['notes'] ?? null,
            ]);

            $sourceStockIds = [];

            foreach ($data['items'] as $index => $item) {
                $sourceStockId = (int) $item['source_stock_id'];
                if (isset($sourceStockIds[$sourceStockId])) {
                    throw ValidationException::withMessages([
                        "items.{$index}.source_stock_id" => 'Batch stok sumber tidak boleh diduplikasi dalam satu transfer.',
                    ]);
                }
                $sourceStockIds[$sourceStockId] = true;

                $stock = MedicineStock::query()
                    ->with('medicine')
                    ->where('warehouse_id', $source->id)
                    ->lockForUpdate()
                    ->findOrFail($sourceStockId);

                $unit = $this->unitConversionService->toBase($stock->medicine, $item['requested_quantity'], $item['unit_id'] ?? null, 'stock');
                $quantity = round((float) $item['requested_quantity'], 2);
                $baseQuantity = $unit['base_quantity'];

                if ((float) $stock->quantity < $baseQuantity) {
                    throw ValidationException::withMessages([
                        "items.{$index}.requested_quantity" => "Stok {$stock->medicine?->name} tidak mencukupi.",
                    ]);
                }

                $transfer->items()->create([
                    'medicine_id' => $stock->medicine_id,
                    'unit_id' => $unit['unit_id'],
                    'source_stock_id' => $stock->id,
                    'batch_number' => $stock->batch_number,
                    'expired_at' => $stock->expired_at,
                    'requested_quantity' => $quantity,
                    'conversion_factor' => $unit['conversion_factor'],
                    'base_requested_quantity' => $baseQuantity,
                    'base_shipped_quantity' => 0,
                    'base_received_quantity' => 0,
                    'notes' => $item['notes'] ?? null,
                ]);
            }

            return $transfer->load($this->relations());
        });
    }

    public function approve(WarehouseTransfer $transfer, User $actor): WarehouseTransfer
    {
        $this->authorizeTransfer($transfer, $actor);

        return $this->statusTransition($transfer, WarehouseTransferStatus::Requested, [
            'status' => WarehouseTransferStatus::Approved,
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function reject(WarehouseTransfer $transfer, array $data, User $actor): WarehouseTransfer
    {
        $this->authorizeTransfer($transfer, $actor);

        return $this->statusTransition($transfer, WarehouseTransferStatus::Requested, [
            'status' => WarehouseTransferStatus::Rejected,
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'rejection_notes' => $data['rejection_notes'],
        ]);
    }

    public function ship(WarehouseTransfer $transfer, User $actor): WarehouseTransfer
    {
        $this->authorizeTransfer($transfer, $actor);

        return DB::transaction(function () use ($transfer, $actor): WarehouseTransfer {
            $transfer = WarehouseTransfer::query()->with('items')->lockForUpdate()->findOrFail($transfer->id);
            $this->ensureStatus($transfer, WarehouseTransferStatus::Approved);

            foreach ($transfer->items as $item) {
                $stock = MedicineStock::query()->lockForUpdate()->findOrFail($item->source_stock_id);
                $baseQuantity = round((float) ($item->base_requested_quantity ?? $item->requested_quantity), 2);
                $this->inventoryEngine->applyToStock($stock, StockMovementType::TransferOut, -1 * $baseQuantity, $actor, [
                    'reference_number' => $transfer->transfer_number,
                    'notes' => $item->notes,
                    'unit_id' => $item->unit_id,
                    'unit_quantity' => -1 * (float) $item->requested_quantity,
                    'conversion_factor' => (float) ($item->conversion_factor ?? 1),
                ]);

                $item->fill([
                    'shipped_quantity' => $item->requested_quantity,
                    'base_shipped_quantity' => $baseQuantity,
                ])->save();
            }

            $transfer->fill([
                'status' => WarehouseTransferStatus::Shipped,
                'shipped_by' => $actor->id,
                'shipped_at' => now(),
            ])->save();

            return $transfer->refresh()->load($this->relations());
        });
    }

    public function receive(WarehouseTransfer $transfer, User $actor): WarehouseTransfer
    {
        $this->authorizeTransfer($transfer, $actor);

        return DB::transaction(function () use ($transfer, $actor): WarehouseTransfer {
            $transfer = WarehouseTransfer::query()
                ->with(['items', 'destinationWarehouse'])
                ->lockForUpdate()
                ->findOrFail($transfer->id);
            $this->ensureStatus($transfer, WarehouseTransferStatus::Shipped);

            $destination = $transfer->destinationWarehouse;

            foreach ($transfer->items as $item) {
                $change = round((float) ($item->base_shipped_quantity ?? $item->shipped_quantity), 2);
                $destinationStock = $this->inventoryEngine->increase([
                    'branch_id' => $destination->branch_id,
                    'warehouse_id' => $destination->id,
                    'medicine_id' => $item->medicine_id,
                    'batch_number' => $item->batch_number,
                    'expired_at' => $item->expired_at,
                    'received_at' => now()->toDateString(),
                    'quantity' => $change,
                    'reference_number' => $transfer->transfer_number,
                    'notes' => $item->notes,
                    'unit_id' => $item->unit_id,
                    'unit_quantity' => (float) $item->shipped_quantity,
                    'conversion_factor' => (float) ($item->conversion_factor ?? 1),
                ], StockMovementType::TransferIn, $actor);

                $item->fill([
                    'destination_stock_id' => $destinationStock->id,
                    'received_quantity' => $item->shipped_quantity,
                    'base_received_quantity' => $change,
                ])->save();
            }

            $transfer->fill([
                'status' => WarehouseTransferStatus::Received,
                'received_by' => $actor->id,
                'received_at' => now(),
            ])->save();

            return $transfer->refresh()->load($this->relations());
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function statusTransition(WarehouseTransfer $transfer, WarehouseTransferStatus $expected, array $attributes): WarehouseTransfer
    {
        return DB::transaction(function () use ($transfer, $expected, $attributes): WarehouseTransfer {
            $transfer = WarehouseTransfer::query()->lockForUpdate()->findOrFail($transfer->id);
            $this->ensureStatus($transfer, $expected);
            $transfer->fill($attributes)->save();

            return $transfer->refresh()->load($this->relations());
        });
    }

    private function ensureStatus(WarehouseTransfer $transfer, WarehouseTransferStatus $expected): void
    {
        if ($transfer->status !== $expected) {
            throw ValidationException::withMessages([
                'status' => "Transfer harus berstatus {$expected->label()}.",
            ]);
        }
    }

    private function authorizeTransfer(WarehouseTransfer $transfer, User $actor): void
    {
        $transfer->loadMissing(['sourceWarehouse:id,branch_id', 'destinationWarehouse:id,branch_id']);
        $actor->authorizeBranch($transfer->sourceWarehouse?->branch_id);
        $actor->authorizeBranch($transfer->destinationWarehouse?->branch_id);
    }

    private function warehouse(int $id, string $field): Warehouse
    {
        $warehouse = Warehouse::query()->findOrFail($id);

        if ($warehouse->status !== WarehouseStatus::Active) {
            throw ValidationException::withMessages([
                $field => 'Gudang harus aktif.',
            ]);
        }

        return $warehouse;
    }

    /**
     * @return array<int, string>
     */
    private function relations(): array
    {
        return [
            'sourceWarehouse',
            'destinationWarehouse',
            'requester',
            'approver',
            'shipper',
            'receiver',
            'items.medicine',
            'items.sourceStock',
            'items.destinationStock',
        ];
    }
}
