<?php

namespace App\Filament\Resources\Users\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('username')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->placeholder('None')
                    ->searchable()
                    ->visibleFrom('md'),
                TextColumn::make('roles.name')
                    ->label('Permission level')
                    ->badge(),
                IconColumn::make('is_active')
                    ->label('Can sign in')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Can sign in'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
