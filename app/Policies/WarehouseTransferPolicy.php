<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WarehouseTransfer;

class WarehouseTransferPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('warehouse-transfers.view');
    }

    public function view(User $user, WarehouseTransfer $warehouseTransfer): bool
    {
        return $user->hasPermission('warehouse-transfers.view')
            && $warehouseTransfer->isAccessibleTo($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('warehouse-transfers.create');
    }

    public function update(User $user, WarehouseTransfer $warehouseTransfer): bool
    {
        return $user->hasPermission('warehouse-transfers.edit')
            && $warehouseTransfer->isAccessibleTo($user);
    }

    public function delete(User $user, WarehouseTransfer $warehouseTransfer): bool
    {
        return $user->hasPermission('warehouse-transfers.delete')
            && $warehouseTransfer->isAccessibleTo($user);
    }

    public function approve(User $user, WarehouseTransfer $warehouseTransfer): bool
    {
        return $user->hasPermission('warehouse-transfers.approve')
            && $warehouseTransfer->isAccessibleTo($user);
    }
}
