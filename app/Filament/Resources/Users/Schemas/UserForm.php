<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\Role;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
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
                        TextInput::make('email')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->mutateStateForValidationUsing(fn (?string $state) => mb_strtolower($state ?? ''))
                            ->unique(ignoreRecord: true),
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
                        // Laravel-permission allows several roles per user. One is easier to
                        // reason about, so the form offers a single choice.
                        Select::make('role')
                            ->label('Permission level')
                            ->options(fn () => Role::query()->with('permissions')->orderBy('name')->get()
                                ->filter(fn (Role $role) => auth()->user()->canAssignRole($role))
                                ->pluck('name', 'name'))
                            ->required()
                            ->disabled(fn (?User $record) => self::isOwnAccount($record))
                            ->dehydrated(false)
                            ->afterStateHydrated(fn (Select $component, ?User $record) => $component
                                ->state($record?->roles->first()?->name))
                            ->saveRelationshipsUsing(fn (User $record, string $state) => $record->syncRoles($state)),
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

    private static function isOwnAccount(?User $record): bool
    {
        return $record !== null && $record->is(auth()->user());
    }
}
