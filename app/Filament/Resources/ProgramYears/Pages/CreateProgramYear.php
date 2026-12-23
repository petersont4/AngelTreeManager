<?php

namespace App\Filament\Resources\ProgramYears\Pages;

use App\Filament\Resources\ProgramYears\ProgramYearResource;
use App\Filament\Resources\ProgramYears\Schemas\ProgramYearForm;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Icons\Heroicon;

/** The new year setup. */
class CreateProgramYear extends CreateRecord
{
    use HasWizard;

    protected static string $resource = ProgramYearResource::class;

    protected static ?string $title = 'Set up a new year';

    protected static bool $canCreateAnother = false;

    /** @return array<Step> */
    public function getSteps(): array
    {
        return [
            Step::make('Dates and ages')
                ->icon(Heroicon::OutlinedCalendar)
                ->columns(2)
                ->schema(ProgramYearForm::dateFields()),
            Step::make('Pickup days')
                ->icon(Heroicon::OutlinedGift)
                ->schema(ProgramYearForm::pickupFields()),
            Step::make('Gift cards')
                ->icon(Heroicon::OutlinedCreditCard)
                ->schema(ProgramYearForm::giftCardFields()),
            Step::make('Locations')
                ->icon(Heroicon::OutlinedMapPin)
                ->schema([
                    ...ProgramYearForm::locationFields(),
                    Toggle::make('make_current')
                        ->label('Start working on this year now')
                        ->helperText('Leave this off to prepare ahead. You can switch later from the list of years.')
                        ->default(true)
                        ->dehydrated(false),
                ]),
        ];
    }

    protected function afterCreate(): void
    {
        if ($this->data['make_current'] ?? false) {
            $this->getRecord()->makeCurrent();
        }
    }

    protected function getRedirectUrl(): string
    {
        return ProgramYearResource::getUrl('index');
    }
}
