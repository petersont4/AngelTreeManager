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

/** Picks tags that are not printed yet or need a reprint, and sends them to one location. */
class PrintPendingTagsAction
{
    public static function make(): Action
    {
        return Action::make('printPendingTags')
            ->label(fn () => 'Print Pending Tags ('.self::pendingCount().')')
            ->icon(Heroicon::OutlinedPrinter)
            ->visible(fn () => auth()->user()->can('create', PrintRun::class))
            ->modalDescription('Picks tags that are not printed yet, marked "needs reprinted", or changed after they were printed. Reprints come first, and get a new barcode. A reprint never goes back to the location it was at, and a child\'s two tags never go to the same one.')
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
                $run = PrintRun::startWithPendingTags($year, $location, auth()->user(), (int) $data['count']);

                if ($run === null) {
                    Notification::make()
                        ->warning()
                        ->title("No pending tags can go to {$location->name}")
                        ->body('No tag is waiting to be printed, or the waiting ones were at this location before, or the child\'s other tag is there. To send one there anyway, tick it in the list and choose Print.')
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
            ->helperText(function (Get $get) {
                $year = ProgramYear::current();
                $location = $year?->tagLocations()->find($get('location_id'));

                return $location && $year->finishOf($location) ? 'This location was marked finished. Sending tags there opens it again.' : null;
            })
            ->required()
            ->live();
    }

    /** All of this year's, wherever they can go. */
    private static function pendingCount(): int
    {
        $year = ProgramYear::current();

        return $year === null ? 0 : Wish::query()->readyForTags()->forYear($year)->pending()->count();
    }

    private static function availableText(mixed $locationId): string
    {
        $year = ProgramYear::current();
        $location = $year?->tagLocations()->find($locationId);

        if ($location === null) {
            return 'Three fit on a sheet.';
        }

        [$reprints, $new] = Wish::pendingTagsFor($year, $location)
            ->partition(fn (Wish $wish) => $wish->printRuns->isNotEmpty())
            ->map->count();

        $count = $reprints + $new;

        return "Can go to {$location->name}: {$count} ({$new} not printed yet, {$reprints} to reprint). "
            .($count < self::pendingCount() ? 'The others need another location: they were here before, or the child\'s other tag is here. ' : '')
            .'Three fit on a sheet.';
    }
}
