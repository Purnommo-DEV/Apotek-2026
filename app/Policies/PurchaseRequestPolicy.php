<?php

namespace App\Policies;

use App\Models\PurchaseRequest;
use App\Models\User;

class PurchaseRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('purchase-requests.view');
    }

    public function view(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $user->hasPermission('purchase-requests.view')
            && $user->canAccessBranch($purchaseRequest->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('purchase-requests.create');
    }

    public function update(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $user->hasPermission('purchase-requests.edit')
            && $user->canAccessBranch($purchaseRequest->branch_id)
            && $purchaseRequest->isEditable();
    }

    public function approve(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $user->hasPermission('purchase-requests.approve')
            && $user->canAccessBranch($purchaseRequest->branch_id)
            && (int) $purchaseRequest->requested_by !== (int) $user->id;
    }

    public function delete(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $user->hasPermission('purchase-requests.delete')
            && $user->canAccessBranch($purchaseRequest->branch_id)
            && $purchaseRequest->isEditable();
    }

    public function export(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $user->hasPermission('purchase-requests.export')
            && $user->canAccessBranch($purchaseRequest->branch_id);
    }
}
