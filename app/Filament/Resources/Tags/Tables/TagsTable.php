<?php

namespace App\Filament\Resources\Tags\Tables;

use App\Enums\TagStepType;
use App\Filament\Resources\Tags\Actions\KeepPrintedTagAction;
use App\Filament\Resources\Tags\Actions\PrintSelectedTags;
use App\Filament\SortText;
use App\Models\Child;
use App\Models\Location;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Wish;
use App\Support\Barcode;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Infolists\Components\TextEntry;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TagsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->readyForTags()
                ->with(['child.household.programYear', 'printRuns.location', 'steps.user']))
            ->defaultSort(fn (Builder $query) => $query
                ->orderByDesc(Child::query()->select('program_year_id')->whereColumn('children.id', 'wishes.child_id'))
                ->orderBy(Child::query()->select('number')->whereColumn('children.id', 'wishes.child_id'))
                ->orderBy('position'))
            ->searchable()
            ->searchPlaceholder('Number, wish or tag code')
            ->searchUsing(fn (Builder $query, string $search) => $query->search($search))
            ->emptyStateHeading('No tags')
            ->emptyStateDescription('Tags appear here when a household\'s registration is finished.')
            ->columns([
                TextColumn::make('child.full_number')
                    ->label('Number')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByFullNumber($direction)),
                TextColumn::make('description')
                    ->label('Wish')
                    ->sortable(query: SortText::by('description'))
                    ->limit(80)
                    ->wrap(),
                TextColumn::make('child.gender')
                    ->label('Gender')
                    ->sortable()
                    ->visibleFrom('lg'),
                TextColumn::make('child.age')
                    ->label('Age')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByAge($direction))
                    ->visibleFrom('lg'),
                TextColumn::make('prints')
                    ->label('Printed')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->withCount(['printRuns' => fn (Builder $query) => $query->whereNull('moved_from_id')])->orderBy('print_runs_count', $direction))
                    ->badge()
                    ->state(fn (Wish $record) => match ($count = $record->printRuns->whereNull('moved_from_id')->count()) {
                        0 => 'Not yet',
                        1 => 'Once',
                        default => "{$count} times",
                    })
                    ->color(fn (Wish $record) => $record->printRuns->isEmpty() ? 'warning' : 'success'),
                TextColumn::make('location')
                    ->label('Sent to')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(
                        Location::query()->selectRaw('lower(name)')->where('id', Wish::newestPrinting('location_id')),
                        $direction,
                    ))
                    ->state(fn (Wish $record) => $record->printRuns->first()?->location->name)
                    ->visibleFrom('md'),
                TextColumn::make('returned')
                    ->label('Status')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByStatus($direction))
                    ->badge()
                    ->state(fn (Wish $record) => match (true) {
                        $record->receivedStep() !== null => 'Returned',
                        $record->needsReprintStep()?->step === TagStepType::ReprintRequested => 'Not back, needs reprinted',
                        $record->needsReprintStep() !== null => 'Needs reprinted',
                        $record->isOutdated() => 'Changed, needs reprinted',
                        $record->isNotTaken() => 'Not taken',
                        default => null,
                    })
                    ->description(fn (Wish $record) => $record->reprintNote())
                    ->wrap()
                    ->color(fn (string $state) => match ($state) {
                        'Returned' => 'success',
                        'Not taken' => 'gray',
                        default => 'warning',
                    }),
            ])
            ->filters([
                SelectFilter::make('program_year_id')
                    ->label('Year')
                    ->options(fn () => ProgramYear::query()->latest('year')->pluck('year', 'id'))
                    ->default(fn () => ProgramYear::current()?->id)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['value'], fn (Builder $query, $id) => $query->whereRelation('child', 'program_year_id', $id))),
                TernaryFilter::make('printed')
                    ->label('Printed')
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('printRuns'),
                        false: fn (Builder $query) => $query->whereDoesntHave('printRuns'),
                    ),
                SelectFilter::make('location')
                    ->label('Sent to')
                    ->options(fn () => Location::query()->whereHas('printRuns')->orderBy('name')->pluck('name', 'id'))
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['value'], fn (Builder $query, $id) => $query->atLocation((int) $id))),
                SelectFilter::make('returned')
                    ->label('Status')
                    ->options(['received' => 'Returned', 'needsReprint' => 'Needs reprinted', 'notTaken' => 'Not taken'])
                    ->query(fn (Builder $query, array $data) => match ($data['value']) {
                        'received' => $query->received(),
                        'needsReprint' => $query->toReprint(),
                        'notTaken' => $query->notTaken(),
                        default => $query,
                    }),
            ])
            ->recordActions([
                PrintSelectedTags::forOne(),
                ActionGroup::make([
                    Action::make('log')
                        ->label('Print log')
                        ->icon(Heroicon::OutlinedClock)
                        ->color('gray')
                        ->visible(fn (Wish $record) => $record->printRuns->isNotEmpty())
                        ->modalHeading(fn (Wish $record) => "Print log for {$record->child->full_number}")
                        ->modalDescription(fn (Wish $record) => "Wish: {$record->description}")
                        ->schema([
                            TextEntry::make('log')
                                ->hiddenLabel()
                                ->state(fn (Wish $record) => $record->printRuns()->with(['location', 'user', 'movedFrom'])->get()
                                    ->map(fn (PrintRun $run) => "{$run->created_at->format('M j, Y, g:i A')}: ".($run->isMove()
                                        ? "moved by {$run->user->name} from {$run->movedFrom->name} to {$run->location->name}"
                                        : "printed by {$run->user->name} for {$run->location->name}").', code '.Barcode::readable($run->pivot->tag_code))
                                    ->all())
                                ->listWithLineBreaks(),
                        ])
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Close'),
                    KeepPrintedTagAction::make(),
                ]),
            ])
            ->toolbarActions([
                PrintSelectedTags::forMany(),
            ])
            ->checkIfRecordIsSelectableUsing(fn (Wish $record) => auth()->user()->can('print', $record));
    }
}
