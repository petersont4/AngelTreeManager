<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Family;
use App\Models\ProgramYear;
use App\Models\User;

class FamilyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAny([Permission::ViewFamilies->value, Permission::ManageFamilies->value]);
    }

    public function view(User $user, Family $family): bool
    {
        return $this->viewAny($user);
    }

    /** Families are always registered for the current year, so there has to be one. */
    public function create(User $user): bool
    {
        return $user->can(Permission::ManageFamilies->value) && ProgramYear::current() !== null;
    }

    /** Records from other years are history and can only be looked at. */
    public function update(User $user, Family $family): bool
    {
        return $user->can(Permission::ManageFamilies->value) && $family->programYear->is_current;
    }

    /** Bag tags show the guardian's name, so printing them needs access to families too. */
    public function printBagTag(User $user, Family $family): bool
    {
        return $this->viewAny($user)
            && $user->can(Permission::PrintTags->value)
            && $family->isComplete()
            && $family->programYear->is_current;
    }

    /** Pickup day is for finished registrations in the current year. */
    public function checkIn(User $user, Family $family): bool
    {
        return $user->can(Permission::RunPickup->value)
            && $family->isComplete()
            && $family->pickup_at !== null
            && $family->programYear->is_current;
    }

    /** Calling a family up, checking its ID, and marking its bag as picked up. */
    public function callUp(User $user, Family $family): bool
    {
        return $this->checkIn($user, $family);
    }

    /** Only an interview that was started by mistake can be deleted. */
    public function delete(User $user, Family $family): bool
    {
        return $this->update($user, $family) && ! $family->isComplete();
    }
}
