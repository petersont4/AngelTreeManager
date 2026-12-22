<?php

namespace App\Filament\Resources\Families\Pages;

use App\Filament\Resources\Families\FamilyResource;
use App\Models\Family;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

/** Shown at the end of the interview, for staff to copy onto the family's paper form. */
class ShowPickupDetails extends Page
{
    use InteractsWithRecord;

    protected static string $resource = FamilyResource::class;

    protected static ?string $breadcrumb = 'Pickup details';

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
