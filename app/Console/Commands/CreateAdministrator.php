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

        $email = text('Email', required: true, validate: ['email' => ['email', 'max:255', 'unique:users,email']], transform: fn (string $value) => Str::lower(trim($value)));

        $password = password('Password', required: true, validate: ['password' => [Password::default()]]);

        User::create(compact('name', 'email', 'password'))->assignRole(Role::ADMINISTRATOR);

        $this->components->info("Administrator {$email} created.");

        return self::SUCCESS;
    }
}
