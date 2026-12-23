<?php

namespace App\Filament\Pages;

use App\Filament\SortText;
use App\Filament\Widgets\ForgottenAngelsStillOut;
use App\Models\Child;
use App\Models\ForgottenAngelTag;
use App\Models\Location;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Wish;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;

/**
 * Every gift tag of the current year that is still out, under the location it was sent to.
 *
 * @property-read ProgramYear|null $year
 * @property-read Collection<int, int> $totals
 */
class TagsNotReturned extends Page implements HasTable
{
    use InteractsWithTable;

    private const REPRINT_EXPLANATION = 'Use this when a tag is lost or damaged. It leaves this list and waits to be printed again. The reprint gets a new barcode and goes to another location.';

    protected static ?string $title = 'Tags not returned';

    protected static ?string $slug = 'tags-not-returned';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    /** Between Bag ready and the print log. Pages come before resources with the same number. */
    protected static ?int $navigationSort = 2;

    /** The checkbox above the lists. Off makes each one list, that sorts across all locations. */
    public bool $isGrouped = true;

    public static function canAccess(): bool
    {
        return auth()->user()->can('viewAny', Wish::class);
    }

    public function getSubheading(): ?string
    {
        if ($this->year === null) {
            return null;
        }

        $forgottenAngels = $this->forgottenAngelCount();

        return "{$this->year->year}: ".self::countTags($this->totals->sum()).' still out'
            .($forgottenAngels === 0 ? '' : ', plus '.Number::format($forgottenAngels).' Forgotten Angel '.Str::plural('tag', $forgottenAngels));
    }

    protected function getFooterWidgets(): array
    {
        return [ForgottenAngelsStillOut::class];
    }

