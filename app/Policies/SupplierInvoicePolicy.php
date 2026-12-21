<?php

namespace App\Policies;

use App\Models\SupplierInvoice;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/** Tagihan supplier memakai permission sendiri (`supplier_invoice`). */
class SupplierInvoicePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('view_any_supplier_invoice');
    }

    public function view(User $user, SupplierInvoice $supplierInvoice): bool
    {
        return $user->can('view_supplier_invoice');
    }

    public function create(User $user): bool
    {
        return $user->can('create_supplier_invoice');
    }

    public function update(User $user, SupplierInvoice $supplierInvoice): bool
    {
        return $user->can('update_supplier_invoice');
    }

    public function delete(User $user, SupplierInvoice $supplierInvoice): bool
    {
        return $user->can('delete_supplier_invoice');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('delete_any_supplier_invoice');
    }
}
