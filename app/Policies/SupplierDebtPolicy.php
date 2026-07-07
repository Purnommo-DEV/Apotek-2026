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
        return $user->hasPermission('supplier-debts.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('supplier-debts.create');
    }

    public function update(User $user, SupplierDebt $supplierDebt): bool
    {
        return $user->hasPermission('supplier-debts.edit');
    }

    public function delete(User $user, SupplierDebt $supplierDebt): bool
    {
        return $user->hasPermission('supplier-debts.delete');
    }
}
