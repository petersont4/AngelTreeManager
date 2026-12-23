<?php

namespace App\Filament\Resources\Tags\Actions;

use App\Filament\OpenPrintRun;
use App\Models\Child;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Wish;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Component as Livewire;

/** Prints chosen tags, for the first time or again. */
class PrintSelectedTags
{
    public static function forOne(): Action
    {
        return Action::make('print')
            ->label(fn (Wish $record) => $record->printRuns->isEmpty() ? 'Print' : 'Reprint')
            ->icon(Heroicon::OutlinedPrinter)
            ->authorize('print')
            ->modalHeading(fn (Wish $record) => "Print a tag for {$record->child->full_number}")
            ->schema(fn (Wish $record) => self::fields(new Collection([$record])))
            ->modalDescription(fn (Wish $record) => $record->printRuns->isEmpty() ? null : 'The reprint gets a new barcode and replaces the tag printed before.')
            ->modalSubmitActionLabel('Record and open the sheet')
            ->action(fn (Wish $record, array $data, Livewire $livewire) => self::print(new Collection([$record]), $data, $livewire));
    }

    /** For one tag that was printed before, next to its wish on the household's page. */
    public static function again(): Action
    {
        return self::forOne()
            ->name('reprintTag')
            ->label('Reprint tag')
            ->button()
            ->color('gray')
            ->extraAttributes(['style' => 'white-space: nowrap'])
            ->visible(fn (Wish $record) => $record->printRuns->isNotEmpty())
            ->modalHeading(fn (Wish $record) => "Reprint the tag for {$record->child->full_number}: {$record->description}");
    }

    public static function forMany(): BulkAction
    {
        return BulkAction::make('printSelected')
            ->label('Print')
            ->icon(Heroicon::OutlinedPrinter)
            ->authorizeIndividualRecords('print')
            ->modalHeading('Print the selected tags')
            ->schema(fn (Collection $records) => self::fields($records))
            ->modalSubmitActionLabel('Record and open the sheets')
            ->action(fn (Collection $records, array $data, Livewire $livewire) => self::print($records, $data, $livewire))
            ->deselectRecordsAfterCompletion();
    }

    /**
     * @param  Collection<int, Wish>  $wishes
     * @return array<Component>
     */
    private static function fields(Collection $wishes): array
    {
        return [
            PrintPendingTagsAction::locationField(),
            Checkbox::make('same_location_is_fine')
                ->label('Send it back there anyway')
                ->helperText(fn (Get $get) => self::sameLocationWarning($wishes, $get('location_id')))
                ->visible(fn (Get $get) => self::sameLocationWarning($wishes, $get('location_id')) !== null)
                ->accepted()
                ->validationMessages(['accepted' => 'Choose another location, or tick this.']),
            Checkbox::make('both_tags_are_fine')
                ->label('Print them anyway')
                ->helperText(fn (Get $get) => self::warning($wishes, $get('location_id')))
                ->visible(fn (Get $get) => self::warning($wishes, $get('location_id')) !== null)
                ->accepted()
                ->validationMessages(['accepted' => 'Tick this, or choose another location.']),
        ];
    }

    /** @param  Collection<int, Wish>  $wishes */
    private static function warning(Collection $wishes, mixed $locationId): ?string
    {
        $location = ProgramYear::current()?->tagLocations()->find($locationId);

        if ($location === null) {
            return null;
        }

        $numbers = Wish::childrenWithBothTagsAt($location, $wishes)->map(fn (Child $child) => $child->full_number);

        if ($numbers->isEmpty()) {
            return null;
        }

        return "Both tags would be at {$location->name}, where donors could notice the matching numbers: ".self::list($numbers).'.';
    }

    /**
     * A reprint should go to another location than the tag it replaces. Staff can still
     * choose the same one, such as when a sheet was damaged or there is nowhere else.
     *
     * @param  Collection<int, Wish>  $wishes
     */
    private static function sameLocationWarning(Collection $wishes, mixed $locationId): ?string
    {
        $location = ProgramYear::current()?->tagLocations()->find($locationId);

        if ($location === null) {
            return null;
        }

        $numbers = Wish::lastSentTo($location, $wishes)->map(fn (Wish $wish) => "{$wish->child->full_number} ({$wish->description})");

        return $numbers->isEmpty()
            ? null
            : "A reprint should go to a different location. Already sent to {$location->name} last time: ".self::list($numbers).'.';
    }

    /** @param  SupportCollection<int, string>  $items */
    private static function list(SupportCollection $items): string
    {
        return $items->take(5)->join(', ').($items->count() > 5 ? ' and '.($items->count() - 5).' more' : '');
    }

    /**
     * @param  Collection<int, Wish>  $wishes
     * @param  array<string, mixed>  $data
     */
    private static function print(Collection $wishes, array $data, Livewire $livewire): void
    {
        $year = ProgramYear::current();
        $run = PrintRun::start($year, $year->tagLocations()->findOrFail($data['location_id']), auth()->user(), $wishes);

        OpenPrintRun::inNewTab($run, $livewire);
    }
}
