<?php

namespace App\Policies;

use App\Models\MaterialRoll;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Roll kertas memakai permission yang sama dengan material, karena keduanya
 * dikelola oleh tim yang sama (gudang/purchasing) dan tidak perlu role baru.
 */
class MaterialRollPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('view_any_material');
    }

    public function view(User $user, MaterialRoll $materialRoll): bool
    {
        return $user->can('view_material');
    }

    public function create(User $user): bool
    {
        return $user->can('create_material');
    }

    public function update(User $user, MaterialRoll $materialRoll): bool
    {
        return $user->can('update_material');
    }

    public function delete(User $user, MaterialRoll $materialRoll): bool
    {
        return $user->can('delete_material');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('delete_any_material');
    }
}
