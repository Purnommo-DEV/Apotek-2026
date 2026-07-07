<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WarehouseMapping;

class WarehouseMappingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('warehouses.view');
    }

    public function view(User $user, WarehouseMapping $warehouseMapping): bool
    {
        return $user->hasPermission('warehouses.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('warehouses.create');
    }

    public function update(User $user, WarehouseMapping $warehouseMapping): bool
    {
        return $user->hasPermission('warehouses.edit');
    }

    public function delete(User $user, WarehouseMapping $warehouseMapping): bool
    {
        return $user->hasPermission('warehouses.delete');
    }
}
