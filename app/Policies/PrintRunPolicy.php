<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Household;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\User;

class PrintRunPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAny([Permission::ViewTags->value, Permission::PrintTags->value]);
    }

    public function view(User $user, PrintRun $run): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::PrintTags->value) && ProgramYear::current() !== null;
    }

    /** Open the sheets, or cancel the run. Earlier years are history, and bag tags show the guardian's name. */
    public function update(User $user, PrintRun $run): bool
    {
        return $user->can(Permission::PrintTags->value)
            && ! $run->isCancelled()
            && $run->programYear->is_current
            && (! $run->isForBags() || $user->can('viewAny', Household::class));
    }

    /** The print log is never deleted. */
    public function delete(User $user, PrintRun $run): bool
    {
        return false;
    }
}
