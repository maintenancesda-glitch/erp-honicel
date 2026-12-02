<?php

namespace App\Policies;

use App\Models\User;
use App\Models\ProductionLog;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProductionLogPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_production::log');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ProductionLog $productionLog): bool
    {
        return $user->can('view_production::log');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('create_production::log');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, ProductionLog $productionLog): bool
    {
        return $user->can('update_production::log');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, ProductionLog $productionLog): bool
    {
        return $user->can('delete_production::log');
    }

    /**
     * Determine whether the user can bulk delete.
     */
    public function deleteAny(User $user): bool
    {
        return $user->can('delete_any_production::log');
    }

    /**
     * Determine whether the user can permanently delete.
     */
    public function forceDelete(User $user, ProductionLog $productionLog): bool
    {
        return $user->can('force_delete_production::log');
    }

    /**
     * Determine whether the user can permanently bulk delete.
     */
    public function forceDeleteAny(User $user): bool
    {
        return $user->can('force_delete_any_production::log');
    }

    /**
     * Determine whether the user can restore.
     */
    public function restore(User $user, ProductionLog $productionLog): bool
    {
        return $user->can('restore_production::log');
    }

    /**
     * Determine whether the user can bulk restore.
     */
    public function restoreAny(User $user): bool
    {
        return $user->can('restore_any_production::log');
    }

    /**
     * Determine whether the user can replicate.
     */
    public function replicate(User $user, ProductionLog $productionLog): bool
    {
        return $user->can('replicate_production::log');
    }

    /**
     * Determine whether the user can reorder.
     */
    public function reorder(User $user): bool
    {
        return $user->can('reorder_production::log');
    }
}
