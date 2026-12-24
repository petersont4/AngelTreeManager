<?php

namespace App\Filament\Resources\ForgottenAngels;

use App\Filament\Resources\ForgottenAngels\Actions\PrintForgottenAngels;
use App\Filament\Resources\ForgottenAngels\Pages\ListForgottenAngels;
use App\Filament\SortText;
use App\Models\ForgottenAngel;
use App\Models\Location;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Tags for spare gifts that are not meant for one particular child. Each row is one printing, or some of its tags that were moved. */
class ForgottenAngelResource extends Resource
{
    protected static ?string $model = ForgottenAngel::class;

    protected static ?string $modelLabel = 'Forgotten Angel tag';

    /** Written out, or Filament makes it lowercase in some places and title case in others. */
    protected static ?string $navigationLabel = 'Forgotten Angel tags';

    protected static ?string $breadcrumb = 'Forgotten Angel tags';

    protected static ?string $slug = 'forgotten-angel-tags';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    /** Between Tags not returned and the print log. */
    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['printRun.location', 'printRun.programYear', 'printRun.movedFrom'])
                ->withCount(['tags', 'tags as received_count' => fn (Builder $query) => $query->whereNotNull('received_at')]))
            ->defaultSort('id', 'desc')
            ->searchable()
            ->searchPlaceholder('Wish or tag code')
            ->searchUsing(fn (Builder $query, string $search) => $query->search($search))
            ->emptyStateHeading('No Forgotten Angel tags yet')
            ->emptyStateDescription('Print tags for spare gifts, to use where something is missing on pickup day.')
            ->columns([
                TextColumn::make('wish')
                    ->sortable(query: SortText::by('wish'))
                    ->wrap(),
                TextColumn::make('person')
                    ->label('For')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByPerson($direction))
                    ->state(fn (ForgottenAngel $record) => $record->person()),
                TextColumn::make('printRun.location.name')
                    ->label('Sent to')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByLocation($direction))
                    ->description(fn (ForgottenAngel $record) => $record->printRun->isMove() ? "Moved from {$record->printRun->movedFrom->name}" : null)
                    ->wrap()
                    ->visibleFrom('md'),
                TextColumn::make('created_at')
                    ->label('Printed')
                    ->sortable()
                    ->dateTime('M j, Y')
                    ->wrap()
                    ->visibleFrom('lg'),
                TextColumn::make('received')
                    ->label('Came back')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('received_count', $direction))
                    ->badge()
                    ->state(fn (ForgottenAngel $record) => $record->printRun->isCancelled() && $record->received_count === 0
                        ? 'Cancelled'
                        : "{$record->received_count} of {$record->tags_count}")
                    ->color(fn (ForgottenAngel $record) => match (true) {
                        $record->received_count === $record->tags_count => 'success',
                        $record->printRun->isCancelled() => 'gray',
                        default => 'warning',
                    }),
            ])
            ->filters([
                SelectFilter::make('program_year_id')
                    ->label('Year')
                    ->options(fn () => ProgramYear::query()->latest('year')->pluck('year', 'id'))
                    ->default(fn () => ProgramYear::current()?->id)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['value'], fn (Builder $query, $id) => $query->whereRelation('printRun', 'program_year_id', $id))),
                SelectFilter::make('location')
                    ->label('Sent to')
                    ->options(fn () => Location::query()
                        ->whereIn('id', PrintRun::query()->has('forgottenAngel')->select('location_id'))
                        ->orderBy('name')
                        ->pluck('name', 'id'))
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['value'], fn (Builder $query, $id) => $query->whereRelation('printRun', 'location_id', $id))),
            ])
            ->recordActions([
                PrintForgottenAngels::again(),
                Action::make('sheets')
                    ->label('Open the sheets')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->visible(fn (ForgottenAngel $record) => auth()->user()->can('update', $record->printRun))
                    ->url(fn (ForgottenAngel $record) => route('filament.admin.print-runs.sheets', $record->printRun))
                    ->openUrlInNewTab(),
            ]);
    }

    /** The top search bar and the scan button find these by code, see App\Filament\TopSearch. */
    public static function canGloballySearch(): bool
    {
        return static::canAccess();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListForgottenAngels::route('/'),
        ];
    }
}
