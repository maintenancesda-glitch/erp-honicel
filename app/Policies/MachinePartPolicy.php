<?php

namespace App\Policies;

use App\Models\MachinePart;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class MachinePartPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('view_any_machine_part');
    }

    public function view(User $user, MachinePart $machinePart): bool
    {
        return $user->can('view_machine_part');
    }

    public function create(User $user): bool
    {
        return $user->can('create_machine_part');
    }

    public function update(User $user, MachinePart $machinePart): bool
    {
        return $user->can('update_machine_part');
    }

    public function delete(User $user, MachinePart $machinePart): bool
    {
        return $user->can('delete_machine_part');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('delete_any_machine_part');
    }

    public function restore(User $user, MachinePart $machinePart): bool
    {
        return $user->can('restore_machine_part');
    }

    public function forceDelete(User $user, MachinePart $machinePart): bool
    {
        return $user->can('force_delete_machine_part');
    }
}
