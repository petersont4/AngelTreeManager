<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('app:create-administrator')]
#[Description('Create an administrator account, for example the first one on a new install')]
class CreateAdministrator extends Command
{
    public function handle(): int
    {
        $name = text('Name', required: true);

        $username = text('Username', required: true, validate: ['username' => ['regex:'.User::USERNAME_PATTERN, 'max:255', 'unique:users,username']], hint: 'Letters, numbers, dots, dashes and underscores. You log in with this.', transform: fn (string $value) => Str::lower(trim($value)));

        $email = text('Email (optional)', validate: ['email' => ['nullable', 'email', 'max:255', 'unique:users,email']], transform: fn (string $value) => Str::lower(trim($value)));

        $password = password('Password', required: true, validate: ['password' => [Password::default()]]);

        password('Confirm password', required: true, validate: fn (string $value) => $value === $password ? null : 'The two passwords are not the same.');

        User::create(compact('name', 'username', 'email', 'password'))->assignRole(Role::ADMINISTRATOR);

        $this->components->info("Administrator {$username} created.");

        return self::SUCCESS;
    }
}
