<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Models\Family;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;

/** One family that was called up. It stays open until the family has its bag. */
class PickUpBag extends Page
{
    protected static ?string $slug = 'up-next/{family}';

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public Family $family;

    public static function canAccess(): bool
    {
        return auth()->user()->can(Permission::RunPickup->value);
    }

    public function mount(Family $family): void
    {
        $this->authorize('callUp', $family);

        $this->family = $family;

        // An old link, or someone else put the family back on the waiting list.
        if (! $family->isCalledUp() && ! $family->isPickedUp()) {
            $this->redirect(UpNext::getUrl());
        }
    }

    public function getTitle(): string|Htmlable
    {
        return $this->family->isPickedUp() ? 'Picked up' : 'Called up';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [UpNext::getUrl() => 'Up next', $this->family->full_number];
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->record($this->family)
            ->components([
                Section::make()->schema([
                    $this->largeEntry('full_number')
                        ->label('Bag number'),
                    $this->largeEntry('guardian_name')
                        ->label('Name'),
                    TextEntry::make('bag_ready_at')
                        ->hiddenLabel()
                        ->badge()
                        ->color('danger')
                        ->visible(fn (Family $record) => ! $record->isBagReady() && ! $record->isPickedUp())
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
                    TextEntry::make('picked_up_at')
                        ->label('Picked up')
                        ->visible(fn (Family $record) => $record->isPickedUp())
                        ->state(fn (Family $record) => "{$record->picked_up_at?->format('M j \a\t g:i A')} by {$record->pickedUpBy?->name}"),
                    Actions::make([
                        $this->pickedUpAction(),
                    ])->fullWidth(),
                ]),
            ]);
    }

    public function pickedUpAction(): Action
    {
        return Action::make('pickedUp')
            ->label('Picked up')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->size(Size::ExtraLarge)
            ->visible(fn () => ! $this->family->isPickedUp())
            ->action(function () {
                $this->authorize('callUp', $this->family);

                if (! $this->family->markPickedUp(auth()->user())) {
                    $this->goBackBecauseItChanged();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title("{$this->family->full_number} is picked up")
                    ->actions([
                        Action::make('open')
                            ->label('Open it again')
                            ->link()
                            ->url(self::getUrl(['family' => $this->family])),
                    ])
                    ->send();

                $this->redirect(UpNext::getUrl());
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('undoCallUp')
                ->label('Put back on the waiting list')
                ->color('gray')
                ->visible(fn () => ! $this->family->isPickedUp())
                ->requiresConfirmation()
                ->modalDescription('For a family that was scanned by mistake or didn\'t come up. It gets its old place back, and its number leaves the warehouse display.')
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

                    $this->redirect(UpNext::getUrl());
                }),
            Action::make('undoPickedUp')
                ->label('Not picked up after all')
                ->color('gray')
                ->visible(fn () => $this->family->isPickedUp() && $this->family->called_up_at?->isToday())
                ->requiresConfirmation()
                ->modalDescription('Its number goes back on the warehouse display.')
                ->action(function () {
                    $this->authorize('callUp', $this->family);

                    $this->family->undoPickedUp();
                    $this->redirect(self::getUrl(['family' => $this->family]));
                }),
        ];
    }

    private function goBackBecauseItChanged(): void
    {
        Notification::make()
            ->warning()
            ->title('Someone else already changed this family')
            ->body('Nothing was saved. The list shows where it is now.')
            ->send();

        $this->redirect(UpNext::getUrl());
    }

    private function largeEntry(string $name): TextEntry
    {
        return TextEntry::make($name)
            ->extraAttributes(['style' => 'font-size: 2rem; line-height: 1.25; font-weight: 700'])
            // Filament sets a small size on the text itself, so let it follow the line above.
            ->size('inherit');
    }
}
