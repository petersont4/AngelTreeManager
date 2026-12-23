<?php

namespace App\Filament\Resources\ProgramYears\Tables;

use App\Models\ProgramYear;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProgramYearsTable
{
    public static function configure(Table $table): Table
    {
        // No Edit button: a row opens the edit page for people who can edit.
        return $table
            ->defaultSort('year', 'desc')
            ->emptyStateHeading('No years yet')
            ->emptyStateDescription('Setting up a year asks for your dates, pickup days and locations.')
            ->columns([
                TextColumn::make('year')
                    ->sortable(),
                TextColumn::make('is_current')
                    ->label('Status')
                    ->sortable()
                    ->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Current' : 'Inactive')
                    ->color(fn (bool $state) => $state ? 'success' : 'gray'),
                TextColumn::make('registration_opens_on')
                    ->label('Registration opens')
                    ->sortable()
                    ->date()
                    ->visibleFrom('md'),
                TextColumn::make('return_deadline')
                    ->label('Gifts due back')
                    ->sortable()
                    ->date(),
                TextColumn::make('pickupDays.date')
                    ->label('Pickup')
                    // By the first pickup day, the one at the top.
                    ->sortable(query: fn (Builder $query, string $direction) => $query->withMin('pickupDays', 'date')->orderBy('pickup_days_min_date', $direction))
                    ->date()
                    ->listWithLineBreaks()
                    ->visibleFrom('md'),
                TextColumn::make('locations_count')
                    ->label('Locations')
                    ->sortable()
                    ->counts('locations')
                    ->visibleFrom('md'),
            ])
            ->recordActions([
                Action::make('makeCurrent')
                    ->label('Make current')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->authorize('update')
                    ->hidden(fn (ProgramYear $record) => $record->is_current)
                    ->requiresConfirmation()
                    ->modalDescription('Everyone will start working on this year. The year that is current now becomes inactive, and its records are kept.')
                    ->action(fn (ProgramYear $record) => $record->makeCurrent())
                    ->successNotificationTitle('Current year changed'),
                ViewAction::make(),
            ]);
    }
}
