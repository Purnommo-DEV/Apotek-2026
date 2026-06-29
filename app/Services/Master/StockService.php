<?php

namespace App\Services\Master;

use App\Enums\StockMovementType;
use App\Enums\StockOpnameStatus;
use App\Models\MedicineStock;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    /**
     * @return Builder<MedicineStock>
     */
    public function query(?string $branchId = null, ?string $medicineId = null, ?string $expiryStatus = null, string $strategy = 'fefo'): Builder
    {
        $query = MedicineStock::query()
            ->with(['branch:id,code,name', 'medicine:id,barcode,name,minimum_stock,medicine_unit_id', 'medicine.unit:id,name,symbol'])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($medicineId !== null && $medicineId !== '', fn (Builder $query) => $query->where('medicine_id', $medicineId))
            ->when($expiryStatus === 'expired', fn (Builder $query) => $query->whereDate('expired_at', '<', now()->toDateString()))
            ->when($expiryStatus === 'near_expiry', fn (Builder $query) => $query
                ->whereDate('expired_at', '>=', now()->toDateString())
                ->whereDate('expired_at', '<=', now()->addDays(90)->toDateString()))
            ->when($expiryStatus === 'available', fn (Builder $query) => $query->whereDate('expired_at', '>=', now()->toDateString()));

        if ($strategy === 'fifo') {
            return $query->orderByRaw('received_at is null')
                ->orderBy('received_at')
                ->orderBy('id');
        }

        return $query->orderBy('expired_at')
            ->orderByRaw('received_at is null')
            ->orderBy('received_at')
            ->orderBy('id');
    }

    /**
     * @return Builder<StockMovement>
     */
    public function movementQuery(?string $branchId = null, ?string $medicineId = null, ?string $movementType = null): Builder
    {
        return StockMovement::query()
            ->with(['branch:id,code,name', 'medicine:id,barcode,name,medicine_unit_id', 'medicine.unit:id,name,symbol', 'creator:id,name,email'])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($medicineId !== null && $medicineId !== '', fn (Builder $query) => $query->where('medicine_id', $medicineId))
            ->when($movementType !== null && $movementType !== '', fn (Builder $query) => $query->where('movement_type', $movementType))
            ->latest('movement_at')
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function adjust(array $data, User $actor): MedicineStock
    {
        return DB::transaction(function () use ($data, $actor): MedicineStock {
            $stock = $this->findOrCreateStock($data);

            $before = (float) $stock->quantity;
            $movementType = StockMovementType::from($data['movement_type']);
            $quantity = (float) $data['quantity'];
            $change = match ($movementType) {
                StockMovementType::AdjustmentIn => $quantity,
                StockMovementType::AdjustmentOut => -$quantity,
                StockMovementType::Correction => $quantity - $before,
                default => throw ValidationException::withMessages([
                    'movement_type' => 'Jenis mutasi tidak valid untuk penyesuaian stok.',
                ]),
            };
            $after = $before + $change;

            if ($after < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Stok tidak mencukupi untuk penyesuaian keluar.',
                ]);
            }

            $stock->fill([
                'received_at' => $data['received_at'] ?? $stock->received_at,
                'quantity' => $after,
            ])->save();

            $this->recordMovement($stock, $movementType, $before, $change, $after, $actor, $data['reference_number'] ?? null, $data['notes'] ?? null);

            return $stock->load(['branch', 'medicine.unit']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function opname(array $data, User $actor): StockOpname
    {
        return DB::transaction(function () use ($data, $actor): StockOpname {
            $stock = MedicineStock::query()
                ->with(['branch', 'medicine'])
                ->lockForUpdate()
                ->findOrFail($data['medicine_stock_id']);

            $before = (float) $stock->quantity;
            $counted = (float) $data['counted_quantity'];
            $difference = $counted - $before;

            $opname = StockOpname::query()->create([
                'branch_id' => $stock->branch_id,
                'created_by' => $actor->id,
                'opname_number' => $this->nextOpnameNumber(),
                'opname_date' => $data['opname_date'],
                'status' => StockOpnameStatus::Completed,
                'notes' => $data['notes'] ?? null,
                'completed_at' => now(),
            ]);

            $opname->items()->create([
                'medicine_stock_id' => $stock->id,
                'medicine_id' => $stock->medicine_id,
                'batch_number' => $stock->batch_number,
                'expired_at' => $stock->expired_at,
                'system_quantity' => $before,
                'counted_quantity' => $counted,
                'difference_quantity' => $difference,
                'notes' => $data['notes'] ?? null,
            ]);

            $stock->fill(['quantity' => $counted])->save();

            $this->recordMovement($stock, StockMovementType::Opname, $before, $difference, $counted, $actor, $opname->opname_number, $data['notes'] ?? null);

            return $opname->load(['branch', 'creator', 'items.medicine', 'items.stock']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function findOrCreateStock(array $data): MedicineStock
    {
        $stock = MedicineStock::query()
            ->where('branch_id', $data['branch_id'])
            ->where('medicine_id', $data['medicine_id'])
            ->where('batch_number', $data['batch_number'])
            ->whereDate('expired_at', $data['expired_at'])
            ->lockForUpdate()
            ->first();

        if ($stock !== null) {
            return $stock;
        }

        return MedicineStock::query()->create([
            'branch_id' => $data['branch_id'],
            'medicine_id' => $data['medicine_id'],
            'batch_number' => $data['batch_number'],
            'expired_at' => $data['expired_at'],
            'received_at' => $data['received_at'] ?? now()->toDateString(),
            'quantity' => 0,
        ]);
    }

    private function recordMovement(
        MedicineStock $stock,
        StockMovementType $movementType,
        float $before,
        float $change,
        float $after,
        User $actor,
        ?string $referenceNumber = null,
        ?string $notes = null
    ): StockMovement {
        return StockMovement::query()->create([
            'branch_id' => $stock->branch_id,
            'medicine_id' => $stock->medicine_id,
            'medicine_stock_id' => $stock->id,
            'created_by' => $actor->id,
            'movement_type' => $movementType,
            'reference_number' => $referenceNumber,
            'batch_number' => $stock->batch_number,
            'expired_at' => $stock->expired_at,
            'quantity_before' => $before,
            'quantity_change' => $change,
            'quantity_after' => $after,
            'movement_at' => now(),
            'notes' => $notes,
        ]);
    }

    private function nextOpnameNumber(): string
    {
        $prefix = 'OPN-'.now()->format('Ymd').'-';
        $count = StockOpname::query()
            ->where('opname_number', 'like', $prefix.'%')
            ->count() + 1;

        return $prefix.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
    }
}
