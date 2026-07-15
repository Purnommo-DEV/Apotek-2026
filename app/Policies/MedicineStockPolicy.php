<?php

namespace App\Policies;

use App\Models\MedicineStock;
use App\Models\User;

class MedicineStockPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('stocks.view');
    }

    public function view(User $user, MedicineStock $medicineStock): bool
    {
        return $user->hasPermission('stocks.view')
            && $user->canAccessBranch($medicineStock->branch_id);
    }

    public function adjust(User $user): bool
    {
        return $user->hasPermission('stocks.edit');
    }

    public function opname(User $user, MedicineStock $medicineStock): bool
    {
        return $user->hasPermission('stocks.edit')
            && $user->canAccessBranch($medicineStock->branch_id);
    }
}
