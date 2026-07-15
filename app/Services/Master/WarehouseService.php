<?php

namespace App\Services\Master;

use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseMapping;
use App\Services\Foundation\CodeGeneratorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class WarehouseService
{
    public function __construct(private readonly CodeGeneratorService $codeGenerator) {}

    /**
     * @return Builder<Warehouse>
     */
    public function query(?string $type = null, ?string $branchId = null, ?string $status = null): Builder
    {
        return Warehouse::query()
            ->with(['branch:id,code,name'])
            ->withCount(['mappings', 'stocks'])
            ->when($type !== null && $type !== '', fn (Builder $query) => $query->where('type', $type))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->latest('id');
    }

    /**
     * @return Builder<WarehouseMapping>
     */
    public function mappingQuery(?string $branchId = null): Builder
    {
        return WarehouseMapping::query()
            ->with(['branch:id,code,name', 'warehouse:id,branch_id,code,name,type,status'])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Warehouse
    {
        $actor->authorizeBranch($data['branch_id'] ?? null);

        return DB::transaction(function () use ($data): Warehouse {
            $this->syncDefault($data);

            return Warehouse::query()->create($this->attributes($data));
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Warehouse $warehouse, array $data, User $actor): Warehouse
    {
        $actor->authorizeBranch($warehouse->branch_id);
        $actor->authorizeBranch($data['branch_id'] ?? $warehouse->branch_id);

        return DB::transaction(function () use ($warehouse, $data): Warehouse {
            $this->syncDefault($data, $warehouse->id);
            $warehouse->fill($this->attributes($data, $warehouse))->save();

            return $warehouse->refresh();
        });
    }

    public function delete(Warehouse $warehouse, User $actor): void
    {
        $actor->authorizeBranch($warehouse->branch_id);

        $warehouse->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createMapping(array $data, User $actor): WarehouseMapping
    {
        $actor->authorizeBranch($data['branch_id'] ?? null);

        return DB::transaction(function () use ($data): WarehouseMapping {
            $this->syncPrimaryMapping($data);

            return WarehouseMapping::query()->create($this->mappingAttributes($data));
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateMapping(WarehouseMapping $mapping, array $data, User $actor): WarehouseMapping
    {
        $actor->authorizeBranch($mapping->branch_id);
        $actor->authorizeBranch($data['branch_id'] ?? $mapping->branch_id);

        return DB::transaction(function () use ($mapping, $data): WarehouseMapping {
            $this->syncPrimaryMapping($data, $mapping->id);
            $mapping->fill($this->mappingAttributes($data))->save();

            return $mapping->refresh();
        });
    }

    public function deleteMapping(WarehouseMapping $mapping, User $actor): void
    {
        $actor->authorizeBranch($mapping->branch_id);

        $mapping->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?Warehouse $warehouse = null): array
    {
        return [
            'branch_id' => $data['branch_id'] ?? null,
            'code' => $this->codeGenerator->resolve('warehouse', $data['code'] ?? null, 'warehouses', 'code', $warehouse?->id),
            'name' => $data['name'],
            'type' => $data['type'],
            'status' => $data['status'],
            'is_default' => $data['is_default'] ?? false,
            'address' => $data['address'] ?? null,
            'phone' => $data['phone'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mappingAttributes(array $data): array
    {
        return [
            'branch_id' => $data['branch_id'],
            'warehouse_id' => $data['warehouse_id'],
            'is_primary' => $data['is_primary'] ?? false,
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncDefault(array $data, ?int $exceptId = null): void
    {
        if (! ($data['is_default'] ?? false)) {
            return;
        }

        Warehouse::query()
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->where('branch_id', $data['branch_id'] ?? null)
            ->update(['is_default' => false]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncPrimaryMapping(array $data, ?int $exceptId = null): void
    {
        if (! ($data['is_primary'] ?? false)) {
            return;
        }

        WarehouseMapping::query()
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->where('branch_id', $data['branch_id'])
            ->update(['is_primary' => false]);
    }
}
