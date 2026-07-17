<?php

namespace App\Policies;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Models\ReturnOrder;
use App\Models\User;

class ReturnOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('returns.view');
    }

    public function view(User $user, ReturnOrder $returnOrder): bool
    {
        return $user->hasPermission('returns.view')
            && $user->canAccessBranch($returnOrder->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('returns.create');
    }

    public function update(User $user, ReturnOrder $returnOrder): bool
    {
        return $user->canAccessBranch($returnOrder->branch_id)
            && $returnOrder->canBeCancelled()
            && $user->hasPermission('returns.edit');
    }

    public function submit(User $user, ReturnOrder $returnOrder): bool
    {
        return $user->canAccessBranch($returnOrder->branch_id)
            && $returnOrder->canBeSubmitted()
            && $user->hasPermission('returns.edit');
    }

    public function approve(User $user, ReturnOrder $returnOrder): bool
    {
        if (! $user->canAccessBranch($returnOrder->branch_id)) {
            return false;
        }

        if ($returnOrder->type === ReturnOrderType::Sale) {
            return $returnOrder->canBeApproved()
                && (int) $returnOrder->created_by !== (int) $user->id
                && $this->canApproveCustomerReturnStage($user, $returnOrder);
        }

        return $returnOrder->canBeApproved() && $user->hasPermission('returns.approve');
    }

    public function reject(User $user, ReturnOrder $returnOrder): bool
    {
        if (! $user->canAccessBranch($returnOrder->branch_id)) {
            return false;
        }

        if ($returnOrder->type === ReturnOrderType::Sale) {
            return $returnOrder->canBeRejected()
                && (int) $returnOrder->created_by !== (int) $user->id
                && $this->canApproveCustomerReturnStage($user, $returnOrder);
        }

        return $returnOrder->canBeRejected() && $user->hasPermission('returns.approve');
    }

    public function send(User $user, ReturnOrder $returnOrder): bool
    {
        return $user->canAccessBranch($returnOrder->branch_id)
            && $returnOrder->canBeSentToSupplier()
            && $user->hasPermission('returns.approve');
    }

    public function receive(User $user, ReturnOrder $returnOrder): bool
    {
        return $user->canAccessBranch($returnOrder->branch_id)
            && $returnOrder->canBeReceivedBySupplier()
            && $user->hasPermission('returns.approve');
    }

    public function creditNote(User $user, ReturnOrder $returnOrder): bool
    {
        return $user->canAccessBranch($returnOrder->branch_id)
            && in_array($returnOrder->status, [
                ReturnOrderStatus::WaitingCreditNote,
                ReturnOrderStatus::ReceivedBySupplier,
            ], true)
            && ! $returnOrder->hasRegisteredCreditNote()
            && $user->hasPermission('returns.approve');
    }

    public function complete(User $user, ReturnOrder $returnOrder): bool
    {
        return $user->canAccessBranch($returnOrder->branch_id)
            && $returnOrder->canBeCompleted()
            && $user->hasPermission('returns.approve');
    }

    public function startInspection(User $user, ReturnOrder $returnOrder): bool
    {
        return $user->canAccessBranch($returnOrder->branch_id)
            && $returnOrder->type === ReturnOrderType::Sale
            && $returnOrder->status === ReturnOrderStatus::Approved
            && in_array($returnOrder->inspection_status, [null, 'waiting_inspection'], true)
            && $returnOrder->inventory_posted_at === null
            && $user->hasPermission('returns.approve');
    }

    public function completeInspection(User $user, ReturnOrder $returnOrder): bool
    {
        return $user->canAccessBranch($returnOrder->branch_id)
            && $returnOrder->type === ReturnOrderType::Sale
            && $returnOrder->status === ReturnOrderStatus::Approved
            && $returnOrder->inspection_status === 'inspection_in_progress'
            && $returnOrder->inventory_posted_at === null
            && $user->hasPermission('returns.approve');
    }

    public function delete(User $user, ReturnOrder $returnOrder): bool
    {
        return $user->canAccessBranch($returnOrder->branch_id)
            && $returnOrder->canBeCancelled()
            && $user->hasPermission('returns.delete');
    }

    private function canApproveCustomerReturnStage(User $user, ReturnOrder $returnOrder): bool
    {
        if ($user->hasRole('super-admin') && $user->hasPermission('returns.approve')) {
            return true;
        }

        return match ($returnOrder->status) {
            ReturnOrderStatus::WaitingPharmacistApproval => $user->hasRole('apoteker'),
            ReturnOrderStatus::WaitingOwnerApproval => $user->hasRole('owner'),
            default => $user->hasPermission('returns.approve'),
        };
    }
}
