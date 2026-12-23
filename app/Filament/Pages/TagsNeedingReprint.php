<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Tags\Actions\PrintSelectedTags;
use App\Models\Child;
use App\Models\ProgramYear;
use App\Models\Wish;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** This year's gift tags that have to be printed and sent out again. Printing one takes it off the list. */
class TagsNeedingReprint extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Tags needing reprint';

    protected static ?string $slug = 'tags-needing-reprint';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    /** After Bag ready, before Tags not returned and the print log. */
    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return auth()->user()->can('viewAny', Wish::class);
    }

    public static function getNavigationBadge(): ?string
    {
        return self::tags()->count() ?: null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => self::tags()->with(['child.family.programYear', 'printRuns.location', 'steps.user']))
            ->modelLabel('tag')
            ->defaultSort(fn (Builder $query) => $query
                ->orderBy(Child::query()->select('number')->whereColumn('children.id', 'wishes.child_id'))
                ->orderBy('position'))
            ->searchable()
            ->searchPlaceholder('Number, wish or tag code')
            ->searchUsing(fn (Builder $query, string $search) => $query->search($search))
            ->emptyStateHeading('No tags need reprinting')
            ->emptyStateDescription('Tags appear here when they are marked "needs reprinted" in Receive donations or marked for reprint on Tags not returned, or when a child\'s details are changed after the tag was printed.')
            ->columns([
                TextColumn::make('child.full_number')
                    ->label('Number'),
                TextColumn::make('description')
                    ->label('Wish')
                    ->wrap(),
                TextColumn::make('reasons')
                    ->label('Why')
                    ->state(fn (Wish $record) => $record->reprintReasons())
                    ->listWithLineBreaks()
                    ->wrap(),
                TextColumn::make('location')
                    ->label('Sent to')
                    ->state(fn (Wish $record) => $record->printRuns->first()?->location->name)
                    ->visibleFrom('md'),
                TextColumn::make('printed_at')
                    ->label('Printed')
                    ->state(fn (Wish $record) => $record->printRuns->first()?->created_at)
                    ->date('M j, Y')
                    ->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('location')
                    ->label('Sent to')
                    ->options(fn () => ProgramYear::current()?->locations()->orderBy('name')->pluck('name', 'locations.id') ?? [])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['value'], fn (Builder $query, $id) => $query->atLocation((int) $id))),
            ])
            ->recordActions([
                Action::make('keep')
                    ->label('No reprint needed')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('gray')
                    ->authorize('print')
                    // Someone decided that a marked tag does need a reprint.
                    ->visible(fn (Wish $record) => $record->needsReprintStep() === null)
                    ->requiresConfirmation()
                    ->modalHeading(fn (Wish $record) => "Keep the printed tag for {$record->child->full_number}?")
                    ->modalDescription('Use this for a small correction that donors don\'t need to know about. The tag comes back to this list if something else is changed.')
                    ->modalSubmitActionLabel('Keep the printed tag')
                    ->action(fn (Wish $record) => $record->acceptPrintedTag(auth()->user()))
                    ->successNotificationTitle('Taken off the list'),
                PrintSelectedTags::forOne(),
            ])
            ->toolbarActions([
                PrintSelectedTags::forMany(),
            ])
            ->checkIfRecordIsSelectableUsing(fn (Wish $record) => auth()->user()->can('print', $record));
    }

    /** @return Builder<Wish> */
    private static function tags(): Builder
    {
        $year = ProgramYear::current();

        return $year === null ? Wish::query()->whereKey([]) : Wish::query()->onReprintList($year);
    }
}
