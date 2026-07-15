<?php

namespace App\Policies;

use App\Models\SupplierInvoice;
use App\Models\User;

class SupplierInvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('supplier-invoices.view');
    }

    public function view(User $user, SupplierInvoice $supplierInvoice): bool
    {
        return $user->hasPermission('supplier-invoices.view')
            && $user->canAccessBranch($supplierInvoice->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('supplier-invoices.create');
    }

    public function update(User $user, SupplierInvoice $supplierInvoice): bool
    {
        return $user->hasPermission('supplier-invoices.edit')
            && $user->canAccessBranch($supplierInvoice->branch_id)
            && $supplierInvoice->isEditable();
    }

    public function verify(User $user, SupplierInvoice $supplierInvoice): bool
    {
        return $user->hasPermission('supplier-invoices.approve')
            && $user->canAccessBranch($supplierInvoice->branch_id);
    }

    public function cancel(User $user, SupplierInvoice $supplierInvoice): bool
    {
        return $user->hasPermission('supplier-invoices.delete')
            && $user->canAccessBranch($supplierInvoice->branch_id)
            && $supplierInvoice->canCancel();
    }

    public function export(User $user, SupplierInvoice $supplierInvoice): bool
    {
        return $user->hasPermission('supplier-invoices.export')
            && $user->canAccessBranch($supplierInvoice->branch_id);
    }
}
