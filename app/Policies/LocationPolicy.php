<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Location;
use App\Models\User;

class LocationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAny([Permission::ViewLocations->value, Permission::ManageLocations->value]);
    }

    public function view(User $user, Location $location): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ManageLocations->value);
    }

    public function update(User $user, Location $location): bool
    {
        return $user->can(Permission::ManageLocations->value);
    }

    /** Once a location has been part of a year or was sent tags it is history: mark it inactive instead. */
    public function delete(User $user, Location $location): bool
    {
        return $user->can(Permission::ManageLocations->value)
            && $location->programYears()->doesntExist()
            && $location->printRuns()->doesntExist();
    }
}
