<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\Role;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        self::username()
                            ->helperText('They log in with this.')
                            ->autocomplete('off'),
                        self::email(),
                        self::role(),
                        TextInput::make('password')
                            ->label(fn (string $operation) => $operation === 'create' ? 'Password' : 'New password')
                            ->helperText(fn (string $operation) => $operation === 'create'
                                ? 'They can change it later from their profile.'
                                : 'Leave blank to keep the current password.')
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->rule(Password::default())
                            ->required(fn (string $operation) => $operation === 'create')
                            // A blank password on the edit page is left out of the save.
                            ->dehydrated(fn (?string $state) => filled($state)),
                        TextInput::make('password_confirmation')
                            ->label(fn (string $operation) => $operation === 'create' ? 'Confirm password' : 'Confirm new password')
                            ->validationAttribute('confirm password')
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->required(fn (string $operation) => $operation === 'create')
                            ->requiredWith('password')
                            ->same('password')
                            ->validationMessages([
                                'required_with' => 'Type the new password again here.',
                                'same' => 'The two passwords are not the same.',
                            ])
                            ->dehydrated(false),
                        // Nobody can lock themselves out, which also means there is
                        // always at least one administrator left.
                        Toggle::make('is_active')
                            ->label('Can sign in')
                            ->helperText('Turn this off when someone leaves. Their history is kept.')
                            ->default(true)
                            ->disabled(fn (?User $record) => self::isOwnAccount($record)),
                    ]),
            ]);
    }

    public static function username(): TextInput
    {
        return TextInput::make('username')
            ->required()
            ->trim()
            ->maxLength(255)
            ->regex(User::USERNAME_PATTERN)
            ->validationMessages(['regex' => 'Use only letters, numbers, dots, dashes and underscores.'])
            ->autocapitalize('none')
            // Stored in lowercase, so check for duplicates the same way.
            ->mutateStateForValidationUsing(fn (?string $state) => Str::lower($state ?? ''))
            ->unique(ignoreRecord: true);
    }

    public static function email(): TextInput
    {
        return TextInput::make('email')
            ->label('Email (optional)')
            ->validationAttribute('email')
            ->email()
            ->maxLength(255)
            ->mutateStateForValidationUsing(fn (?string $state) => Str::lower($state ?? ''))
            ->unique(ignoreRecord: true);
    }

    /**
     * Laravel-permission allows several roles per user. One is easier to
     * reason about, so the form offers a single choice.
     */
    private static function role(): Select
    {
        return Select::make('role')
            ->label('Permission level')
            ->options(fn () => Role::query()->with('permissions')->orderBy('name')->get()
                ->filter(fn (Role $role) => auth()->user()->canAssignRole($role))
                ->pluck('name', 'name'))
            ->required()
            ->disabled(fn (?User $record) => self::isOwnAccount($record))
            ->dehydrated(false)
            ->afterStateHydrated(fn (Select $component, ?User $record) => $component
                ->state($record?->roles->first()?->name))
            ->saveRelationshipsUsing(fn (User $record, string $state) => $record->syncRoles($state));
    }

    private static function isOwnAccount(?User $record): bool
    {
        return $record !== null && $record->is(auth()->user());
    }
}
