<?php

namespace App\Policies;

use App\Models\SupplierPayment;
use App\Models\User;

class SupplierPaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('supplier-payments.view');
    }

    public function view(User $user, SupplierPayment $supplierPayment): bool
    {
        return $user->hasPermission('supplier-payments.view')
            && $user->canAccessBranch($supplierPayment->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('supplier-payments.create');
    }

    public function update(User $user, SupplierPayment $supplierPayment): bool
    {
        return $user->hasPermission('supplier-payments.edit')
            && $user->canAccessBranch($supplierPayment->branch_id)
            && $supplierPayment->isEditable();
    }

    public function verify(User $user, SupplierPayment $supplierPayment): bool
    {
        return $user->hasPermission('supplier-payments.approve')
            && $user->canAccessBranch($supplierPayment->branch_id)
            && $supplierPayment->canVerify();
    }

    public function settle(User $user, SupplierPayment $supplierPayment): bool
    {
        return $user->hasPermission('supplier-payments.approve')
            && $user->canAccessBranch($supplierPayment->branch_id)
            && $supplierPayment->canSettle();
    }

    public function cancel(User $user, SupplierPayment $supplierPayment): bool
    {
        return $user->hasPermission('supplier-payments.delete')
            && $user->canAccessBranch($supplierPayment->branch_id)
            && $supplierPayment->canCancel();
    }

    public function export(User $user, SupplierPayment $supplierPayment): bool
    {
        return $user->hasPermission('supplier-payments.export')
            && $user->canAccessBranch($supplierPayment->branch_id);
    }
}
