<?php

namespace App\Filament\Widgets;

use App\Filament\SortText;
use App\Models\ForgottenAngel;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Reactive;

/** The Forgotten Angel tags that did not come back yet, below the other ones on Tags not returned. */
class ForgottenAngelsStillOut extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    /** Keeps it off the dashboard. */
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    /** The "Group by location" checkbox of the page. */
    #[Reactive]
    public bool $isGrouped = true;

    /** Only on Tags not returned, and only when there is something to list. */
    public static function canView(): bool
    {
        return auth()->user()->can('viewAny', ForgottenAngel::class) && self::query()->exists();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Forgotten Angel tags')
            ->query(fn () => self::query()
                ->with('printRun.location')
                ->withCount(['tags', 'tags as out_count' => fn (Builder $query) => $query->whereNull('received_at')]))
            ->defaultSort('id')
            ->defaultGroup(fn () => $this->isGrouped
                ? Group::make('location')
                    ->titlePrefixedWithLabel(false)
                    ->collapsible()
                    ->getKeyFromRecordUsing(fn (ForgottenAngel $record) => (string) $record->printRun->location_id)
                    ->getTitleFromRecordUsing(fn (ForgottenAngel $record) => $record->printRun->location->name)
                    // The location is not a column of this table, so say how to find and sort by it.
                    ->scopeQueryByKeyUsing(fn (Builder $query, string $key) => $query->whereRelation('printRun', 'location_id', (int) $key))
                    ->orderQueryUsing(fn (Builder $query) => $query
                        ->orderByLocation()
                        ->orderBy(PrintRun::query()
                            ->select('location_id')
                            ->whereColumn('print_runs.id', 'forgotten_angels.print_run_id')))
                : null)
            ->groupingSettingsHidden()
            ->paginated([25, 50, 100, 'all'])
            ->columns([
                TextColumn::make('wish')
                    ->sortable(query: SortText::by('wish'))
                    ->wrap(),
                TextColumn::make('person')
                    ->label('For')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByPerson($direction))
                    ->state(fn (ForgottenAngel $record) => $record->person()),
                // Grouped, the location is the heading above its tags.
                TextColumn::make('printRun.location.name')
                    ->label('Sent to')
                    ->hidden(fn () => $this->isGrouped)
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByLocation($direction))
                    ->wrap(),
                TextColumn::make('out')
                    ->label('Still out')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('out_count', $direction))
                    ->state(fn (ForgottenAngel $record) => "{$record->out_count} of {$record->tags_count}"),
                TextColumn::make('created_at')
                    ->label('Printed')
                    ->sortable()
                    ->dateTime('M j, Y')
                    ->wrap()
                    ->visibleFrom('md'),
            ]);
    }

    /** @return Builder<ForgottenAngel> */
    private static function query(): Builder
    {
        $year = ProgramYear::current();

        return ForgottenAngel::query()
            ->stillOut()
            ->when($year, fn (Builder $query) => $query->forYear($year), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }
}
