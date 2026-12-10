<?php

namespace App\Policies;

use App\Models\SupplierDeliveryMemo;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class SupplierDeliveryMemoPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('view_any_supplier_delivery_memo');
    }

    public function view(User $user, SupplierDeliveryMemo $memo): bool
    {
        return $user->can('view_supplier_delivery_memo');
    }

    public function create(User $user): bool
    {
        return $user->can('create_supplier_delivery_memo');
    }

    public function update(User $user, SupplierDeliveryMemo $memo): bool
    {
        return $user->can('update_supplier_delivery_memo');
    }

    public function delete(User $user, SupplierDeliveryMemo $memo): bool
    {
        return $user->can('delete_supplier_delivery_memo');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('delete_any_supplier_delivery_memo');
    }
}
