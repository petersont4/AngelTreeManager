<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ForgottenAngel;
use App\Models\PrintRun;
use App\Models\User;

/** The same people who work with the other tags. */
class ForgottenAngelPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAny([Permission::ViewTags->value, Permission::PrintTags->value]);
    }

    public function view(User $user, ForgottenAngel $forgottenAngel): bool
    {
        return $this->viewAny($user);
    }

    /** Making them is printing them. */
    public function create(User $user): bool
    {
        return $user->can('create', PrintRun::class);
    }

    public function update(User $user, ForgottenAngel $forgottenAngel): bool
    {
        return false;
    }

    public function delete(User $user, ForgottenAngel $forgottenAngel): bool
    {
        return false;
    }

    /** Gifts come back for the current year only. */
    public function receive(User $user, ForgottenAngel $forgottenAngel): bool
    {
        return $user->can(Permission::ReceiveDonations->value)
            && $forgottenAngel->printRun->programYear->is_current;
    }
}
