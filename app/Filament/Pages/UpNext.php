<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Models\Family;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

/**
 * Pickup day: the families that were called up from the CheckIn page. Staff at the
 * up next spot check their ID here. When nobody is at that spot, the ID is checked
 * on the PickUpBag page instead, before it gets its gift card.
 */
class UpNext extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $navigationLabel = 'Up next';

    protected static ?string $title = 'Up next';

    protected static ?int $navigationSort = 3;

    protected ?string $subheading = 'Families show up here by themselves when they are called.';

    public static function canAccess(): bool
    {
        return auth()->user()->can(Permission::RunPickup->value);
    }

    /** Where the family goes next, and where its bag is marked as picked up. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('giftCards')
                ->label('Gift cards')
                ->icon(Heroicon::OutlinedCreditCard)
                ->color('gray')
                ->visible(fn () => GiftCards::canAccess())
                ->url(fn () => GiftCards::getUrl()),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Check their ID')
                ->description('Compare the name to the ID.')
                // The families are called on another device.
                ->extraAttributes(['wire:poll.3s' => ''])
                ->schema([
                    View::make('pickup.check-ids'),
                ]),
        ]);
    }

    /** @return Collection<int, Family> */
    #[Computed]
    public function calledUp(): Collection
    {
        return Family::query()->calledUp()->with('programYear')->get();
    }

    public function markIdChecked(int $id): void
    {
        $family = Family::query()->findOrFail($id);
        $this->authorize('callUp', $family);

        if ($family->checkPickupId(auth()->user())) {
            Notification::make()
                ->success()
                ->title("ID checked for {$family->full_number}")
                ->send();
        } elseif (! $family->isPickupIdChecked()) {
            Notification::make()
                ->warning()
                ->title("{$family->full_number} is not called up any more")
                ->body('Someone put it back on the waiting list.')
                ->send();
        }

        unset($this->calledUp);
    }
}
