<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Models\Wish;

/** Who may work with tags. The wishes themselves are changed by editing the household. */
class WishPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAny([Permission::ViewTags->value, Permission::PrintTags->value]);
    }

    public function view(User $user, Wish $wish): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Wish $wish): bool
    {
        return false;
    }

    public function delete(User $user, Wish $wish): bool
    {
        return false;
    }

    /** Tags are printed for finished registrations in the current year. */
    public function print(User $user, Wish $wish): bool
    {
        return $user->can(Permission::PrintTags->value)
            && $wish->child->household->isComplete()
            && $wish->child->household->programYear->is_current;
    }

    /** For people who print tags, and those who already decide this for tags that come back. */
    public function requestReprint(User $user, Wish $wish): bool
    {
        return $user->canAny([Permission::PrintTags->value, Permission::ReceiveDonations->value])
            && $wish->child->household->programYear->is_current;
    }

    /** Gifts come back for the current year only. */
    public function receive(User $user, Wish $wish): bool
    {
        return $user->can(Permission::ReceiveDonations->value)
            && $wish->child->household->programYear->is_current;
    }
}
