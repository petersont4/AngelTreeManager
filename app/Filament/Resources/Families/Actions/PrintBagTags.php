<?php

namespace App\Filament\Resources\Families\Actions;

use App\Filament\OpenPrintRun;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;

/** Prints the page that goes on each family's bag. */
class PrintBagTags
{
    /** For families that have no bag tag yet. */
    public static function forNew(): Action
    {
        return Action::make('printNewBagTags')
            ->label('Print bag tags')
            ->icon(Heroicon::OutlinedShoppingBag)
            ->color('gray')
            ->visible(fn () => auth()->user()->can('create', PrintRun::class))
            ->modalDescription(fn () => self::waiting().' finished registrations have no bag tag yet. Each one is a letter-size page. To print one again, tick the family in the list.')
            ->schema([
                TextInput::make('count')
                    ->label('How many bag tags?')
                    ->validationAttribute('number of bag tags')
                    ->required()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(1000)
                    ->default(fn () => self::waiting() ?: null),
            ])
            ->modalSubmitActionLabel('Record and open the pages')
            ->failureNotificationTitle('Every finished registration already has a bag tag')
            ->action(function (array $data, Action $action, Component $livewire) {
                $run = PrintRun::startWithNewBags(ProgramYear::current(), auth()->user(), (int) $data['count']);

                if ($run === null) {
                    $action->failure();

                    return;
                }

                OpenPrintRun::inNewTab($run, $livewire);
            });
    }

    public static function forSelected(): BulkAction
    {
        return BulkAction::make('printBagTags')
            ->label('Print bag tags')
            ->icon(Heroicon::OutlinedShoppingBag)
            ->authorizeIndividualRecords('printBagTag')
            ->requiresConfirmation()
            ->modalHeading('Print bag tags for the selected families')
            ->modalDescription('Every bag tag gets a new barcode. One printed before is replaced.')
            ->modalSubmitActionLabel('Record and open the pages')
            ->action(fn (Collection $records, Component $livewire) => OpenPrintRun::inNewTab(
                PrintRun::startBags(ProgramYear::current(), auth()->user(), $records),
                $livewire,
            ))
            ->deselectRecordsAfterCompletion();
    }

    private static function waiting(): int
    {
        return ProgramYear::current()?->families()->withoutBagTag()->count() ?? 0;
    }
}
