<?php

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * A permission level. "Role" is the laravel-permission name for it; the screens
 * call it a permission level.
 */
class Role extends SpatieRole
{
    /** This level always has every permission and cannot be changed or deleted. */
    public const ADMINISTRATOR = 'Administrator';

    public function isAdministrator(): bool
    {
        return $this->name === self::ADMINISTRATOR;
    }
}
