<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Household;
use App\Models\ProgramYear;
use App\Models\User;

class HouseholdPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAny([Permission::ViewHouseholds->value, Permission::ManageHouseholds->value]);
    }

    public function view(User $user, Household $household): bool
    {
        return $this->viewAny($user);
    }

    /** Households are always registered for the current year, so there has to be one. */
    public function create(User $user): bool
    {
        return $user->can(Permission::ManageHouseholds->value) && ProgramYear::current() !== null;
    }

    /** Records from other years are history and can only be looked at. */
    public function update(User $user, Household $household): bool
    {
        return $user->can(Permission::ManageHouseholds->value) && $household->programYear->is_current;
    }

    /** Bag tags show the guardian's name, so printing them needs access to households too. */
    public function printBagTag(User $user, Household $household): bool
    {
        return $this->viewAny($user)
            && $user->can(Permission::PrintTags->value)
            && $household->isComplete()
            && $household->programYear->is_current;
    }

    /** Pickup day is for finished registrations in the current year. */
    public function checkIn(User $user, Household $household): bool
    {
        return $user->can(Permission::RunPickup->value)
            && $household->isComplete()
            && $household->pickup_at !== null
            && $household->programYear->is_current;
    }

    /** Calling a household up, checking its ID, and marking its bag as picked up. */
    public function callUp(User $user, Household $household): bool
    {
        return $this->checkIn($user, $household);
    }

    /** Only an interview that was started by mistake can be deleted. */
    public function delete(User $user, Household $household): bool
    {
        return $this->update($user, $household) && ! $household->isComplete();
    }
}
