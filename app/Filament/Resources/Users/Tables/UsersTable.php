<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\SortText;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        // No Edit button: a row opens the edit page.
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(query: SortText::by('name')),
                TextColumn::make('username')
                    ->searchable()
                    ->sortable(query: SortText::by('username')),
                TextColumn::make('email')
                    ->sortable(query: SortText::by('email'))
                    ->placeholder('None')
                    ->searchable()
                    ->visibleFrom('md'),
                TextColumn::make('roles.name')
                    ->label('Permission level')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->withMin('roles', 'name')->orderBy('roles_min_name', $direction))
                    ->badge(),
                IconColumn::make('is_active')
                    ->label('Can sign in')
                    ->boolean()
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Can sign in'),
            ]);
    }
}
