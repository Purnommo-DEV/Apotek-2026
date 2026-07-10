<?php

namespace App\Policies;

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
        return $user->hasPermission('returns.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('returns.create');
    }

    public function update(User $user, ReturnOrder $returnOrder): bool
    {
        return $returnOrder->canBeCancelled() && $user->hasPermission('returns.edit');
    }

    public function submit(User $user, ReturnOrder $returnOrder): bool
    {
        return $returnOrder->canBeSubmitted() && $user->hasPermission('returns.edit');
    }

    public function approve(User $user, ReturnOrder $returnOrder): bool
    {
        return $returnOrder->canBeApproved() && $user->hasPermission('returns.approve');
    }

    public function reject(User $user, ReturnOrder $returnOrder): bool
    {
        return $returnOrder->canBeRejected() && $user->hasPermission('returns.approve');
    }

    public function send(User $user, ReturnOrder $returnOrder): bool
    {
        return $returnOrder->canBeSentToSupplier() && $user->hasPermission('returns.approve');
    }

    public function receive(User $user, ReturnOrder $returnOrder): bool
    {
        return $returnOrder->canBeReceivedBySupplier() && $user->hasPermission('returns.approve');
    }

    public function creditNote(User $user, ReturnOrder $returnOrder): bool
    {
        return in_array($returnOrder->status, [
            \App\Enums\ReturnOrderStatus::WaitingCreditNote,
            \App\Enums\ReturnOrderStatus::ReceivedBySupplier,
        ], true) && $user->hasPermission('returns.approve');
    }

    public function complete(User $user, ReturnOrder $returnOrder): bool
    {
        return $returnOrder->canBeCompleted() && $user->hasPermission('returns.approve');
    }

    public function delete(User $user, ReturnOrder $returnOrder): bool
    {
        return $returnOrder->canBeCancelled() && $user->hasPermission('returns.delete');
    }
}
