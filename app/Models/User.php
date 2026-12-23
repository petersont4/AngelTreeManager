<?php

namespace App\Models;

use App\Enums\ColorScheme;
use App\Enums\Permission;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'username', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /** Letters, numbers, dots, dashes and underscores. Without an @ it can't be mistaken for an email address. */
    public const USERNAME_PATTERN = '/^[A-Za-z0-9._-]+$/';

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'color_scheme' => ColorScheme::class,
            'email_verified_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /** PostgreSQL compares text case-sensitively, so usernames and emails are stored in lowercase. */
    protected function username(): Attribute
    {
        return Attribute::set(fn (string $value) => Str::lower($value));
    }

    /** Nobody needs an email address. A blank one is stored as null, because each address can only be used once. */
    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $value) => filled($value) ? Str::lower($value) : null);
    }

    /** Filament asks this on every request, so deactivating someone locks them out at once. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    public function isAdministrator(): bool
    {
        return $this->hasRole(Role::ADMINISTRATOR);
    }

    /**
     * Whether this user may hand out the given permission level.
     *
     * Nobody can give away access they do not have themselves. Without this rule,
     * anyone allowed to manage accounts could make themselves an administrator.
     */
    public function canAssignRole(Role $role): bool
    {
        if ($this->isAdministrator()) {
            return true;
        }

        return ! $role->isAdministrator()
            && $role->permissions->diff($this->getAllPermissions())->isEmpty();
    }

    /** Whether this user may edit the other account, including its password. */
    public function canManageUser(User $other): bool
    {
        return $this->can(Permission::ManageUsers->value)
            && $other->roles->every(fn (Role $role) => $this->canAssignRole($role));
    }
}
