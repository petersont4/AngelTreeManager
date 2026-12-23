<?php

namespace App\Filament\Resources\Tags\Actions;

use App\Filament\OpenPrintRun;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Wish;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

/** Picks tags that were never printed and sends them to one location. */
class PrintNewTagsAction
{
    public static function make(): Action
    {
        return Action::make('printNewTags')
            ->label('Print new tags')
            ->icon(Heroicon::OutlinedPrinter)
            ->visible(fn () => auth()->user()->can('create', PrintRun::class))
            ->modalDescription('Picks tags that have not been printed yet. A child\'s two tags never go to the same location this way.')
            ->schema([
                self::locationField(),
                TextInput::make('count')
                    ->label('How many tags?')
                    ->validationAttribute('number of tags')
                    ->helperText(fn (Get $get) => self::availableText($get('location_id')))
                    ->required()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(1000)
                    ->default(30),
            ])
            ->modalSubmitActionLabel('Record and open the sheets')
            ->action(function (array $data, Action $action, Component $livewire) {
                $year = ProgramYear::current();
                $location = $year->tagLocations()->findOrFail($data['location_id']);
                $run = PrintRun::startWithNewTags($year, $location, auth()->user(), (int) $data['count']);

                if ($run === null) {
                    Notification::make()
                        ->warning()
                        ->title("No new tags can go to {$location->name}")
                        ->body('Every tag is printed, or the child\'s other tag is already there. To send one there anyway, tick it in the list and choose Print.')
                        ->send();

                    $action->halt();
                }

                OpenPrintRun::inNewTab($run, $livewire);
            });
    }

    public static function locationField(): Select
    {
        return Select::make('location_id')
            ->label('Where are they going?')
            ->validationAttribute('location')
            ->options(fn () => ProgramYear::current()?->tagLocations()->pluck('name', 'locations.id') ?? [])
            ->required()
            ->live();
    }

    private static function availableText(mixed $locationId): string
    {
        $year = ProgramYear::current();
        $location = $year?->tagLocations()->find($locationId);

        return $location
            ? Wish::newTagsFor($year, $location)->count()." new tags can go to {$location->name}. Three fit on a sheet."
            : 'Three fit on a sheet.';
    }
}
