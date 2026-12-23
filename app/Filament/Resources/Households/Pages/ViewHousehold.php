<?php

namespace App\Filament\Resources\Households\Pages;

use App\Filament\Resources\Households\Actions\PrintBagTags;
use App\Filament\Resources\Households\HouseholdResource;
use App\Models\Household;
use App\Models\PaperForm;
use App\Support\Barcode;
use App\Support\HouseholdChanges;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

/**
 * Everything about a household. Once the registration is finished, it starts with
 * what staff copy onto the household's appointment card, and links that card to the household.
 */
class ViewHousehold extends ViewRecord
{
    protected static string $resource = HouseholdResource::class;

    /** The interview was finished a moment ago, so staff still have to fill in the card. */
    #[Url(as: 'registered')]
    public bool $justRegistered = false;

    /** Open the camera straight away. */
    #[Url(as: 'scan')]
    public bool $scanNow = false;

    public string $typedCode = '';

    /** Whether to scan another appointment card, for a household that already has one. */
    public bool $isAddingForm = false;

    public function getTitle(): string|Htmlable
    {
        return $this->justRegistered ? "Household {$this->getRecord()->full_number} is registered" : parent::getTitle();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->justRegistered
            ? 'Copy the number, name and pickup appointment onto the household\'s appointment card, then scan the card.'
            : null;
    }

    public function content(Schema $schema): Schema
    {
        $isComplete = $this->getRecord()->isComplete();

        return $schema
            ->record($this->getRecord())
            ->components([
                ...$isComplete ? [$this->pickupSection(), $this->paperFormSection()] : [],
                $this->savedSection(),
                $this->getFormContentComponent(),
            ]);
    }

    private function pickupSection(): Section
    {
        return Section::make('Pickup details')
            // "Finished" is left out: next to the pickup details, it reads as picked up.
            ->afterHeader([
                TextEntry::make('status')
                    ->hiddenLabel()
                    ->badge()
                    ->size(TextSize::Large)
                    ->visible(fn (Household $record) => $record->isPickedUp()),
            ])
            ->columns(['default' => 1, 'lg' => 3])
            ->schema([
                $this->largeEntry('full_number')
                    ->label('Household number'),
                $this->largeEntry('guardian_name')
                    ->label('Name'),
                $this->largeEntry('pickup_at')
                    ->label('Pickup appointment')
                    ->dateTime('l, F j \a\t g:i A'),
            ]);
    }

    /** What was saved when the household left. */
    private function savedSection(): Section
    {
        return Section::make('Gift card and pickup')
            ->visible(fn (Household $record) => $record->isPickedUp())
            ->columns(['default' => 1, 'sm' => 3])
            ->schema([
                TextEntry::make('picked_up_at')
                    ->label('Picked up')
                    ->state(fn (Household $record) => "{$record->picked_up_at?->format('M j \a\t g:i A')} by {$record->pickedUpBy?->name}"),
                TextEntry::make('giftCard.amount')
                    ->label('Gift card')
                    ->formatStateUsing(fn (float $state) => Money::format($state))
                    ->placeholder('None'),
                TextEntry::make('giftCard.last_four')
                    ->label('Last 4 digits')
                    ->placeholder('None'),
                ImageEntry::make('giftCard.signature')
                    ->label('Signature')
                    ->visible(fn (Household $record) => $record->giftCard !== null)
                    ->imageHeight('auto')
                    ->extraImgAttributes(['alt' => 'Signature', 'style' => 'width: 20rem; max-width: 100%; border-radius: .5rem']),
            ]);
    }

