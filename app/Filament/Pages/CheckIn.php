<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Filament\Alert;
use App\Filament\BackToOrderAction;
use App\Filament\SortText;
use App\Models\ForgottenAngelTag;
use App\Models\Household;
use App\Models\PaperForm;
use App\Models\User;
use App\Support\Barcode;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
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
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Pickup day: staff scan a household's appointment card when it arrives, and the
 * household joins the waiting list. The same person calls the households up from there.
 */
class CheckIn extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Check-in';

    protected ?string $subheading = 'Scan a household\'s appointment card when it arrives. When a spot opens, call the next one.';

    /** What was typed: the code on a card or, for a household without its card, a name or number. */
    public string $typed = '';

    /** The name or number that was looked up, when it was not a code. */
    #[Locked]
    public string $search = '';

    /**
     * What came of the last scan. It is drawn in the browser, because it also shows inside the camera window.
     *
     * @var array{color: string, title: string, body: string, household?: array{id: int, number: string, name: string, appointment: string, isBagReady: bool}, canCheckInAnyway?: bool}|null
     */
    #[Locked]
    public ?array $result = null;

    /**
     * The household to call next, for the button that calls it. Drawn in the browser too, for the same reason.
     *
     * @var array{id: int, number: string, name: string, appointment: string, isBagReady: bool, isLate: bool}|null
     */
    #[Locked]
    public ?array $next = null;

    public static function canAccess(): bool
    {
        return auth()->user()->can(Permission::RunPickup->value);
    }

    /** Livewire calls this before the page is drawn, also each time the waiting list refreshes. */
    public function rendering(): void
    {
        $household = Household::query()->waiting()->with('programYear')->first();

        $this->next = $household ? [...$this->describe($household), 'isLate' => $household->arrived_late] : null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                View::make('check-in.scan'),
            ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Household::query()->waiting()->reorder()->with(['programYear', 'checkedInBy']))
            ->defaultSort(fn (Builder $query) => $query->inCallingOrder())
            ->heading('Waiting list')
            ->description(fn () => $this->getTableSortColumn() === null
                ? 'In the order to call them: by appointment time, then by household number. Late households wait until the appointments are caught up.'
                : 'Not in the order to call them, because the list is sorted. "Call next" still calls the right household.')
            // Phones have a "Sort by" menu instead of headings.
            ->defaultSortOptionLabel('Calling order')
            ->headerActions([BackToOrderAction::make('Back to calling order')])
            // Other people check households in too, and the order changes as time passes.
            ->poll('15s')
            ->paginated([25, 50, 100])
            ->stackedOnMobile()
            ->emptyStateHeading('Nobody is waiting')
            ->emptyStateDescription('Households show up here once they are checked in.')
            ->columns([
                TextColumn::make('full_number')
                    ->label('Household')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByFullNumber($direction)),
                TextColumn::make('guardian_name')
                    ->label('Name')
                    ->sortable(query: SortText::by('guardian_last_name', 'guardian_first_name'))
                    ->wrap(),
                TextColumn::make('pickup_at')
                    ->label('Appointment')
                    ->sortable()
                    ->formatStateUsing(fn (Household $record) => $record->pickup_at->format($record->pickup_at->isToday() ? 'g:i A' : 'M j, g:i A')),
                TextColumn::make('checked_in_at')
                    ->label('Arrived')
                    ->sortable()
                    ->dateTime('g:i A'),
                TextColumn::make('arrived_late')
                    ->label('Late')
                    ->sortable()
                    ->badge()
                    ->color('warning')
                    ->state(fn (Household $record) => $record->arrived_late ? 'Late' : null),
                TextColumn::make('checkedInBy.name')
                    ->label('Checked in by')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(
                        User::query()->selectRaw('lower(name)')->whereColumn('users.id', 'households.checked_in_by'),
                        $direction,
                    ))
                    ->visibleFrom('lg'),
            ])
            ->recordActions([
                Action::make('callUp')
                    ->label('Call up')
                    ->icon(Heroicon::OutlinedMegaphone)
                    ->color('gray')
                    ->authorize('callUp')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Household $record) => "Call up {$record->full_number}, {$record->guardian_name}?")
                    ->modalDescription('To call a household out of order. "Call next" always takes the first one on the list.')
                    ->modalSubmitActionLabel('Call up')
                    ->action(fn (Household $record) => $this->callUp($record)),
                Action::make('undo')
                    ->label('Undo')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->authorize('checkIn')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Household $record) => "Undo the check-in of {$record->full_number}?")
                    ->modalDescription('For a household that was checked in by mistake. It leaves the waiting list, and can be checked in again.')
                    ->modalSubmitActionLabel('Undo check-in')
                    ->action(function (Household $record) {
                        $this->result = null;

                        if (! $record->undoCheckIn()) {
                            Notification::make()
                                ->warning()
                                ->title("{$record->full_number} was just called up")
                                ->body('It is still checked in. Undo the call in "Up next" first.')
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title("{$record->full_number} is no longer checked in")
                            ->send();
                    }),
            ]);
    }

    /**
     * Call up the household that the button showed. If someone else called it in the
     * meantime nobody is called, so the name on the screen is always the right one.
     */
    public function callNext(int $id): void
    {
        $this->callUp(Household::query()->findOrFail($id));
    }

    private function callUp(Household $household): void
    {
        $this->authorize('callUp', $household);
        $this->reset('typed', 'search');

        $isCalled = $household->callUp(auth()->user());

        if ($isCalled && ! $household->isBagReady()) {
            Alert::calledUpWithoutBag($household);
        }

        $this->result = ['household' => $this->describe($household)] + ($isCalled
            ? [
                'color' => 'success',
                'title' => 'Called up',
                'body' => 'Call out the name. The number is on its way to the warehouse.',
            ]
            : [
                'color' => 'warning',
                'title' => 'This household is not waiting any more',
                'body' => 'Someone else just called it up or changed it. Nobody was called now.',
            ]);
    }

    /** Check in the household that an appointment card belongs to. */
    public function scan(string $code): void
    {
        $this->reset('typed', 'search');

        $household = PaperForm::findByCode($code)?->household;

        if ($household === null) {
            $this->result = $this->explainCode(Barcode::plain($code));

            return;
        }

        $this->checkIn($household);
    }

    /** A code is the same as a scan. Anything else looks for households, for one that lost its card. */
    public function submitTyped(): void
    {
        $typed = trim($this->typed);

        if ($typed === '') {
            return;
        }

        if (PaperForm::findByCode($typed) || preg_match('/^(APMT|FORM|BAG)[A-Z0-9]{8}$/', Barcode::plain($typed))) {
            $this->scan($typed);

            return;
        }

        $this->result = null;
        $this->search = $typed;
    }

    /**
     * This year's finished households that fit what was typed.
     *
     * @return Collection<int, Household>
     */
    #[Computed]
    public function matches(): Collection
    {
        if ($this->search === '') {
            return collect();
        }

        return Household::query()
            ->whereRelation('programYear', 'is_current', true)
            ->whereNotNull('completed_at')
            ->whereNotNull('pickup_at')
            ->search($this->search)
            ->with('programYear')
            ->orderBy('number')
            ->limit(10)
            ->get();
    }

    /** Check in a household picked from the search, or one whose appointment is on another day. */
    public function checkInHousehold(int $id, bool $onAnotherDay = false): void
    {
        $this->reset('typed', 'search');

        $this->checkIn(Household::query()->findOrFail($id), $onAnotherDay);
    }

    private function checkIn(Household $household, bool $onAnotherDay = false): void
    {
        $this->result = $this->tryCheckIn($household, $onAnotherDay);
    }

    /** @return array{color: string, title: string, body: string, household?: array{id: int, number: string, name: string, appointment: string, isBagReady: bool}, canCheckInAnyway?: bool} */
    private function tryCheckIn(Household $household, bool $onAnotherDay): array
    {
        $year = $household->programYear;

        if (! $year->is_current) {
            return $this->problem(
                "That card is from {$year->year}",
                'Nobody was checked in. Ask the household for this year\'s card, or look the household up by name.',
            );
        }

        if (! $household->isComplete() || $household->pickup_at === null) {
            return $this->problem(
                "{$household->full_number}, {$household->guardian_name}, has no appointment",
                'The registration was never finished, so the household was not checked in.',
            );
        }

        $this->authorize('checkIn', $household);

        $details = ['household' => $this->describe($household)];

        if ($household->isPickedUp()) {
            return $details + [
                'color' => 'warning',
                'title' => 'This household already has its bag',
                'body' => "It was picked up {$household->picked_up_at->format('M j \a\t g:i A')}, so the household was not checked in again.",
            ];
        }

        if ($household->isCalledUp()) {
            return $details + [
                'color' => 'info',
                'title' => 'Already called up',
                'body' => "This household was called at {$household->called_up_at->format('g:i A')} to get its bag.",
            ];
        }

        if ($household->isCheckedIn()) {
            return $details + [
                'color' => 'info',
                'title' => 'Already checked in',
                'body' => "This household arrived at {$household->checked_in_at->format('g:i A')} and keeps its place.",
            ];
        }

        if (! $household->pickup_at->isToday() && ! $onAnotherDay) {
            return $details + [
                'color' => 'warning',
                'title' => 'This appointment is on a different day',
                'body' => 'The household is not checked in yet.',
                'canCheckInAnyway' => true,
            ];
        }

        if (! $household->checkIn(auth()->user())) {
            // Someone else checked it in a moment ago.
            return $this->tryCheckIn($household, $onAnotherDay);
        }

        return $details + [
            'color' => 'success',
            'title' => 'Checked in',
            'body' => $household->arrived_late
                ? 'This household is late, so it waits until the appointments are caught up.'
                : 'This household is on the waiting list.',
        ];
    }

    /** @return array{id: int, number: string, name: string, appointment: string, isBagReady: bool} */
    private function describe(Household $household): array
    {
        return [
            'id' => $household->id,
            'number' => $household->full_number,
            'name' => $household->guardian_name,
            'appointment' => $household->pickup_at->format($household->pickup_at->isToday() ? 'g:i A' : 'l, F j \a\t g:i A'),
            'isBagReady' => $household->isBagReady(),
        ];
    }

    /** @return array{color: string, title: string, body: string} */
    private function explainCode(string $code): array
    {
        return match (true) {
            PaperForm::findByCode($code) !== null => $this->problem(
                'That card was never linked to a household',
                'Nobody was checked in. Look the household up by name or household number.',
            ),
            str_starts_with($code, 'BAG') => $this->problem(
                'That is a bag tag',
                'Nobody was checked in. Scan the household\'s appointment card, or look the household up by name.',
            ),
            ForgottenAngelTag::findByCode($code) !== null => $this->problem(
                'That is a Forgotten Angel tag, for a spare gift',
                'Nobody was checked in. Scan the household\'s appointment card, or look the household up by name.',
            ),
            default => $this->problem(
                'That is not an appointment card',
                'Nobody was checked in. The code on a card starts with APMT.',
            ),
        };
    }

    /** @return array{color: string, title: string, body: string} */
    private function problem(string $title, string $body): array
    {
        return ['color' => 'danger', 'title' => $title, 'body' => $body];
    }
}
