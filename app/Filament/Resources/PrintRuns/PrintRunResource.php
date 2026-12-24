<?php

namespace App\Filament\Resources\PrintRuns;

use App\Filament\Resources\PrintRuns\Pages\ListPrintRuns;
use App\Models\Location;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The print log. Print runs are started from the Tags, Forgotten Angel tags and Households pages. */
class PrintRunResource extends Resource
{
    protected static ?string $model = PrintRun::class;

    protected static ?string $slug = 'print-log';

    protected static ?string $navigationLabel = 'Print log';

    protected static ?string $breadcrumb = 'Print log';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['programYear', 'movedFrom'])->withCount(['wishes', 'households', 'forgottenAngelTags']))
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Nothing printed yet')
            ->emptyStateDescription('Print gift tags from the Tags page and bag tags from the Households page. Each time is recorded here.')
            ->columns([
                TextColumn::make('created_at')
                    ->label('When')
                    ->sortable()
                    ->dateTime('M j, Y, g:i A'),
                TextColumn::make('printed')
                    ->label('Tags')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(
                        DB::raw('(select count(*) from print_run_wish where print_run_id = print_runs.id)
                            + (select count(*) from household_print_run where print_run_id = print_runs.id)
                            + (select count(*) from forgotten_angel_tags join forgotten_angels on forgotten_angels.id = forgotten_angel_id where print_run_id = print_runs.id)'),
                        $direction,
                    ))
                    ->state(fn (PrintRun $record) => match (true) {
                        $record->isForBags() => $record->households_count.' '.Str::plural('bag tag', $record->households_count),
                        $record->forgotten_angel_tags_count > 0 => $record->forgotten_angel_tags_count.' Forgotten Angel '.Str::plural('tag', $record->forgotten_angel_tags_count),
                        default => $record->wishes_count.' '.Str::plural('tag', $record->wishes_count),
                    }),
                TextColumn::make('location.name')
                    ->label('Sent to')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(
                        Location::query()->selectRaw('lower(name)')->whereColumn('locations.id', 'print_runs.location_id'),
                        $direction,
                    ))
                    ->description(fn (PrintRun $record) => $record->isMove() ? "Moved from {$record->movedFrom->name}" : null)
                    ->placeholder('-'),
                TextColumn::make('user.name')
                    ->label('By')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(
                        User::query()->selectRaw('lower(name)')->whereColumn('users.id', 'print_runs.user_id'),
                        $direction,
                    ))
                    ->visibleFrom('md'),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(DB::raw('case when cancelled_at is not null then 0 when moved_from_id is not null then 1 else 2 end'), $direction))
                    ->state(fn (PrintRun $record) => match (true) {
                        $record->isCancelled() => 'Cancelled',
                        $record->isMove() => 'Moved',
                        default => 'Printed',
                    })
                    ->color(fn (PrintRun $record) => $record->isCancelled() ? 'gray' : 'success'),
            ])
            ->filters([
                SelectFilter::make('program_year_id')
                    ->label('Year')
                    ->options(fn () => ProgramYear::query()->latest('year')->pluck('year', 'id'))
                    ->default(fn () => ProgramYear::current()?->id),
                SelectFilter::make('location')
                    ->label('Sent to')
                    ->relationship('location', 'name'),
            ])
            ->recordActions([
                Action::make('sheets')
                    ->label('Open the sheets')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->authorize('update')
                    ->url(fn (PrintRun $record) => route('filament.admin.print-runs.sheets', $record))
                    ->openUrlInNewTab(),
                Action::make('cancel')
                    ->label('Cancel')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->modalHeading('Cancel this print run?')
                    ->modalDescription('Use this if the tags were never put out. This printing stops counting, and tags that were new can be printed again as new. Throw away any paper copies.')
                    ->modalSubmitActionLabel('Cancel the print run')
                    ->modalCancelActionLabel('Keep it')
                    ->action(fn (PrintRun $record) => $record->cancel())
                    ->successNotificationTitle('Print run cancelled'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPrintRuns::route('/'),
        ];
    }
}