    private function paperFormSection(): Section
    {
        $forms = $this->getRecord()->paperForms;
        $canEdit = HouseholdResource::canEdit($this->getRecord());
        $isAdding = fn () => $canEdit && ($forms->isEmpty() || $this->isAddingForm);

        return Section::make('Appointment cards')
            ->schema([
                ...$forms->isEmpty() && ! $canEdit ? [Text::make('None')] : [],
                ...$forms->map(fn (PaperForm $form) => TextEntry::make("card{$form->id}")
                    ->hiddenLabel()
                    ->state(Barcode::readable($form->code))
                    ->afterContent(
                        Action::make("removeCard{$form->id}")
                            ->label('Remove')
                            ->link()
                            ->icon(Heroicon::OutlinedTrash)
                            ->color('danger')
                            ->visible($canEdit)
                            ->requiresConfirmation()
                            ->modalHeading('Remove '.Barcode::readable($form->code).'?')
                            ->modalDescription('For a card that was lost or added by mistake. It will no longer find this household on pickup day.')
                            ->action(fn () => $this->removePaperForm($form)),
                    )),
                Actions::make([
                    Action::make('addAnotherCard')
                        ->label('Add another card')
                        ->color('gray')
                        ->action(fn () => $this->isAddingForm = true),
                ])->visible(fn () => $canEdit && ! $isAdding()),
                View::make('households.add-paper-form')
                    ->viewData(['scanNow' => $this->scanNow])
                    ->visible($isAdding),
            ]);
    }

    private function removePaperForm(PaperForm $form): void
    {
        abort_unless(HouseholdResource::canEdit($this->getRecord()), 403);

        HouseholdChanges::record($this->getRecord(), fn () => $form->takeBack());

        Notification::make()
            ->success()
            ->title('Appointment card removed')
            ->send();

        $this->reload();
    }

    /** Link an appointment card to this household by its code, scanned or typed. */
    public function addPaperForm(string $code): void
    {
        abort_unless($this->getRecord()->isComplete() && HouseholdResource::canEdit($this->getRecord()), 403);

        $form = PaperForm::findByCode($code);

        if ($form === null) {
            Notification::make()
                ->danger()
                ->title('That is not one of the printed cards')
                ->body('Check the code under the barcode. It starts with APMT.')
                ->send();

            return;
        }

        if (! HouseholdChanges::record($this->getRecord(), fn () => $form->giveTo($this->getRecord()))) {
            $other = $form->refresh()->household;

            Notification::make()
                ->danger()
                ->persistent()
                ->title('That card belongs to another household')
                ->body("It was given to {$other->full_number}, {$other->guardian_name}. Use a new blank card for this household.")
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Appointment card added')
            ->send();

        $this->reload();
    }

    private function largeEntry(string $name): TextEntry
    {
        return TextEntry::make($name)
            ->extraAttributes(['style' => 'font-size: 2rem; line-height: 1.25; font-weight: 700'])
            // Filament sets a small size on the text itself, so let it follow the line above.
            ->size('inherit');
    }

    /** Show the page again with what has changed, and with the camera closed. */
    private function reload(): void
    {
        $this->redirect(HouseholdResource::getUrl('view', [
            'record' => $this->getRecord(),
            ...$this->justRegistered ? ['registered' => 1] : [],
        ]));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newPickupTime')
                ->label('Give a new pickup time')
                ->color('warning')
                ->authorize('update')
                ->visible(fn (Household $record) => $record->needsNewPickupTime())
                ->requiresConfirmation()
                ->modalDescription('The pickup hours have changed and no longer include this household\'s time. They will get the next open time, so let them know.')
                ->action(function (Household $record, Action $action) {
                    if (! HouseholdChanges::record($record, fn () => $record->assignPickupTime())) {
                        $action->failure();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('New pickup time: '.$record->pickup_at->format('l, F j \a\t g:i A'))
                        ->send();

                    $this->reload();
                })
                ->failureNotificationTitle('There are no open pickup times left'),
            PrintBagTags::again(),
            EditAction::make(),
            Action::make('next')
                ->label('Register another household')
                ->visible(fn () => $this->justRegistered && HouseholdResource::canCreate())
                ->url(HouseholdResource::getUrl('create')),
        ];
    }
}
