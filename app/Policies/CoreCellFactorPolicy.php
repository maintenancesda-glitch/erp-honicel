<?php

namespace App\Policies;

use App\Models\User;
use App\Models\CoreCellFactor;
use Illuminate\Auth\Access\HandlesAuthorization;

class CoreCellFactorPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_core::cell::factor');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, CoreCellFactor $coreCellFactor): bool
    {
        return $user->can('view_core::cell::factor');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('create_core::cell::factor');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, CoreCellFactor $coreCellFactor): bool
    {
        return $user->can('update_core::cell::factor');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, CoreCellFactor $coreCellFactor): bool
    {
        return $user->can('delete_core::cell::factor');
    }

    /**
     * Determine whether the user can bulk delete.
     */
    public function deleteAny(User $user): bool
    {
        return $user->can('delete_any_core::cell::factor');
    }

    /**
     * Determine whether the user can permanently delete.
     */
    public function forceDelete(User $user, CoreCellFactor $coreCellFactor): bool
    {
        return $user->can('force_delete_core::cell::factor');
    }

    /**
     * Determine whether the user can permanently bulk delete.
     */
    public function forceDeleteAny(User $user): bool
    {
        return $user->can('force_delete_any_core::cell::factor');
    }

    /**
     * Determine whether the user can restore.
     */
    public function restore(User $user, CoreCellFactor $coreCellFactor): bool
    {
        return $user->can('restore_core::cell::factor');
    }

    /**
     * Determine whether the user can bulk restore.
     */
    public function restoreAny(User $user): bool
    {
        return $user->can('restore_any_core::cell::factor');
    }

    /**
     * Determine whether the user can replicate.
     */
    public function replicate(User $user, CoreCellFactor $coreCellFactor): bool
    {
        return $user->can('replicate_core::cell::factor');
    }

    /**
     * Determine whether the user can reorder.
     */
    public function reorder(User $user): bool
    {
        return $user->can('reorder_core::cell::factor');
    }
}
