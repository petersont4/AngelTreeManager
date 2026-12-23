<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Filament\Resources\Households\HouseholdResource;
use App\Models\GiftCard;
use App\Models\Household;
use App\Support\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;

/**
 * One household that was called up, at the gift card spot: the amount to give, the last 4 digits, the signature,
 * and "Picked up". The ID can be checked here too, when nobody did that at the up next spot.
 */
class PickUpBag extends Page
{
    protected static ?string $slug = 'gift-cards/{household}';

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public Household $household;

    public string $lastFour = '';

    /** A PNG picture, written as a data: address. */
    public ?string $signature = null;

    public static function canAccess(): bool
    {
        return auth()->user()->can(Permission::RunPickup->value);
    }

    public function mount(Household $household): void
    {
        $this->authorize('callUp', $household);

        $this->household = $household;

        // An old link. What was saved for a household that is done is on its own page, for people who can see households.
        if ($household->isPickedUp() && HouseholdResource::canView($household)) {
            $this->redirect(HouseholdResource::getUrl('view', ['record' => $household]));
        } elseif (! $household->isCalledUp()) {
            $this->redirect(GiftCards::getUrl());
        }
    }

    public function getTitle(): string|Htmlable
    {
        return 'Called up';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [GiftCards::getUrl() => 'Gift cards', $this->household->full_number];
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->record($this->household)
            ->components([
                // The ID is often checked on another device while this is open.
                Section::make()->extraAttributes(['wire:poll.3s' => 'refreshHousehold'])->columns(['default' => 1, 'sm' => 2])->schema([
                    $this->largeEntry('full_number')
                        ->label('Bag number'),
                    $this->largeEntry('guardian_name')
                        ->label('Name'),
                    $this->largeEntry('gift_card_amount')
                        ->label('Gift card')
                        ->state(fn (Household $record) => $record->giftCardAmount())
                        ->formatStateUsing(fn (float $state) => Money::format($state))
                        ->placeholder('None this year'),
                    TextEntry::make('household_size')
                        ->label('Household size')
                        ->state(fn (Household $record) => $record->householdSize())
                        ->formatStateUsing(fn (int $state) => $state === 1 ? '1 person' : "{$state} people"),
                    TextEntry::make('bag_ready_at')
                        ->hiddenLabel()
                        ->badge()
                        ->color('danger')
                        ->visible(fn (Household $record) => ! $record->isBagReady())
                        ->state('This household\'s bag isn\'t marked ready yet'),
                    TextEntry::make('pickup_items')
                        ->label('To hand over')
                        ->visible(fn (Household $record) => $record->isBagReady())
                        ->state(fn (Household $record) => $record->pickupItems()),
                    TextEntry::make('pickup_at')
                        ->label('Appointment')
                        ->dateTime('l, F j \a\t g:i A'),
                    TextEntry::make('phone')
                        ->label('Phone number')
                        ->placeholder('None'),
                    TextEntry::make('called_up_at')
                        ->label('Called up')
                        ->state(fn (Household $record) => "{$record->called_up_at?->format('g:i A')} by {$record->calledUpBy?->name}"),
                    TextEntry::make('pickup_id_checked_at')
                        ->label('ID checked')
                        ->state(fn (Household $record) => $record->isPickupIdChecked()
                            ? "{$record->pickup_id_checked_at->format('g:i A')} by {$record->pickupIdCheckedBy?->name}"
                            : 'Not yet. Compare the name to the ID.'),
                    Actions::make([$this->idCheckedAction()])
                        ->columnSpanFull()
                        ->fullWidth(),
                ]),
                Section::make('Gift card')
                    ->visible(fn () => $this->household->isCalledUp() && $this->household->giftCardAmount() !== null)
                    ->schema([View::make('pickup.gift-card')]),
                Actions::make([$this->pickedUpAction()])
                    ->fullWidth(),
            ]);
    }

    /** Livewire loads the household again on every request, so this only has to notice that someone else finished or undid the call. */
    public function refreshHousehold(): void
    {
        // Whoever clicked "Picked up" is on the way back to the list already.
        if (! $this->household->isCalledUp() && $this->household->picked_up_by !== auth()->id()) {
            $this->goBackBecauseItChanged();
        }
    }

    public function idCheckedAction(): Action
    {
        return Action::make('idChecked')
            ->label('ID checked')
            ->icon(Heroicon::OutlinedIdentification)
            ->size(Size::ExtraLarge)
            ->visible(fn () => $this->household->isCalledUp() && ! $this->household->isPickupIdChecked())
            ->action(function () {
                $this->authorize('callUp', $this->household);

                // Someone else checking it a moment earlier is fine too.
                if (! $this->household->checkPickupId(auth()->user()) && ! $this->household->isPickupIdChecked()) {
                    $this->goBackBecauseItChanged();
                }
            });
    }

    public function pickedUpAction(): Action
    {
        return Action::make('pickedUp')
            ->label('Picked up')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->size(Size::ExtraLarge)
            ->visible(fn () => $this->household->isCalledUp() && $this->household->isPickupIdChecked())
            ->action(function () {
                $this->authorize('callUp', $this->household);

                // Someone else may have finished or undone it, and then the mistakes in the form don't matter.
                if ($this->household->isCalledUp() && $this->household->giftCardAmount() !== null) {
                    $this->validateGiftCard();
                }

                if (! $this->household->markPickedUp(auth()->user(), $this->lastFour, $this->signature)) {
                    $this->goBackBecauseItChanged();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title("{$this->household->full_number} is picked up")
                    ->send();

                $this->redirect(GiftCards::getUrl());
            });
    }

    private function validateGiftCard(): void
    {
        $this->validate([
            'lastFour' => ['required', 'digits:4'],
            'signature' => ['required', function (string $attribute, mixed $value, Closure $fail) {
                GiftCard::isSignature($value) || $fail('That signature could not be read. Clear it and sign again.');
            }],
        ], [
            'lastFour.required' => 'Enter the last 4 digits of the card.',
            'lastFour.digits' => 'Enter all 4 digits.',
            'signature.required' => 'The household still has to sign.',
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('undoCallUp')
                ->label('Put back on the waiting list')
                ->color('gray')
                ->visible(fn () => $this->household->isCalledUp())
                ->requiresConfirmation()
                ->modalDescription('For a household that was called by mistake or didn\'t come up. It gets its old place back, and its number goes back to "Checked in" on the warehouse display.')
                ->action(function () {
                    $this->authorize('callUp', $this->household);

                    if (! $this->household->undoCallUp()) {
                        $this->goBackBecauseItChanged();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title("{$this->household->full_number} is back on the waiting list")
                        ->send();

                    $this->redirect(GiftCards::getUrl());
                }),
            Action::make('undoIdCheck')
                ->label('ID not checked after all')
                ->color('gray')
                ->visible(fn () => $this->household->isCalledUp() && $this->household->isPickupIdChecked())
                ->action(function () {
                    $this->authorize('callUp', $this->household);

                    $this->household->undoPickupIdCheck();
                }),
        ];
    }

    private function goBackBecauseItChanged(): void
    {
        Notification::make()
            ->warning()
            ->title("Someone else already changed household {$this->household->full_number}")
            ->body('This list shows where it is now.')
            ->send();

        $this->redirect(GiftCards::getUrl());
    }

    private function largeEntry(string $name): TextEntry
    {
        return TextEntry::make($name)
            ->extraAttributes(['style' => 'font-size: 2rem; line-height: 1.25; font-weight: 700'])
            // Filament sets a small size on the text itself, so let it follow the line above.
            ->size('inherit');
    }
}
