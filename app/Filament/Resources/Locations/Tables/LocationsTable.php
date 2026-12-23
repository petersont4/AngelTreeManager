<?php

namespace App\Filament\Resources\Locations\Tables;

use App\Filament\SortText;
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
                    ->sortable(query: SortText::by('name')),
                TextColumn::make('full_address')
                    ->label('Address')
                    ->sortable(query: SortText::by('address', 'address_2', 'city', 'state', 'zip'))
                    ->wrap()
                    ->searchable(['address', 'address_2', 'city', 'state', 'zip'])
                    ->visibleFrom('md'),
                TextColumn::make('contact_name')
                    ->label('Contact person')
                    ->sortable(query: SortText::by('contact_name'))
                    ->visibleFrom('lg'),
                TextColumn::make('phone')
                    ->sortable(),
                IconColumn::make('displays_tags')
                    ->label('Tags put out')
                    ->sortable()
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->sortable(),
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
