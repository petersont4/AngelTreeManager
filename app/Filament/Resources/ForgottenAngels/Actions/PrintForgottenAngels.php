<?php

namespace App\Filament\Resources\ForgottenAngels\Actions;

use App\Enums\Gender;
use App\Filament\OpenPrintRun;
use App\Filament\Resources\Tags\Actions\PrintPendingTagsAction;
use App\Models\Child;
use App\Models\ForgottenAngel;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Rules\ShortWish;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

/** Asks what the tags should say, how many are needed and where they go, and prints them. */
class PrintForgottenAngels
{
    public static function make(): Action
    {
        return self::action('printForgottenAngels')
            ->label('Print Forgotten Angel tags');
    }

    /** Starts with what an earlier printing said. The new copies get their own codes. */
    public static function again(): Action
    {
        return self::action('printMore')
            ->label('Print more')
            ->fillForm(fn (ForgottenAngel $record) => [
                'gender' => $record->gender,
                'age' => $record->age,
                'wish' => $record->wish,
                'location_id' => ProgramYear::current()?->tagLocations()->find($record->printRun->location_id)?->id,
                'copies' => PrintRun::TAGS_PER_SHEET,
            ]);
    }

    private static function action(string $name): Action
    {
        return Action::make($name)
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn () => auth()->user()->can('create', ForgottenAngel::class))
            ->modalHeading('Print Forgotten Angel tags')
            ->schema([
                Select::make('gender')
                    ->options([
                        Gender::Girl->value => Gender::Girl->getLabel(),
                        Gender::Boy->value => Gender::Boy->getLabel(),
                    ])
                    ->placeholder('Not on the tag'),
                TextInput::make('age')
                    ->placeholder('6 to 8')
                    ->helperText('Printed on the tag as you type it.')
                    ->required()
                    ->maxLength(20),
                TextInput::make('wish')
                    ->placeholder('Art set')
                    ->helperText('Up to '.Child::WORDS_PER_WISH.' words.')
                    ->required()
                    ->maxLength(255)
                    ->rule(new ShortWish),
                PrintPendingTagsAction::locationField(),
                TextInput::make('copies')
                    ->label('How many copies?')
                    ->validationAttribute('number of copies')
                    ->helperText('Three fit on a sheet. Each copy gets its own barcode.')
                    ->required()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(300)
                    ->default(PrintRun::TAGS_PER_SHEET),
            ])
            ->modalSubmitActionLabel('Record and open the sheets')
            ->action(function (array $data, Component $livewire) {
                $year = ProgramYear::current();
                $run = PrintRun::startForgottenAngels(
                    $year,
                    $year->tagLocations()->findOrFail($data['location_id']),
                    auth()->user(),
                    ['gender' => $data['gender'], 'age' => $data['age'], 'wish' => $data['wish']],
                    (int) $data['copies'],
                );

                OpenPrintRun::inNewTab($run, $livewire);
            });
    }
}
