<?php

namespace App\Policies;

use App\Models\PurchaseOrder;
use App\Models\User;

class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('purchases.view');
    }

    public function view(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->hasPermission('purchases.view')
            && $user->canAccessBranch($purchaseOrder->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('purchases.create');
    }

    public function update(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->hasPermission('purchases.edit')
            && $user->canAccessBranch($purchaseOrder->branch_id);
    }

    public function receive(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->hasPermission('purchases.edit')
            && $user->canAccessBranch($purchaseOrder->branch_id);
    }

    public function approve(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->hasPermission('purchases.approve')
            && $user->canAccessBranch($purchaseOrder->branch_id);
    }

    public function delete(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->hasPermission('purchases.delete')
            && $user->canAccessBranch($purchaseOrder->branch_id);
    }
}
