<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ProgramYear;
use App\Models\User;

class ProgramYearPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAny([Permission::ViewProgramYears->value, Permission::ManageProgramYears->value]);
    }

    public function view(User $user, ProgramYear $programYear): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ManageProgramYears->value);
    }

    public function update(User $user, ProgramYear $programYear): bool
    {
        return $user->can(Permission::ManageProgramYears->value);
    }

    /** Old records are never deleted. */
    public function delete(User $user, ProgramYear $programYear): bool
    {
        return false;
    }
}
