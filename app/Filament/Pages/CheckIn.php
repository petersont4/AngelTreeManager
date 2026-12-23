<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Filament\Alert;
use App\Models\Family;
use App\Models\PaperForm;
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
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Pickup day: staff scan a family's appointment card when it arrives, and the
 * family joins the waiting list. The same person calls the families up from there.
 */
class CheckIn extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Check-in';

    protected ?string $subheading = 'Scan a family\'s appointment card when it arrives. When a spot opens, call the next one.';

    /** What was typed: the code on a card or, for a family without its card, a name or number. */
    public string $typed = '';

    /** The name or number that was looked up, when it was not a code. */
    #[Locked]
    public string $search = '';

    /**
     * What came of the last scan. It is drawn in the browser, because it also shows inside the camera window.
     *
     * @var array{color: string, title: string, body: string, family?: array{id: int, number: string, name: string, appointment: string, isBagReady: bool}, canCheckInAnyway?: bool}|null
     */
    #[Locked]
    public ?array $result = null;

    /**
     * The family to call next, for the button that calls it. Drawn in the browser too, for the same reason.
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
        $family = Family::query()->waiting()->with('programYear')->first();

        $this->next = $family ? [...$this->describe($family), 'isLate' => $family->arrived_late] : null;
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
            ->query(fn () => Family::query()->waiting()->with(['programYear', 'checkedInBy']))
            ->heading('Waiting list')
            ->description('In the order to call them: by appointment time, then by family number. Late families wait until the appointments are caught up.')
            // Other people check families in too, and the order changes as time passes.
            ->poll('15s')
            ->paginated([25, 50, 100])
            ->stackedOnMobile()
            ->emptyStateHeading('Nobody is waiting')
            ->emptyStateDescription('Families show up here once they are checked in.')
            ->columns([
                TextColumn::make('full_number')
                    ->label('Family'),
                TextColumn::make('guardian_name')
                    ->label('Name')
                    ->wrap(),
                TextColumn::make('pickup_at')
                    ->label('Appointment')
                    ->formatStateUsing(fn (Family $record) => $record->pickup_at->format($record->pickup_at->isToday() ? 'g:i A' : 'M j, g:i A')),
                TextColumn::make('checked_in_at')
                    ->label('Arrived')
                    ->dateTime('g:i A'),
                TextColumn::make('arrived_late')
                    ->label('')
                    ->badge()
                    ->color('warning')
                    ->state(fn (Family $record) => $record->arrived_late ? 'Late' : null),
                TextColumn::make('checkedInBy.name')
                    ->label('Checked in by')
                    ->visibleFrom('lg'),
            ])
            ->recordActions([
                Action::make('callUp')
                    ->label('Call up')
                    ->icon(Heroicon::OutlinedMegaphone)
                    ->color('gray')
                    ->authorize('callUp')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Family $record) => "Call up {$record->full_number}, {$record->guardian_name}?")
                    ->modalDescription('To call a family out of order. "Call next" always takes the first one on the list.')
                    ->modalSubmitActionLabel('Call up')
                    ->action(fn (Family $record) => $this->callUp($record)),
                Action::make('undo')
                    ->label('Undo')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->authorize('checkIn')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Family $record) => "Undo the check-in of {$record->full_number}?")
                    ->modalDescription('For a family that was checked in by mistake. It leaves the waiting list, and can be checked in again.')
                    ->modalSubmitActionLabel('Undo check-in')
                    ->action(function (Family $record) {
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
     * Call up the family that the button showed. If someone else called it in the
     * meantime nobody is called, so the name on the screen is always the right one.
     */
    public function callNext(int $id): void
    {
        $this->callUp(Family::query()->findOrFail($id));
    }

    private function callUp(Family $family): void
    {
        $this->authorize('callUp', $family);
        $this->reset('typed', 'search');

        $isCalled = $family->callUp(auth()->user());

        if ($isCalled && ! $family->isBagReady()) {
            Alert::calledUpWithoutBag($family);
        }

        $this->result = ['family' => $this->describe($family)] + ($isCalled
            ? [
                'color' => 'success',
                'title' => 'Called up',
                'body' => 'Call out the name. The number is on its way to the warehouse.',
            ]
            : [
                'color' => 'warning',
                'title' => 'This family is not waiting any more',
                'body' => 'Someone else just called it up or changed it. Nobody was called now.',
            ]);
    }

    /** Check in the family that an appointment card belongs to. */
    public function scan(string $code): void
    {
        $this->reset('typed', 'search');

        $family = PaperForm::findByCode($code)?->family;

        if ($family === null) {
            $this->result = $this->explainCode(Barcode::plain($code));

            return;
        }

        $this->checkIn($family);
    }

    /** A code is the same as a scan. Anything else looks for families, for one that lost its card. */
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
     * This year's finished families that fit what was typed.
     *
     * @return Collection<int, Family>
     */
    #[Computed]
    public function matches(): Collection
    {
        if ($this->search === '') {
            return collect();
        }

        return Family::query()
            ->whereRelation('programYear', 'is_current', true)
            ->whereNotNull('completed_at')
            ->whereNotNull('pickup_at')
            ->search($this->search)
            ->with('programYear')
            ->orderBy('number')
            ->limit(10)
            ->get();
    }

    /** Check in a family picked from the search, or one whose appointment is on another day. */
    public function checkInFamily(int $id, bool $onAnotherDay = false): void
    {
        $this->reset('typed', 'search');

        $this->checkIn(Family::query()->findOrFail($id), $onAnotherDay);
    }

    private function checkIn(Family $family, bool $onAnotherDay = false): void
    {
        $this->result = $this->tryCheckIn($family, $onAnotherDay);
    }

    /** @return array{color: string, title: string, body: string, family?: array{id: int, number: string, name: string, appointment: string, isBagReady: bool}, canCheckInAnyway?: bool} */
    private function tryCheckIn(Family $family, bool $onAnotherDay): array
    {
        $year = $family->programYear;

        if (! $year->is_current) {
            return $this->problem(
                "That card is from {$year->year}",
                'Nobody was checked in. Ask the family for this year\'s card, or look the family up by name.',
            );
        }

        if (! $family->isComplete() || $family->pickup_at === null) {
            return $this->problem(
                "{$family->full_number}, {$family->guardian_name}, has no appointment",
                'The registration was never finished, so the family was not checked in.',
            );
        }

        $this->authorize('checkIn', $family);

        $details = ['family' => $this->describe($family)];

        if ($family->isPickedUp()) {
            return $details + [
                'color' => 'warning',
                'title' => 'This family already has its bag',
                'body' => "It was picked up {$family->picked_up_at->format('M j \a\t g:i A')}, so the family was not checked in again.",
            ];
        }

        if ($family->isCalledUp()) {
            return $details + [
                'color' => 'info',
                'title' => 'Already called up',
                'body' => "This family was called at {$family->called_up_at->format('g:i A')} to get its bag.",
            ];
        }

        if ($family->isCheckedIn()) {
            return $details + [
                'color' => 'info',
                'title' => 'Already checked in',
                'body' => "This family arrived at {$family->checked_in_at->format('g:i A')} and keeps its place.",
            ];
        }

        if (! $family->pickup_at->isToday() && ! $onAnotherDay) {
            return $details + [
                'color' => 'warning',
                'title' => 'This appointment is on a different day',
                'body' => 'The family is not checked in yet.',
                'canCheckInAnyway' => true,
            ];
        }

        if (! $family->checkIn(auth()->user())) {
            // Someone else checked it in a moment ago.
            return $this->tryCheckIn($family, $onAnotherDay);
        }

        return $details + [
            'color' => 'success',
            'title' => 'Checked in',
            'body' => $family->arrived_late
                ? 'This family is late, so it waits until the appointments are caught up.'
                : 'This family is on the waiting list.',
        ];
    }

    /** @return array{id: int, number: string, name: string, appointment: string, isBagReady: bool} */
    private function describe(Family $family): array
    {
        return [
            'id' => $family->id,
            'number' => $family->full_number,
            'name' => $family->guardian_name,
            'appointment' => $family->pickup_at->format($family->pickup_at->isToday() ? 'g:i A' : 'l, F j \a\t g:i A'),
            'isBagReady' => $family->isBagReady(),
        ];
    }

    /** @return array{color: string, title: string, body: string} */
    private function explainCode(string $code): array
    {
        return match (true) {
            PaperForm::findByCode($code) !== null => $this->problem(
                'That card was never linked to a family',
                'Nobody was checked in. Look the family up by name or family number.',
            ),
            str_starts_with($code, 'BAG') => $this->problem(
                'That is a bag tag',
                'Nobody was checked in. Scan the family\'s appointment card, or look the family up by name.',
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
