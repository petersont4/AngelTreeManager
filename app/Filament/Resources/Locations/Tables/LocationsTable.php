<?php

namespace App\Filament\Resources\Locations\Tables;

use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class LocationsTable
{
    public static function configure(Table $table): Table
    {
        // No Edit button: a row opens the edit page for people who can edit.
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('full_address')
                    ->label('Address')
                    ->wrap()
                    ->searchable(['address', 'address_2', 'city', 'state', 'zip'])
                    ->visibleFrom('md'),
                TextColumn::make('contact_name')
                    ->label('Contact person')
                    ->visibleFrom('lg'),
                TextColumn::make('phone'),
                IconColumn::make('displays_tags')
                    ->label('Tags put out')
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Active')
                    ->default(true),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
