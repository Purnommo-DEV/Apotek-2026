<?php

namespace App\Policies;

use App\Models\SupplierDebt;
use App\Models\User;

class SupplierDebtPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('supplier-debts.view');
    }

    public function view(User $user, SupplierDebt $supplierDebt): bool
    {
        return $user->hasPermission('supplier-debts.view')
            && $user->canAccessBranch($supplierDebt->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('supplier-debts.create');
    }

    public function update(User $user, SupplierDebt $supplierDebt): bool
    {
        return $user->hasPermission('supplier-debts.edit')
            && $user->canAccessBranch($supplierDebt->branch_id);
    }

    public function delete(User $user, SupplierDebt $supplierDebt): bool
    {
        return $user->hasPermission('supplier-debts.delete')
            && $user->canAccessBranch($supplierDebt->branch_id);
    }
}
