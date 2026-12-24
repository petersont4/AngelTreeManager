<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Enums\TagStepType;
use App\Filament\Pages\Concerns\FindsGiftTags;
use App\Models\Child;
use App\Models\ForgottenAngelTag;
use App\Models\Location;
use App\Models\LocationYear;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\TagStep;
use App\Models\User;
use App\Models\Wish;
use App\Support\Barcode;
use App\Support\TagCounts;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Scans the tags that nobody took from a location. Staff first say where the tags are from, and whether
 * they go to another location or are disposed of. That then holds for every tag they scan.
 *
 * A tag without anything special about it is saved right away, so the camera can stay open. For the
 * others the page says what is going on, and asks.
 *
 * @property-read ProgramYear|null $year
 * @property-read Collection<int, string> $locations
 */
class LeftoverTags extends Page implements HasTable
{
    use FindsGiftTags;
    use InteractsWithTable;

    private const RELOCATE = 'relocate';

    private const DISPOSE = 'dispose';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    /** Between Bag ready and Tags not returned. Pages with the same number are in the order of their names. */
    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Leftover tags';

    protected ?string $subheading = 'Scan the tags that nobody took, when a location is finished.';

    /** Where the tags were hanging. */
    public int|string|null $locationId = null;

    /** What happens with them: RELOCATE or DISPOSE. */
    public ?string $plan = null;

    /** Where they go, when they are relocated. */
    public int|string|null $newLocationId = null;

    public string $typedCode = '';

    /** The tag there is a question about. Empty when ready for the next one. */
    #[Locked]
    public string $code = '';

    /** What was saved last. Also shown in the camera window. */
    #[Locked]
    public string $lastResult = '';

