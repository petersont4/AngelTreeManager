<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Enums\PickupItem;
use App\Models\ForgottenAngelTag;
use App\Models\Household;
use App\Models\PaperForm;
use App\Models\Wish;
use App\Support\Barcode;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;

/**
 * Scan a household's bag tag to check that every gift is in the bag, and mark it ready.
 *
 * @property-read Schema $form
 */
class BagReady extends Page
{
    protected static ?string $title = 'Bag ready';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?int $navigationSort = 2;

    /** The household whose bag was scanned last. */
    #[Locked]
    public ?int $householdId = null;

    /** Whether the bag was already marked when it was scanned. */
    #[Locked]
    public bool $wasReady = false;

    /** Why the last code could not be used. */
    #[Locked]
    public ?string $problem = null;

    public string $typedCode = '';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    private ?Household $household = null;

    public static function canAccess(): bool
    {
        return auth()->user()->can(Permission::MarkBagsReady->value);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Scan the tag on a household\'s bag to check that every gift is there, and enter how many bags there are.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Nothing was marked')
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->iconColor('danger')
                ->description(fn () => $this->problem)
                ->visible(fn () => $this->problem !== null),
            Section::make(fn () => $this->wasReady ? 'This bag was already marked ready' : 'This bag is ready')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->iconColor('success')
                ->visible(fn () => $this->household()?->isBagReady() ?? false)
                ->schema([
                    $this->householdNumber(),
                    View::make('bags.contents')->viewData(fn () => ['household' => $this->household()]),
                    TextEntry::make('marked')
                        ->label('Marked ready')
                        ->state(fn () => "{$this->household()->bag_ready_at->format('M j, g:i A')} by {$this->household()->bagReadyBy->name}"),
                    TextEntry::make('substitutes')
                        ->label('Substituted')
                        ->state(fn () => $this->substituted()->map(fn (Wish $wish) => self::describe($wish))->all())
                        ->listWithLineBreaks()
                        ->visible(fn () => $this->substituted()->isNotEmpty()),
                    Actions::make([$this->notReadyAction()]),
                ]),
            Section::make('Some gifts are missing')
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->iconColor('warning')
                ->description('The bag is not marked ready yet. Tick each wish once something else is in the bag for it.')
                ->visible(fn () => $this->household() !== null && ! $this->household()->isBagReady())
                ->schema([
                    $this->householdNumber(),
                    Form::make([EmbeddedSchema::make('form')])
                        ->livewireSubmitHandler('confirmSubstitutes')
                        ->footer([
                            Actions::make([
                                Action::make('confirm')->label('Mark the bag ready')->submit('confirmSubstitutes'),
                                Action::make('leave')
                                    ->label('Not yet')
                                    ->color('gray')
                                    ->action(fn () => $this->startOver()),
                            ]),
                        ]),
                ]),
            Section::make(fn () => $this->householdId || $this->problem ? 'Next bag' : null)
                ->schema([View::make('bags.scan')]),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                CheckboxList::make('substituted')
                    ->label('These were substituted')
                    // Looked up when the list is drawn: this form is already built when a scan changes the household.
                    ->options(fn () => $this->missing()->mapWithKeys(fn (Wish $wish) => [$wish->id => self::describe($wish)]))
                    // Every one of them has to be ticked.
                    ->required()
                    ->minItems(fn () => $this->missing()->count())
                    ->validationMessages([
                        'required' => 'Tick every wish that was substituted. The bag is ready once all of them are.',
                        'min' => 'Some wishes are not ticked yet. The bag is ready once all of them are.',
                    ]),
            ]);
    }

    /** Look up the bag by its code, scanned or typed, and mark it ready if nothing is missing. */
    public function scan(string $code): void
    {
        $this->startOver();

        $household = Household::findByBagCode($code);
        $this->problem = self::problemWith($code, $household);

        if ($this->problem !== null) {
            return;
        }

        $this->householdId = $household->id;
        $this->wasReady = $household->isBagReady();

        $household->markBagReady(auth()->user());

        $this->form->fill();
    }

    public function confirmSubstitutes(): void
    {
        abort_if($this->household() === null, 404);

        $substituted = $this->form->getState()['substituted'];

        if (! $this->household()->markBagReady(auth()->user(), $substituted)) {
            Notification::make()
                ->warning()
                ->title('Something changed in the meantime')
                ->body("Another wish of household {$this->household()->full_number} is missing now. Check the list again.")
                ->send();
        }
    }

    /** Count one bag, bike, scooter or large box more or less for the bag that was scanned. */
    public function changeItem(string $item, int $by): void
    {
        abort_unless($this->household() !== null && in_array($by, [1, -1], true), 404);

        $this->household()->changePickupItem(PickupItem::tryFrom($item) ?? abort(404), $by);
    }

    /** Why this code can't mark a bag ready, or null when it can. */
    private static function problemWith(string $code, ?Household $household): ?string
    {
        $code = Barcode::plain($code);

        if ($household === null) {
            return match (true) {
                PaperForm::findByCode($code) !== null => 'That is an appointment card. Scan the tag on the bag.',
                Wish::findByTagCode($code) !== null => 'That is a gift tag. Scan the tag on the bag.',
                ForgottenAngelTag::findByCode($code) !== null => 'That is a Forgotten Angel tag, for a spare gift. Scan the tag on the bag.',
                default => 'That is not a bag tag. Check the code under the barcode. It starts with BAG.',
            };
        }

        if (! $household->programYear->is_current) {
            return "That bag tag is from {$household->programYear->year}, not from the current year.";
        }

        return match (true) {
            $household->currentBagCode() === $code => null,
            $household->isBagCodeCancelled($code) => "The printing of this bag tag for household {$household->full_number} was cancelled. Scan the household's current bag tag, or print a new one.",
            default => "This bag tag for household {$household->full_number} was replaced by a newer one. Scan the new one.",
        };
    }

    public function notReadyAction(): Action
    {
        return Action::make('notReady')
            ->label('Not ready after all')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Take the mark back?')
            ->modalDescription('For a bag that was marked by mistake. Scan it again when it is ready. Its bags, extra items and substitutes have to be entered again.')
            ->modalSubmitActionLabel('Take it back')
            ->action(function () {
                $this->household()->markBagNotReady();
                $this->startOver();

                Notification::make()->success()->title('The bag is no longer marked ready')->send();
            });
    }

    private function householdNumber(): TextEntry
    {
        return TextEntry::make('household_number')
            ->label('Household number')
            ->state(fn () => $this->household()->full_number)
            ->extraAttributes(['style' => 'font-size: 2rem; line-height: 1.25; font-weight: 700'])
            // Filament sets a small size on the text itself, so let it follow the line above.
            ->size('inherit');
    }

    /** @return Collection<int, Wish> */
    private function missing(): Collection
    {
        return $this->household()?->isBagReady() === false ? $this->household()->missingWishes() : new Collection;
    }

    /** @return Collection<int, Wish> */
    private function substituted(): Collection
    {
        return $this->household()->substitutedWishes();
    }

    private static function describe(Wish $wish): string
    {
        return "{$wish->child->full_number}: {$wish->description}";
    }

    private function startOver(): void
    {
        $this->reset('householdId', 'wasReady', 'problem', 'typedCode');
        $this->household = null;
        $this->resetValidation();
    }

    private function household(): ?Household
    {
        return $this->household ??= Household::find($this->householdId);
    }
}