    /** The checkbox is for the list of Forgotten Angel tags too. */
    public function getWidgetData(): array
    {
        return ['isGrouped' => $this->isGrouped];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Checkbox::make('isGrouped')
                ->label('Group by location')
                ->live(),
            EmbeddedTable::make(),
        ]);
    }

    public function updatedIsGrouped(): void
    {
        $this->resetPage();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => $this->tags()->with(['child.household.programYear', 'printRuns.location']))
            ->defaultSort(fn (Builder $query) => $query
                ->orderBy(Child::query()->select('number')->whereColumn('children.id', 'wishes.child_id'))
                ->orderBy('position'))
            ->defaultGroup(fn () => $this->isGrouped
                ? Group::make('location')
                    ->titlePrefixedWithLabel(false)
                    ->collapsible()
                    ->getKeyFromRecordUsing(fn (Wish $record) => (string) $this->printing($record)->location_id)
                    ->getTitleFromRecordUsing(fn (Wish $record) => $this->printing($record)->location->name)
                    // The whole location, also when a search or the next page hides some of its tags.
                    ->getDescriptionFromRecordUsing(fn (Wish $record) => self::countTags($this->totals->get($this->printing($record)->location_id, 0)).' not returned')
                    // The location is not a column of the tag, so say how to find the tags of one, such as to select them all.
                    ->scopeQueryByKeyUsing(fn (Builder $query, string $key) => $query->atLocation((int) $key))
                    ->orderQueryUsing(fn (Builder $query) => $query
                        ->orderBy(Location::query()->select('name')->where('id', Wish::newestPrinting('location_id')))
                        ->orderBy(Wish::newestPrinting('location_id')))
                : null)
            ->groupingSettingsHidden()
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(50)
            ->searchable()
            ->searchPlaceholder('Number, wish or tag code')
            ->searchUsing(fn (Builder $query, string $search) => $query->search($search))
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading('No tags are out')
            ->emptyStateDescription('Printed tags are listed here until they come back.')
            ->columns([
                TextColumn::make('child.full_number')
                    ->label('Number')
                    // While the list is grouped, sorting stays within each location, because the groups go first.
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByFullNumber($direction)),
                TextColumn::make('description')
                    ->label('Wish')
                    ->sortable(query: SortText::by('description'))
                    ->limit(80)
                    ->wrap(),
                // Grouped, the location is the heading above its tags.
                TextColumn::make('sent_to')
                    ->label('Sent to')
                    ->hidden(fn () => $this->isGrouped)
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(
                        Location::query()->selectRaw('lower(name)')->where('id', Wish::newestPrinting('location_id')),
                        $direction,
                    ))
                    ->state(fn (Wish $record) => $this->printing($record)->location->name)
                    ->wrap(),
                TextColumn::make('printed_at')
                    ->label('Printed')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(Wish::newestPrinting('created_at'), $direction))
                    ->state(fn (Wish $record) => $this->printing($record)->created_at)
                    ->dateTime('M j, Y'),
            ])
            ->recordActions([
                Action::make('requestReprint')
                    ->label('Mark for reprint')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('warning')
                    ->authorize('requestReprint')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Wish $record) => "Mark {$record->child->full_number}, {$record->description}, for reprint?")
                    ->modalDescription(self::REPRINT_EXPLANATION)
                    ->modalSubmitActionLabel('Mark for reprint')
                    ->action(fn (Wish $record) => $this->requestReprints(new EloquentCollection([$record]))),
            ])
            ->toolbarActions([
                BulkAction::make('requestReprints')
                    ->label('Mark for reprint')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('warning')
                    ->authorizeIndividualRecords('requestReprint')
                    ->requiresConfirmation()
                    ->modalHeading('Mark the selected tags for reprint?')
                    ->modalDescription(self::REPRINT_EXPLANATION)
                    ->modalSubmitActionLabel('Mark for reprint')
                    ->action(fn (EloquentCollection $records) => $this->requestReprints($records))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->checkIfRecordIsSelectableUsing(fn (Wish $record) => auth()->user()->can('requestReprint', $record))
            ->filters([
                SelectFilter::make('location')
                    ->label('Location')
                    ->options(fn () => Location::query()->whereKey($this->totals->keys())->orderBy('name')->pluck('name', 'id'))
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['value'], fn (Builder $query, $id) => $query->atLocation((int) $id))),
            ]);
    }

    /** @param  EloquentCollection<int, Wish>  $wishes */
    private function requestReprints(EloquentCollection $wishes): void
    {
        $count = $wishes->filter(fn (Wish $wish) => $wish->requestReprint(auth()->user()))->count();

        // Count again, now that these tags left the list.
        unset($this->totals);

        $count > 0
            ? Notification::make()->success()->title(self::countTags($count).' marked for reprint')->body('"Print Pending Tags" on the Tags page now includes '.($count === 1 ? 'it' : 'them').'.')->send()
            : Notification::make()->warning()->title('Nothing was marked')->body('Someone else already took care of it.')->send();
    }

    #[Computed]
    public function year(): ?ProgramYear
    {
        return ProgramYear::current();
    }

    /**
     * How many tags are out at each location, by location id.
     *
     * @return Collection<int, int>
     */
    #[Computed]
    public function totals(): Collection
    {
        return $this->tags()
            ->select(['out_at' => Wish::newestPrinting('location_id')])
            ->toBase()
            ->pluck('out_at')
            ->countBy();
    }

    /** @return Builder<Wish> */
    private function tags(): Builder
    {
        return Wish::query()
            ->notReturned()
            ->when(
                $this->year,
                fn (Builder $query, ProgramYear $year) => $query->forYear($year),
                fn (Builder $query) => $query->whereRaw('1 = 0'),
            );
    }

    /** They are for no child, so they are counted and listed apart from the others. */
    private function forgottenAngelCount(): int
    {
        return ForgottenAngelTag::query()
            ->whereNull('received_at')
            ->whereHas('forgottenAngel', fn (Builder $query) => $query->stillOut()->forYear($this->year))
            ->count();
    }

    private function printing(Wish $wish): PrintRun
    {
        return $wish->printRuns->first();
    }

    private static function countTags(int $count): string
    {
        return Number::format($count).' '.Str::plural('tag', $count);
    }
}
