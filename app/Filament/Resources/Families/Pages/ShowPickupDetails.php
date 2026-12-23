<?php

namespace App\Filament\Resources\Families\Pages;

use App\Filament\Resources\Families\FamilyResource;
use App\Models\Family;
use App\Models\PaperForm;
use App\Support\Barcode;
use App\Support\FamilyChanges;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

/**
 * Shown at the end of the interview, for staff to copy onto the family's
 * appointment card and link that card to the family.
 */
class ShowPickupDetails extends Page
{
    use InteractsWithRecord;

    protected static string $resource = FamilyResource::class;

    protected static ?string $breadcrumb = 'Pickup details';

    /** Open the camera straight away. */
    #[Url(as: 'scan')]
    public bool $scanNow = false;

    public string $typedCode = '';

    /** Whether to scan another appointment card, for a family that already has one. */
    public bool $isAddingForm = false;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(FamilyResource::canView($this->getRecord()), 403);
        abort_unless($this->getRecord()->isComplete(), 404);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Registered';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Copy these onto the family\'s appointment card, then scan the card.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->record($this->getRecord())
            ->components([
                Section::make()
                    ->schema([
                        $this->largeEntry('full_number')
                            ->label('Family number'),
                        $this->largeEntry('guardian_name')
                            ->label('Name'),
                        $this->largeEntry('pickup_at')
                            ->label('Pickup appointment')
                            ->dateTime('l, F j \a\t g:i A'),
                    ]),
                $this->paperFormSection(),
            ]);
    }

    private function paperFormSection(): Section
    {
        $forms = $this->getRecord()->paperForms;
        $canEdit = FamilyResource::canEdit($this->getRecord());
        $isAdding = fn () => $canEdit && ($forms->isEmpty() || $this->isAddingForm);

        return Section::make('Appointment cards')
            ->schema([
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
                            ->modalDescription('For a card that was lost or added by mistake. It will no longer find this family on pickup day.')
                            ->action(fn () => $this->removePaperForm($form)),
                    )),
                Actions::make([
                    Action::make('addAnotherCard')
                        ->label('Add another card')
                        ->color('gray')
                        ->action(fn () => $this->isAddingForm = true),
                ])->visible(fn () => $canEdit && ! $isAdding()),
                View::make('families.add-paper-form')
                    ->viewData(['scanNow' => $this->scanNow])
                    ->visible($isAdding),
            ]);
    }

    private function removePaperForm(PaperForm $form): void
    {
        abort_unless(FamilyResource::canEdit($this->getRecord()), 403);

        FamilyChanges::record($this->getRecord(), fn () => $form->takeBack());

        Notification::make()
            ->success()
            ->title('Appointment card removed')
            ->send();

        $this->redirect(FamilyResource::getUrl('pickup', ['record' => $this->getRecord()]));
    }

    /** Link an appointment card to this family by its code, scanned or typed. */
    public function addPaperForm(string $code): void
    {
        abort_unless(FamilyResource::canEdit($this->getRecord()), 403);

        $form = PaperForm::findByCode($code);

        if ($form === null) {
            Notification::make()
                ->danger()
                ->title('That is not one of the printed cards')
                ->body('Check the code under the barcode. It starts with APMT.')
                ->send();

            return;
        }

        if (! FamilyChanges::record($this->getRecord(), fn () => $form->giveTo($this->getRecord()))) {
            $other = $form->refresh()->family;

            Notification::make()
                ->danger()
                ->persistent()
                ->title('That card belongs to another family')
                ->body("It was given to {$other->full_number}, {$other->guardian_name}. Use a new blank card for this family.")
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Appointment card added')
            ->send();

        $this->redirect(FamilyResource::getUrl('pickup', ['record' => $this->getRecord()]));
    }

    private function largeEntry(string $name): TextEntry
    {
        return TextEntry::make($name)
            ->extraAttributes(['style' => 'font-size: 2rem; line-height: 1.25; font-weight: 700'])
            // Filament sets a small size on the text itself, so let it follow the line above.
            ->size('inherit');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')
                ->label('See registration')
                ->color('gray')
                ->url(fn (Family $record) => FamilyResource::getUrl('view', ['record' => $record])),
            Action::make('next')
                ->label('Register another family')
                ->visible(fn () => FamilyResource::canCreate())
                ->url(FamilyResource::getUrl('create')),
        ];
    }
}
