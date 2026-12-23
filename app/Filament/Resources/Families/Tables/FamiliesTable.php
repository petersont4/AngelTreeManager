<?php

namespace App\Filament\Resources\Families\Tables;

use App\Filament\Resources\Families\Actions\PrintBagTags;
use App\Filament\Resources\Families\Actions\ScanCard;
use App\Models\Family;
use App\Models\ProgramYear;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FamiliesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['programYear', 'children', 'paperForms'])->withCount('printRuns'))
            ->defaultSort('id', 'desc')
            ->searchable()
            ->searchPlaceholder('Name, phone or number')
            ->searchUsing(fn (Builder $query, string $search) => $query->search($search))
            ->emptyStateHeading('No families')
            ->emptyStateDescription(fn () => ProgramYear::current() ? null : 'Set up a program year first. Families are registered for the current year.')
            ->columns([
                TextColumn::make('full_number')
                    ->label('Number'),
                TextColumn::make('guardian_name')
                    ->label('Guardian')
                    ->sortable(['guardian_last_name', 'guardian_first_name']),
                TextColumn::make('phone')
                    ->visibleFrom('md'),
                TextColumn::make('children.name')
                    ->label('Children')
                    ->listWithLineBreaks()
                    ->visibleFrom('lg'),
                TextColumn::make('pickup_at')
                    ->label('Pickup')
                    ->dateTime('D, M j, g:i A')
                    ->placeholder('None yet')
                    ->sortable()
                    ->visibleFrom('md'),
                TextColumn::make('completed_at')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Family $record) => $record->isComplete() ? 'Finished' : 'Not finished')
                    ->color(fn (Family $record) => $record->isComplete() ? 'success' : 'warning'),
                TextColumn::make('bag_tag')
                    ->label('Bag tag')
                    ->state(fn (Family $record) => match ($record->print_runs_count) {
                        0 => 'Not yet',
                        1 => 'Once',
                        default => "{$record->print_runs_count} times",
                    })
                    ->visibleFrom('xl'),
            ])
            ->filters([
                SelectFilter::make('program_year_id')
                    ->label('Year')
                    ->options(fn () => ProgramYear::query()->latest('year')->pluck('year', 'id'))
                    ->default(fn () => ProgramYear::current()?->id),
                TernaryFilter::make('completed_at')
                    ->label('Status')
                    ->nullable()
                    ->trueLabel('Finished')
                    ->falseLabel('Not finished'),
                TernaryFilter::make('bag_tag')
                    ->label('Bag tag printed')
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('printRuns'),
                        false: fn (Builder $query) => $query->whereDoesntHave('printRuns'),
                    ),
                Filter::make('no_paper_form')
                    ->label('Finished without an appointment card')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->whereNotNull('completed_at')->whereDoesntHave('paperForms')),
                Filter::make('needs_new_pickup_time')
                    ->label('Pickup time no longer in the pickup hours')
                    ->toggle()
                    ->query(fn (Builder $query) => $query
                        ->where('program_year_id', ProgramYear::current()?->id)
                        ->whereNotNull('pickup_at')
                        ->whereNotIn('pickup_at', ProgramYear::current()?->appointmentTimes() ?? [])),
            ])
            ->recordActions([
                ScanCard::make()
                    ->label('Scan card'),
                PrintBagTags::again()
                    ->iconButton(),
                ViewAction::make()
                    ->iconButton(),
                EditAction::make()
                    ->iconButton(),
            ])
            ->toolbarActions([
                PrintBagTags::forSelected(),
            ])
            ->checkIfRecordIsSelectableUsing(fn (Family $record) => auth()->user()->can('printBagTag', $record));
    }
}
