<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Filament\Resources\Families\FamilyResource;
use App\Models\Family;
use App\Models\GiftCard;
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
 * One family that was called up, at the gift card spot: the amount to give, the last 4 digits, the signature,
 * and "Picked up". The ID can be checked here too, when nobody did that at the up next spot.
 */
class PickUpBag extends Page
{
    protected static ?string $slug = 'gift-cards/{family}';

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public Family $family;

    public string $lastFour = '';

    /** A PNG picture, written as a data: address. */
    public ?string $signature = null;

    public static function canAccess(): bool
    {
        return auth()->user()->can(Permission::RunPickup->value);
    }

    public function mount(Family $family): void
    {
        $this->authorize('callUp', $family);

        $this->family = $family;

        // An old link. What was saved for a family that is done is on its own page, for people who can see families.
        if ($family->isPickedUp() && FamilyResource::canView($family)) {
            $this->redirect(FamilyResource::getUrl('view', ['record' => $family]));
        } elseif (! $family->isCalledUp()) {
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
        return [GiftCards::getUrl() => 'Gift cards', $this->family->full_number];
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->record($this->family)
            ->components([
                // The ID is often checked on another device while this is open.
                Section::make()->extraAttributes(['wire:poll.3s' => 'refreshFamily'])->columns(['default' => 1, 'sm' => 2])->schema([
                    $this->largeEntry('full_number')
                        ->label('Bag number'),
                    $this->largeEntry('guardian_name')
                        ->label('Name'),
                    $this->largeEntry('gift_card_amount')
                        ->label('Gift card')
                        ->state(fn (Family $record) => $record->giftCardAmount())
                        ->formatStateUsing(fn (float $state) => Money::format($state))
                        ->placeholder('None this year'),
                    TextEntry::make('household_size')
                        ->label('Family size')
                        ->state(fn (Family $record) => $record->householdSize())
                        ->formatStateUsing(fn (int $state) => $state === 1 ? '1 person' : "{$state} people"),
                    TextEntry::make('bag_ready_at')
                        ->hiddenLabel()
                        ->badge()
                        ->color('danger')
                        ->visible(fn (Family $record) => ! $record->isBagReady())
                        ->state('This family\'s bag isn\'t marked ready yet'),
                    TextEntry::make('pickup_at')
                        ->label('Appointment')
                        ->dateTime('l, F j \a\t g:i A'),
                    TextEntry::make('phone')
                        ->label('Phone number')
                        ->placeholder('None'),
                    TextEntry::make('called_up_at')
                        ->label('Called up')
                        ->state(fn (Family $record) => "{$record->called_up_at?->format('g:i A')} by {$record->calledUpBy?->name}"),
                    TextEntry::make('pickup_id_checked_at')
                        ->label('ID checked')
                        ->state(fn (Family $record) => $record->isPickupIdChecked()
                            ? "{$record->pickup_id_checked_at->format('g:i A')} by {$record->pickupIdCheckedBy?->name}"
                            : 'Not yet. Compare the name to the ID.'),
                    Actions::make([$this->idCheckedAction()])
                        ->columnSpanFull()
                        ->fullWidth(),
                ]),
                Section::make('Gift card')
                    ->visible(fn () => $this->family->isCalledUp() && $this->family->giftCardAmount() !== null)
                    ->schema([View::make('pickup.gift-card')]),
                Actions::make([$this->pickedUpAction()])
                    ->fullWidth(),
            ]);
    }

    /** Livewire loads the family again on every request, so this only has to notice that someone else finished or undid the call. */
    public function refreshFamily(): void
    {
        // Whoever clicked "Picked up" is on the way back to the list already.
        if (! $this->family->isCalledUp() && $this->family->picked_up_by !== auth()->id()) {
            $this->goBackBecauseItChanged();
        }
    }

    public function idCheckedAction(): Action
    {
        return Action::make('idChecked')
            ->label('ID checked')
            ->icon(Heroicon::OutlinedIdentification)
            ->size(Size::ExtraLarge)
            ->visible(fn () => $this->family->isCalledUp() && ! $this->family->isPickupIdChecked())
            ->action(function () {
                $this->authorize('callUp', $this->family);

                // Someone else checking it a moment earlier is fine too.
                if (! $this->family->checkPickupId(auth()->user()) && ! $this->family->isPickupIdChecked()) {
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
            ->visible(fn () => $this->family->isCalledUp() && $this->family->isPickupIdChecked())
            ->action(function () {
                $this->authorize('callUp', $this->family);

                // Someone else may have finished or undone it, and then the mistakes in the form don't matter.
                if ($this->family->isCalledUp() && $this->family->giftCardAmount() !== null) {
                    $this->validateGiftCard();
                }

                if (! $this->family->markPickedUp(auth()->user(), $this->lastFour, $this->signature)) {
                    $this->goBackBecauseItChanged();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title("{$this->family->full_number} is picked up")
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
            'signature.required' => 'The family still has to sign.',
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('undoCallUp')
                ->label('Put back on the waiting list')
                ->color('gray')
                ->visible(fn () => $this->family->isCalledUp())
                ->requiresConfirmation()
                ->modalDescription('For a family that was called by mistake or didn\'t come up. It gets its old place back, and its number goes back to "Checked in" on the warehouse display.')
                ->action(function () {
                    $this->authorize('callUp', $this->family);

                    if (! $this->family->undoCallUp()) {
                        $this->goBackBecauseItChanged();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title("{$this->family->full_number} is back on the waiting list")
                        ->send();

                    $this->redirect(GiftCards::getUrl());
                }),
            Action::make('undoIdCheck')
                ->label('ID not checked after all')
                ->color('gray')
                ->visible(fn () => $this->family->isCalledUp() && $this->family->isPickupIdChecked())
                ->action(function () {
                    $this->authorize('callUp', $this->family);

                    $this->family->undoPickupIdCheck();
                }),
        ];
    }

    private function goBackBecauseItChanged(): void
    {
        Notification::make()
            ->warning()
            ->title("Someone else already changed family {$this->family->full_number}")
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
