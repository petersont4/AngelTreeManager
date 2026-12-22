<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

/** Only administrators can decide what each permission level is allowed to do. */
class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function view(User $user, Role $role): bool
    {
        return $user->isAdministrator();
    }

    public function create(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function update(User $user, Role $role): bool
    {
        return $user->isAdministrator() && ! $role->isAdministrator();
    }

    /** A level that people still have must be emptied first, or they would lose all access. */
    public function delete(User $user, Role $role): bool
    {
        return $this->update($user, $role) && $role->users()->doesntExist();
    }
}