    public static function canAccess(): bool
    {
        return auth()->user()->can(Permission::ReceiveDonations->value);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('There is no current program year')
                ->description('Leftover tags can be scanned once a year is set up.')
                ->visible(fn () => $this->year === null),
            Section::make()
                ->visible(fn () => $this->year !== null)
                ->schema([
                    Select::make('locationId')
                        ->label('Which location are the tags from?')
                        ->options(fn () => $this->locations)
                        ->placeholder($this->locations->isEmpty() ? 'No tags were sent anywhere yet' : 'Choose a location')
                        ->live(),
                    Radio::make('plan')
                        ->label('What happens with the leftover tags?')
                        ->options([
                            self::RELOCATE => 'Relocate',
                            self::DISPOSE => 'Dispose of',
                        ])
                        ->descriptions([
                            self::RELOCATE => 'Put the same tags out at another location.',
                            self::DISPOSE => 'Throw them away. Nobody will take them anymore.',
                        ])
                        ->visible(fn () => $this->location() !== null)
                        ->live(),
                    Select::make('newLocationId')
                        ->label('Where are they going?')
                        ->options(fn () => $this->newLocations())
                        ->placeholder('Choose a location')
                        ->visible(fn () => $this->location() !== null && $this->plan === self::RELOCATE)
                        ->live(),
                ]),
            View::make('tags.leftover')
                ->visible(fn () => $this->isReady())
                ->viewData(fn () => $this->scanData()),
            Section::make(fn () => $this->location()?->name)
                ->visible(fn () => $this->location() !== null)
                ->schema([
                    View::make('tags.leftover-counts')->viewData(fn () => [
                        'giftTags' => $this->counts(),
                        'forgottenAngelTags' => TagCounts::forgottenAngelTags($this->year)->get($this->location()->id),
                        'finish' => $this->finish(),
                    ]),
                    Actions::make([$this->finishAction(), $this->reopenAction()]),
                ]),
            EmbeddedTable::make()->visible(fn () => $this->location() !== null),
        ]);
    }

    /** Other tags, so ask again what happens with them. */
    public function updatedLocationId(): void
    {
        $this->reset('plan', 'newLocationId', 'code', 'lastResult', 'typedCode');
        $this->resetTable();
    }

    public function updatedPlan(): void
    {
        $this->reset('newLocationId', 'code', 'lastResult');
    }

    public function updatedNewLocationId(): void
    {
        $this->reset('code', 'lastResult');
    }

    /**
     * A code was scanned or typed.
     *
     * @return bool False when the page has a question about it, so the camera has to wait.
     */
    public function scan(string $code): bool
    {
        abort_unless(static::canAccess() && $this->isReady(), 403);

        $this->reset('typedCode', 'lastResult');
        $this->code = Str::limit(Barcode::plain($code), 20, '') ?: '?';

        return $this->notice() === null && $this->save($this->newLocation());
    }

    /** The answer to a question about the tag: do what was chosen for all of them. */
    public function goOn(): void
    {
        if ($this->isReady() && ($this->notice()['answer'] ?? null) === 'goOn' && $this->save($this->newLocation())) {
            $this->dispatch('resume-scanner');
        }
    }

    /** The answer to a question about the tag: it can't be relocated, so throw this one away. */
    public function dispose(): void
    {
        if ($this->isReady() && ($this->notice()['answer'] ?? null) === 'dispose' && $this->save(null)) {
            $this->dispatch('resume-scanner');
        }
    }

    /** The answer to a question about the tag: it was scanned by mistake. */
    public function undo(): void
    {
        $wish = $this->wish();
        $tag = $this->forgottenAngelTag();

        if (($this->notice()['answer'] ?? null) !== 'undo') {
            return;
        }

        if ($wish !== null) {
            $this->undoFor($wish, $this->scannedAs($wish));
        } else {
            $this->authorize('receive', $tag->forgottenAngel);
            $this->sayUndone(($this->movedHereFrom($tag) ?? $tag)->cancelNotTaken());
        }
    }

    /** Get ready for the next tag, and open the camera again if it was used for this one. */
    public function next(): void
    {
        $this->reset('code', 'lastResult');
        $this->dispatch('resume-scanner');
    }

    /**
     * Save that nobody took the tag.
     *
     * @param  Location|null  $to  Where it goes. Null to dispose of it.
     */
    private function save(?Location $to): bool
    {
        $user = auth()->user();
        $wish = $this->wish();
        $tag = $this->forgottenAngelTag();

        if ($wish !== null) {
            $this->authorize('receive', $wish);
            $copy = $this->copy($wish);
            $isSaved = $to ? $wish->moveCopy($copy, $to, $user) : $wish->addStep(TagStepType::NotTaken, $copy, $user);
            $name = "{$wish->child->full_number}, {$wish->description}";
        } else {
            $this->authorize('receive', $tag->forgottenAngel);
            $isSaved = $to ? $tag->move($to, $user) : $tag->markNotTaken($user);
            $name = "Forgotten Angel, {$tag->forgottenAngel->wish}";
        }

        // Otherwise someone else scanned it a moment ago, and the page says so.
        if ($isSaved) {
            $this->code = '';
            $this->lastResult = $to ? "{$name}: put it with the tags for {$to->name}." : "{$name}: not taken. Dispose of it.";
        }

        return $isSaved;
    }

    /**
     * What is special about the scanned tag. Null when it can be saved right away.
     *
     * @return array{heading: string, body: string, answer: 'goOn'|'dispose'|'undo'|null}|null
     */
    private function notice(): ?array
    {
        $wish = $this->wish();
        $tag = $this->forgottenAngelTag();
        $location = $this->location();

        if ($wish === null && $tag === null) {
            return ['heading' => $this->explain(), 'body' => 'Nothing was saved.', 'answer' => null];
        }

        $copy = $wish ? $this->copy($wish) : $tag->forgottenAngel->printRun;
        $returned = $wish
            ? $wish->steps->where('print_run_id', $copy->id)->firstWhere('step', TagStepType::Received)?->created_at
            : $tag->received_at;

        if ($copy->isCancelled()) {
            return ['heading' => 'The printing of this tag was cancelled', 'body' => 'It doesn\'t count as sent to a location, so it can\'t be left over. Throw it away.', 'answer' => null];
        }

        if ($returned !== null) {
            return ['heading' => 'This tag came back with its gift', 'body' => "That was on {$returned->format('M j, g:i A')}, so someone took it. If that was a mistake, undo it on the Receive donations page first.", 'answer' => null];
        }

        // It is at its new location now, but still in the hands of whoever scans it here again.
        if ($copy->moved_from_id === $location->id) {
            return ['heading' => 'This tag was already scanned', 'body' => "It goes to {$copy->location->name}.", 'answer' => 'undo'];
        }

        [$scannedAt, $scannedBy] = $wish
            ? [$wish->notTakenStep($copy)?->created_at, $wish->notTakenStep($copy)?->user]
            : [$tag->not_taken_at, $tag->notTakenBy];

        if ($scannedAt !== null) {
            return ['heading' => 'This tag was already scanned', 'body' => "{$scannedAt->format('M j, g:i A')}, by {$scannedBy->name}. It is not counted again.", 'answer' => 'undo'];
        }

        $newLocation = $this->newLocation();
        $elsewhere = $copy->location_id === $location->id
            ? null
            : "It was sent to {$copy->location->name}, not to {$location->name}, so it counts as left over at {$copy->location->name}.";
        $whyNot = $newLocation === null ? null : ($wish ? $wish->whyNotMovable($copy, $newLocation) : $tag->whyNotMovable($newLocation));

        if ($whyNot !== null) {
            return ['heading' => "This tag can't go to {$newLocation->name}", 'body' => trim("{$whyNot} {$elsewhere}"), 'answer' => 'dispose'];
        }

        $sibling = $wish && $newLocation ? $this->otherTagAt($newLocation, $wish) : null;

        if ($elsewhere !== null || $sibling !== null) {
            return [
                'heading' => $elsewhere ? 'This tag is from another location' : 'The child\'s other tag is already there',
                'body' => trim("{$elsewhere} {$sibling}"),
                'answer' => 'goOn',
            ];
        }

        return null;
    }

    private function otherTagAt(Location $location, Wish $wish): ?string
    {
        $child = Wish::childrenWithBothTagsAt($location, new EloquentCollection([$wish]))->first();

        return $child instanceof Child
            ? "Both tags of {$child->full_number} would be at {$location->name}, where donors could notice the matching numbers."
            : null;
    }

    /** The copy of the scanned tag that was left over here. When it moved, that is the one before the move. */
    private function scannedAs(Wish $wish): PrintRun
    {
        $copy = $this->copy($wish);

        return $copy->moved_from_id !== $this->location()->id
            ? $copy
            : $wish->printRuns->first(fn (PrintRun $run) => $run->id < $copy->id && $run->pivot->tag_code === $this->code);
    }

    /** The record of a Forgotten Angel tag before it moved, if it was moved from this location. */
    private function movedHereFrom(ForgottenAngelTag $tag): ?ForgottenAngelTag
    {
        return $tag->forgottenAngel->printRun->moved_from_id !== $this->location()->id
            ? null
            : ForgottenAngelTag::query()->whereCode($tag->tag_code)->where('id', '<', $tag->id)->latest('id')->first();
    }

    private function undoFor(Wish $wish, PrintRun $copy): void
    {
        $this->authorize('receive', $wish);
        $this->sayUndone($wish->cancelNotTaken($copy));
    }

    private function sayUndone(bool $isUndone): void
    {
        if (! $isUndone) {
            Notification::make()->warning()->title('This can\'t be undone anymore')->body('The tag moved to another location, and something happened to it there.')->send();

            return;
        }

        $this->next();
        Notification::make()->success()->title('The tag is no longer marked as not taken')->send();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Scanned at this location')
            ->query(fn () => $this->scannedTags()->with(['user', 'wish.child.household.programYear', 'wish.printRuns.location']))
            ->defaultSort('tag_steps.id', 'desc')
            ->paginated([25, 50, 100, 'all'])
            ->emptyStateIcon(Heroicon::OutlinedArchiveBox)
            ->emptyStateHeading('No leftover tags yet')
            ->emptyStateDescription('Tags are listed here once they are scanned. Forgotten Angel tags are only counted above.')
            ->columns([
                TextColumn::make('wish.child.full_number')
                    ->label('Number')
                    ->sortable(query: fn (Builder $query, string $direction) => $query
                        ->orderBy(self::childColumn('households.number'), $direction)
                        ->orderBy(self::childColumn('children.number'), $direction)),
                TextColumn::make('wish.description')
                    ->label('Wish')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(
                        Wish::query()->selectRaw('lower(description)')->whereColumn('wishes.id', 'tag_steps.wish_id'),
                        $direction,
                    ))
                    ->limit(80)
                    ->wrap(),
                TextColumn::make('outcome')
                    ->label('What happened')
                    // Disposed of goes first, then the new locations by name.
                    ->sortable(query: fn (Builder $query, string $direction) => $query
                        ->orderByRaw('case when exists ('.($next = self::nextLocation())->toSql().') then 1 else 0 end '.($direction === 'desc' ? 'desc' : 'asc'))
                        ->orderBy($next, $direction))
                    ->state(fn (TagStep $record) => ($move = $record->wish->moveOf($this->copyOf($record))) ? "Moved to {$move->location->name}" : 'Disposed of')
                    ->wrap(),
                TextColumn::make('created_at')
                    ->label('Scanned')
                    ->sortable()
                    ->dateTime('M j, g:i A')
                    ->wrap()
                    ->visibleFrom('md'),
                TextColumn::make('user.name')
                    ->label('By')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(
                        User::query()->selectRaw('lower(name)')->whereColumn('users.id', 'tag_steps.user_id'),
                        $direction,
                    ))
                    ->wrap()
                    ->visibleFrom('md'),
            ])
            ->recordActions([
                Action::make('undo')
                    ->label('Undo')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->labeledFrom('md')
                    ->color('gray')
                    ->authorize(fn (TagStep $record) => auth()->user()->can('receive', $record->wish))
                    ->requiresConfirmation()
                    ->modalHeading(fn (TagStep $record) => "Take back {$record->wish->child->full_number}, {$record->wish->description}?")
                    ->modalDescription('For a tag that was scanned by mistake. It then counts as still being out at this location.')
                    ->modalSubmitActionLabel('Take it back')
                    ->action(fn (TagStep $record) => $this->undoFor($record->wish, $this->copyOf($record))),
            ]);
    }

    public function finishAction(): Action
    {
        return Action::make('finish')
            ->label('All leftover tags are scanned')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn () => $this->finish() === null)
            ->requiresConfirmation()
            ->modalHeading(fn () => "Is {$this->location()->name} finished?")
            ->modalDescription(function () {
                $counts = $this->counts();

                return self::countTags($counts->sent).' sent, '.Number::format($counts->notTaken).' left over. So donors took '
                    .Number::format($counts->taken()).'. Do this once no tags are hanging there anymore, also when none were left over.';
            })
            ->modalSubmitActionLabel('Mark as finished')
            ->action(function () {
                abort_unless(static::canAccess(), 403);

                $this->year->finishLocation($this->location(), auth()->user());
                unset($this->locations);

                Notification::make()->success()->title("{$this->location()->name} is finished")->send();
            });
    }

    public function reopenAction(): Action
    {
        return Action::make('reopen')
            ->label('Not finished after all')
            ->color('gray')
            ->visible(fn () => $this->finish() !== null)
            ->action(function () {
                abort_unless(static::canAccess(), 403);

                $this->year->reopenLocation($this->location());
                unset($this->locations);

                Notification::make()->success()->title("{$this->location()->name} is open again")->send();
            });
    }

    #[Computed]
    public function year(): ?ProgramYear
    {
        return ProgramYear::current();
    }

    /**
     * Every location that got tags this year, by id.
     *
     * @return Collection<int, string>
     */
    #[Computed]
    public function locations(): Collection
    {
        if ($this->year === null) {
            return collect();
        }

        $finished = $this->year->locations()->wherePivotNotNull('finished_at')->pluck('locations.id');

        return Location::query()
            ->whereHas('printRuns', fn (Builder $query) => $query->whereBelongsTo($this->year)->whereNull('cancelled_at'))
            ->orderByRaw('lower(name)')
            ->get()
            ->mapWithKeys(fn (Location $location) => [$location->id => $location->name.($finished->contains($location->id) ? ' (finished)' : '')])
            ->toBase();
    }

    /** @return Collection<int, string> */
    private function newLocations(): Collection
    {
        return $this->year?->tagLocations()->whereKeyNot((int) $this->locationId)->pluck('name', 'locations.id') ?? collect();
    }

    private function location(): ?Location
    {
        return $this->locations->has((int) $this->locationId) ? Location::find((int) $this->locationId) : null;
    }

    private function newLocation(): ?Location
    {
        return $this->plan === self::RELOCATE && $this->newLocations()->has((int) $this->newLocationId)
            ? Location::find((int) $this->newLocationId)
            : null;
    }

    /** Everything is chosen, so scanning can begin. */
    private function isReady(): bool
    {
        return $this->location() !== null && ($this->plan === self::DISPOSE || $this->newLocation() !== null);
    }

    private function finish(): ?LocationYear
    {
        return $this->year->finishOf($this->location());
    }

    private function counts(): TagCounts
    {
        return TagCounts::giftTags($this->year)->get($this->location()->id, new TagCounts);
    }

    /** @return array<string, mixed> */
    private function scanData(): array
    {
        $wish = $this->wish();
        $tag = $this->forgottenAngelTag();

        return [
            'notice' => $this->code === '' ? null : $this->notice(),
            'number' => $wish?->child->full_number ?? ($tag ? 'Forgotten Angel' : null),
            'description' => $wish?->description ?? $tag?->forgottenAngel->wish,
            'plan' => $this->newLocation() ? "Tags you scan now go from {$this->location()->name} to {$this->newLocation()->name}." : "Tags you scan now from {$this->location()->name} are disposed of.",
            'goOnLabel' => $this->newLocation() ? "Move it to {$this->newLocation()->name}" : 'Mark it as not taken',
        ];
    }

    /** @return Builder<TagStep> */
    private function scannedTags(): Builder
    {
        $location = $this->location();

        return $location === null
            ? TagStep::query()->whereRaw('1 = 0')
            : TagStep::query()->notTakenAt($this->year, $location);
    }

    /** The copy a step is about, with its code. */
    private function copyOf(TagStep $step): PrintRun
    {
        return $step->wish->printRuns->find($step->print_run_id);
    }

    /**
     * One column of the child whose tag a step is about.
     *
     * @return Builder<Child>
     */
    private static function childColumn(string $column): Builder
    {
        return Child::query()
            ->select($column)
            ->join('households', 'households.id', '=', 'children.household_id')
            ->join('wishes', 'wishes.child_id', '=', 'children.id')
            ->whereColumn('wishes.id', 'tag_steps.wish_id');
    }

    /**
     * The name of the location a step's copy moved to: the first one after it with the same code. Without values
     * from outside, so it can be used as plain SQL too.
     *
     * @return Builder<Location>
     */
    private static function nextLocation(): Builder
    {
        return Location::query()
            ->selectRaw('lower(locations.name)')
            ->join('print_runs as next_runs', 'next_runs.location_id', '=', 'locations.id')
            ->join('print_run_wish as next_copies', 'next_copies.print_run_id', '=', 'next_runs.id')
            ->join('print_run_wish as this_copy', 'this_copy.tag_code', '=', 'next_copies.tag_code')
            ->whereColumn('this_copy.wish_id', 'tag_steps.wish_id')
            ->whereColumn('this_copy.print_run_id', 'tag_steps.print_run_id')
            ->whereColumn('next_runs.id', '>', 'tag_steps.print_run_id')
            ->orderBy('next_runs.id')
            ->limit(1);
    }

    private static function countTags(int $count): string
    {
        return Number::format($count).' '.Str::plural('tag', $count);
    }
}
