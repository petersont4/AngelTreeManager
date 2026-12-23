<?php

namespace App\Filament\Resources\Roles\Tables;

use App\Filament\SortText;
use App\Models\Role;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RolesTable
{
    public static function configure(Table $table): Table
    {
        // No Edit button: a row opens the edit page.
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    // This row can't be clicked, because nobody can edit the level. The line says why.
                    ->description(fn (Role $record): ?string => $record->isAdministrator()
                        ? 'Can do everything. This level cannot be changed.'
                        : null)
                    ->sortable(query: SortText::by('name')),
                TextColumn::make('permissions_count')
                    ->label('Permissions')
                    ->sortable()
                    ->counts('permissions'),
                TextColumn::make('users_count')
                    ->label('People')
                    ->sortable()
                    ->counts('users'),
            ]);
    }
}
