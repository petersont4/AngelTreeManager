<?php

namespace App\Filament\Resources\Households\Actions;

use App\Filament\OpenPrintRun;
use App\Models\Household;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;

/** Prints the page that goes on each household's bag. */
class PrintBagTags
{
    /** For every household that has no bag tag yet. */
    public static function forNew(): Action
    {
        return Action::make('printNewBagTags')
            ->label('Print bag tags')
            ->icon(Heroicon::OutlinedShoppingBag)
            ->color('gray')
            ->visible(fn () => auth()->user()->can('create', PrintRun::class))
            ->requiresConfirmation()
            ->modalHeading('Print bag tags')
            ->modalDescription(function () {
                $waiting = self::waiting();

                return $waiting === 1
                    ? 'One finished registration has no bag tag yet. It is a letter-size page.'
                    : "{$waiting} finished registrations have no bag tag yet. Each one is a letter-size page.";
            })
            // With nothing to print there is nothing to confirm, only the message below.
            ->modalHidden(fn () => self::waiting() === 0)
            ->modalSubmitActionLabel('Record and open the pages')
            ->failureNotificationTitle('Every finished registration already has a bag tag')
            ->action(function (Action $action, Component $livewire) {
                $run = PrintRun::startWithNewBags(ProgramYear::current(), auth()->user());

                if ($run === null) {
                    $action->failure();

                    return;
                }

                OpenPrintRun::inNewTab($run, $livewire);
            });
    }

    /** For one household whose bag tag was printed before. */
    public static function again(): Action
    {
        return Action::make('reprintBagTag')
            ->label('Reprint bag tag')
            ->icon(Heroicon::OutlinedShoppingBag)
            ->color('gray')
            ->authorize('printBagTag')
            // The households list has counted them already, for all its rows at once.
            ->visible(fn (Household $record) => ($record->print_runs_count ?? $record->printRuns()->count()) > 0)
            ->requiresConfirmation()
            ->modalHeading(fn (Household $record) => "Reprint the bag tag for {$record->full_number}")
            ->modalDescription('It gets a new barcode and replaces the one printed before.')
            ->modalSubmitActionLabel('Record and open the page')
            ->action(fn (Household $record, Component $livewire) => OpenPrintRun::inNewTab(
                PrintRun::startBags(ProgramYear::current(), auth()->user(), new Collection([$record])),
                $livewire,
            ));
    }

    public static function forSelected(): BulkAction
    {
        return BulkAction::make('printBagTags')
            ->label('Print bag tags')
            ->icon(Heroicon::OutlinedShoppingBag)
            ->authorizeIndividualRecords('printBagTag')
            ->requiresConfirmation()
            ->modalHeading('Print bag tags for the selected households')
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
        return ProgramYear::current()?->households()->withoutBagTag()->count() ?? 0;
    }
}
