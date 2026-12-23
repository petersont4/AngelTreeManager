<?php

namespace App\Filament\Resources\Families\Pages;

use App\Filament\Resources\Families\FamilyResource;
use App\Models\Child;
use App\Models\Family;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

/**
 * Shown at the end of the interview, for staff to copy onto the family's paper
 * form. If the names match a record from an earlier year, it also asks whether
 * this is the same family.
 */
class ShowPickupDetails extends Page
{
    use InteractsWithRecord;

    protected static string $resource = FamilyResource::class;

    protected static ?string $breadcrumb = 'Pickup details';

    /** Ask about earlier records again, even if that was answered before. */
    #[Url(as: 'earlier')]
    public bool $askAgain = false;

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
        return 'Copy these onto the family\'s paper form.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->record($this->getRecord())
            ->components([
                ...$this->earlierFamilyQuestion(),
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
            ]);
    }

    /** @return array<Section> */
    private function earlierFamilyQuestion(): array
    {
        $family = $this->getRecord();

        if (! FamilyResource::canEdit($family) || ! ($this->askAgain || $family->needsEarlierFamilyCheck())) {
            return [];
        }

        $matches = $family->possibleEarlierFamilies();

        return [
            Section::make('Has this family registered before?')
                ->description('The names match a record from an earlier year. Linking them copies nothing.')
                ->icon(Heroicon::OutlinedQuestionMarkCircle)
                ->iconColor('warning')
                ->schema([
                    ...$matches->map(fn (Family $match) => Section::make("{$match->programYear->year}: {$match->guardian_name}, {$match->full_number}")
                        ->compact()
                        ->secondary()
                        ->description($this->describe($match))
                        ->headerActions([
                            Action::make("sameAs{$match->id}")
                                ->label('Yes, same family')
                                ->action(fn () => $this->answerEarlierFamily($match)),
                        ])),
                    Actions::make([
                        Action::make('notTheSame')
                            ->label($matches->count() > 1 ? 'No, none of these' : 'No, a different family')
                            ->color('gray')
                            ->action(fn () => $this->answerEarlierFamily(null)),
                    ]),
                ]),
        ];
    }

    private function answerEarlierFamily(?Family $earlier): void
    {
        abort_unless(FamilyResource::canEdit($this->getRecord()), 403);

        $this->getRecord()->linkToEarlier($earlier);

        Notification::make()
            ->success()
            ->title($earlier ? "Linked to {$earlier->full_number}" : 'Saved as a new family')
            ->send();

        $this->redirect(FamilyResource::getUrl('pickup', ['record' => $this->getRecord()]));
    }

    private function describe(Family $family): string
    {
        return collect([
            $family->full_address,
            $family->phone,
            $family->children
                ->map(fn (Child $child) => $child->name.($child->age === null ? '' : " ({$child->age})"))
                ->join(', '),
        ])->filter()->join(' · ');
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
