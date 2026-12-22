<?php

namespace App\Filament\Resources\Roles\Schemas;

use App\Enums\Permission;
use App\Models\Role;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        // Saved with syncPermissions() instead of ->relationship(), because
                        // laravel-permission caches permissions and must know they changed.
                        CheckboxList::make('permission_names')
                            ->label('People with this level can')
                            ->options(Permission::labels())
                            ->descriptions(Permission::descriptions())
                            ->bulkToggleable()
                            ->dehydrated(false)
                            ->afterStateHydrated(fn (CheckboxList $component, ?Role $record) => $component
                                ->state($record?->permissions->pluck('name')->all() ?? []))
                            ->saveRelationshipsUsing(fn (Role $record, ?array $state) => $record->syncPermissions($state ?? [])),
                    ]),
            ]);
    }
}
