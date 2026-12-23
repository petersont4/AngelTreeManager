<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Models\WaitingRoomVideo;

class WaitingRoomVideoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ManageWaitingRoomVideos->value);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, WaitingRoomVideo $video): bool
    {
        return $this->viewAny($user);
    }

    public function reorder(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, WaitingRoomVideo $video): bool
    {
        return $this->viewAny($user);
    }
}
